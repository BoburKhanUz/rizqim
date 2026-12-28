<?php

/*
| Telegram of `courier/tool/server-check.sh --e2e`: this class is there before the application's own (required by the
| server's router and by staff.php), so nothing is sent anywhere. A call of the bot is a JSON line {method, params} in the file
| COURIER_CHECK_TELEGRAM names, and is answered as Telegram answers one that worked.
*/

namespace App\Services\Telegram;

use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Http\Client\Response;

if (!class_exists(TelegramBotApi::class, false)) {
    class TelegramBotApi
    {
        public function token(): ?string
        {
            return (string) config('services.telegram.bot_token');
        }

        public function isConfigured(): bool
        {
            return true;
        }

        public function call(string $method, array $params, ?array $attachment = null, ?float $timeout = null): Response
        {
            file_put_contents((string) getenv('COURIER_CHECK_TELEGRAM'), json_encode(['method' => $method, 'params' => $params], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n", FILE_APPEND | LOCK_EX);

            return new Response(new PsrResponse(200, ['Content-Type' => 'application/json'], json_encode(['ok' => true, 'result' => ['message_id' => random_int(1, 2_000_000_000)]], JSON_THROW_ON_ERROR)));
        }

        public function isRetryable(Response $response): bool
        {
            return false;
        }

        public function retryAfter(Response $response): ?int
        {
            return null;
        }

        public function redact(string $message): string
        {
            return $message;
        }
    }
}
