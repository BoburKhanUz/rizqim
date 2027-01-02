<?php

namespace App\Services\Telegram;

use App\Jobs\SendTelegramRequest;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Outgoing Telegram Bot API calls. Each is queued as a SendTelegramRequest that a worker sends after the current
 * DB transaction commits, so no request or transaction waits on Telegram. Without a bot token nothing is queued.
 */
class TelegramMessenger
{
    /** Null: the customers' bot */
    protected ?string $bot = null;

    public function __construct(
        protected TelegramBotApi $api
    ) {}

    /** The same calls made by another bot of config/services.php (TelegramBotApi::AGENTS). */
    public function forBot(string $bot): static
    {
        $messenger = clone $this;
        $messenger->api = $this->api->forBot($bot);
        $messenger->bot = $bot;

        return $messenger;
    }

    public function isConfigured(): bool
    {
        return $this->api->isConfigured();
    }

    /**
     * @param array $options further sendMessage fields; parse_mode null is left out, as is an empty reply_markup
     * @param array|null $notification NotificationLog fields (user_id, order_id, type) recorded with the outcome
     */
    public function sendMessage(int|string $chatId, string $text, array $options = [], ?array $notification = null): void
    {
        $this->queue(new SendTelegramRequest('sendMessage', $this->message($chatId, $text, $options), $notification));
    }

    /**
     * Phase 7 (K1): sendMessage of a courier's card, whose message id is kept once Telegram has it
     * (App\Domain\Courier\Notify\CourierCards).
     *
     * @param array{store_id: int, order_id: int, user_id: int, kind?: string} $card
     * @param array|null $notification NotificationLog fields (user_id, order_id, type) recorded with the outcome
     */
    public function sendCard(array $card, int|string $chatId, string $text, array $options = [], ?array $notification = null): void
    {
        $this->queue((new SendTelegramRequest('sendMessage', $this->message($chatId, $text, $options), $notification))->asCard($card));
    }

    /**
     * Review U-S5: sendMessage that is not delivered at or after the unix time $notAfter. A worker that reaches the
     * call late drops it and no retry is scheduled past it (SendTelegramRequest::$notAfter). The limit: the deadline
     * is checked when a worker starts the call, so a call started just before it can still arrive up to the HTTP
     * timeout of the Bot API client later.
     *
     * @param array|null $notification NotificationLog fields (user_id, order_id, type) recorded with the outcome
     */
    public function sendMessageBefore(int $notAfter, int|string $chatId, string $text, array $options = [], ?array $notification = null): void
    {
        $this->queue((new SendTelegramRequest('sendMessage', $this->message($chatId, $text, $options), $notification))->notAfter($notAfter));
    }

    /**
     * Wave M1: sendMessage, made by a worker no sooner than $delaySeconds from now (a mass send spread over time).
     *
     * Review R1-3: unlike the other calls, a failure to hand the message to the queue (or a bot no longer configured)
     * is thrown, not logged: the caller (an ommaviy e'lon) marks the chat as queued only once this returned.
     *
     * @param array|null $notification NotificationLog fields (user_id, order_id, type) recorded with the outcome
     *
     * @throws \RuntimeException when the bot is not configured
     */
    public function sendMessageLater(int $delaySeconds, int|string $chatId, string $text, array $options = [], ?array $notification = null): void
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException('Telegram bot is not configured');
        }

        $job = new SendTelegramRequest('sendMessage', $this->message($chatId, $text, $options), $notification);
        $job->bot = $this->bot;
        if ($delaySeconds > 0) {
            $job->delay($delaySeconds);
        }

        Bus::dispatch($job);
    }

    /**
     * Messages to one chat that must arrive in this order: a worker sends each only after the previous one.
     *
     * @param list<array{0: string, 1?: array}> $messages text and sendMessage options of each message
     */
    public function sendMessagesInOrder(int|string $chatId, array $messages): void
    {
        $this->queue(...array_map(
            fn (array $message) => new SendTelegramRequest('sendMessage', $this->message($chatId, $message[0], $message[1] ?? [])),
            $messages
        ));
    }

    public function editMessageText(int|string $chatId, int|string $messageId, string $text, array $options = []): void
    {
        $this->queue(new SendTelegramRequest(
            'editMessageText',
            ['chat_id' => $chatId, 'message_id' => $messageId, 'text' => $text] + $this->encode($options)
        ));
    }

    /**
     * Swaps only the inline keyboard of a sent message (e.g. an order card's buttons for the cancel reasons).
     */
    public function editMessageReplyMarkup(int|string $chatId, int|string $messageId, array $replyMarkup): void
    {
        $this->queue(new SendTelegramRequest('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => json_encode($replyMarkup),
        ]));
    }

    /**
     * An inline button that opens the Mini App (TELEGRAM_WEBAPP_URL, at $path inside it), or null while that URL is not
     * set: the button is then left out, never pointed at some fallback site. app:check-production requires the URL.
     *
     * @return array{text: string, web_app: array{url: string}}|null
     */
    public function webAppButton(string $text, string $path = ''): ?array
    {
        $url = trim((string) config('services.telegram.webapp_url'));

        if ($url === '') {
            return null;
        }

        if ($path !== '') {
            $url = rtrim($url, '/') . '/' . ltrim($path, '/');
        }

        return ['text' => $text, 'web_app' => ['url' => $url]];
    }

    public function answerCallbackQuery(string $callbackQueryId, string $text, bool $showAlert = false): void
    {
        $this->queue(new SendTelegramRequest('answerCallbackQuery', [
            'callback_query_id' => $callbackQueryId,
            'text' => $text,
            'show_alert' => $showAlert,
        ]));
    }

    protected function message(int|string $chatId, string $text, array $options): array
    {
        return ['chat_id' => $chatId, 'text' => $text] + $this->encode($options);
    }

    protected function encode(array $options): array
    {
        $options = array_filter($options, fn ($value) => $value !== null);

        if (array_key_exists('reply_markup', $options)) {
            if (empty($options['reply_markup'])) {
                unset($options['reply_markup']);
            } elseif (is_array($options['reply_markup'])) {
                $options['reply_markup'] = json_encode($options['reply_markup']);
            }
        }

        return $options;
    }

    protected function queue(SendTelegramRequest ...$jobs): void
    {
        if (!$jobs || !$this->isConfigured()) {
            return;
        }
        foreach ($jobs as $job) {
            $job->bot = $this->bot;
        }

        try {
            if (count($jobs) > 1) {
                Bus::chain($jobs)->dispatch();
            } else {
                Bus::dispatch($jobs[0]);
            }
        } catch (Throwable $e) {
            // A notification must never fail (or roll back) the action it reports
            Log::error("Failed to queue Telegram {$jobs[0]->method}: {$e->getMessage()}");
        }
    }
}
