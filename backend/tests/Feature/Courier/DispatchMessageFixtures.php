<?php

namespace Tests\Feature\Courier;

use App\Models\Order;
use App\Services\Push\FcmClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Feature\PushFixtures;

/**
 * Phase 7, K1-S2: what the phones and the chats really get: FCM and the Telegram Bot API faked at the HTTP level (the
 * tests' queue is the sync one). Telegram gives every message an id, as the real one does.
 */
trait DispatchMessageFixtures
{
    use PushFixtures;

    private int $messageId = 100;

    /** @var array<string, array{int, array<string, mixed>}> Bot API method => [status, body], instead of "ok" */
    private array $telegramAnswers = [];

    protected function setUpMessages(): void
    {
        $this->setUpPush();
        config(['services.telegram.bot_token' => '123456:courier-token', 'services.telegram.webhook_secret' => 'hook']);
        $this->app->forgetInstance(FcmClient::class);
        Http::fake(function (Request $request) {
            $url = $request->url();
            if (str_contains($url, 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600, 'token_type' => 'Bearer']);
            }
            if (str_contains($url, 'fcm.googleapis.com')) {
                return Http::response(['name' => 'projects/rizqim-test/messages/1']);
            }
            $method = basename((string) parse_url($url, PHP_URL_PATH));
            if (isset($this->telegramAnswers[$method])) {
                return Http::response($this->telegramAnswers[$method][1], $this->telegramAnswers[$method][0]);
            }

            return Http::response(['ok' => true, 'result' => $method === 'sendMessage' ? ['message_id' => ++$this->messageId, 'chat' => ['id' => $request['chat_id']]] : true]);
        });
    }

    protected function forgetMessages(): void
    {
        $property = new \ReflectionProperty(Http::getFacadeRoot(), 'recorded');
        $property->setValue(Http::getFacadeRoot(), []);
    }

    /** @return list<array<string, mixed>> the FCM messages to $token */
    protected function pushesTo(string $token): array
    {
        return array_values($this->fcmRequests()->map(fn (Request $request) => $request['message'])->filter(fn (array $message) => $message['token'] === $token)->all());
    }

    /** @return list<string> "event" of every courier push to $token */
    protected function pushEvents(string $token): array
    {
        return array_map(fn (array $message) => (string) ($message['data']['event'] ?? $message['data']['type'] ?? '?'), $this->pushesTo($token));
    }

    /** @return list<array<string, mixed>> the Bot API calls of $method, to $chat alone when given */
    protected function telegram(string $method, ?string $chat = null): array
    {
        return array_values(Http::recorded(fn (Request $request) => str_ends_with($request->url(), "/{$method}"))->map(fn (array $pair) => $pair[0]->data())
            ->filter(fn (array $call) => $chat === null || (string) ($call['chat_id'] ?? '') === $chat)->all());
    }

    /** Nothing a stranger may read of the customer is in $what. */
    protected function assertNamesNoCustomer(Order $order, mixed $what): void
    {
        $text = json_encode($what, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach (array_filter([$order->user?->name, $order->user?->phone, $order->shipping_address['address'] ?? null, $order->delivery_address]) as $secret) {
            $this->assertStringNotContainsString((string) $secret, $text);
        }
    }
}
