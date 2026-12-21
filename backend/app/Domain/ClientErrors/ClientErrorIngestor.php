<?php

namespace App\Domain\ClientErrors;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.4): stores one batch of an app's error reports (POST /client-errors,
 * POST /pos/client-errors).
 *
 * - Every text of a report is scrubbed first (ClientErrorScrubber): nothing is grouped, counted or stored before it.
 *   Stored per sample: the release (a version or a commit) and platform (one of a list), the route (no query string,
 *   ids and anything that may be a name blanked), the stack (at most 8 KB), a small context of known keys, and who
 *   sent it by the token alone: user, store, terminal. Never an IP address, a User-Agent, a phone, a name or an id
 *   from the body.
 * - Grouped by fingerprint (app, type, the first five normalised frames): one upsert of client_error_groups per group
 *   of the batch adds to its total; a resolved group that is reported again is open again, a muted one stays muted.
 * - Three classes of caller with budgets of their own (ClientErrorCaller::kind): signed-in users, terminals, and
 *   reports without a token. A new fingerprint past the caller's own hourly cap or its class's cap for the app is
 *   dropped (made-up reports cannot fill the table, and junk without a token cannot spend the others' budget).
 * - A report without a token is counted in its group's total and nothing more: it is left out of the alert's
 *   counters, cannot reopen a resolved group or set its release, and a group only such reports have seen
 *   (confirmed_at NULL) is not a "new error" for the alert; the first signed-in report of it replaces its type and
 *   message. The `platform_admin` app is taken only from a live control centre session.
 * - Samples: at most samples_per_group_hour per group and samples_per_app_hour per app are stored in an hour, with
 *   separate, smaller caps for reports without a token; the rest only count. A terminal and a store are capped a day.
 * - The answer only counts accepted and dropped reports. A report that is no object, names no app (or an app of the
 *   other endpoint) or has neither a type nor a message is dropped.
 * - Cost per batch: one indexed read of the groups, one upsert per distinct group (at most 10), one INSERT, in ONE
 *   short transaction (the groups' rows are locked in fingerprint order, so two batches never wait crosswise); no
 *   queue. A sample the database refuses is dropped on its own (a savepoint): the batch still answers 202. Both
 *   tables are RevisionMap NONE: no ETag moves. A month not attached yet lands in DEFAULT: no DDL here. Nothing here
 *   is on a sale's path.
 */
final class ClientErrorIngestor
{
    private const TYPE_BYTES = 120;

    private const MESSAGE_BYTES = 500;

    private const STACK_BYTES = 8192;

    public function __construct(
        private readonly ClientErrorCounters $counters,
    ) {}

    /**
     * @param  list<mixed>  $reports
     * @param  list<ClientErrorApp>  $apps  the apps this endpoint takes
     * @return array{accepted: int, dropped: int}
     */
    public function ingest(array $reports, ClientErrorCaller $caller, array $apps): array
    {
        $total = count($reports);
        if (!config('client_errors.enabled', true)) {
            return ['accepted' => 0, 'dropped' => $total];
        }

        $clean = [];
        foreach ($reports as $report) {
            $one = $this->clean($report, $apps, $caller);
            if ($one !== null) {
                $clean[] = $one;
            }
        }
        // The day's caps of the terminal and of the store: what is over them is dropped before anything is written
        $clean = array_slice($clean, 0, $this->dailyRoom($caller, count($clean)));

        // Group: fingerprint key => the group's first report and its samples
        $groups = [];
        foreach ($clean as $one) {
            $key = $one['app']->value . ':' . $one['fingerprint'];
            $groups[$key] ??= ['first' => $one, 'samples' => []];
            $groups[$key]['samples'][] = $one;
        }
        if ($groups === []) {
            return ['accepted' => 0, 'dropped' => $total];
        }
        // One order for every batch: two batches naming the same groups never wait on each other crosswise
        ksort($groups);

        try {
            $accepted = DB::transaction(fn () => $this->store($groups, $caller));
        } catch (\Throwable $e) {
            // An error report is never worth a 500 to the app that sent it. No text of the report is logged
            Log::warning('client errors: a batch was not stored', ['exception' => $e::class, 'code' => $e->getCode()]);
            $accepted = 0;
        }

        return ['accepted' => $accepted, 'dropped' => $total - $accepted];
    }

    /**
     * The groups' upserts and the samples' INSERT of one batch (inside its transaction); returns the accepted reports.
     *
     * @param  array<string, array{first: array{app: ClientErrorApp, fingerprint: string, type: string, message: string}, samples: list<array<string, mixed>>}>  $groups
     */
    private function store(array $groups, ClientErrorCaller $caller): int
    {
        $now = CarbonImmutable::now('UTC')->startOfSecond()->format('Y-m-d H:i:s');
        $anonymous = $caller->isAnonymous();
        $kind = $caller->kind();
        $known = $this->known($groups);
        $accepted = 0;
        $rows = [];
        foreach ($groups as $key => $group) {
            $first = $group['first'];
            $count = count($group['samples']);
            if (!isset($known[$key]) && !$this->mayOpen($caller, $first['app'])) {
                continue;
            }
            $releases = array_values(array_filter(array_column($group['samples'], 'release'), fn ($release) => $release !== null));
            $stored = $this->upsert($first, $count, $releases === [] ? null : end($releases), $now, !$anonymous);
            $accepted += $count;

            if (!$anonymous && $stored['status'] !== ClientErrorStatus::MUTED->value) {
                $this->counters->recordApp($first['app'], $count);
            }
            $this->counters->recordGroup($stored['id'], $count);

            // The hour's samples: what the group's cap, then the app's, still has room for (per class of caller)
            $prefix = $anonymous ? 'anonymous_' : '';
            $room = $this->counters->takeHourly("samples:{$kind}:group:{$stored['id']}", $count, (int) config("client_errors.limits.{$prefix}samples_per_group_hour", $anonymous ? 3 : 20));
            $room = $this->counters->takeHourly(($anonymous ? 'samples:anonymous:app:' : 'samples:app:') . $first['app']->value, $room, (int) config("client_errors.limits.{$prefix}samples_per_app_hour", $anonymous ? 100 : 500));
            foreach (array_slice($group['samples'], 0, $room) as $sample) {
                $rows[] = [
                    'received_at' => $now,
                    'group_id' => $stored['id'],
                    'release' => $sample['release'],
                    'platform' => $sample['platform'],
                    'path' => $sample['path'],
                    'stack' => $sample['stack'] === '' ? null : $sample['stack'],
                    'user_id' => $caller->userId,
                    'store_id' => $caller->storeId,
                    'device_id' => $caller->deviceId,
                    'context' => $sample['context'] === null ? null : ClientErrorScrubber::contextJson($sample['context']),
                ];
            }
        }

        return max(0, $accepted - $this->insertSamples($rows));
    }

    /**
     * One INSERT of the batch's samples. If the database refuses it (a CHECK, a value it will not take), each row is
     * tried on its own and the refused ones are dropped: the groups and the other samples are kept. Each attempt is a
     * savepoint, so a refusal never fails the batch's transaction. Returns how many samples were refused.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function insertSamples(array $rows): int
    {
        if ($rows === []) {
            return 0;
        }
        try {
            DB::transaction(fn () => DB::table('client_error_reports')->insert($rows));

            return 0;
        } catch (\Illuminate\Database\QueryException) {
            // Row by row below
        }
        $refused = 0;
        foreach ($rows as $row) {
            try {
                DB::transaction(fn () => DB::table('client_error_reports')->insert($row));
            } catch (\Illuminate\Database\QueryException $e) {
                $refused++;
                Log::warning('client errors: a sample was refused by the database', ['code' => $e->getCode(), 'group_id' => $row['group_id']]);
            }
        }

        return $refused;
    }

    /** How many of $count reports the caller's terminal and store may still send today */
    private function dailyRoom(ClientErrorCaller $caller, int $count): int
    {
        if ($caller->deviceId !== null) {
            $count = $this->counters->takeDaily("reports:device:{$caller->deviceId}", $count, (int) config('client_errors.limits.device_reports_per_day', 2000));
        }
        if ($caller->storeId !== null) {
            $count = $this->counters->takeDaily("reports:store:{$caller->storeId}", $count, (int) config('client_errors.limits.store_reports_per_day', 10000));
        }

        return $count;
    }

    /**
     * Whether the caller may open one more group this hour: its own cap first (an address, a user, a terminal), then
     * its class's cap for the app. The classes never share a counter.
     */
    private function mayOpen(ClientErrorCaller $caller, ClientErrorApp $app): bool
    {
        $kind = $caller->kind();
        [$own, $class] = match ($kind) {
            'user' => [(int) config('client_errors.limits.new_groups.per_user_hour', 30), (int) config('client_errors.limits.new_groups.user_per_app_hour', 300)],
            'device' => [(int) config('client_errors.limits.new_groups.per_device_hour', 30), (int) config('client_errors.limits.new_groups.device_per_app_hour', 300)],
            default => [(int) config('client_errors.limits.new_groups.per_address_hour', 10), (int) config('client_errors.limits.new_groups.anonymous_per_app_hour', 50)],
        };

        return $this->counters->takeHourly("new-groups:{$kind}:by:{$caller->key()}", 1, $own) === 1
            && $this->counters->takeHourly("new-groups:{$kind}:app:{$app->value}", 1, $class) === 1;
    }

    /**
     * One report, scrubbed; null when it is dropped.
     *
     * @param  list<ClientErrorApp>  $apps
     * @return array{app: ClientErrorApp, fingerprint: string, type: string, message: string, stack: string, release: string|null, platform: string|null, path: string|null, context: array<string, bool|float|int|string>|null}|null
     */
    private function clean(mixed $report, array $apps, ClientErrorCaller $caller): ?array
    {
        if (!is_array($report) || array_is_list($report)) {
            return null;
        }
        $app = is_string($report['app'] ?? null) ? ClientErrorApp::tryFrom($report['app']) : null;
        if ($app === null || !in_array($app, $apps, true)) {
            return null;
        }
        // The control centre's own app: only from a live control centre session (as AdminTokenGuard would accept it)
        if ($app === ClientErrorApp::PLATFORM_ADMIN && !$caller->admin) {
            return null;
        }
        $type = ClientErrorScrubber::label($report['type'] ?? null, self::TYPE_BYTES);
        $message = is_string($report['message'] ?? null) ? ClientErrorScrubber::text($report['message'], self::MESSAGE_BYTES) : '';
        if ($type === null && $message === '') {
            return null;
        }
        $type ??= 'Error';
        $stack = is_string($report['stack'] ?? null) ? ClientErrorScrubber::text($report['stack'], self::STACK_BYTES) : '';

        return [
            'app' => $app,
            'fingerprint' => ClientErrorScrubber::fingerprint($app->value, $type, $stack, $message),
            'type' => $type,
            'message' => $message,
            'stack' => $stack,
            'release' => ClientErrorScrubber::release($report['release'] ?? null),
            'platform' => ClientErrorScrubber::platform($report['platform'] ?? null),
            'path' => ClientErrorScrubber::path($report['path'] ?? null),
            'context' => ClientErrorScrubber::context($report['context'] ?? null),
        ];
    }

    /**
     * Which of the batch's groups exist already ("app:fingerprint" => true): one indexed read.
     *
     * @param  array<string, array{first: array{app: ClientErrorApp, fingerprint: string}, samples: list<mixed>}>  $groups
     * @return array<string, true>
     */
    private function known(array $groups): array
    {
        $known = [];
        $rows = DB::table('client_error_groups')
            ->whereIn('fingerprint', array_values(array_unique(array_map(fn (array $group) => $group['first']['fingerprint'], $groups))))
            ->get(['app', 'fingerprint']);
        foreach ($rows as $row) {
            $known[$row->app . ':' . $row->fingerprint] = true;
        }

        return $known;
    }

    /**
     * Adds $count reports to the group, creating it with the first report's type and message.
     *
     * A signed-in caller ($confirmed): a resolved group is open again (a muted one stays muted), the release moves,
     * and a group only reports without a token had seen takes this report's type and message and is confirmed now.
     * A report without a token only adds to the total and the last-seen time; the group it creates is unconfirmed
     * and has no release.
     *
     * @param  array{app: ClientErrorApp, fingerprint: string, type: string, message: string}  $first
     * @return array{id: int, status: string}
     */
    private function upsert(array $first, int $count, ?string $release, string $now, bool $confirmed): array
    {
        // Query builder upsert (INSERT ... ON CONFLICT DO UPDATE): every SET expression reads the old row, so their
        // order does not matter. No raw write, so the revision hooks and the RLS statement wrap see it
        $g = 'client_error_groups';
        $confirms = "EXCLUDED.confirmed_at IS NOT NULL AND {$g}.confirmed_at IS NULL";
        $reopens = "EXCLUDED.confirmed_at IS NOT NULL AND {$g}.status = 'resolved'";
        DB::table($g)->upsert([[
            'fingerprint' => $first['fingerprint'],
            'app' => $first['app']->value,
            'type' => $first['type'],
            'message' => $first['message'],
            'first_seen_at' => $now,
            'last_seen_at' => $now,
            'last_release' => $confirmed ? $release : null,
            'total' => $count,
            'status' => 'open',
            'confirmed_at' => $confirmed ? $now : null,
        ]], ['app', 'fingerprint'], [
            'total' => DB::raw("LEAST({$g}.total::bigint + EXCLUDED.total, 2147483647)::integer"),
            'last_seen_at' => DB::raw("GREATEST({$g}.last_seen_at, EXCLUDED.last_seen_at)"),
            'last_release' => DB::raw("COALESCE(EXCLUDED.last_release, {$g}.last_release)"),
            'type' => DB::raw("CASE WHEN {$confirms} THEN EXCLUDED.type ELSE {$g}.type END"),
            'message' => DB::raw("CASE WHEN {$confirms} THEN EXCLUDED.message ELSE {$g}.message END"),
            'confirmed_at' => DB::raw("COALESCE({$g}.confirmed_at, EXCLUDED.confirmed_at)"),
            'status' => DB::raw("CASE WHEN {$reopens} THEN 'open' ELSE {$g}.status END"),
            'resolved_at' => DB::raw("CASE WHEN {$reopens} THEN NULL ELSE {$g}.resolved_at END"),
            'resolved_by' => DB::raw("CASE WHEN {$reopens} THEN NULL ELSE {$g}.resolved_by END"),
        ]);
        // Read back inside the same transaction (the batch's), after the group's row is written and locked
        $row = DB::table('client_error_groups')->where('app', $first['app']->value)->where('fingerprint', $first['fingerprint'])->first(['id', 'status']);

        return ['id' => (int) $row->id, 'status' => (string) $row->status];
    }
}
