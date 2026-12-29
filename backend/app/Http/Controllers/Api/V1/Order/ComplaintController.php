<?php

namespace App\Http\Controllers\Api\V1\Order;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Enums\Permission;
use App\Models\Complaint;
use App\Models\Order;
use App\Services\Admin\Customers\ComplaintInbox;
use App\Services\Auth\PermissionService;
use App\Services\Notifications\ComplaintNotices;
use App\Traits\ApiResponse;
use Illuminate\Support\Facades\DB;

#[Group('Complaints', "Shikoyatlar: mijoz yuboradi, ega yoki menejer javob beradi, mijoz moderatorga yuboradi.")]
class ComplaintController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly ComplaintInbox $inbox,
        private readonly ComplaintNotices $notices,
    ) {}

    /**
     * Get list of complaints based on user role.
     *
     * The owner's or manager's list needs `orders.view` and is their store's (a manager's: their branch's). `status`
     * keeps one state only (`pending`: waits for the store's answer; the panel's badge counts it). A customer's own
     * complaints carry `replies` (id, body, created_at): what RIZQIM's support wrote to them, oldest first.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $request->validate(['status' => 'nullable|string|in:pending,owner_replied,in_review,closed']);

        $userRole = $user->role->value ?? null; // null for an in-memory user created without a role

        if (in_array($userRole, ['owner', 'manager'])) {
            // Audit S5: the store's complaints (the customer's name, phone and order) are orders.view; the owner may
            // take it from the manager role
            if (!app(PermissionService::class)->has($user, Permission::ORDERS_VIEW)) {
                return $this->error('Ruxsat etilmagan.', [], 403);
            }

            $query = Complaint::with(['order', 'user'])
                ->whereHas('order', function ($q) use ($user, $userRole) {
                    $q->where('store_id', $user->store_id);
                    if ($userRole === 'manager' && $user->branch_id) {
                        $q->where('branch_id', $user->branch_id);
                    }
                });
        } else {
            // Customer
            $query = Complaint::with(['order', 'replies' => fn ($replies) => $replies->select(['id', 'complaint_id', 'body', 'created_at'])])
                ->where('user_id', $user->id);
        }

        $complaints = $query
            ->when($request->string('status')->toString(), fn ($query, string $status) => $query->where('status', $status))
            ->latest()->get();
        // L review: RIZQIM's closing words are of a closed complaint; a reopened one keeps them for the team only
        $complaints->where('status', '!=', 'closed')->each(fn (Complaint $complaint) => $complaint->setAttribute('resolution_comment', null));

        return $this->success($complaints);
    }

    /**
     * Customer files a complaint.
     */
    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $request->validate([
            'order_id' => 'required|integer|min:1',
            'type' => 'required|string|in:WRONG_ITEM,ORDER_NOT_RECEIVED,QUALITY_ISSUE,COURIER_ISSUE,PAYMENT_ISSUE,OTHER',
            'description' => 'required|string|max:1000',
        ]);

        // Wave M4 H2: looked up among the customer's own orders only, so a missing order and somebody else's order
        // answer the same 404 (no `exists:orders` rule telling them apart: order ids cannot be counted)
        $order = Order::query()->whereKey($request->integer('order_id'))->where('user_id', $user->id)->first();
        if (!$order) {
            return $this->error('Buyurtma topilmadi.', [], 404);
        }

        $complaint = Complaint::create([
            'user_id' => $user->id,
            'order_id' => $order->id,
            'type' => $request->type,
            'description' => $request->description,
            'status' => 'pending',
        ]);

        $this->notices->filed($complaint);

        return $this->success($complaint->withoutRelations(), 'Shikoyat muvaffaqiyatli yuborildi.', 201);
    }

    /**
     * Owner or Manager replies to the complaint.
     *
     * Needs `orders.manage`. Allowed while the complaint is `pending` (the first answer) or `owner_replied` (the
     * answer is corrected); once the customer escalated it or support closed it: 409 `complaint_not_open`.
     */
    #[ApiDocResponse(409, 'The complaint was escalated to RIZQIM or closed: the reply is not changed', type: 'array{success: false, message: string, data: array{reason: string, status: string}}')]
    public function reply(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        $userRole = $user->role->value ?? null; // null for an in-memory user created without a role
        if (!in_array($userRole, ['owner', 'manager'])) {
            return $this->error('Ruxsat etilmagan.', [], 403);
        }

        $request->validate([
            'reply' => 'required|string|max:1000',
        ]);

        // Audit S4: under the row lock, and only while the complaint is the store's to answer: `pending` (the first
        // answer) or `owner_replied` (correcting it). Once the customer sent it on to RIZQIM (`in_review`) or support
        // closed it, the answer is part of that case: it is not rewritten and the status is not pulled back (409)
        [$complaint, $answered] = DB::transaction(function () use ($user, $userRole, $id, $request) {
            $complaint = Complaint::whereHas('order', function ($q) use ($user, $userRole) {
                $q->where('store_id', $user->store_id);
                if ($userRole === 'manager' && $user->branch_id) {
                    $q->where('branch_id', $user->branch_id);
                }
            })->lockForUpdate()->find($id);

            if (!$complaint || !in_array($complaint->status, ['pending', 'owner_replied'], true)) {
                return [$complaint, false];
            }

            $complaint->update([
                'reply' => $request->reply,
                'status' => 'owner_replied',
            ]);

            return [$complaint, true];
        });

        if (!$complaint) {
            return $this->error('Shikoyat topilmadi.', [], 404);
        }

        if (!$answered) {
            return $this->error("Bu shikoyat RIZQIM yordam xizmatiga yuborilgan yoki yopilgan: javobni endi o'zgartirib bo'lmaydi.", ['reason' => 'complaint_not_open', 'status' => $complaint->status], 409);
        }

        // The same words again (a second tap) are no news
        if ($complaint->wasChanged('reply')) {
            $this->notices->storeAnswered($complaint);
        }

        return $this->success($complaint->withoutRelations(), 'Javob muvaffaqiyatli saqlandi.');
    }

    /**
     * Customer escalates complaint to SuperAdmin.
     */
    public function escalate(Request $request, $id): JsonResponse
    {
        $user = $request->user();
        if (!$user) {
            return $this->error('Unauthorized.', [], 401);
        }

        // Review W3 C#6: the support side opens again as well (ComplaintInbox::escalated), under the row lock
        $complaint = DB::transaction(function () use ($user, $id) {
            $complaint = Complaint::where('user_id', $user->id)->lockForUpdate()->find($id);
            if (!$complaint || $complaint->status !== 'owner_replied') {
                return $complaint;
            }

            $complaint->status = 'in_review';
            $this->inbox->escalated($complaint);
            $complaint->save();

            return $complaint;
        });

        if (!$complaint) {
            return $this->error('Shikoyat topilmadi.', [], 404);
        }

        if (!$complaint->wasChanged('status')) {
            return $this->error('Ushbu shikoyatni moderatorga yuborib bo\'lmaydi.', [], 400);
        }

        return $this->success($complaint, 'Shikoyat ko\'rib chiqish uchun SuperAdmin paneliga yuborildi.');
    }
}
