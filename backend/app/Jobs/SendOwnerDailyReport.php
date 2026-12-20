<?php

namespace App\Jobs;

use App\Domain\Pos\Reports\OwnerDailyReports;
use App\Models\OwnerReportRun;
use App\Models\OwnerReportSetting;
use App\Models\Store;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave H (docs/H_DESIGN.md 3): one store's nightly report (or its one correction, or a test send), built by the worker
 * of the `reports` queue when it sends — never by the dispatcher, never on the till's path — and sent as plain
 * Telegram messages to the store's recipients (OwnerDailyReports::chats).
 *
 * The outcome is written to owner_report_runs:
 * - a `pending` run only is sent (a job delivered twice sends nothing the second time);
 * - Telegram's rate limit and Telegram/network outages are tried again (5 times, with backoff); the messages that
 *   already went out are remembered in the run (`totals.delivered`) and not sent again;
 * - a chat Telegram refuses (a blocked bot, a deleted group) is not tried again: `failed` when nobody got the report,
 *   and the settings' last_error says so (the report is never switched off by itself);
 * - the worker lost the job (a timeout, a crash): `unknown` — the report may have arrived, so it is NOT sent again;
 * - nothing to send: `skipped_empty`, `skipped_no_chat`, `skipped_paused`.
 *
 * Nothing here can fail or slow a sale: a report's error ends in its run row and the log.
 */
class SendOwnerDailyReport extends SendTelegramRequest
{
    public const DAILY = 'daily';

    public const CORRECTION = 'correction';

    public const TEST = 'test';

    public int $tries = 5;

    public int $timeout = 120;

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
        $run = $this->run();
        if ($this->kind !== self::TEST && !$this->due($run)) {
            return;
        }

        $reports = app(OwnerDailyReports::class);
        $store = Store::find($this->storeId);
        if ($store === null || ($this->kind !== self::TEST && $reports->pausedReason($store) !== null)) {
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
                $composed = $reports->compose($store, $setting, $this->businessDate, $this->kind === self::TEST);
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
                    $retryable = !$response->successful() && $telegram->isRetryable($response);
                    $retryAfter = $retryable ? $telegram->retryAfter($response) : null;
                } catch (ConnectionException $e) {
                    $failure = $telegram->redact($e->getMessage());
                    $retryable = true;
                }

                if ($failure === null) {
                    $delivered[] = $key;
                    continue;
                }
                if ($retryable) {
                    $this->remember($run, $delivered);
                    if ($this->canRetry()) {
                        $this->release($retryAfter ?? $this->backoff()[$this->attempts() - 1] ?? 300);
                        return;
                    }
                    Log::warning('Owner daily report failed', ['store_id' => $this->storeId, 'attempts' => $this->attempts(), 'error' => mb_substr($failure, 0, 300)]);
                    $this->close($run, $setting, $composed['totals'], $delivered, 'telegram_failed', mb_substr($failure, 0, 300));
                    return;
                }
                // Refused (a blocked bot, a deleted group): this chat is not tried again; the next one still is
                $refused = mb_substr($failure, 0, 300);
                Log::warning('Owner daily report refused by Telegram', ['store_id' => $this->storeId, 'error' => $refused]);
                break;
            }
        }

        $this->close($run, $setting, $composed['totals'], $delivered, $refused !== null ? 'chat_unreachable' : null, $refused, $messages === []);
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
