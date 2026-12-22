<?php

namespace Tests\Feature;

use App\Services\Telegram\TelegramCallbackHandler;
use App\Services\Telegram\TelegramMessageHandler;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * Review U-S2: the webhook's log line names an update (its id, its kind, who sent it, the button pressed) and carries
 * nothing a person typed or shared: no message text, no contact phone, no name or username.
 */
class TelegramWebhookLogPrivacyTest extends TestCase
{
    private const SECRET = 'webhook-log-privacy-test';

    /** @var list<array{message: string, context: array<string, mixed>}> */
    private array $lines = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.webhook_secret' => self::SECRET]);

        // The handlers are not under test (and need a database): the controller's own log line is
        $this->mock(TelegramMessageHandler::class)->shouldReceive('handle')->andReturn('handled');
        $this->mock(TelegramCallbackHandler::class)->shouldReceive('handle')->andReturn(['status' => 'ok']);

        Log::listen(function ($event): void {
            $this->lines[] = ['message' => (string) $event->message, 'context' => (array) $event->context];
        });
    }

    /**
     * @param  array<string, mixed>  $update
     * @return array<string, mixed> the context of the webhook's log line
     */
    private function logged(array $update): array
    {
        $this->lines = [];
        $this->postJson('/api/v1/telegram/webhook', $update, ['X-Telegram-Bot-Api-Secret-Token' => self::SECRET])->assertOk();

        $lines = array_values(array_filter($this->lines, fn (array $line) => str_contains($line['message'], 'Telegram Webhook')));
        $this->assertCount(1, $lines);
        $this->assertNoPersonalData(json_encode($this->lines, JSON_UNESCAPED_UNICODE));

        return $lines[0]['context'];
    }

    private function assertNoPersonalData(string $logged): void
    {
        foreach (['Akmal', 'Karimov', 'akmal_k', '901112233', '998', 'Lifecycle Burger', '12 500', 'qarz', 'Salom', 'vcard'] as $private) {
            $this->assertStringNotContainsString($private, $logged);
        }
    }

    public function test_a_text_message_is_logged_without_its_text_or_the_senders_name(): void
    {
        $from = ['id' => 5551, 'is_bot' => false, 'first_name' => 'Akmal', 'last_name' => 'Karimov', 'username' => 'akmal_k', 'language_code' => 'uz'];

        $context = $this->logged(['update_id' => 9001, 'message' => [
            'message_id' => 10,
            'from' => $from,
            'chat' => ['id' => 5551, 'type' => 'private', 'first_name' => 'Akmal', 'last_name' => 'Karimov', 'username' => 'akmal_k'],
            'text' => 'Salom, Lifecycle Burger: nasiya hisobingizda 12 500 so\'m qarz bor',
            'reply_to_message' => ['message_id' => 9, 'text' => 'Lifecycle Burger qarz 12 500'],
        ]]);

        $this->assertSame(['update_id' => 9001, 'kind' => 'message', 'from_id' => 5551, 'callback_data' => null], $context);
    }

    public function test_a_shared_contact_is_logged_without_the_phone(): void
    {
        $context = $this->logged(['update_id' => 9002, 'message' => [
            'message_id' => 11,
            'from' => ['id' => 5551, 'first_name' => 'Akmal', 'username' => 'akmal_k'],
            'chat' => ['id' => 5551, 'type' => 'private'],
            'contact' => ['phone_number' => '+998901112233', 'first_name' => 'Akmal', 'last_name' => 'Karimov', 'user_id' => 5551, 'vcard' => 'BEGIN:vcard'],
        ]]);

        $this->assertSame(['update_id' => 9002, 'kind' => 'message', 'from_id' => 5551, 'callback_data' => null], $context);
    }

    public function test_a_button_press_is_logged_with_its_data_and_without_the_message_under_it(): void
    {
        $context = $this->logged(['update_id' => 9003, 'callback_query' => [
            'id' => 'cb-1',
            'from' => ['id' => 5551, 'first_name' => 'Akmal', 'last_name' => 'Karimov', 'username' => 'akmal_k'],
            'message' => ['message_id' => 77, 'chat' => ['id' => 5551, 'first_name' => 'Akmal'], 'text' => "🧾 Lifecycle Burger\nHurmatli mijoz, nasiya hisobingizda 12 500 so'm qarz bor."],
            'data' => 'debt_reminders:off',
        ]]);

        $this->assertSame(['update_id' => 9003, 'kind' => 'callback_query', 'from_id' => 5551, 'callback_data' => 'debt_reminders:off'], $context);
    }

    public function test_other_and_malformed_updates_are_logged_by_kind_only(): void
    {
        $this->assertSame(
            ['update_id' => 9004, 'kind' => 'my_chat_member', 'from_id' => 5551, 'callback_data' => null],
            $this->logged(['update_id' => 9004, 'my_chat_member' => ['from' => ['id' => 5551, 'first_name' => 'Akmal'], 'chat' => ['id' => 5551, 'title' => 'Karimov']]]),
        );
        $this->assertSame(['update_id' => null, 'kind' => null, 'from_id' => null, 'callback_data' => null], $this->logged([]));
        // Values of the wrong type are not echoed
        $this->assertSame(
            ['update_id' => null, 'kind' => 'callback_query', 'from_id' => null, 'callback_data' => null],
            $this->logged(['update_id' => ['Akmal'], 'callback_query' => ['from' => ['id' => 'akmal_k'], 'data' => ['Salom']]]),
        );
    }
}
