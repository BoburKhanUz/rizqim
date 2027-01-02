<?php

namespace App\Jobs;

use App\Models\NotificationLog;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * One Telegram Bot API call (sendMessage, editMessageText, answerCallbackQuery…), made by a queue worker once the
 * dispatching transaction has committed. Rate limits and Telegram/network outages are retried with backoff; a call
 * Telegram refuses (blocked bot, unknown chat, bad markup) is not. With $notification (NotificationLog user_id,
 * order_id, type) the final outcome is recorded once, as the in-app notification feed shows it.
 */
class SendTelegramRequest implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    /**
     * Review U-S5: the unix time from which this call is no longer made (null: no deadline). For a message that must
     * not arrive at night (a nasiya debt reminder: not from 21:00): a worker that reaches the call at or after it
     * drops the call, and a retry that would wait past it is not scheduled.
     */
    public ?int $notAfter = null;

    /**
     * Phase 7 (K1): the order card this message is (TelegramMessenger::sendCard), null for anything else.
     *
     * @var array{store_id: int, order_id: int, user_id: int, kind?: string}|null
     */
    public ?array $card = null;

    /**
     * Whose call this is: a bot of config/services.php. Null, as in every job queued before there was a second bot: the
     * customers' one.
     */
    public ?string $bot = null;

    public function __construct(
        public string $method,
        public array $params,
        public ?array $notification = null,
    ) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 90, 300];
    }

    /**
     * @return $this
     */
    public function notAfter(?int $timestamp): static
    {
        $this->notAfter = $timestamp;

        return $this;
    }

    /**
     * @param array{store_id: int, order_id: int, user_id: int, kind?: string} $card
     * @return $this
     */
    public function asCard(array $card): static
    {
        $this->card = $card;

        return $this;
    }

    public function handle(TelegramBotApi $telegram): void
    {
        $telegram = $this->bot !== null ? $telegram->forBot($this->bot) : $telegram;
        if (!$telegram->isConfigured()) {
            Log::warning("Telegram {$this->method} dropped: the bot token is no longer configured");
            return;
        }

        if ($this->notAfter !== null && now()->getTimestamp() >= $this->notAfter) {
            // No chat id and no text: only that a late call was not made
            Log::info("Telegram {$this->method} dropped: past its delivery deadline", ['attempts' => $this->attempts()]);
            $this->record('failed', 'Past the delivery deadline');
            return;
        }

        try {
            $response = $this->send($telegram);
        } catch (ConnectionException $e) {
            $this->retryOrGiveUp($telegram->redact($e->getMessage()));
            return;
        }

        if ($response->successful()) {
            $this->record('sent');
            $this->rememberCard($response);
            return;
        }

        if ($telegram->isRetryable($response)) {
            $this->retryOrGiveUp($response->body(), $telegram->retryAfter($response));
            return;
        }

        $this->giveUp($response->body());
    }

    /**
     * The worker gave up after an unexpected exception (or a timeout): the call's outcome is unknown.
     */
    public function failed(?Throwable $e): void
    {
        $telegram = app(TelegramBotApi::class);
        $this->giveUp(($this->bot !== null ? $telegram->forBot($this->bot) : $telegram)->redact((string) $e?->getMessage()));
    }

    protected function send(TelegramBotApi $telegram): Response
    {
        return $telegram->call($this->method, $this->params);
    }

    protected function retryOrGiveUp(string $error, ?int $retryAfter = null): void
    {
        // The sync driver (tests, local) cannot retry later, so it gives up at once like a last attempt
        if ($this->job && !$this->job instanceof SyncJob && $this->attempts() < $this->tries) {
            $delay = $retryAfter ?? $this->backoff()[$this->attempts() - 1] ?? 300;
            // A retry that could only run past the deadline would be dropped there: give up now
            if ($this->notAfter === null || now()->getTimestamp() + $delay < $this->notAfter) {
                $this->release($delay);
                return;
            }
        }

        $this->giveUp($error);
    }

    protected function giveUp(string $error): void
    {
        Log::warning("Telegram {$this->method} failed", [
            'chat_id' => $this->params['chat_id'] ?? null,
            'attempts' => $this->attempts(),
            'error' => $error,
        ]);

        $this->record('failed', $error);
    }

    /** The message is with the courier: a failure here never sends it again. */
    protected function rememberCard(Response $response): void
    {
        $messageId = $response->json('result.message_id');
        $chatId = $this->params['chat_id'] ?? null;
        if ($this->card !== null && is_numeric($messageId) && is_numeric($chatId)) {
            $card = $this->card;
            rescue(fn () => app(\App\Domain\Courier\Notify\CourierCards::class)->remember($card, (int) $chatId, (int) $messageId));
        }
    }

    protected function record(string $status, ?string $error = null): void
    {
        if (!$this->notification) {
            return;
        }

        try {
            NotificationLog::create($this->notification + [
                'status' => $status,
                'sent_at' => now(),
                'error_message' => $error,
            ]);
        } catch (Throwable $e) {
            // e.g. the recipient was deleted meanwhile; never fail (and so resend) a call that already went out
            Log::error("Failed to record Telegram notification: {$e->getMessage()}", $this->notification);
        }
    }
}
