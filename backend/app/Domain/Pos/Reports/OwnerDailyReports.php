<?php

namespace App\Domain\Pos\Reports;

use App\Domain\Pos\Costing\Reports\DailyProfitNote;
use App\Domain\Pos\Reports\DayStory\DayStory;
use App\Domain\Pos\Reports\DayStory\StoryMode;
use App\Domain\Pos\Reports\DayStory\StoryState;
use App\Domain\Pos\Stock\Control\StockNote;
use App\Enums\Permission;
use App\Enums\StoreStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserRole;
use App\Jobs\SendOwnerDailyReport;
use App\Models\Branch;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\Store;
use App\Models\StoreSubscription;
use App\Models\User;
use App\Domain\Pos\Setup\PosSettings;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Finance\Billing\Entitlements;
use App\Support\StoreTimezone;
use App\Support\TimeBudget;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Wave H (docs/H_DESIGN.md 3, 4): the owner's nightly Telegram report — its settings, the dispatcher
 * (`reports:dispatch-daily`, every minute) and what one report says to whom.
 *
 * Never on the till's path: nothing here is called by a sale, a payment, a close, a receipt, a shift or a refund. The
 * dispatcher only writes owner_report_runs and queues SendOwnerDailyReport on the `reports` queue; the report itself
 * is built by that worker when it sends (reads only, statement_timeout, no locks).
 *
 * Never twice: the dispatcher inserts the run row (UNIQUE store_id + business_date) and queues the job only when the
 * insert took; the job sends only a `pending` run, one worker at a time, and writes every message that went out to
 * the run at once. So a run the queue lost (still `pending` after requeue_pending_after_minutes without a sign of
 * life) is queued again and sends only what did not go out.
 *
 * Which day: D = the local calendar date of (the send moment − 12 hours): 23:30 → today, 01:00 and 06:00 →
 * yesterday. The send time is local, one of sendTimes() (20:00–11:00, half-hour steps).
 *
 * The scheduler and the queue run without a tenant binding: every query here names the store.
 */
final class OwnerDailyReports
{
    /** How long GET /owner/reports/day reuses one day's figures (as OwnerAnalyticsService::CACHE_SECONDS). */
    public const CACHE_SECONDS = 60;

    public const RECIPIENTS = [OwnerReportSetting::RECIPIENTS_OWNERS, OwnerReportSetting::RECIPIENTS_STORE_CHAT];

    /** GET/PUT /owner/reports/daily-settings */
    public const SETTINGS = 'array{enabled: bool, send_time: string, recipients: string, branch_ids: list<int>|null, per_branch: bool, include_profit: bool, include_low_stock: bool, timezone: string, next_due_at: string|null, send_times: list<string>, store_chat_linked: bool, owners_with_telegram: int, paused: string|null, last_error: string|null, last_run: array{business_date: string, status: string, due_at: string|null, sent_at: string|null, error: string|null}|null}';

    public function __construct(
        private readonly DayReport $days,
        private readonly DayReportText $text,
    ) {}

    /**
     * The local times a report may be sent at: 20:00 … 23:30, 00:00 … 11:00, every half hour.
     *
     * @return list<string>
     */
    public static function sendTimes(): array
    {
        $times = [];
        foreach ([...range(20, 23), ...range(0, 10)] as $hour) {
            $times[] = sprintf('%02d:00', $hour);
            $times[] = sprintf('%02d:30', $hour);
        }
        $times[] = '11:00';

        return $times;
    }

    /**
     * The business day a report sent at $moment is about: the local date twelve hours earlier.
     */
    public static function businessDateFor(CarbonInterface $moment, string $timezone): string
    {
        return CarbonImmutable::instance($moment)->setTimezone($timezone)->subHours(12)->toDateString();
    }

    /**
     * The first moment after $after (UTC) the local clock shows $sendTime.
     */
    public static function nextDueAt(string $sendTime, string $timezone, CarbonInterface $after): CarbonImmutable
    {
        $local = CarbonImmutable::instance($after)->setTimezone($timezone);
        $due = CarbonImmutable::parse($local->toDateString() . ' ' . $sendTime, $timezone);
        if ($due->lessThanOrEqualTo($local)) {
            $due = CarbonImmutable::parse($local->addDay()->toDateString() . ' ' . $sendTime, $timezone);
        }

        return $due->utc();
    }

    /**
     * The store's settings row, or the defaults (not saved) while it has none.
     */
    public function settings(Store $store): OwnerReportSetting
    {
        return OwnerReportSetting::where('store_id', $store->id)->first() ?? new OwnerReportSetting([
            'store_id' => (int) $store->id,
            'enabled' => true,
            'send_time' => self::defaultSendTime(),
            'recipients' => self::defaultRecipients(),
            'branch_ids' => null,
            'per_branch' => false,
            'include_profit' => false,
            'include_low_stock' => true,
        ]);
    }

    /**
     * @return array<string, mixed> SETTINGS
     */
    public function present(Store $store, OwnerReportSetting $setting): array
    {
        $run = OwnerReportRun::where('store_id', $store->id)->orderByDesc('business_date')->first();

        return [
            'enabled' => (bool) $setting->enabled,
            'send_time' => (string) $setting->send_time,
            'recipients' => (string) $setting->recipients,
            'branch_ids' => $setting->branch_ids !== null ? array_map('intval', $setting->branch_ids) : null,
            'per_branch' => (bool) $setting->per_branch,
            // A1: the profit message, to the private chats of the owners and of the managers who may see costs (never the
            // store's group); off by default
            'include_profit' => (bool) $setting->include_profit,
            // A3: the stock message (low ingredients, counts waiting, the day's write-offs; no money), to the report's
            // own chats; on by default
            'include_low_stock' => (bool) $setting->include_low_stock,
            'timezone' => StoreTimezone::of($store),
            'next_due_at' => $setting->enabled ? ($setting->next_due_at ?? self::nextDueAt((string) $setting->send_time, StoreTimezone::of($store), now()))->toIso8601String() : null,
            'send_times' => self::sendTimes(),
            'store_chat_linked' => filled($store->telegram_admin_chat_id),
            'owners_with_telegram' => count($this->ownerChats($store)),
            // Why no report goes out although it is on: store_inactive | subscription_locked | subscription_ended
            'paused' => $this->pausedReason($store),
            // no_chat | chat_unreachable | telegram_failed, until a report is delivered again
            'last_error' => $setting->last_error,
            'last_run' => $run === null ? null : [
                'business_date' => $run->business_date->toDateString(),
                'status' => (string) $run->status,
                'due_at' => $run->due_at->toIso8601String(),
                'sent_at' => $run->sent_at?->toIso8601String(),
                'error' => $run->error,
            ],
        ];
    }

    /**
     * Saves the owner's settings; every change is audited (reports.daily_settings.updated, before and after).
     *
     * @param  array{enabled: bool, send_time: string, recipients: string, branch_ids?: list<int>|null, per_branch?: bool, include_profit?: bool|null, include_low_stock?: bool|null}  $data  validated; include_profit, include_low_stock absent or null: kept as they are
     */
    public function update(Store $store, array $data, User $actor): OwnerReportSetting
    {
        return DB::transaction(function () use ($store, $data, $actor) {
            $setting = OwnerReportSetting::where('store_id', $store->id)->lockForUpdate()->first() ?? $this->settings($store);
            $fields = fn (OwnerReportSetting $row) => [
                'enabled' => (bool) $row->enabled,
                'send_time' => (string) $row->send_time,
                'recipients' => (string) $row->recipients,
                'branch_ids' => $row->branch_ids,
                'per_branch' => (bool) $row->per_branch,
                'include_profit' => (bool) $row->include_profit,
                'include_low_stock' => (bool) $row->include_low_stock,
            ];
            $before = $fields($setting);

            $branchIds = isset($data['branch_ids']) ? array_values(array_unique(array_map('intval', $data['branch_ids']))) : null;
            if ($branchIds !== null) {
                sort($branchIds);
            }
            $timeChanged = !$setting->exists || (string) $setting->send_time !== $data['send_time'] || !$setting->enabled;
            // The occurrence of the old time that is still to come (a report that was on)
            $pending = $setting->exists && $setting->enabled ? $setting->next_due_at : null;
            $setting->fill([
                'enabled' => $data['enabled'],
                'send_time' => $data['send_time'],
                'recipients' => $data['recipients'],
                'branch_ids' => $branchIds === [] ? null : $branchIds,
                'per_branch' => (bool) ($data['per_branch'] ?? false),
                'include_profit' => (bool) ($data['include_profit'] ?? $setting->include_profit),
                'include_low_stock' => (bool) ($data['include_low_stock'] ?? $setting->include_low_stock),
                'updated_by' => (int) $actor->id,
            ]);
            // A new time (or a report switched on again) starts from its next occurrence: no day is sent a second
            // time (the run row forbids it), and none is sent for the time it was off
            if ($data['enabled'] && ($timeChanged || $setting->next_due_at === null)) {
                $zone = StoreTimezone::of($store);
                $next = self::nextDueAt($data['send_time'], $zone, now());
                // ... unless that would skip a day: 06:00 moved to 20:00 in the evening would next report tomorrow,
                // and today (due tomorrow at 06:00) would never come. Then the old time's occurrence stays, once;
                // the dispatcher goes on from it at the new time
                if ($pending === null || self::businessDateFor($next, $zone) <= self::businessDateFor($pending, $zone)) {
                    $setting->next_due_at = \Illuminate\Support\Carbon::instance($next);
                }
            }
            if (!$data['enabled']) {
                // Off: no moment for the dispatcher (its index on next_due_at holds only the stores to take)
                $setting->next_due_at = null;
            }
            if ($before['recipients'] !== $data['recipients']) {
                $setting->last_error = null;
            }
            $setting->save();

            app(AuditLogger::class)->record('reports.daily_settings.updated', $setting, $before, $fields($setting), [], ['actor' => $actor, 'store_id' => (int) $store->id, 'branch_id' => null]);

            return $setting;
        });
    }

    /**
     * GET /owner/reports/day: the day report, kept for a minute per store, branch and day.
     *
     * @return array<string, mixed> DayReport::REPORT
     */
    public function cachedDay(Store $store, ?Branch $branch, ?string $businessDate): array
    {
        $zone = StoreTimezone::of($store);
        $branches = $branch !== null ? [$branch] : $this->days->branchesOf($store);
        // Today's business day: the branch's (the first branch's) day start
        $businessDate ??= PosSettings::businessDate(now(), $zone, PosSettings::timeOf(($branches[0] ?? null)?->getAttribute('business_day_starts_at')));
        $key = sprintf('owner-day-report:%d:%s:%s:%s', $store->id, $branch !== null ? $branch->id : 'all', $businessDate, $zone);

        return Cache::remember($key, self::CACHE_SECONDS, fn () => $this->days->build($store, $branches, $businessDate, $branch === null));
    }

    /**
     * GET /owner/reports/day-story: the day explained (default: yesterday), in profit for a caller who may see costs
     * ($money) and in takings for anybody else. A finished day's is kept for a minute, each kind of caller's own.
     *
     * @return array<string, mixed> DayStory::SHAPE
     */
    public function cachedStory(Store $store, ?Branch $branch, ?string $businessDate, bool $money): array
    {
        $zone = StoreTimezone::of($store);
        $branches = $branch !== null ? [$branch] : $this->days->branchesOf($store);
        $businessDate ??= CarbonImmutable::parse(PosSettings::businessDate(now(), $zone, PosSettings::timeOf(($branches[0] ?? null)?->getAttribute('business_day_starts_at'))), 'UTC')->subDay()->toDateString();
        $key = sprintf('owner-day-story:%d:%s:%s:%s:%s', $store->id, $branch !== null ? $branch->id : 'all', $businessDate, $zone, $money ? 'profit' : 'revenue');
        $kept = Cache::get($key);
        if (is_array($kept)) {
            return $kept;
        }
        $story = $this->story($store, $branches, $branch === null, $businessDate, $money);
        if (StoryState::from((string) $story['state'])->finished()) {
            Cache::put($key, $story, self::CACHE_SECONDS);
        }

        return $story;
    }

    /**
     * @param  list<Branch>  $branches
     * @return array<string, mixed> DayStory::SHAPE
     */
    private function story(Store $store, array $branches, bool $wholeStore, string $businessDate, bool $money): array
    {
        return $this->reading(fn () => app(DayStory::class)->build($store, $branches, $wholeStore, $businessDate, $money));
    }

    /** The seconds the messages may wait for the reasons (and the cost sweep they need): without them, they go out all the same. */
    public static function reasonsTime(): TimeBudget
    {
        return new TimeBudget((float) config('reports.daily.reasons_seconds', 20));
    }

    /**
     * The day explained for a message: null when the day is not finished, has nothing to be compared with, or could not be
     * explained, in time or at all (logged: the messages go out without it).
     *
     * @param  list<Branch>  $branches
     * @return array<string, mixed>|null DayStory::SHAPE
     */
    private function told(TimeBudget $time, Store $store, array $branches, bool $wholeStore, string $businessDate, bool $money): ?array
    {
        try {
            // A savepoint: a statement that failed leaves the caller's transaction usable
            $story = $time->run(fn () => DB::transaction(fn () => $this->story($store, $branches, $wholeStore, $businessDate, $money)));

            return $story['state'] === StoryState::COMPARED->value ? $story : null;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('The day could not be explained', ['store_id' => (int) $store->id, 'date' => $businessDate, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return null;
        }
    }

    /**
     * `reports:ensure-settings` (hourly): every active store without a settings row gets the default one, in one
     * INSERT … SELECT (so nothing is added to opening a shift or to a sale). The first report is due at the next
     * default send time of the store's time zone (an unknown zone: Asia/Tashkent).
     */
    public function ensureSettings(): int
    {
        $time = self::defaultSendTime();

        // The application's clock (not the database's now()): one clock decides everything about a send time
        $now = CarbonImmutable::now()->utc()->format('Y-m-d H:i:s');
        $clock = "(?::timestamp AT TIME ZONE 'UTC')";
        $zone = 'COALESCE(z.name, ?)';
        // Today's send time in the store's zone, as an instant
        $today = "((date_trunc('day', {$clock} AT TIME ZONE {$zone}) + ?::interval) AT TIME ZONE {$zone})";
        $default = StoreTimezone::orDefault(null);
        $todayBindings = [$now, $default, $time . ':00', $default];

        $missing = DB::table('stores as s')
            // pg_timezone_names once, joined: a store whose zone PostgreSQL does not know gets the default one
            ->leftJoinSub(DB::table('pg_timezone_names')->select('name'), 'z', 'z.name', '=', 's.timezone')
            ->where('s.status', StoreStatus::ACTIVE->value)
            ->whereNull('s.deleted_at')
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('owner_report_settings as o')->whereColumn('o.store_id', 's.id'))
            ->selectRaw(
                "s.id, true, ?, ?, false, (CASE WHEN {$today} > {$clock} THEN {$today} ELSE {$today} + interval '1 day' END) AT TIME ZONE 'UTC', ?::timestamp, ?::timestamp",
                [$time, self::defaultRecipients(), ...$todayBindings, $now, ...$todayBindings, ...$todayBindings, $now, $now],
            );

        return DB::table('owner_report_settings')->insertOrIgnoreUsing(
            ['store_id', 'enabled', 'send_time', 'recipients', 'per_branch', 'next_due_at', 'created_at', 'updated_at'],
            $missing,
        );
    }

    /**
     * `reports:dispatch-daily` (every minute): for every store whose report is due, writes the run row(s) and queues
     * the report, then moves the store to its next send time. Then queues the corrections that are due.
     *
     * A report waits (its place in this wave ÷ rate_per_second) seconds, so a thousand stores with the same send time
     * do not reach Telegram in the same second. A send time missed while the scheduler was down is caught up; a day
     * more than max_late_days late is marked `missed` and not sent.
     *
     * One store's error is reported and its store taken again retry_after_error_minutes later: the others go on, and
     * the failing row is not the first due one of the next run.
     *
     * @return array{queued: int, missed: int, requeued: int, corrections: int}
     */
    public function dispatchDue(): array
    {
        $now = CarbonImmutable::now();
        $rate = max(1, (int) config('reports.daily.rate_per_second', 5));
        $batch = max(1, (int) config('reports.daily.batch', 500));
        $limit = max($batch, (int) config('reports.daily.max_per_run', 5000));
        $lateDays = max(0, (int) config('reports.daily.max_late_days', 2));
        $done = ['queued' => 0, 'missed' => 0, 'requeued' => 0, 'corrections' => 0];
        $position = 0;
        $taken = 0;
        $seen = [];

        while ($taken < $limit) {
            $ids = OwnerReportSetting::query()
                ->where('enabled', true)
                ->where('next_due_at', '<=', $now)
                ->orderBy('next_due_at')
                ->orderBy('id')
                ->limit($batch)
                ->pluck('id');
            // Nothing new (rows another run holds stay due): stop instead of asking again
            $ids = $ids->reject(fn ($id) => isset($seen[$id]))->values();
            if ($ids->isEmpty()) {
                break;
            }

            foreach ($ids as $id) {
                $taken++;
                $seen[$id] = true;
                try {
                    // Counted only when the store's transaction committed
                    [$queued, $missed] = DB::transaction(function () use ($id, $now, $rate, $lateDays, &$position) {
                        return $this->dispatchStore((int) $id, $now, $rate, $lateDays, $position);
                    });
                    $done['queued'] += $queued;
                    $done['missed'] += $missed;
                } catch (\Throwable $e) {
                    report($e);
                    $this->postpone((int) $id, $now);
                }
            }
        }

        try {
            $done['requeued'] = $this->requeueStale($now, $rate, $lateDays, $position);
        } catch (\Throwable $e) {
            report($e);
        }
        $done['corrections'] = $this->dispatchCorrections($now, $rate, $position);

        return $done;
    }

    /**
     * One due store, inside its transaction: its run row(s) and job(s), and its next send time.
     *
     * @return array{0: int, 1: int} [queued, missed]
     */
    private function dispatchStore(int $id, CarbonImmutable $now, int $rate, int $lateDays, int &$position): array
    {
        $done = ['queued' => 0, 'missed' => 0];
        // Another dispatcher run holding the row is doing this store: skip it
        $setting = OwnerReportSetting::whereKey($id)->lock('for update skip locked')->first();
        if ($setting === null || !$setting->enabled || $setting->next_due_at === null || $setting->next_due_at->greaterThan($now)) {
            return [0, 0];
        }
        $store = Store::find($setting->store_id);
        $zone = StoreTimezone::of($store);

        $due = CarbonImmutable::instance($setting->next_due_at);
        // A bound on the catch-up (a store whose next_due_at is years old): only the last days matter
        $oldest = $now->subDays($lateDays + 2);
        if ($due->lessThan($oldest)) {
            $due = self::nextDueAt((string) $setting->send_time, $zone, $oldest);
        }
        for ($guard = 0; $due->lessThanOrEqualTo($now) && $guard < 10; $guard++) {
            $late = $due->lessThan($now->subDays($lateDays));
            $inserted = DB::table('owner_report_runs')->insertOrIgnore([
                'store_id' => $setting->store_id,
                'business_date' => self::businessDateFor($due, $zone),
                'status' => $late ? OwnerReportRun::MISSED : OwnerReportRun::PENDING,
                'due_at' => $due->format('Y-m-d H:i:s'),
                'created_at' => $now->format('Y-m-d H:i:s'),
                'updated_at' => $now->format('Y-m-d H:i:s'),
            ]);
            if ($inserted > 0 && $late) {
                $done['missed']++;
            } elseif ($inserted > 0) {
                $run = OwnerReportRun::where('store_id', $setting->store_id)->where('business_date', self::businessDateFor($due, $zone))->firstOrFail();
                // Queued once this transaction commits (ShouldQueueAfterCommit)
                Bus::dispatch((new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, (int) $setting->store_id, $run->business_date->toDateString(), (int) $run->id))
                    ->delay(intdiv($position++, $rate)));
                $done['queued']++;
            }
            $due = self::nextDueAt((string) $setting->send_time, $zone, $due);
        }

        $setting->forceFill(['next_due_at' => $due])->save();


        return [$done['queued'], $done['missed']];
    }

    /**
     * A store whose dispatch failed is taken again a few minutes later (the same business day, a little late), so it
     * is not the first due row of every run.
     */
    private function postpone(int $id, CarbonImmutable $now): void
    {
        try {
            OwnerReportSetting::whereKey($id)->update(['next_due_at' => $now->addMinutes(max(1, (int) config('reports.daily.retry_after_error_minutes', 10)))->format('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * The runs the queue lost: still `pending` requeue_pending_after_minutes after their last sign of life
     * (updated_at: the dispatcher's insert, each message the job sent). Queued again, at most once per that time (the
     * claim moves updated_at); the job sends one worker at a time and only what the run does not hold as delivered,
     * so nobody gets a report twice. A run whose send time is more than max_late_days old is not sent any more:
     * `unknown` (it may have arrived in part). Index: owner_report_runs (status, updated_at).
     */
    private function requeueStale(CarbonImmutable $now, int $rate, int $lateDays, int &$position): int
    {
        $stale = $now->subMinutes(max(5, (int) config('reports.daily.requeue_pending_after_minutes', 30)))->format('Y-m-d H:i:s');
        $runs = OwnerReportRun::query()
            ->where('status', OwnerReportRun::PENDING)
            ->where('updated_at', '<=', $stale)
            ->orderBy('updated_at')
            ->limit(max(1, (int) config('reports.daily.max_per_run', 5000)))
            ->get(['id', 'store_id', 'business_date', 'due_at']);

        $queued = 0;
        foreach ($runs as $run) {
            try {
                DB::transaction(function () use ($run, $now, $stale, $rate, $lateDays, &$position, &$queued) {
                    $late = $run->due_at->lessThan($now->subDays($lateDays));
                    $taken = OwnerReportRun::whereKey($run->id)->where('status', OwnerReportRun::PENDING)->where('updated_at', '<=', $stale)
                        ->update(['updated_at' => $now->format('Y-m-d H:i:s')] + ($late ? ['status' => OwnerReportRun::UNKNOWN, 'error' => 'worker_lost'] : []));
                    if ($taken === 1 && !$late) {
                        Bus::dispatch((new SendOwnerDailyReport(SendOwnerDailyReport::DAILY, (int) $run->store_id, $run->business_date->toDateString(), (int) $run->id))
                            ->delay(intdiv($position++, $rate)));
                        $queued++;
                    }
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $queued;
    }

    /**
     * The sent reports whose one correction is due: queued once (correction_due_at is cleared; the job sets
     * corrected_at when it has looked).
     */
    private function dispatchCorrections(CarbonImmutable $now, int $rate, int $position): int
    {
        $runs = OwnerReportRun::query()
            ->whereNull('corrected_at')
            ->whereNotNull('correction_due_at')
            ->where('correction_due_at', '<=', $now)
            ->orderBy('correction_due_at')
            ->limit(max(1, (int) config('reports.daily.max_per_run', 5000)))
            ->get(['id', 'store_id', 'business_date', 'status']);

        $queued = 0;
        foreach ($runs as $run) {
            DB::transaction(function () use ($run, $rate, &$position, &$queued) {
                $taken = OwnerReportRun::whereKey($run->id)->whereNull('corrected_at')->whereNotNull('correction_due_at')->update(['correction_due_at' => null]);
                if ($taken === 1 && $run->status === OwnerReportRun::SENT) {
                    Bus::dispatch((new SendOwnerDailyReport(SendOwnerDailyReport::CORRECTION, (int) $run->store_id, $run->business_date->toDateString(), (int) $run->id))
                        ->delay(intdiv($position++, $rate)));
                    $queued++;
                }
            });
        }

        return $queued;
    }

    /**
     * Why the store gets no report now, or null: the store is not active, or its subscription is locked or ended.
     * A trial and an overdue (past_due) subscription still get it. Nothing here touches the till.
     */
    public function pausedReason(Store $store): ?string
    {
        if ($store->status !== StoreStatus::ACTIVE || $store->getAttribute('deleted_at') !== null) {
            return 'store_inactive';
        }
        if (app(Entitlements::class)->settingsLocked($store)) {
            return 'subscription_locked';
        }
        // Ended: the store had a subscription and has none now (only `cancelled` rows are left)
        $subscriptions = StoreSubscription::where('store_id', $store->id);
        if (!(clone $subscriptions)->current()->exists() && (clone $subscriptions)->where('status', SubscriptionStatus::CANCELLED->value)->exists()) {
            return 'subscription_ended';
        }

        return null;
    }

    /**
     * The chats the report goes to: `owners` — each owner's private chat; `store_chat` — the store's group, and the
     * owners when no group is linked (the Z message's rule, ShiftOwnerSummary).
     *
     * @return list<string>
     */
    public function chats(Store $store, OwnerReportSetting $setting): array
    {
        if ($setting->recipients === OwnerReportSetting::RECIPIENTS_STORE_CHAT && filled($store->telegram_admin_chat_id)) {
            return [(string) $store->telegram_admin_chat_id];
        }

        return $this->ownerChats($store);
    }

    /**
     * Wave A1 (owner's decision 3; managers: owner's decision 23.12.2026): who the profit message goes to, each in
     * private — the store's owners, and its managers, who may see costs (costs.view or costs.manage: the rule of
     * GET /owner/reports/profit; an owner holds both, a manager only by the owner's grant, so taking the grant away
     * stops the message). Nobody blocked, nobody without a linked Telegram account, and no other role whatever it
     * was granted (Permission::roleMaySeeCosts, the routes' role:owner,manager). Never the store's group, whatever
     * `recipients` says: a group's id (negative) and the linked group are left out even if a user row carried one.
     *
     * `branch_id`: null — the message of the report's branches (the owners, and a manager who is not tied to a
     * branch); a manager tied to a branch gets that branch's figures only, as the profit report gives them theirs
     * (PermissionService::isBranchScoped; see profitNote). Owners first, then managers; a chat is taken once.
     *
     * @return list<array{chat: string, branch_id: int|null}>
     */
    public function profitRecipients(Store $store): array
    {
        $permissions = app(PermissionService::class);
        $group = filled($store->telegram_admin_chat_id) ? (string) $store->telegram_admin_chat_id : null;
        $users = User::where('store_id', $store->id)->whereIn('role', [UserRole::OWNER->value, UserRole::MANAGER->value])->orderBy('id')->get()
            ->sortBy(fn (User $user) => $user->role === UserRole::OWNER ? 0 : 1)->values();

        $recipients = [];
        foreach ($users as $user) {
            $chat = (string) $user->telegram_id;
            if (!Permission::roleMaySeeCosts($user->role) || !$user->hasTelegram() || $user->isBlocked()
                || $chat === $group || preg_match('/^[1-9][0-9]*$/', $chat) !== 1 || isset($recipients[$chat])) {
                continue;
            }
            $held = $permissions->permissionsFor($user);
            if (array_intersect(array_map(fn (Permission $permission) => $permission->value, Permission::costReaders()), array_map(fn (Permission $permission) => $permission->value, $held)) === []) {
                continue;
            }
            $recipients[$chat] = ['chat' => $chat, 'branch_id' => $permissions->isBranchScoped($user) ? (int) $user->branch_id : null];
        }

        return array_values($recipients);
    }

    /**
     * The chats of profitRecipients().
     *
     * @return list<string>
     */
    public function profitChats(Store $store): array
    {
        return array_column($this->profitRecipients($store), 'chat');
    }

    /**
     * Wave A1: the profit message of $businessDate (DailyProfitNote), or null — the setting is off (the default), the
     * store has no recipes, the day has no sales, or it could not be built (logged: the report itself is never held
     * up by it). The lines sold since the sweeper's last run are costed first ($sweep: once per send is enough).
     *
     * $branchId null: for the branches the report is about. A branch (a manager tied to it, profitRecipients): that
     * branch's figures alone, named in the message — and null when the report is not about that branch or it is not
     * the store's: such a manager is never told more than the report says or than the profit report would show them.
     */
    public function profitNote(Store $store, OwnerReportSetting $setting, string $businessDate, ?int $branchId = null, bool $sweep = true, ?TimeBudget $time = null): ?string
    {
        if (!$setting->include_profit) {
            return null;
        }
        $time ??= self::reasonsTime();

        try {
            $note = app(DailyProfitNote::class);
            if ($sweep) {
                $note->sweep($store);
            }

            return $this->reading(function () use ($note, $store, $setting, $businessDate, $branchId, $time) {
                [$branches, $wholeStore] = $this->branches($store, $setting);
                if ($branchId === null) {
                    return $note->text($store, $branches, $wholeStore, $businessDate, null, $this->told($time, $store, $branches, $wholeStore, $businessDate, true));
                }
                foreach ($branches as $branch) {
                    if ((int) $branch->id === $branchId) {
                        return $note->text($store, [$branch], false, $businessDate, $branch, $this->told($time, $store, [$branch], false, $businessDate, true));
                    }
                }

                return null;
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Daily profit note could not be built', ['store_id' => (int) $store->id, 'date' => $businessDate, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return null;
        }
    }

    /**
     * Whether $chat is a person's private chat, where the stock message may name what is held: a user's id (positive)
     * that is not the store's linked group. Anything else (a group's negative id, a channel's name) is read by the
     * floor and gets names and thresholds only.
     */
    public function stockNoteIsPrivate(Store $store, string $chat): bool
    {
        return preg_match('/^[1-9][0-9]*$/', $chat) === 1 && $chat !== (string) $store->telegram_admin_chat_id;
    }

    /**
     * Wave A3 (design 3.7): the stock message of $businessDate (StockNote) for the branches the report is about, or
     * null — the owner switched it off (it is on by default), none of the branches has anything to say, or it could
     * not be built (logged: the report itself is never held up by it). It names no money, so it goes to the report's
     * own chats (chats()), the store's group included. $quantities false: the text for a chat the floor may read (a
     * group): names and thresholds, never what is held (StockNote; stockNoteIsPrivate tells the chats apart).
     *
     * $sweep: when a branch has a threshold, the lines sold since the sweeper's last run are deducted first (the
     * sweep the profit message runs; once per send is enough).
     */
    public function stockNote(Store $store, OwnerReportSetting $setting, string $businessDate, bool $sweep = true, bool $quantities = true): ?string
    {
        if (!$setting->include_low_stock) {
            return null;
        }

        try {
            $note = app(StockNote::class);
            [$branches] = $this->branches($store, $setting);
            if ($sweep && $note->watches($store, $branches)) {
                app(DailyProfitNote::class)->sweep($store);
            }

            return $this->reading(fn () => $note->text($store, $branches, $businessDate, $quantities));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Daily stock note could not be built', ['store_id' => (int) $store->id, 'date' => $businessDate, 'error' => mb_substr($e->getMessage(), 0, 300)]);

            return null;
        }
    }

    /**
     * What a report of $businessDate says now: `skip` (a run status) when nothing is to be sent, else the messages
     * (one, or one per branch) and the figures the run keeps. Reads only, under statement_timeout; the reasons only
     * within $time, and without them when it is used up.
     *
     * @return array{skip: string|null, messages: list<string>, totals: array<string, mixed>}
     */
    public function compose(Store $store, OwnerReportSetting $setting, string $businessDate, bool $evenIfEmpty = false, ?TimeBudget $time = null): array
    {
        $time ??= self::reasonsTime();

        return $this->reading(function () use ($store, $setting, $businessDate, $evenIfEmpty, $time) {
            [$branches, $wholeStore] = $this->branches($store, $setting);
            // The branches the figures are of go with them: the correction compares like with like
            $totals = $this->days->totals($store, $branches, $businessDate, $wholeStore)
                + ['branch_ids' => $wholeStore ? null : array_map(fn (Branch $branch) => (int) $branch->id, $branches)];

            if (!self::hasSales($totals)) {
                $before = $this->days->totals($store, $branches, CarbonImmutable::parse($businessDate, 'UTC')->subDay()->toDateString(), $wholeStore);
                if (!$evenIfEmpty && !self::hasSales($before)) {
                    // A second day in a row without a sale: silence
                    return ['skip' => OwnerReportRun::SKIPPED_EMPTY, 'messages' => [], 'totals' => $totals];
                }

                return ['skip' => null, 'messages' => [$this->text->empty($this->days->summary($store, $branches, $businessDate, $wholeStore))], 'totals' => $totals];
            }

            // The reasons go out once: with the profit message when it explains the profit, else here, in takings
            $reasons = !($setting->include_profit && in_array(null, array_column($this->profitRecipients($store), 'branch_id'), true)
                && ($this->told($time, $store, $branches, $wholeStore, $businessDate, true)['mode'] ?? null) === StoryMode::PROFIT->value);
            $messages = [];
            if ($setting->per_branch && count($branches) > 1) {
                foreach ($branches as $branch) {
                    $report = $this->days->build($store, [$branch], $businessDate);
                    if ($report['shifts'] !== [] || (int) $report['online']['orders'] > 0) {
                        $messages[] = $this->text->render($report, (string) $branch->name, $this->told($time, $store, [$branch], false, $businessDate, false), $reasons);
                    }
                }
            }
            if ($messages === []) {
                $messages[] = $this->text->render($this->days->build($store, $branches, $businessDate, $wholeStore), null, $this->told($time, $store, $branches, $wholeStore, $businessDate, false), $reasons);
            }

            return ['skip' => null, 'messages' => $messages, 'totals' => $totals];
        });
    }

    /**
     * The one correction of a sent report: the message when the takings after refunds differ from what was sent,
     * null when nothing changed.
     *
     * @param  array<string, mixed>  $sent  owner_report_runs.totals
     * @return array{message: string|null, totals: array<string, mixed>}
     */
    public function composeCorrection(Store $store, OwnerReportSetting $setting, string $businessDate, array $sent): array
    {
        return $this->reading(function () use ($store, $setting, $businessDate, $sent) {
            // The branches the report was sent for, whatever the settings say now
            $scope = clone $setting;
            $scope->branch_ids = is_array($sent['branch_ids'] ?? null) ? array_values(array_map('intval', $sent['branch_ids'])) : null;
            [$branches, $wholeStore] = $this->branches($store, $scope);
            $now = $this->days->totals($store, $branches, $businessDate, $wholeStore);
            $before = is_numeric($sent['net'] ?? null) ? (string) $sent['net'] : '0';
            $changed = !\App\Support\Money::of($before)->equals($now['net']);

            return [
                'message' => $changed ? $this->text->correction($businessDate, (string) $store->name, ['bills' => (int) ($sent['bills'] ?? 0), 'net' => $before, 'refunded' => is_numeric($sent['refunded'] ?? null) ? (string) $sent['refunded'] : '0'], $now) : null,
                'totals' => $now,
            ];
        });
    }

    /**
     * When the one correction of a report of $businessDate is looked at: correction_after_minutes into the next
     * business day (the latest day start among the store's branches), and not before $notBefore.
     */
    public function correctionDueAt(Store $store, string $businessDate, CarbonInterface $notBefore): CarbonImmutable
    {
        $start = PosSettings::timeOf(null);
        foreach (Branch::where('store_id', $store->id)->get(['id', 'business_day_starts_at']) as $branch) {
            $start = max($start, PosSettings::timeOf($branch->getAttribute('business_day_starts_at')));
        }
        $minutes = max(0, (int) config('reports.daily.correction_after_minutes', 60));
        $due = DayReport::dayBounds($businessDate, StoreTimezone::of($store), $start)[1]->addMinutes($minutes);
        $floor = CarbonImmutable::instance($notBefore)->addMinutes($minutes);

        return $due->greaterThan($floor) ? $due : $floor;
    }

    public static function defaultSendTime(): string
    {
        $time = (string) config('reports.daily.default_send_time', '23:30');

        return in_array($time, self::sendTimes(), true) ? $time : '23:30';
    }

    public static function defaultRecipients(): string
    {
        $recipients = (string) config('reports.daily.default_recipients', OwnerReportSetting::RECIPIENTS_OWNERS);

        return in_array($recipients, self::RECIPIENTS, true) ? $recipients : OwnerReportSetting::RECIPIENTS_OWNERS;
    }

    /**
     * @param  array{bills: int, received: string, refunded: string, online_orders: int, late?: string}  $totals
     */
    private static function hasSales(array $totals): bool
    {
        return $totals['bills'] > 0 || $totals['online_orders'] > 0
            || \App\Support\Money::of($totals['received'])->isPositive() || \App\Support\Money::of($totals['refunded'])->isPositive()
            // Wave X round 2: a day whose only money is late money an opened shift adopted is not an empty day
            || \App\Support\Money::of($totals['late'] ?? '0')->isPositive();
    }

    /**
     * The branches the settings name (those that still exist), else all of them: [branches, the whole store].
     *
     * @return array{0: list<Branch>, 1: bool}
     */
    private function branches(Store $store, OwnerReportSetting $setting): array
    {
        $all = $this->days->branchesOf($store);
        $ids = $setting->branch_ids;
        if (is_array($ids) && $ids !== []) {
            $chosen = array_values(array_filter($all, fn (Branch $branch) => in_array((int) $branch->id, array_map('intval', $ids), true)));
            if ($chosen !== []) {
                return [$chosen, false];
            }
        }

        return [$all, true];
    }

    /**
     * The private chats of the store's owners who have Telegram and are not blocked.
     *
     * @return list<string>
     */
    private function ownerChats(Store $store): array
    {
        return array_values(User::where('store_id', $store->id)->where('role', UserRole::OWNER->value)->orderBy('id')->get()
            ->filter(fn (User $owner) => $owner->hasTelegram() && !$owner->isBlocked())
            ->map(fn (User $owner) => (string) $owner->telegram_id)->unique()->all());
    }

    /**
     * $callback in a transaction whose statements may run at most statement_timeout_ms (PostgreSQL; SET LOCAL, so a
     * pooled connection keeps nothing of it).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function reading(callable $callback): mixed
    {
        if (DB::getDriverName() !== 'pgsql') {
            return $callback();
        }

        return DB::transaction(function () use ($callback) {
            DB::statement('SET LOCAL statement_timeout = ' . max(1000, (int) config('reports.daily.statement_timeout_ms', 10000)));

            return $callback();
        });
    }
}
