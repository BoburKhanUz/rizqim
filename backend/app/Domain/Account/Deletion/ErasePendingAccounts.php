<?php

namespace App\Domain\Account\Deletion;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 9, C0-S3: the daily job of account deletion (scheduled by the integrator in routes/console.php).
 *
 * The cheap housekeeping first, so that a run cut short by its time still did it:
 * 1. keshbek that reached an erased row since is forfeited (AccountEraser::forfeitLateKeshbek);
 * 2. tokens minted for an account while it was being erased are deleted (the accounts erased in the last 3 days);
 * 3. markers whose time is over are deleted, their unclaimed debts written off (ErasedAccountMarkers::purgeExpired);
 * 4. accounts whose day is two days away are reminded in Telegram, once (DeletionNotices::reminder).
 * Then:
 * 5. every pending request whose wait is over is carried out (AccountEraser::erase), each in its own transaction:
 *    one account that fails (reported, with the request's id only) does not stop the others and is tried again by
 *    the next run. A request with an open order, owed money, a waiting refund or an open complaint is postponed;
 *    one that was held gets its real day two days ahead (`scheduled`) before it is erased (AccountEraser::erase).
 *
 * Review M7: step 5 walks ALL due requests by id (a cursor, chunk by chunk), not "the oldest N": requests that fail
 * or are postponed every day stay at the head of any oldest-first batch and would keep everybody behind them from
 * ever being erased. The walk stops only at its time budget (account_deletion.run_seconds); failing and postponed
 * requests cost a few reads each, so the budget is spent on real erasures, which leave the queue. Each run starts
 * where the oldest unfinished work is: a request the budget cut off is the first of the next run.
 *
 * ShouldBeUnique: a second copy is not queued while one waits or runs (two runs are safe anyway: every request is
 * re-read under its row lock). Runs outside any tenant, as the login role. Safe to run again after a crash: every
 * step starts from what the database holds.
 */
class ErasePendingAccounts implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    /**
     * Wins over the worker's own --timeout (150 on `reports`, docker-compose.yml), so it must not be longer than it,
     * nor than the 180 s after which the queue hands the job out again: a second copy would start beside this one.
     * The walk stops well before (account_deletion.run_seconds, 100).
     */
    public int $timeout = 140;

    /** Seconds the uniqueness lock lives if a worker dies holding it: longer than the job may run */
    public int $uniqueFor = 1800;

    /**
     * What the last handle() did.
     *
     * @var array{erased: int, postponed: int, scheduled: int, canceled: int, skipped: int, failed: int, left_for_next_run: int, late_forfeits: int, tokens_swept: int, markers_purged: int, debts_written_off: int, reminded: int}
     */
    public array $result = self::NOTHING;

    private const NOTHING = [
        'erased' => 0, 'postponed' => 0, 'scheduled' => 0, 'canceled' => 0, 'skipped' => 0, 'failed' => 0, 'left_for_next_run' => 0,
        'late_forfeits' => 0, 'tokens_swept' => 0, 'markers_purged' => 0, 'debts_written_off' => 0, 'reminded' => 0,
    ];

    public function handle(AccountEraser $eraser, ErasedAccountMarkers $markers, DeletionNotices $notices): void
    {
        $started = microtime(true);
        $result = self::NOTHING;

        $result['late_forfeits'] = $this->step(fn () => $eraser->forfeitLateKeshbek());
        $result['tokens_swept'] = $this->step(fn () => $eraser->sweepTokens(AccountDeletionRequest::query()
            ->where('state', AccountDeletionRequest::DONE)->where('done_at', '>=', now()->subDays(3))->pluck('user_id')
            ->map(fn ($id) => (int) $id)->unique()->values()->all()));
        $purged = ['purged' => 0, 'debts_written_off' => 0];
        $result['markers_purged'] = $this->step(function () use ($markers, &$purged) {
            $purged = $markers->purgeExpired();

            return $purged['purged'];
        });
        $result['debts_written_off'] = $purged['debts_written_off'];
        $result['reminded'] = $this->step(fn () => $this->remind($notices));

        $budget = max(30, (int) config('account_deletion.run_seconds', 100));
        $chunk = max(1, (int) config('account_deletion.chunk', 200));
        $after = 0;
        while (true) {
            $due = AccountDeletionRequest::query()->where('state', AccountDeletionRequest::PENDING)->where('execute_after', '<=', now())
                ->where('id', '>', $after)->orderBy('id')->limit($chunk)->get();
            if ($due->isEmpty()) {
                break;
            }
            foreach ($due as $request) {
                if (microtime(true) - $started > $budget) {
                    $result['left_for_next_run'] = AccountDeletionRequest::query()->where('state', AccountDeletionRequest::PENDING)
                        ->where('execute_after', '<=', now())->where('id', '>', $after)->count();

                    break 2;
                }
                $after = (int) $request->id;
                try {
                    $result[$eraser->erase($request)]++;
                } catch (Throwable $e) {
                    $result['failed']++;
                    // The request's id only: no user id next to a reason, no personal data in a log
                    Log::error('An account deletion request could not be carried out and stays pending.', ['request_id' => $request->id, 'exception' => $e::class, 'message' => $e instanceof MarkerKeyMissing ? $e->getMessage() : null]);
                    report($e);
                }
            }
        }

        $this->result = $result;
        if (array_sum($result) - $result['skipped'] > 0) {
            Log::log($result['failed'] > 0 || $result['left_for_next_run'] > 0 ? 'warning' : 'info', 'Account deletion: daily run.', $result);
        }
    }

    /**
     * Pending requests whose day is at most DeletionNotices::NOTICE_DAYS days away and that were not reminded yet
     * (a rescheduled erasure got its notice when its day was fixed: final_notice_at). Each is claimed (reminded_at),
     * so a second run cannot tell twice, and the claim is given back when the notice could not be handed over: the
     * next day's run tries again. A request that was due before its reminder could go out is not reminded after the
     * fact.
     */
    private function remind(DeletionNotices $notices): int
    {
        $told = 0;
        $near = AccountDeletionRequest::query()->where('state', AccountDeletionRequest::PENDING)->whereNull('reminded_at')->whereNull('final_notice_at')
            ->where('execute_after', '>', now())->where('execute_after', '<=', now()->addDays(DeletionNotices::NOTICE_DAYS))
            ->orderBy('id')->get();
        foreach ($near as $request) {
            $claimed = AccountDeletionRequest::query()->whereKey($request->id)->where('state', AccountDeletionRequest::PENDING)->whereNull('reminded_at')
                ->update(['reminded_at' => now()]);
            if ($claimed !== 1) {
                continue;
            }
            $handed = false;
            try {
                $user = User::query()->whereKey($request->user_id)->first();
                $handed = $user !== null && !$user->isBlocked() && $notices->reminder($user, $request);
            } finally {
                if (!$handed) {
                    AccountDeletionRequest::query()->whereKey($request->id)->update(['reminded_at' => null]);
                }
            }
            $told += $handed ? 1 : 0;
        }

        return $told;
    }

    /** One housekeeping step: its failure is reported and does not stop the run */
    private function step(callable $step): int
    {
        try {
            return (int) $step();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }
}
