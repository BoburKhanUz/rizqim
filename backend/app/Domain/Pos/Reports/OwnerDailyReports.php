<?php

namespace App\Domain\Pos\Reports;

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
use App\Services\Finance\Billing\Entitlements;
use App\Support\StoreTimezone;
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
 * insert took; the job sends only a `pending` run.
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
    public const SETTINGS = 'array{enabled: bool, send_time: string, recipients: string, branch_ids: list<int>|null, per_branch: bool, timezone: string, next_due_at: string|null, send_times: list<string>, store_chat_linked: bool, owners_with_telegram: int, paused: string|null, last_error: string|null, last_run: array{business_date: string, status: string, due_at: string|null, sent_at: string|null, error: string|null}|null}';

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
     * @param  array{enabled: bool, send_time: string, recipients: string, branch_ids?: list<int>|null, per_branch?: bool}  $data  validated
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
            ];
            $before = $fields($setting);

            $branchIds = isset($data['branch_ids']) ? array_values(array_unique(array_map('intval', $data['branch_ids']))) : null;
            if ($branchIds !== null) {
                sort($branchIds);
            }
            $timeChanged = !$setting->exists || (string) $setting->send_time !== $data['send_time'] || !$setting->enabled;
            $setting->fill([
                'enabled' => $data['enabled'],
                'send_time' => $data['send_time'],
                'recipients' => $data['recipients'],
                'branch_ids' => $branchIds === [] ? null : $branchIds,
                'per_branch' => (bool) ($data['per_branch'] ?? false),
                'updated_by' => (int) $actor->id,
            ]);
            // A new time (or a report switched on again) starts from its next occurrence: no day is sent a second
            // time (the run row forbids it), and none is sent for the time it was off
            if ($data['enabled'] && ($timeChanged || $setting->next_due_at === null)) {
                $setting->next_due_at = \Illuminate\Support\Carbon::instance(self::nextDueAt($data['send_time'], StoreTimezone::of($store), now()));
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
     * @return array{queued: int, missed: int, corrections: int}
     */
    public function dispatchDue(): array
    {
        $now = CarbonImmutable::now();
        $rate = max(1, (int) config('reports.daily.rate_per_second', 5));
        $batch = max(1, (int) config('reports.daily.batch', 500));
        $limit = max($batch, (int) config('reports.daily.max_per_run', 5000));
        $lateDays = max(0, (int) config('reports.daily.max_late_days', 2));
        $done = ['queued' => 0, 'missed' => 0, 'corrections' => 0];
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
                DB::transaction(function () use ($id, $now, $rate, $lateDays, &$done, &$position) {
                    // Another dispatcher run holding the row is doing this store: skip it
                    $setting = OwnerReportSetting::whereKey($id)->lock('for update skip locked')->first();
                    if ($setting === null || !$setting->enabled || $setting->next_due_at === null || $setting->next_due_at->greaterThan($now)) {
                        return;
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
                });
            }
        }

        $done['corrections'] = $this->dispatchCorrections($now, $rate, $position);

        return $done;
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
     * What a report of $businessDate says now: `skip` (a run status) when nothing is to be sent, else the messages
     * (one, or one per branch) and the figures the run keeps. Reads only, under statement_timeout.
     *
     * @return array{skip: string|null, messages: list<string>, totals: array<string, mixed>}
     */
    public function compose(Store $store, OwnerReportSetting $setting, string $businessDate, bool $evenIfEmpty = false): array
    {
        return $this->reading(function () use ($store, $setting, $businessDate, $evenIfEmpty) {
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

            $messages = [];
            if ($setting->per_branch && count($branches) > 1) {
                foreach ($branches as $branch) {
                    $report = $this->days->build($store, [$branch], $businessDate);
                    if ($report['shifts'] !== [] || (int) $report['online']['orders'] > 0) {
                        $messages[] = $this->text->render($report, (string) $branch->name);
                    }
                }
            }
            if ($messages === []) {
                $messages[] = $this->text->render($this->days->build($store, $branches, $businessDate, $wholeStore));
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
     * @param  array{bills: int, received: string, refunded: string, online_orders: int}  $totals
     */
    private static function hasSales(array $totals): bool
    {
        return $totals['bills'] > 0 || $totals['online_orders'] > 0
            || \App\Support\Money::of($totals['received'])->isPositive() || \App\Support\Money::of($totals['refunded'])->isPositive();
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
