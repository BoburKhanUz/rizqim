<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Requests\Admin\AdminRules;
use App\Models\Store;
use App\Models\StoreRating;
use App\Models\User;
use App\Services\Admin\AdminAudit;
use App\Services\Admin\AdminPii;
use App\Services\Catalog\StockLocks;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Wave Q1 (e-commerce law O'RQ-1173 art. 13: a platform keeps customer reviews and does not alter them). A review is
 * never edited and never deleted, by anyone. The one thing the law's exception ("qonunchilikda nazarda tutilgan
 * hollar") allows is done here: a team member with admin.reviews.moderate hides a review, with a step-up and a
 * `reason`, and may show it again. Hidden, it leaves the public list and the store's average and count
 * (StoreRating::recount); its stars and text stay as written. Both actions are audited (the route name is the action).
 * The list needs admin.stores.view; the author's phone is masked unless admin.pii.view (AdminPii). A store's owner has
 * no such endpoint at all.
 */
#[Group('Admin')]
class AdminStoreReviewController extends AdminController
{
    private const ROW = 'array{id: int, store_id: int, order_id: int|null, rating: int, comment: string|null, created_at: string|null, author: array{id: int, name: string|null, phone: string|null}|null, hidden: bool, hidden_at: string|null, hidden_by: array{id: int, name: string}|null, hidden_reason: string|null}';

    private const ERROR = 'array{success: false, message: string, code: string, data: array{reason: string}}';

    /**
     * A store's reviews
     *
     * Every review of the store, newest first, the hidden ones too (`hidden`: 1 only hidden, 0 only shown). Pages
     * (`page`, `per_page` 1–100, default 30). `author` is null when the customer's account no longer exists; the phone
     * is masked unless admin.pii.view. `counts`: all reviews of the store and how many of them are hidden.
     */
    #[QueryParameter('hidden', description: '1: only hidden reviews; 0: only shown ones; left out: all.', type: 'bool', required: false)]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<' . self::ROW . '>, current_page: int, last_page: int, per_page: int, total: int, counts: array{total: int, hidden: int}, store: array{id: int, name: string, rating: string, review_count: int}}}')]
    #[ApiDocResponse(404, 'No such store', type: self::ERROR)]
    public function index(Request $request, int $id): JsonResponse
    {
        $filters = $request->validate([
            'hidden' => 'nullable|boolean',
            'per_page' => 'nullable|integer|min:1|max:100',
            'page' => 'nullable|integer|min:1',
        ], UzValidation::messages());

        // A removed (soft-deleted) store keeps its reviews, and they can still be read here
        $store = Store::withTrashed()->find($id);
        if ($store === null) {
            return $this->refuse('Ovqatxona topilmadi.', 'not_found', 404);
        }

        $query = StoreRating::query()->where('store_id', $store->id);
        $counts = [
            'total' => (clone $query)->count(),
            'hidden' => (clone $query)->whereNotNull('hidden_at')->count(),
        ];
        if (isset($filters['hidden'])) {
            $request->boolean('hidden') ? $query->whereNotNull('hidden_at') : $query->whereNull('hidden_at');
        }

        $page = $query->with(['user:id,name,phone', 'hiddenBy:id,name'])
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate($request->integer('per_page', 30) ?: 30)
            ->withQueryString();

        $member = $this->member($request);

        return $this->success([
            'data' => array_map(fn (StoreRating $review) => $this->row($review, $member), $page->items()),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
            'counts' => $counts,
            'store' => $this->storeTotals($store),
        ]);
    }

    /**
     * Hide a review
     *
     * Only on legal grounds; `reason` says which (it is kept with the review and in the audit entry). The review
     * leaves the public list and the store's rating and count; nothing of it is changed or deleted. Step-up. 409
     * `already_hidden`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{review: ' . self::ROW . ', store: array{id: int, name: string, rating: string, review_count: int}}}')]
    #[ApiDocResponse(403, 'No admin.reviews.moderate (forbidden) or no recent step-up (reauth_required)', type: self::ERROR)]
    #[ApiDocResponse(404, 'No such review', type: self::ERROR)]
    #[ApiDocResponse(409, 'Already hidden (already_hidden)', type: self::ERROR)]
    public function hide(Request $request, int $id): JsonResponse
    {
        // Validated here, not in moderate(): the API spec reads the rules from the action
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->moderate($request, $id, true, $data['reason']);
    }

    /**
     * Show a hidden review again
     *
     * `reason` (why the ground no longer holds). The review is back in the public list and in the store's rating and
     * count. Step-up. 409 `not_hidden`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{review: ' . self::ROW . ', store: array{id: int, name: string, rating: string, review_count: int}}}')]
    #[ApiDocResponse(403, 'No admin.reviews.moderate (forbidden) or no recent step-up (reauth_required)', type: self::ERROR)]
    #[ApiDocResponse(404, 'No such review', type: self::ERROR)]
    #[ApiDocResponse(409, 'Not hidden (not_hidden)', type: self::ERROR)]
    public function unhide(Request $request, int $id): JsonResponse
    {
        $data = $request->validate(['reason' => AdminRules::reason()], UzValidation::messages());

        return $this->moderate($request, $id, false, $data['reason']);
    }

    private function moderate(Request $request, int $id, bool $hide, string $reason): JsonResponse
    {
        $member = $this->member($request);

        $storeId = StoreRating::query()->whereKey($id)->value('store_id');
        if ($storeId === null) {
            return $this->refuse('Sharh topilmadi.', 'not_found', 404);
        }

        // The store's row lock first, as a new review takes it (StoreRatingController): the recount below sees every
        // committed review, and two moderators of one store go one after the other
        $result = DB::transaction(function () use ($id, $storeId, $hide, $member, $reason) {
            $store = Store::withTrashed()->whereKey($storeId)->lock(StockLocks::mode())->firstOrFail();
            $review = StoreRating::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if (($review->hidden_at !== null) === $hide) {
                return null;
            }

            $before = ['hidden_at' => $review->hidden_at?->toIso8601String(), 'hidden_by' => $review->hidden_by, 'hidden_reason' => $review->hidden_reason];
            // Only the moderation columns: the stars and the text are never written
            $review->forceFill($hide
                ? ['hidden_at' => now(), 'hidden_by' => $member->id, 'hidden_reason' => $reason]
                : ['hidden_at' => null, 'hidden_by' => null, 'hidden_reason' => null])->save();
            StoreRating::recount($store);

            return [$review, $store, $before];
        });

        if ($result === null) {
            return $hide
                ? $this->refuse('Bu sharh allaqachon yashirilgan.', 'already_hidden', 409)
                : $this->refuse('Bu sharh yashirilmagan.', 'not_hidden', 409);
        }
        [$review, $store, $before] = $result;

        AdminAudit::for($request)->subject($review)->store((int) $store->id)
            ->changes($before, ['hidden_at' => $review->hidden_at?->toIso8601String(), 'hidden_by' => $review->hidden_by, 'hidden_reason' => $review->hidden_reason])
            ->meta(['review_id' => (int) $review->id, 'rating' => (int) $review->rating, 'author_id' => $review->user_id]);

        $review->load(['user:id,name,phone', 'hiddenBy:id,name']);

        return $this->success([
            'review' => $this->row($review, $member),
            'store' => $this->storeTotals($store),
        ], $hide ? 'Sharh yashirildi.' : "Sharh qayta ko'rsatildi.");
    }

    /**
     * @return array<string, mixed>
     */
    private function row(StoreRating $review, User $member): array
    {
        // The relation has a stand-in for a deleted author (StoreRating::user): the column says whether there is one
        $author = $review->user_id !== null ? $review->user : null;
        $moderator = $review->hiddenBy;

        return [
            'id' => (int) $review->id,
            'store_id' => (int) $review->store_id,
            'order_id' => $review->order_id !== null ? (int) $review->order_id : null,
            'rating' => (int) $review->rating,
            'comment' => $review->comment,
            'created_at' => $review->created_at?->toIso8601String(),
            'author' => $author === null ? null : [
                'id' => (int) $author->id,
                'name' => $author->name,
                'phone' => app(AdminPii::class)->phone($member, $author->phone, 'user', (int) $author->id),
            ],
            'hidden' => $review->hidden_at !== null,
            'hidden_at' => $review->hidden_at?->toIso8601String(),
            'hidden_by' => $moderator === null ? null : ['id' => (int) $moderator->id, 'name' => (string) $moderator->name],
            'hidden_reason' => $review->hidden_reason,
        ];
    }

    /**
     * @return array{id: int, name: string, rating: string, review_count: int}
     */
    private function storeTotals(Store $store): array
    {
        return [
            'id' => (int) $store->id,
            'name' => (string) $store->name,
            'rating' => (string) $store->rating,
            'review_count' => (int) $store->review_count,
        ];
    }
}
