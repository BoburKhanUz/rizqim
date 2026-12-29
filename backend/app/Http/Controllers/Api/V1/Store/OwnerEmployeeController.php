<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Staff\CourierWork;
use App\Domain\Courier\Staff\OpenCash;
use App\Domain\Courier\Staff\StoreSwitchedOff;
use App\Domain\Staff\UnpaidWork;
use App\Features\Features;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use App\Enums\CourierType;
use Illuminate\Http\Request;
use App\Models\User;
use Illuminate\Support\Str;
use App\Traits\ApiResponse;
use App\Enums\UserRole;
use App\Support\Money;
use App\Support\Tenancy\TenantRls;
use Illuminate\Support\Facades\DB;

#[Group('Owner: employees', "Xodimlar: taklif havolasi, filialga o'tkazish, o'chirish (ega).")]
class OwnerEmployeeController extends Controller
{
    use ApiResponse;

    /**
     * Get list of employees (managers, cashiers, waiters, cooks, couriers) for the current store.
     *
     * The store's staff as users, newest first, with their branch and, for one who has not joined yet, the invite
     * token of their link.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: list<array{id: int, uuid: string, store_id: int|null, name: string, email: string|null, telegram_id: string|null, telegram_username: string|null, telegram_photo_url: string|null, phone: string|null, role: UserRole, email_verified_at: string|null, created_at: string|null, updated_at: string|null, deleted_at: string|null, address: string|null, phone_verified_at: string|null, branch_id: int|null, referred_by: int|null, balance: string, pin_set_at: string|null, staff_code: string|null, courier_type: CourierType, branch: array{id: int, name: string}|null, telegram_invite_token: string|null}>}')]
    public function index(Request $request)
    {
        $user = $request->user();

        if (!$this->isStoreOwner($user)) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $employees = User::where('store_id', $user->store_id)
            ->whereIn('role', UserRole::assignableStaffRoles())
            ->with('branch:id,name')
            ->orderBy('created_at', 'desc')
            ->get()
            // The owner shares these invite links; everywhere else the token stays hidden (User::$hidden)
            ->each->makeVisible('telegram_invite_token');

        return $this->success($employees);
    }

    /**
     * Generate an invite link for a new employee.
     */
    public function generateInvite(Request $request)
    {
        $user = $request->user();

        if (!$this->isStoreOwner($user)) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $request->validate([
            'role' => 'required|in:' . implode(',', array_map(fn (UserRole $role) => $role->value, UserRole::assignableStaffRoles())),
            'name' => 'required|string|max:255',
            'branch_id' => 'required|exists:branches,id',
        ]);

        // Verify branch belongs to Owner's store
        $branch = \App\Models\Branch::where('store_id', $user->store_id)
            ->where('id', $request->branch_id)
            ->first();

        if (!$branch) {
            return $this->error('Noto\'g\'ri filial tanlandi.', [], 422);
        }

        $token = 'emp_' . Str::random(32);

        $employee = User::create([
            'store_id' => $user->store_id,
            'branch_id' => $request->branch_id,
            'name' => $request->name,
            'role' => $request->role,
            'telegram_invite_token' => $token,
            // We set an empty dummy telegram_id so that standard validation passes if required, 
            // but we can make it nullable in the DB or use a fake one until claimed.
            // Since telegram_id is not strictly unique if null? Wait, telegram_id is unique.
            // Let's use a temporary fake ID, and when they join, we update it.
            'telegram_id' => 'temp_' . uniqid(),
        ]);

        $employee->load('branch');

        try {
            app(\App\Services\Notifications\TelegramNotificationService::class)->sendEmployeeInvite($employee, $user);
        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error("Failed to send employee invite to Telegram: " . $e->getMessage());
        }

        // Always the platform bot: its /start is where an invite is accepted (a store's own bot accepts none)
        $botUsername = config('services.telegram.bot_username');
        $inviteLink = "https://t.me/{$botUsername}?start=invite_{$token}";

        return $this->success([
            'employee' => $employee,
            'invite_link' => $inviteLink,
        ], 'Taklifnoma muvaffaqiyatli yaratildi.');
    }

    /**
     * Transfer an employee to another branch.
     */
    public function updateBranch(Request $request, $employeeId)
    {
        $user = $request->user();

        if (!$this->isStoreOwner($user)) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $request->validate([
            'branch_id' => 'required|exists:branches,id',
        ]);

        $employee = $this->storeEmployee($user, $employeeId);

        if (!$employee) {
            return $this->error('Xodim topilmadi', [], 404);
        }

        // Verify branch belongs to the store
        $branch = \App\Models\Branch::where('store_id', $user->store_id)
            ->where('id', $request->branch_id)
            ->first();

        if (!$branch) {
            return $this->error('Noto\'g\'ri filial tanlandi.', [], 422);
        }

        $oldBranchId = $employee->branch_id;
        $employee->branch_id = $request->branch_id;
        $employee->save();

        // Write an audit entry for the transfer
        \App\Models\AuditLog::create([
            'user_id' => $user->id,
            'action' => 'employee_transfer',
            'model_type' => User::class,
            'model_id' => $employee->id,
            'payload_json' => [
                'employee_name' => $employee->name,
                'old_branch_id' => $oldBranchId,
                'new_branch_id' => $employee->branch_id,
            ],
        ]);

        return $this->success($employee, 'Xodim filialga muvaffaqiyatli o\'tkazildi.');
    }

    /**
     * What the employee is still owed
     *
     * For the question before a removal, which it does not hold back: whoever leaves stays on the pay statements of the days
     * they worked, with the role they had, and is paid from there. `statements`: the unpaid lines of closed pay statements.
     * `not_counted_from`: the first day of paid work on no closed statement yet (null: none). `courier_earnings`: earned by
     * delivering and not marked paid (GET /dispatch/earnings).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . UnpaidWork::SHAPE . '}')]
    public function unpaid(Request $request, string $id)
    {
        $user = $request->user();
        if (!$this->isStoreOwner($user)) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }
        $employee = $this->storeEmployee($user, $id);
        if (!$employee) {
            return $this->error('Xodim topilmadi', [], 404);
        }

        return $this->success(app(UnpaidWork::class)->of($employee));
    }

    /**
     * Delete an employee.
     *
     * 409 `data.reason` = `courier_has_deliveries` in a store with `courier_app`: a delivery of theirs is not over, or
     * they still hold the food of one that went to somebody else (`data.cause` `handover_pending`, and `data.courier`: who has not
     * said yet that they have it).
     * 409 `data.reason` = `courier_has_cash`, whether the store has `courier_app` or not: the courier and the store still owe
     * each other. `data.balance` (what the courier owes, the cash of a delivered order that is not booked yet included; below
     * zero: the store owes them) and `data.held` (goods in their hands: the store says first what became of them). Blocking
     * the person stays possible.
     */
    public function destroy(Request $request, $id)
    {
        $user = $request->user();

        if (!$this->isStoreOwner($user)) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        // M4 stage 3 (security review H1): a person is one users row, and deleting it would take away what they did
        // as a CUSTOMER at any store (their orders, and bills, payments, refunds and QR payments with them) and WHO
        // from the store's own money journal. Since T5 the database refuses that itself (the foreign keys into the
        // tables under the tenant policy are NO ACTION); before, they were ON DELETE CASCADE / SET NULL, and
        // foreign-key actions run as the table owner, so no store guard and no row-level security policy saw them.
        // Such a person is taken out of the store instead (no role, store, PIN or session) and stays the customer
        // they also are. The same for keshbek held, owed or earned through referred friends, which would go without
        // a record (review H1). Only an account with no history is deleted.
        // One transaction with the users row locked first (FOR UPDATE): an order, a referral naming the person or a
        // keshbek credit either committed before the check (and is seen) or waits for the delete / retire. Only that
        // one users row is locked and no store row at all, so the referral grant's store → users order
        // (LedgerService::lockCustomerAndReferrer) is never inverted
        $cash = null;
        $work = function () use ($user, $id, &$cash) {
            $employee = $this->storeEmployee($user, $id, lock: true);
            if (!$employee) {
                return false;
            }
            // Phase 7 (K1): somebody else takes their deliveries over first
            if (Delivery::unfinishedWith($employee)) {
                return null;
            }
            // K2 (I-13): and the cash is settled first, whatever the store's flag says: nobody is asked for it afterwards
            $cash = app(CourierCashBook::class)->outstanding((int) $employee->id, (int) $employee->store_id);
            if ($cash !== null) {
                return null;
            }

            // T5: hasHistory is the cheap first answer, not the complete one: the foreign keys into the tables under
            // the tenant policy are NO ACTION, and a row it does not ask about (orders.manager_id, vouchers.sold_by,
            // an approved_by ...) makes the database refuse the delete. Then the person is retired as well
            // (User::deleteOrRetire, in a savepoint so this transaction stays usable); the answer is the same
            if ($this->hasHistory($employee)) {
                $employee->retireFromStore();
            } else {
                $employee->deleteOrRetire();
            }

            return true;
        };
        $found = DB::transaction($work);
        $appOn = true;
        if ($found === null && $cash !== null) {
            $appOn = Features::enabledInRequest(Features::COURIER_APP, (int) $user->store_id);
            if (!$appOn && !Money::of($cash['held'])->isZero()) {
                // Nobody follows the orders while the app is off: food that was delivered the old way is still theirs on paper, and the
                // store has no page to say otherwise. Before the transaction, not in it: orders are locked before a user is
                app(StoreSwitchedOff::class)->catchUp((int) $user->store_id, (int) $id);
                $found = DB::transaction($work);
            }
        }

        if ($found === null && $cash !== null) {
            return $this->error("Kuryer bilan hisob-kitob yopilmagan: " . OpenCash::words($cash) . '. ' . OpenCash::whatToDo($cash, $appOn), ['reason' => 'courier_has_cash', 'balance' => $cash['balance'], 'held' => $cash['held']], 409);
        }
        if ($found === null) {
            ['message' => $message, 'data' => $why] = CourierWork::refusal(User::query()->findOrFail((int) $id));

            return $this->error($message, $why, 409);
        }
        if (!$found) {
            return $this->error('Xodim topilmadi', [], 404);
        }

        return $this->success(null, 'Xodim tizimdan o\'chirildi.');
    }

    /**
     * What deleting the users row would take away (User::hasHistory: a customer's orders, complaints and ratings at
     * any store, the staff member's name on what they did, keshbek). Asked as the login role (TenantRls::asApp) and
     * without the store scope: the owner's request is bound to their own store, and a customer's rows are the other
     * stores'. Only "exists" comes back.
     */
    private function hasHistory(User $employee): bool
    {
        return TenantRls::asApp(fn () => $employee->hasHistory());
    }

    private function isStoreOwner(User $user): bool
    {
        return $user->role === UserRole::OWNER && $user->store_id !== null;
    }

    /**
     * A staff member (not an owner) of the owner's own store: never the owner himself or a global (storeless) account.
     */
    private function storeEmployee(User $owner, mixed $employeeId, bool $lock = false): ?User
    {
        return User::where('store_id', $owner->store_id)
            ->whereIn('role', UserRole::assignableStaffRoles())
            ->where('id', '!=', $owner->id)
            ->whereKey((int) $employeeId)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->first();
    }
}
