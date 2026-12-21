<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\ClientErrors\ClientErrorApp;
use App\Domain\ClientErrors\ClientErrorCounters;
use App\Domain\ClientErrors\ClientErrorStatus;
use App\Models\ClientErrorGroup;
use App\Models\Store;
use App\Services\Admin\AdminAudit;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.6): Monitoring → Ilova xatolari. The apps' own error reports, grouped
 * (client_error_groups) with their stored samples (client_error_reports). Reading needs admin.monitoring.view;
 * resolving, muting and reopening admin.monitoring.manage (each audited). Everything shown was scrubbed before it was
 * stored (App\Domain\ClientErrors\ClientErrorScrubber); a sample names its user and terminal by id only.
 */
#[Group('Admin')]
class AdminMonitoringClientErrorController extends AdminController
{
    /** The list's groups-per-status figures, counted at most every COUNTS_SECONDS (and after a status change here) */
    public const COUNTS_KEY = 'client-errors:status-counts';

    private const COUNTS_SECONDS = 30;

    /**
     * App errors
     *
     * The error groups, newest report first, paged (`cursor` from `next_cursor`, `per_page` 1-100, default 25).
     * `status`: `open` (default), `resolved`, `muted` or `all`. Filters: `app`, `q` (part of the type or message;
     * within one status only: 422 with `status=all`).
     * `last_24h` counts every report of the group in the last 24 hours (a cache counter: it starts again if the cache
     * is flushed); `total` every report ever. `counts`: groups per status (cached for 30 seconds).
     * `anonymous_only`: no signed-in user or terminal has reported this error yet, only callers without a token:
     * anybody can send such a report, so read its text with that in mind. `type`, `message` and a sample's `stack`,
     * `path` and `context` are text an app sent: show them as plain text, never as HTML or a link.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{data: list<array{id: int, app: string, app_label: string, type: string, message: string, first_seen_at: string, last_seen_at: string, last_release: string|null, total: int, last_24h: int, status: string, anonymous_only: bool, resolved: array{by: array{id: int, name: string}|null, at: string}|null}>, next_cursor: string|null, prev_cursor: string|null, per_page: int, counts: array{open: int, resolved: int, muted: int}}}')]
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['all', ...ClientErrorStatus::values()])],
            'app' => ['nullable', Rule::in(ClientErrorApp::values())],
            'q' => 'nullable|string|min:2|max:100',
            'per_page' => 'nullable|integer|min:1|max:100',
            'cursor' => 'nullable|string|max:500',
        ], UzValidation::messages());

        $status = $filters['status'] ?? ClientErrorStatus::OPEN->value;
        // `%text%` has no index to use: within one status the scan is bounded by that status's groups
        if ($request->filled('q') && $status === 'all') {
            throw ValidationException::withMessages(['q' => ["Matn bo'yicha qidirish uchun bitta holatni tanlang."]]);
        }
        $paginator = ClientErrorGroup::query()
            ->with('resolvedBy:id,name')
            ->when($status !== 'all', fn (Builder $q) => $q->where('status', $status))
            ->when($request->filled('app'), fn (Builder $q) => $q->where('app', $filters['app']))
            ->when($request->filled('q'), function (Builder $q) use ($filters) {
                $like = '%' . addcslashes((string) $filters['q'], '%_\\') . '%';
                $q->where(fn (Builder $inner) => $inner->where('type', 'ilike', $like)->orWhere('message', 'ilike', $like));
            })
            ->orderByDesc('last_seen_at')
            ->orderByDesc('id')
            ->cursorPaginate($request->integer('per_page', 25))
            ->withQueryString();

        /** @var list<ClientErrorGroup> $groups */
        $groups = $paginator->items();
        $recent = app(ClientErrorCounters::class)->last24h(array_map(fn (ClientErrorGroup $group) => (int) $group->id, $groups));
        $counts = Cache::remember(self::COUNTS_KEY, self::COUNTS_SECONDS, fn () => ClientErrorGroup::query()
            ->selectRaw('status, count(*) as groups')->groupBy('status')->pluck('groups', 'status')->all());

        return $this->success([
            'data' => array_map(fn (ClientErrorGroup $group) => $this->present($group, $recent[(int) $group->id] ?? 0), $groups),
            'next_cursor' => $paginator->nextCursor()?->encode(),
            'prev_cursor' => $paginator->previousCursor()?->encode(),
            'per_page' => $paginator->perPage(),
            'counts' => [
                'open' => (int) ($counts[ClientErrorStatus::OPEN->value] ?? 0),
                'resolved' => (int) ($counts[ClientErrorStatus::RESOLVED->value] ?? 0),
                'muted' => (int) ($counts[ClientErrorStatus::MUTED->value] ?? 0),
            ],
        ]);
    }

    /**
     * One app error
     *
     * The group and its newest stored samples (up to 20; at most 20 are stored per hour, 3 of reports without a
     * token, and they are kept two months). A sample: the release, the platform, the route, the scrubbed stack and context, and who sent it:
     * `user_id`, `device_id` and the store (ids and the store's name only).
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{id: int, app: string, app_label: string, type: string, message: string, first_seen_at: string, last_seen_at: string, last_release: string|null, total: int, last_24h: int, status: string, anonymous_only: bool, resolved: array{by: array{id: int, name: string}|null, at: string}|null, samples: list<array{id: int, received_at: string, release: string|null, platform: string|null, path: string|null, stack: string|null, context: array<string, mixed>|null, user_id: int|null, device_id: int|null, store: array{id: int, name: string|null}|null}>}}')]
    #[ApiDocResponse(404, 'No such group', type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function show(int $id): JsonResponse
    {
        $group = $this->find($id);
        if ($group === null) {
            return $this->notFound();
        }

        $samples = DB::table('client_error_reports')
            ->where('group_id', $group->id)
            ->orderByDesc('received_at')
            ->orderByDesc('id')
            ->limit(max(1, (int) config('client_errors.samples_shown', 20)))
            ->get(['id', 'received_at', 'release', 'platform', 'path', 'stack', 'user_id', 'store_id', 'device_id', 'context']);
        $stores = Store::query()->whereIn('id', $samples->pluck('store_id')->filter()->unique()->all())->pluck('name', 'id');
        $recent = app(ClientErrorCounters::class)->last24h([(int) $group->id]);

        return $this->success([
            ...$this->present($group, $recent[(int) $group->id] ?? 0),
            'samples' => $samples->map(fn (object $sample) => [
                'id' => (int) $sample->id,
                'received_at' => \Illuminate\Support\Carbon::parse((string) $sample->received_at, 'UTC')->toIso8601String(),
                'release' => $sample->release,
                'platform' => $sample->platform,
                'path' => $sample->path,
                'stack' => $sample->stack,
                'context' => $sample->context === null ? null : json_decode((string) $sample->context, true),
                'user_id' => $sample->user_id === null ? null : (int) $sample->user_id,
                'device_id' => $sample->device_id === null ? null : (int) $sample->device_id,
                'store' => $sample->store_id === null ? null : ['id' => (int) $sample->store_id, 'name' => $stores[$sample->store_id] ?? null],
            ])->all(),
        ]);
    }

    /**
     * Resolve an app error
     *
     * "Fixed". The group leaves the open list; a new report of the same error opens it again. A resolved group is
     * removed 90 days later. 409 `client_error_resolved` if it is resolved already.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{id: int, status: string}}')]
    #[ApiDocResponse(409, 'Already resolved (client_error_resolved)', type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function resolve(Request $request, int $id): JsonResponse
    {
        return $this->move($request, $id, ClientErrorStatus::RESOLVED, 'Bu xato allaqachon hal qilingan.', 'client_error_resolved', 'Xato hal qilindi deb belgilandi.');
    }

    /**
     * Mute an app error
     *
     * Known noise: the group is still counted but never raises the `client_errors` alert, and a new report does not
     * open it. 409 `client_error_muted` if it is muted already.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{id: int, status: string}}')]
    #[ApiDocResponse(409, 'Already muted (client_error_muted)', type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function mute(Request $request, int $id): JsonResponse
    {
        return $this->move($request, $id, ClientErrorStatus::MUTED, 'Bu xato allaqachon jim qilingan.', 'client_error_muted', 'Xato jim qilindi.');
    }

    /**
     * Reopen an app error
     *
     * Back to `open` from `resolved` or `muted`. 409 `client_error_open` if it is open already.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{id: int, status: string}}')]
    #[ApiDocResponse(409, 'Already open (client_error_open)', type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function reopen(Request $request, int $id): JsonResponse
    {
        return $this->move($request, $id, ClientErrorStatus::OPEN, 'Bu xato allaqachon ochiq.', 'client_error_open', 'Xato qayta ochildi.');
    }

    private function move(Request $request, int $id, ClientErrorStatus $to, string $already, string $code, string $done): JsonResponse
    {
        $group = $this->find($id);
        if ($group === null) {
            return $this->notFound();
        }
        $resolved = $to === ClientErrorStatus::RESOLVED;
        // The row is locked and its status read inside one transaction. A report may have reopened the group, or a
        // colleague moved it, since it was read above; the audit's "before" is the status this transaction replaced,
        // never the one read earlier
        $before = DB::transaction(function () use ($group, $to, $resolved, $request): ?string {
            $locked = DB::table('client_error_groups')->where('id', $group->id)->lockForUpdate()->first(['id', 'status']);
            if ($locked === null || (string) $locked->status === $to->value) {
                return null;
            }
            DB::table('client_error_groups')->where('id', $group->id)->update([
                'status' => $to->value,
                'resolved_by' => $resolved ? $this->member($request)->id : null,
                'resolved_at' => $resolved ? now()->format('Y-m-d H:i:s') : null,
            ]);

            return (string) $locked->status;
        });
        if ($before === null) {
            return $this->refuse($already, $code, 409);
        }
        Cache::forget(self::COUNTS_KEY);

        // Ids and statuses only: never the error's text
        AdminAudit::for($request)->subject($group)
            ->changes(['status' => $before], ['status' => $to->value])
            ->meta(['app' => $group->app]);

        return $this->success(['id' => (int) $group->id, 'status' => $to->value], $done);
    }

    private function find(int $id): ?ClientErrorGroup
    {
        return ClientErrorGroup::query()->with('resolvedBy:id,name')->find($id);
    }

    private function notFound(): JsonResponse
    {
        return $this->refuse('Xato topilmadi.', 'not_found', 404);
    }

    /**
     * @return array{id: int, app: string, app_label: string, type: string, message: string, first_seen_at: string, last_seen_at: string, last_release: string|null, total: int, last_24h: int, status: string, anonymous_only: bool, resolved: array{by: array{id: int, name: string}|null, at: string}|null}
     */
    private function present(ClientErrorGroup $group, int $last24h): array
    {
        return [
            'id' => (int) $group->id,
            'app' => $group->app,
            'app_label' => ClientErrorApp::tryFrom($group->app)?->label() ?? $group->app,
            'type' => $group->type,
            'message' => $group->message,
            'first_seen_at' => $group->first_seen_at->toIso8601String(),
            'last_seen_at' => $group->last_seen_at->toIso8601String(),
            'last_release' => $group->last_release,
            'total' => (int) $group->total,
            'last_24h' => $last24h,
            'status' => $group->status,
            'anonymous_only' => $group->confirmed_at === null,
            'resolved' => $group->resolved_at ? [
                'by' => $group->resolvedBy ? ['id' => (int) $group->resolvedBy->id, 'name' => (string) $group->resolvedBy->name] : null,
                'at' => $group->resolved_at->toIso8601String(),
            ] : null,
        ];
    }
}
