<?php

namespace App\Http\Controllers\Api\V1\Menu;

use App\Domain\Pos\Menu\StopCloses;
use App\Enums\Permission;
use App\Enums\StopListSubject;
use App\Features\Features;
use App\Models\Branch;
use App\Models\StopListEntry;
use App\Services\Catalog\StopListService;
use Carbon\Carbon;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\QueryParameter;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

#[Group('Owner: stop-list', "Filial stop-listi: mahsulot, variant yoki modifikatorni vaqtincha o'chirish (P1-21).")]
class StopListController extends MenuStaffController
{
    private const ENTRY = 'array{id: int, branch_id: int, type: \App\Enums\StopListSubject, subject_id: int, subject_uuid: string|null, name: string|null, reason: string|null, until: string|null, created_by: int|null, created_by_name: string|null, created_at: string|null, closes?: array{products: list<int>, variants: list<int>}}';

    /**
     * A branch's stop-list
     *
     * The entries in force (expired ones are not listed). Branch-bound staff always get their own branch. P2-30:
     * `created_by_name` (who put it there) for staff with stoplist.manage; null for a menu.view reader.
     *
     * Phase 8: `closes`, only in a store with the partner app: the dishes (`products`) that cannot be sold because of this
     * entry, as the till and checkout have it: those that need the stopped ingredient, those whose required choice the
     * stopped extra was the last of, and the kompleks and kombo made of them. A dish named there is closed in every size
     * whatever its own entries say; `variants`: sizes closed alone (none today).
     */
    #[QueryParameter('branch_id', description: 'Required unless the caller is bound to a branch.', type: 'int')]
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{branch_id: int, entries: list<' . self::ENTRY . '>}}')]
    public function index(Request $request, StopListService $stopList): JsonResponse
    {
        $permission = $this->permissions->has($request->user(), Permission::STOPLIST_MANAGE) ? Permission::STOPLIST_MANAGE : Permission::MENU_VIEW;
        $branch = $this->branch($request, $permission);

        // P2-30: who stopped it, by name, for those who manage the list (a menu.view reader gets the id only)
        $names = $permission === Permission::STOPLIST_MANAGE;
        $entries = StopListEntry::where('branch_id', $branch->id)->active()->orderByDesc('id')
            ->when($names, fn ($query) => $query->with('creator:id,name,store_id'))
            ->get();

        $closes = $this->closes($branch, fn () => $entries);

        return $this->success([
            'branch_id' => (int) $branch->id,
            'entries' => $entries->map(fn (StopListEntry $entry) => $this->present($entry, $names, $closes))->values(),
        ]);
    }

    /**
     * Put an item on the stop-list
     *
     * `type`: product, variant or modifier of the store; `until` (optional, ISO time in the future) ends it by
     * itself. Adding an item already there updates its reason and time. Broadcasts menu.availability_changed.
     */
    #[ApiDocResponse(201, type: 'array{success: true, message: string, data: ' . self::ENTRY . '}')]
    public function store(Request $request, StopListService $stopList): JsonResponse
    {
        $data = $request->validate([
            'branch_id' => 'nullable|integer',
            'type' => ['required', 'string', Rule::in(StopListSubject::values())],
            'id' => 'required|integer',
            'reason' => 'nullable|string|max:255',
            'until' => 'nullable|date',
        ]);

        $branch = $this->branch($request, Permission::STOPLIST_MANAGE);
        $type = StopListSubject::from($data['type']);
        $subject = $stopList->resolveSubject($branch, $type, (int) $data['id']);
        $until = isset($data['until']) ? Carbon::parse($data['until']) : null;

        $entry = $stopList->add($branch, $type, $subject, $data['reason'] ?? null, $until, $request->user());

        // With the entries it was added to: two may close a dish that neither does alone
        $closes = $this->closes($branch, fn () => StopListEntry::where('branch_id', $branch->id)->active()->get());

        return $this->success($this->present($entry->load('creator:id,name,store_id'), true, $closes), "Stop-listga qo'shildi.", 201);
    }

    /**
     * Take an item off the stop-list
     *
     * Broadcasts menu.availability_changed.
     */
    public function destroy(Request $request, int $id, StopListService $stopList): JsonResponse
    {
        $entry = StopListEntry::where('store_id', $this->storeId($request))->find($id);
        if (!$entry) {
            return $this->error('Stop-list yozuvi topilmadi.', [], 404);
        }

        $this->authorizeFor($request, Permission::STOPLIST_MANAGE, $entry);
        $stopList->remove($entry, $request->user());

        return $this->success(null, "Stop-listdan olib tashlandi.");
    }

    /**
     * Phase 8: only in a store with the partner app, as `pause` of a branch.
     *
     * @param  \Closure(): Collection<int, StopListEntry>  $entries  all entries in force on the branch
     * @return array<int, array{products: list<int>, variants: list<int>}>|null
     */
    private function closes(Branch $branch, \Closure $entries): ?array
    {
        return Features::enabledInRequest(Features::PARTNER_APP, (int) $branch->store_id) ? StopCloses::of($branch, $entries()) : null;
    }

    /**
     * @param  array<int, array{products: list<int>, variants: list<int>}>|null  $closes
     * @return array<string, mixed>
     */
    private function present(StopListEntry $entry, bool $withName, ?array $closes): array
    {
        $creator = $withName && $entry->relationLoaded('creator') ? $entry->getRelation('creator') : null;

        $subject = $entry->subject();

        return [
            'id' => (int) $entry->id,
            'branch_id' => (int) $entry->branch_id,
            'type' => $entry->subject_type->value,
            'subject_id' => (int) $entry->subject_id,
            'subject_uuid' => $subject?->getAttribute('uuid'),
            'name' => $subject?->getAttribute('name'),
            'reason' => $entry->reason,
            'until' => $entry->until?->toJSON(),
            'created_by' => $entry->created_by !== null ? (int) $entry->created_by : null,
            // The store's own staff only (a super admin's entry shows no name)
            'created_by_name' => $creator instanceof \App\Models\User && (int) $creator->store_id === (int) $entry->store_id ? (string) $creator->name : null,
            'created_at' => $entry->created_at?->toJSON(),
        ] + ($closes !== null ? ['closes' => $closes[(int) $entry->id] ?? ['products' => [], 'variants' => []]] : []);
    }
}
