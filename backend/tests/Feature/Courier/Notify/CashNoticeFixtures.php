<?php

namespace Tests\Feature\Courier\Notify;

use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Models\PosShift;
use App\Models\TelegramAction;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Courier\Cash\CashFixtures;
use Tests\Feature\Courier\DispatchMessageFixtures;

/**
 * Phase 7, K2-S5: a store that keeps its couriers' cash, and what its staff and couriers really get about it.
 */
trait CashNoticeFixtures
{
    use CashFixtures;
    use DispatchMessageFixtures;

    protected const PUSH = 'cash-courier-phone-token';

    protected function setUpNotices(string $limit = '0'): void
    {
        $this->setUpCash($limit);
        $this->setUpMessages();
        $this->phone['device']->update(['push_token' => self::PUSH]);
    }

    /** An order the courier may not take before they paid: refused once, the staff told. */
    protected function refusedPickup(array $more = []): Delivery
    {
        $delivery = $this->accepted(null, $more);
        $this->forgetMessages();
        $this->refuse($delivery);

        return $delivery;
    }

    protected function refuse(Delivery $delivery): void
    {
        $this->assertSame('cash_limit', $this->act($this->phone, 'picked_up', $delivery)['reason']);
    }

    /** Presses the button with $token (the newest one sent when null) from $who's Telegram. */
    protected function press(User $who, ?string $token = null): string
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken();

        return (string) $this->postJson('/api/v1/telegram/webhook', ['update_id' => random_int(1, 1000000), 'callback_query' => [
            'id' => 'cb-' . Str::random(8),
            'from' => ['id' => (int) $who->telegram_id, 'first_name' => 'Tester'],
            'message' => ['message_id' => 42, 'chat' => ['id' => (int) $who->telegram_id]],
            'data' => $token ?? $this->token(),
        ]], ['X-Telegram-Bot-Api-Secret-Token' => 'hook'])->assertOk()->json('status');
    }

    protected function token(): string
    {
        return (string) TelegramAction::query()->where('action', 'like', 'cash_due:%')->orderByDesc('id')->value('token');
    }

    /** What the person who pressed last was told. */
    protected function answered(): string
    {
        $calls = $this->telegram('answerCallbackQuery');
        $text = (string) ($calls[count($calls) - 1]['text'] ?? '');
        $this->assertLessThanOrEqual(200, mb_strlen($text), 'Telegram shows no more');

        return $text;
    }

    /** @return list<array{text: string, callback_data: string}> the buttons of a Bot API call */
    protected function buttons(array $call): array
    {
        $markup = $call['reply_markup'] ?? [];

        return array_merge(...((is_string($markup) ? json_decode($markup, true) : $markup)['inline_keyboard'] ?? []) ?: [[]]);
    }

    /** The last edit of a message to the staff (the courier's own card is not one). */
    protected function edited(): array
    {
        $calls = array_values(array_filter($this->telegram('editMessageText'), fn (array $call) => (string) $call['chat_id'] !== (string) $this->courier->telegram_id));

        return $calls[count($calls) - 1] ?? $this->fail('Nothing was edited');
    }

    /** The manager's newest message about the order's money, as it reads now. */
    protected function noticeOf(Delivery $delivery): ?array
    {
        $calls = Http::recorded(fn (Request $request) => preg_match('#/(sendMessage|editMessageText)$#', $request->url()) === 1)->map(fn (array $pair) => $pair[0]->data())
            ->filter(fn (array $call) => (string) $call['chat_id'] === (string) $this->manager->telegram_id && str_contains((string) $call['text'], "Buyurtma: #{$delivery->order->short_code}."));

        return $calls->last();
    }

    protected function says(Delivery $delivery, ?string $nothing = null): string
    {
        return (string) ($this->noticeOf($delivery)['text'] ?? $nothing ?? $this->fail('Nothing was said about the order'));
    }

    /** The token under it; null: no button. */
    protected function buttonOf(Delivery $delivery): ?string
    {
        return $this->buttons($this->noticeOf($delivery) ?? [])[0]['callback_data'] ?? null;
    }

    /** @return list<string> the notices that may still be edited */
    protected function remembered(): array
    {
        return TelegramOrderMessage::query()->where('kind', '!=', 'courier_card')->orderBy('id')->get()->map(fn (TelegramOrderMessage $row) => $row->kind->value)->all();
    }

    protected function openTill(?int $branchId = null): PosShift
    {
        return PosShift::forceCreate(['store_id' => $this->store->id, 'branch_id' => $branchId ?? $this->branch->id, 'opened_by' => $this->manager->id, 'opened_at' => now(),
            'business_date' => now()->toDateString(), 'opening_cash' => 0, 'status' => 'open']);
    }
}
