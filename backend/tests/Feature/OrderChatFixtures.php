<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\TelegramAction;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\TelegramMarkup;

/**
 * The staff's and the customer's chats around an order: a Telegram that refuses what the real one refuses, what each
 * chat was sent, and a press on a card's button.
 */
trait OrderChatFixtures
{
    use OrderLifecycleFixtures;

    protected const MANAGER_CHAT = '5001';

    protected const COURIER_CHAT = '5002';

    protected const CUSTOMER_CHAT = '5009';

    protected function setUpChats(): void
    {
        config(['services.telegram.bot_token' => '123456:alert-token', 'services.telegram.webhook_secret' => 'alert-secret']);
        Http::fake(function (Request $request) {
            try {
                TelegramMarkup::read($request->isJson() || $request->isForm() ? $request->data() : []);
            } catch (\RuntimeException $refused) {
                return Http::response(['ok' => false, 'error_code' => 400, 'description' => $refused->getMessage()], 400);
            }

            return Http::response(['ok' => true, 'result' => ['message_id' => 7]]);
        });
        $this->setUpLifecycleStore();
        $this->manager->update(['telegram_id' => self::MANAGER_CHAT]);
        $this->courier->update(['telegram_id' => self::COURIER_CHAT]);
        $this->owner->update(['telegram_id' => null]);
        $this->customer->update(['telegram_id' => self::CUSTOMER_CHAT]);
    }

    /**
     * What the chat was sent and Telegram took, as the reader sees it.
     *
     * @return list<array{text: string, buttons: list<string>, actions: list<string>, plain: bool}>
     */
    protected function chat(string $chat, string $method = 'sendMessage'): array
    {
        return Http::recorded(fn (Request $request, $response) => $response->successful() && str_ends_with($request->url(), "/{$method}") && (string) ($request['chat_id'] ?? '') === $chat)
            ->map(function (array $pair) {
                $markup = $pair[0]['reply_markup'] ?? null;
                $markup = is_string($markup) ? json_decode($markup, true) : $markup;
                $buttons = array_merge([], ...array_values($markup['inline_keyboard'] ?? []));

                return [
                    'text' => str_replace("\u{2060}", '', TelegramMarkup::read($pair[0]->data())),
                    'buttons' => array_column($buttons, 'text'),
                    'actions' => array_column($buttons, 'callback_data'),
                    'plain' => !isset($pair[0]['parse_mode']),
                ];
            })->values()->all();
    }

    /** @return array{text: string, buttons: list<string>, actions: list<string>, plain: bool} */
    protected function lastIn(string $chat, string $method = 'sendMessage'): array
    {
        $messages = $this->chat($chat, $method);
        $this->assertNotSame([], $messages, "nothing came to chat {$chat} by {$method}");

        return end($messages);
    }

    /** Presses the button that carries $token; @return array<string, mixed> the webhook's answer */
    protected function pressToken(string $token, string $by = self::MANAGER_CHAT, ?string $in = null): array
    {
        return $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb', 'from' => ['id' => (int) $by, 'first_name' => 'Staff'],
            'message' => ['message_id' => 7, 'chat' => ['id' => (int) ($in ?? $by)]], 'data' => $token,
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'alert-secret'])->assertOk()->json();
    }

    /** A button of a card sent earlier, whichever server drew it: only its action and its token matter. */
    protected function token(Order $order, string $action): string
    {
        $token = \Illuminate\Support\Str::random(32);
        TelegramAction::create(['order_id' => $order->id, 'action' => $action, 'token' => $token, 'expires_at' => now()->addHours(24)]);

        return $token;
    }
}
