<?php

namespace App\Services\Telegram;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The HTTP side of the Telegram Bot API. Queue jobs call it (SendTelegramRequest, SendOrderReport), and since M3 the
 * ops alerts (AlertNotifier, sent at once so a dead queue worker cannot hold back its own alert): everything else
 * queues its calls through TelegramMessenger.
 */
class TelegramBotApi
{
    /** The bot of RIZQIM's field agents (docs/AGENTS.md) */
    public const AGENTS = 'agent_telegram';

    /** Whose token is used: a block of config/services.php. The customers' bot, but for forBot() */
    protected string $bot = 'telegram';

    public function forBot(string $bot): static
    {
        $api = clone $this;
        $api->bot = $bot;

        return $api;
    }

    public function token(): ?string
    {
        $token = config("services.{$this->bot}.bot_token");

        return filled($token) ? (string) $token : null;
    }

    public function isConfigured(): bool
    {
        return $this->token() !== null;
    }

    /**
     * A message Telegram refused because of its marks (`_`, `*`, a tag) was not delivered: it goes once more as plain
     * text, with its buttons, and that answer is the call's. A document is its sender's to repeat (SendOrderReport): its
     * file was read as it went.
     *
     * @param array{name: string, contents: string|resource, filename: string}|null $attachment multipart file (sendDocument),
     *     its contents a string or a stream read as it is sent
     * @param  float|null  $timeout seconds; M3: the ops alerts sent at once by the scheduler wait less (AlertNotifier)
     *
     * @throws ConnectionException
     */
    public function call(string $method, array $params, ?array $attachment = null, ?float $timeout = null): Response
    {
        $response = $this->post($method, $params, $attachment, $timeout);
        $plain = $attachment === null && $this->refusedForMarks($response) ? TelegramText::withoutMarks($params) : null;
        if ($plain === null) {
            return $response;
        }
        // No text and no chat: only that some message of ours has marks Telegram cannot read
        Log::warning("Telegram {$method}: the message's marks were refused, sent again as plain text", ['error' => $response->json('description')]);

        return $this->post($method, $plain, null, $timeout);
    }

    /** 400 "can't parse entities": the text's bold, italic or links; nothing was delivered. */
    public function refusedForMarks(Response $response): bool
    {
        return $response->status() === 400 && preg_match("/can.t parse.*entit/i", (string) $response->json('description')) === 1;
    }

    private function post(string $method, array $params, ?array $attachment, ?float $timeout): Response
    {
        $request = Http::timeout($timeout ?? ($attachment ? 30 : 10));
        if ($timeout !== null) {
            $request = $request->connectTimeout(min($timeout, 3.0));
        }

        if ($attachment) {
            $request = $request->attach($attachment['name'], $attachment['contents'], $attachment['filename']);
        }

        return $request->post("https://api.telegram.org/bot{$this->token()}/{$method}", $params);
    }

    /**
     * Rate limits and Telegram/network outages pass; any other 4xx (blocked bot, unknown chat, bad markup) won't.
     */
    public function isRetryable(Response $response): bool
    {
        return $response->status() === 429 || $response->serverError();
    }

    /**
     * Seconds Telegram asked us to wait before calling again (429 responses).
     */
    public function retryAfter(Response $response): ?int
    {
        $seconds = $response->json('parameters.retry_after');

        return is_numeric($seconds) ? max(1, (int) $seconds) : null;
    }

    /**
     * Error text safe to log: transport errors quote the request URL, which carries the bot token.
     */
    public function redact(string $message): string
    {
        $token = $this->token();

        return $token ? str_replace($token, '***', $message) : $message;
    }
}
