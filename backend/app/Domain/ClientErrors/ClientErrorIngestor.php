<?php

namespace App\Domain\ClientErrors;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.4): stores one batch of an app's error reports (POST /client-errors,
 * POST /pos/client-errors).
 *
 * - Every text of a report is scrubbed first (ClientErrorScrubber): nothing is grouped, counted or stored before it.
 *   Stored per sample: the release and platform (a strict shape only), the route (no query string, numbers and ids
 *   blanked), the stack (at most 8 KB), a small flat context, and who sent it by the token alone: user, store,
 *   terminal. Never an IP address, a User-Agent, a phone, a name or an id from the body.
 * - Grouped by fingerprint (app, type, the first five normalised frames): one upsert of client_error_groups per group
 *   of the batch adds to its total; a resolved group that is reported again is open again, a muted one stays muted.
 * - Samples: at most samples_per_group_hour per group and hour are stored, in one INSERT; the rest only count.
 * - A new fingerprint past the app's new_groups_per_app_hour is dropped (made-up reports cannot fill the table).
 * - The answer only counts accepted and dropped reports. A report that is no object, names no app (or an app of the
 *   other endpoint) or has neither a type nor a message is dropped.
 * - Cost per batch: one indexed read of the groups, one upsert per distinct group (at most 10), one INSERT; no
 *   transaction held across them, no queue. Both tables are RevisionMap NONE: no ETag moves. A month not attached yet
 *   lands in DEFAULT: no DDL here. Nothing here is on a sale's path.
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

        // Scrub and group: fingerprint key => the group's first report and its samples
        $groups = [];
        foreach ($reports as $report) {
            $clean = $this->clean($report, $apps);
            if ($clean === null) {
                continue;
            }
            $key = $clean['app']->value . ':' . $clean['fingerprint'];
            $groups[$key] ??= ['first' => $clean, 'samples' => []];
            $groups[$key]['samples'][] = $clean;
        }
        if ($groups === []) {
            return ['accepted' => 0, 'dropped' => $total];
        }
        // One order for every batch: two batches naming the same groups never wait on each other crosswise
        ksort($groups);

        $now = CarbonImmutable::now('UTC')->startOfSecond()->format('Y-m-d H:i:s');
        $known = $this->known($groups);
        $accepted = 0;
        $rows = [];
        foreach ($groups as $key => $group) {
            $first = $group['first'];
            $count = count($group['samples']);
            if (!isset($known[$key]) && $this->counters->recordNewGroup($first['app']) > (int) config('client_errors.limits.new_groups_per_app_hour', 300)) {
                continue;
            }
            $releases = array_values(array_filter(array_column($group['samples'], 'release'), fn ($release) => $release !== null));
            $stored = $this->upsert($first, $count, $releases === [] ? null : end($releases), $now);
            $accepted += $count;

            if ($stored['status'] !== ClientErrorStatus::MUTED->value) {
                $this->counters->recordApp($first['app'], $count);
            }
            // The hour's samples: what is still under the cap after this batch's reports are counted
            $cap = (int) config('client_errors.limits.samples_per_group_hour', 20);
            $room = max(0, min($count, $cap - ($this->counters->recordGroup($stored['id'], $count) - $count)));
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
                    'context' => $sample['context'] === null ? null : json_encode($sample['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION),
                ];
            }
        }
        if ($rows !== []) {
            DB::table('client_error_reports')->insert($rows);
        }

        return ['accepted' => $accepted, 'dropped' => $total - $accepted];
    }

    /**
     * One report, scrubbed; null when it is dropped.
     *
     * @param  list<ClientErrorApp>  $apps
     * @return array{app: ClientErrorApp, fingerprint: string, type: string, message: string, stack: string, release: string|null, platform: string|null, path: string|null, context: array<string, bool|float|int|string|null>|null}|null
     */
    private function clean(mixed $report, array $apps): ?array
    {
        if (!is_array($report) || array_is_list($report)) {
            return null;
        }
        $app = is_string($report['app'] ?? null) ? ClientErrorApp::tryFrom($report['app']) : null;
        if ($app === null || !in_array($app, $apps, true)) {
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
            'release' => ClientErrorScrubber::version($report['release'] ?? null),
            'platform' => ClientErrorScrubber::version($report['platform'] ?? null),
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
     * Adds $count reports to the group, creating it with the first report's type and message. A resolved group is
     * open again; a muted one stays muted.
     *
     * @param  array{app: ClientErrorApp, fingerprint: string, type: string, message: string}  $first
     * @return array{id: int, status: string}
     */
    private function upsert(array $first, int $count, ?string $release, string $now): array
    {
        $row = DB::selectOne(<<<'SQL'
            INSERT INTO client_error_groups (fingerprint, app, type, message, first_seen_at, last_seen_at, last_release, total, status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'open')
            ON CONFLICT (app, fingerprint) DO UPDATE SET
                total = LEAST(client_error_groups.total::bigint + EXCLUDED.total, 2147483647)::integer,
                last_seen_at = GREATEST(client_error_groups.last_seen_at, EXCLUDED.last_seen_at),
                last_release = COALESCE(EXCLUDED.last_release, client_error_groups.last_release),
                status = CASE WHEN client_error_groups.status = 'resolved' THEN 'open' ELSE client_error_groups.status END,
                resolved_at = CASE WHEN client_error_groups.status = 'resolved' THEN NULL ELSE client_error_groups.resolved_at END,
                resolved_by = CASE WHEN client_error_groups.status = 'resolved' THEN NULL ELSE client_error_groups.resolved_by END
            RETURNING id, status
            SQL, [$first['fingerprint'], $first['app']->value, $first['type'], $first['message'], $now, $now, $release, $count]);

        return ['id' => (int) $row->id, 'status' => (string) $row->status];
    }
}
