<?php

namespace App\Jobs;

use App\Domain\Pos\Costing\Reports\DailyProfitNote;
use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\Store;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave H (docs/H_DESIGN.md 3): one store's nightly report (or its one correction, or a test send), built by the worker
 * of the `reports` queue when it sends — never by the dispatcher, never on the till's path — and sent as plain
 * Telegram messages to the store's recipients (OwnerDailyReports::chats).
 *
 * The outcome is written to owner_report_runs:
 * - a `pending` run only is sent (a job delivered twice sends nothing the second time), by one worker at a time (a
 *   cache lock per run: the dispatcher queues a run again when it stayed `pending` for long);
 * - Telegram's rate limit and Telegram/network outages are tried again (5 times, with backoff);
 * - every message that went out is written to the run at once (`totals.delivered`) and never sent again, whoever
 *   runs the run next (the queue's next attempt, the queue after a killed worker, the dispatcher's re-queue);
 * - a chat Telegram refuses is not tried again: `failed` when nobody got the report, and the settings' last_error
 *   says why — `chat_unreachable` (a blocked bot, a deleted group: the owner's to mend) or `telegram_failed` (a bad
 *   token, a message Telegram does not take: ours). The report is never switched off by itself;
 * - an unexpected exception or a timeout ends the job at once ($maxExceptions, $failOnTimeout) in failed():
 *   `unknown` — the report may have arrived, so it is NOT sent again;
 * - nothing to send: `skipped_empty`, `skipped_no_chat`, `skipped_paused`.
 *
 * Wave A1: after the report, the profit message (sendProfit) when the owner switched it on — in private, to the owners
 * and to the managers who may see costs (OwnerDailyReports::profitRecipients), never to the store's group.
 *
 * Wave A3: last, the stock message (sendStock) unless the owner switched it off — what is low, the counts waiting for
 * approval, the day's write-offs; no money, so it goes to the report's own chats.
 *
 * "Kechagi kun": the reasons of the day (DayStory) and the cost sweep before them are extras too. Together they get
 * config('reports.daily.reasons_seconds') (TimeBudget); a report whose reasons are not ready by then goes out without.
 *
 * Nothing here can fail or slow a sale: a report's error ends in its run row and the log.
 */
class SendOwnerDailyReport extends SendTelegramRequest
{
    public const DAILY = 'daily';

    public const CORRECTION = 'correction';

    public const TEST = 'test';

    /** Releases only (Telegram's rate limit, an outage, a failed read): an exception is never tried again */
    public int $tries = 5;

    /** The first unexpected exception goes to failed(): what was sent before it is unknown to nobody, the rest is */
    public int $maxExceptions = 1;

    public int $timeout = 120;

    /** A timeout goes to failed() too, instead of another attempt */
    public bool $failOnTimeout = true;

    /** The cost sweep before the profit and the stock message ran in this attempt: once per send is enough */
    private bool $swept = false;

    /** Telegram's 400 answers that are about the chat, like a 403: the owner links the chat again */
    private const CHAT_ERRORS = ['chat not found', 'group chat was upgraded', 'have no rights to send', 'peer_id_invalid'];

    /**
     * @param  string  $kind  DAILY, CORRECTION or TEST
     * @param  int|null  $runId  the owner_report_runs row (none for a test send)
     */
    public function __construct(
        public string $kind,
        public int $storeId,
        public string $businessDate,
        public ?int $runId = null,
    ) {
        parent::__construct('sendMessage', []);

        $this->onQueue((string) config('orders.reports.queue', 'reports'));
    }

    public function handle(TelegramBotApi $telegram): void
    {
        // One worker at a time per run: a run queued a second time (OwnerDailyReports::requeueStale) waits for nobody
        // and sends nothing while the first job is at it; a lock left by a killed worker ends by itself
        $lock = $this->runId !== null ? Cache::lock("owner-report-run:{$this->kind}:{$this->runId}", $this->timeout + 30) : null;
        if ($lock !== null && !$lock->get()) {
            return;
        }

        try {
            $this->deliver($telegram);
        } finally {
            $lock?->release();
        }
    }

    private function deliver(TelegramBotApi $telegram): void
    {
        $run = $this->run();
        if ($this->kind !== self::TEST && !$this->due($run)) {
            return;
        }

        $reports = app(OwnerDailyReports::class);
        $store = Store::find($this->storeId);
        // A test send too: a store that gets no report gets none by asking for a test
        if ($store === null || $reports->pausedReason($store) !== null) {
            $this->finish($run, OwnerReportRun::SKIPPED_PAUSED, $store === null ? 'store_missing' : $reports->pausedReason($store));
            return;
        }
        $setting = $reports->settings($store);
        if ($this->kind !== self::TEST && !$setting->enabled) {
            $this->finish($run, OwnerReportRun::SKIPPED_PAUSED, 'disabled');
            return;
        }
        if (!$telegram->isConfigured()) {
            Log::warning('Owner daily report dropped: the bot token is not configured', ['store_id' => $this->storeId]);
            $this->finish($run, OwnerReportRun::FAILED, 'telegram_not_configured');
            return;
        }
        $chats = $reports->chats($store, $setting);
        if ($chats === []) {
            $this->finish($run, OwnerReportRun::SKIPPED_NO_CHAT, 'no_chat', $setting, 'no_chat');
            return;
        }

        try {
            if ($this->kind === self::CORRECTION) {
                $composed = $reports->composeCorrection($store, $setting, $this->businessDate, $run !== null ? ($run->totals ?? []) : []);
                $messages = $composed['message'] !== null ? [$composed['message']] : [];
            } else {
                // The report waits so long for its reasons and no longer: without them it is still the day's report
                $time = $reports::reasonsTime();
                if ($setting->include_profit) {
                    // Whether the report or the profit message tells the reasons depends on the day's costs: the same for both
                    rescue(fn () => $time->run(fn () => app(DailyProfitNote::class)->sweep($store)), report: false);
                    $this->swept = true;
                }
                $composed = $reports->compose($store, $setting, $this->businessDate, $this->kind === self::TEST, $time);
                if ($composed['skip'] !== null) {
                    $this->finish($run, $composed['skip'], null, null, null, $composed['totals']);
                    return;
                }
                $messages = $composed['messages'];
            }
        } catch (Throwable $e) {
            // Nothing was sent yet: a failed read (a statement timeout, a database hiccup) is tried again
            Log::warning('Owner daily report could not be built', ['store_id' => $this->storeId, 'date' => $this->businessDate, 'error' => mb_substr($e->getMessage(), 0, 300)]);
            if ($this->canRetry()) {
                $this->release($this->backoff()[$this->attempts() - 1] ?? 300);
                return;
            }
            $this->finish($run, OwnerReportRun::FAILED, 'build_failed');
            return;
        }

        $delivered = $this->kind === self::TEST ? [] : array_values(array_filter((array) ($run?->totals['delivered'][$this->kind] ?? []), 'is_string'));
        $refused = null;
        $problem = null;
        $refusedChats = [];
        foreach ($chats as $chat) {
            foreach ($messages as $index => $text) {
                $key = substr(hash('sha256', $chat . '|' . $index), 0, 16);
                if (in_array($key, $delivered, true)) {
                    continue;
                }
                $retryAfter = null;
                try {
                    $response = $telegram->call('sendMessage', ['chat_id' => $chat, 'text' => $text]);
                    $failure = $response->successful() ? null : $response->body();
                    $chatError = $response->status() === 403
                        || ($response->status() === 400 && \Illuminate\Support\Str::contains(mb_strtolower((string) $response->json('description')), self::CHAT_ERRORS));
                    $retryable = !$response->successful() && $telegram->isRetryable($response);
                    $retryAfter = $retryable ? $telegram->retryAfter($response) : null;
                } catch (ConnectionException $e) {
                    $failure = $telegram->redact($e->getMessage());
                    $retryable = true;
                    $chatError = false;
                }

                if ($failure === null) {
                    // Kept at once: whatever happens to this attempt next, this chat has this message
                    $delivered[] = $key;
                    $this->remember($run, $delivered);
                    continue;
                }
                if ($retryable) {
                    if ($this->canRetry()) {
                        $this->release($retryAfter ?? $this->backoff()[$this->attempts() - 1] ?? 300);
                        return;
                    }
                    Log::warning('Owner daily report failed', ['store_id' => $this->storeId, 'attempts' => $this->attempts(), 'error' => mb_substr($failure, 0, 300)]);
                    $this->close($run, $setting, $composed['totals'], $delivered, 'telegram_failed', mb_substr($failure, 0, 300));
                    return;
                }
                // Refused: this chat is not tried again; the next one still is. A blocked bot or a chat that is gone
                // (403, 400 "chat not found") is the owner's to mend; any other 400/401 is not about their chat
                $refused = mb_substr($failure, 0, 300);
                $problem = $chatError && $problem !== 'telegram_failed' ? 'chat_unreachable' : 'telegram_failed';
                Log::warning('Owner daily report refused by Telegram', ['store_id' => $this->storeId, 'error' => $refused]);
                $refusedChats[] = $chat;
                break;
            }
        }

        // A1: the profit message, when the owner switched it on — in private: the owners, the managers who may see costs
        if ($this->kind !== self::CORRECTION && $messages !== [] && $this->sendProfit($telegram, $reports, $store, $setting, $run, $refusedChats)) {
            return;
        }
        // A3: the stock message, unless the owner switched it off — to the chats the report went to (no money in it)
        if ($this->kind !== self::CORRECTION && $messages !== [] && $this->sendStock($telegram, $reports, $store, $setting, $run, $chats, $refusedChats)) {
            return;
        }

        $this->close($run, $setting, $composed['totals'], $delivered, $problem, $refused, $messages === []);
    }

    /**
     * Wave A1 (owner's decision 3): the profit message of the day (OwnerDailyReports::profitNote), after the report,
     * to OwnerDailyReports::profitRecipients only — the private chats of the owners and (owner's decision 23.12.2026)
     * of the managers who may see costs; a manager tied to a branch gets that branch's message. Never the store's
     * group, also when the report itself goes to the group. Off unless the owner switched it on.
     *
     * An extra: it never decides the run's state. What went out is kept in the run (`totals.delivered.profit`) and
     * not sent again; a refusal is logged; an outage is tried again with the job while it can be (true: the job was
     * released), else dropped.
     *
     * @param  list<string>  $skip  the chats that refused the report just now
     */
    private function sendProfit(TelegramBotApi $telegram, OwnerDailyReports $reports, Store $store, OwnerReportSetting $setting, ?OwnerReportRun $run, array $skip): bool
    {
        if (!$setting->include_profit) {
            return false;
        }
        $sent = array_values(array_filter((array) ($run?->totals['delivered']['profit'] ?? []), 'is_string'));
        $key = fn (string $chat) => substr(hash('sha256', $chat . '|profit'), 0, 16);
        $recipients = array_values(array_filter(
            $reports->profitRecipients($store),
            fn (array $recipient) => !in_array($recipient['chat'], $skip, true) && !in_array($key($recipient['chat']), $sent, true),
        ));
        // One text per audience: null — the report's branches; a branch — its own figures (a manager tied to it)
        $texts = [];
        $time = $reports::reasonsTime();

        foreach ($recipients as $recipient) {
            $chat = $recipient['chat'];
            $audience = $recipient['branch_id'] ?? 0;
            if (!array_key_exists($audience, $texts)) {
                $texts[$audience] = $reports->profitNote($store, $setting, $this->businessDate, $recipient['branch_id'], !$this->swept, $time);
                $this->swept = true;
            }
            $text = $texts[$audience];
            if ($text === null) {
                continue;
            }
            try {
                $response = $telegram->call('sendMessage', ['chat_id' => $chat, 'text' => $text]);
                $retryable = !$response->successful() && $telegram->isRetryable($response);
                $retryAfter = $retryable ? $telegram->retryAfter($response) : null;
                $failure = $response->successful() ? null : $response->body();
            } catch (ConnectionException $e) {
                $failure = $telegram->redact($e->getMessage());
                $retryable = true;
                $retryAfter = null;
            }
            if ($failure === null) {
                $sent[] = $key($chat);
                if ($run !== null && $this->kind !== self::TEST) {
                    $totals = $run->totals ?? [];
                    $totals['delivered']['profit'] = $sent;
                    $run->forceFill(['totals' => $totals])->save();
                }
                continue;
            }
            if ($retryable && $this->canRetry()) {
                $this->release($retryAfter ?? $this->backoff()[$this->attempts() - 1] ?? 300);

                return true;
            }
            Log::warning('Daily profit note not delivered', ['store_id' => $this->storeId, 'error' => mb_substr($failure, 0, 300)]);
        }

        return false;
    }

    /**
     * Wave A3 (design 3.7): the stock message of the day (OwnerDailyReports::stockNote) after the report, to the
     * report's own chats — the owners in private or the store's group: it names no money (StockNote). The group is
     * told names and thresholds only, never what is held (a count is blind). On unless the owner switched it off;
     * nothing is sent when no branch has anything to say.
     *
     * An extra, like the profit message: it never decides the run's state. What went out is kept in the run
     * (`totals.delivered.stock`) and not sent again; a refusal is logged; an outage is tried again with the job while
     * it can be (true: the job was released), else dropped.
     *
     * @param  list<string>  $chats  the report's chats
     * @param  list<string>  $skip  the chats that refused the report just now
     */
    private function sendStock(TelegramBotApi $telegram, OwnerDailyReports $reports, Store $store, OwnerReportSetting $setting, ?OwnerReportRun $run, array $chats, array $skip): bool
    {
        if (!$setting->include_low_stock) {
            return false;
        }
        $sent = array_values(array_filter((array) ($run?->totals['delivered']['stock'] ?? []), 'is_string'));
        $key = fn (string $chat) => substr(hash('sha256', $chat . '|stock'), 0, 16);
        $chats = array_values(array_filter($chats, fn (string $chat) => !in_array($chat, $skip, true) && !in_array($key($chat), $sent, true)));
        if ($chats === []) {
            return false;
        }
        // Two texts: with what is held for an owner's private chat, names and thresholds only for a group
        $texts = [];
        foreach ($chats as $chat) {
            $private = $reports->stockNoteIsPrivate($store, $chat);
            if (!array_key_exists((int) $private, $texts)) {
                $texts[(int) $private] = $reports->stockNote($store, $setting, $this->businessDate, !$this->swept, $private);
                $this->swept = true;
            }
            $text = $texts[(int) $private];
            if ($text === null) {
                continue;
            }
            try {
                $response = $telegram->call('sendMessage', ['chat_id' => $chat, 'text' => $text]);
                $retryable = !$response->successful() && $telegram->isRetryable($response);
                $retryAfter = $retryable ? $telegram->retryAfter($response) : null;
                $failure = $response->successful() ? null : $response->body();
            } catch (ConnectionException $e) {
                $failure = $telegram->redact($e->getMessage());
                $retryable = true;
                $retryAfter = null;
            }
            if ($failure === null) {
                $sent[] = $key($chat);
                if ($run !== null && $this->kind !== self::TEST) {
                    $totals = $run->totals ?? [];
                    $totals['delivered']['stock'] = $sent;
                    $run->forceFill(['totals' => $totals])->save();
                }
                continue;
            }
            if ($retryable && $this->canRetry()) {
                $this->release($retryAfter ?? $this->backoff()[$this->attempts() - 1] ?? 300);

                return true;
            }
            Log::warning('Daily stock note not delivered', ['store_id' => $this->storeId, 'error' => mb_substr($failure, 0, 300)]);
        }

        return false;
    }

    /**
     * The worker gave up after an unexpected exception or a timeout: whether the report arrived is unknown, so it is
     * not sent again (the owner can ask for it from the panel).
     */
    public function failed(?Throwable $e): void
    {
        try {
            $run = $this->run();
            if ($run === null) {
                return;
            }
            if ($this->kind === self::CORRECTION) {
                $run->forceFill(['corrected_at' => now()])->save();
            } elseif ($run->status === OwnerReportRun::PENDING) {
                $run->forceFill(['status' => OwnerReportRun::UNKNOWN, 'error' => mb_substr(app(TelegramBotApi::class)->redact((string) $e?->getMessage()), 0, 300) ?: 'worker_lost'])->save();
            }
        } catch (Throwable $inner) {
            Log::error("Failed to record the owner daily report outcome: {$inner->getMessage()}");
        }
    }

    /** The run row, read with its store named (the worker has no tenant binding). */
    private function run(): ?OwnerReportRun
    {
        return $this->runId === null ? null : OwnerReportRun::where('store_id', $this->storeId)->whereKey($this->runId)->first();
    }

    /** A daily report is sent for a `pending` run only; a correction once, for a sent run. */
    private function due(?OwnerReportRun $run): bool
    {
        if ($run === null) {
            return false;
        }

        return $this->kind === self::CORRECTION
            ? $run->status === OwnerReportRun::SENT && $run->corrected_at === null
            : $run->status === OwnerReportRun::PENDING;
    }

    private function canRetry(): bool
    {
        // The sync driver (tests, local) cannot retry later; a test send is never sent a second time
        return $this->kind !== self::TEST && $this->job && !$this->job instanceof \Illuminate\Queue\Jobs\SyncJob && $this->attempts() < $this->tries;
    }

    /**
     * Keeps which messages went out, so a later attempt does not send them again.
     *
     * @param  list<string>  $delivered
     */
    private function remember(?OwnerReportRun $run, array $delivered): void
    {
        if ($run !== null && $this->kind !== self::TEST) {
            $totals = $run->totals ?? [];
            $totals['delivered'][$this->kind] = $delivered;
            $run->forceFill(['totals' => $totals])->save();
        }
    }

    /**
     * The end of a send: what went out decides the run's state.
     *
     * @param  array<string, mixed>  $totals
     * @param  list<string>  $delivered
     */
    private function close(?OwnerReportRun $run, OwnerReportSetting $setting, array $totals, array $delivered, ?string $problem, ?string $error, bool $nothingToSend = false): void
    {
        if ($setting->exists && $this->kind !== self::CORRECTION) {
            // Cleared by the first report that reaches everybody
            $setting->forceFill(['last_error' => $problem ?? ($delivered !== [] ? null : $setting->last_error)])->save();
        }
        if ($run === null) {
            return;
        }

        $kept = ['delivered' => [$this->kind => $delivered] + (array) ($run->totals['delivered'] ?? [])];
        if ($this->kind === self::CORRECTION) {
            // Looked at once, whatever came of it: later changes are seen in the panel only
            $run->forceFill(['corrected_at' => now(), 'totals' => ['corrected' => $nothingToSend ? null : $totals] + $kept + ($run->totals ?? [])])->save();

            return;
        }

        $sent = $delivered !== [];
        $run->forceFill([
            'status' => $sent ? OwnerReportRun::SENT : OwnerReportRun::FAILED,
            'sent_at' => $sent ? now() : null,
            'totals' => $kept + $totals,
            'error' => $error,
            'correction_due_at' => $sent && ($store = Store::find($this->storeId)) !== null
                ? app(OwnerDailyReports::class)->correctionDueAt($store, $this->businessDate, now())
                : null,
        ])->save();
    }

    /**
     * A run that ends without a send.
     *
     * @param  array<string, mixed>|null  $totals
     */
    private function finish(?OwnerReportRun $run, string $status, ?string $error, ?OwnerReportSetting $setting = null, ?string $problem = null, ?array $totals = null): void
    {
        if ($setting !== null && $setting->exists && $problem !== null) {
            $setting->forceFill(['last_error' => $problem])->save();
        }
        if ($run === null) {
            return;
        }
        if ($this->kind === self::CORRECTION) {
            $run->forceFill(['corrected_at' => now()])->save();

            return;
        }
        $run->forceFill(['status' => $status, 'error' => $error] + ($totals !== null ? ['totals' => $totals] : []))->save();
    }
}
