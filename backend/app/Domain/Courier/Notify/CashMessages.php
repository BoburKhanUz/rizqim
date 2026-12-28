<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Cash\CashText;
use App\Domain\Courier\Cash\RequestKey;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\TelegramOrderMessageKind;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Features\Features;
use App\Jobs\EditCashNotice;
use App\Models\TelegramAction;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Bus;

/**
 * Phase 7, K2-S5: the words of the notices about a courier's cash, and the Telegram messages that carry them
 * (telegram_order_messages, as the couriers' cards). Plain text, no Markdown: the order's code, the courier's name, sums.
 * Never the customer.
 */
class CashMessages
{
    public function __construct(private readonly CashAsks $asks) {}

    /** The key by which the money of a button is booked (RequestKey), whoever presses it and however often. */
    public static function key(TelegramAction $button): string
    {
        return RequestKey::of((string) $button->token);
    }

    /** What an open ask says. */
    public function text(TelegramAction $action, CashAsk $ask): string
    {
        $about = $this->about((string) $action->order?->short_code, $ask->courierId);
        $sum = CashText::sum($ask->sum);
        if ($ask->kind === TelegramOrderMessageKind::CASH_OWED) {
            return "↩️ Kuryerga pul qaytarish kerak\n{$about}\nQaytariladigan pul, jami: {$sum}.\nPulni bergach, Mini App, panel yoki kassada belgilang.";
        }

        return "💵 Kuryer pul to'lashi kerak\n{$about}\nBuyurtmani olib ketishdan oldin to'laydi: {$sum}.\n"
            . ($ask->button ? 'Pulni sanab oling, keyin tugmani bosing.' : 'Kassa ochiq: pulni kassada qabul qiling.');
    }

    /**
     * @return array<string, mixed> no button: an empty keyboard
     */
    public function keyboard(TelegramAction $action, CashAsk $ask): array
    {
        return ['inline_keyboard' => $ask->button ? [[['text' => "✅ Pulni oldim: " . CashText::sum($ask->sum), 'callback_data' => $action->token]]] : []];
    }

    /** Telegram has the message. The matter may have moved on while it waited in the queue: then it is edited now. */
    public function remembered(TelegramOrderMessage $row): void
    {
        if ($row->kind->issue() !== null) {
            $stale = $this->issue($row)?->resolved_at !== null;
        } else {
            $live = $this->asks->review($row->order_id, $row->kind);
            $stale = $live === null || TelegramAction::query()->where('order_id', $row->order_id)->where('action', 'like', "{$row->kind->value}:%")->count() > 1;
        }
        if ($stale) {
            Bus::dispatch(new EditCashNotice((int) $row->id));
        }
    }

    /** Whatever was missed: a failed edit, a till that opened or closed. */
    public function sweep(): int
    {
        $queued = 0;
        TelegramOrderMessage::query()->whereIn('kind', TelegramOrderMessageKind::cash())->chunkById(500, function ($rows) use (&$queued) {
            foreach ($rows as $row) {
                $queued += rescue(function () use ($row) {
                    // An open ask that changed has queued the edits itself
                    if ($row->kind->issue() === null ? $this->asks->review($row->order_id, $row->kind) !== null : $this->issue($row)?->resolved_at === null) {
                        return false;
                    }
                    Bus::dispatch(new EditCashNotice((int) $row->id));

                    return true;
                }, false) ? 1 : 0;
            }
        });

        return $queued;
    }

    /**
     * What a message says from now on (EditCashNotice).
     *
     * @return array{params: array<string, mixed>, last: bool}|null  null: it stays as it is
     */
    public function editOf(TelegramOrderMessage $row): ?array
    {
        if (!Features::enabledFor(Features::COURIER_APP, $row->store_id)) {
            return null;
        }
        if ($row->kind->issue() !== null) {
            $issue = $this->issue($row);

            return $issue?->resolved_at === null ? null : $this->params($this->resolved($row, $issue), null);
        }
        $action = $this->asks->latest($row->order_id, $row->kind);
        $ask = $action !== null ? CashAsk::of((string) $action->action) : null;
        if ($action === null || $ask === null) {
            return null;
        }

        return $action->used_at === null ? $this->params($this->text($action, $ask), $this->keyboard($action, $ask)) : $this->params($this->settled($action, $ask), null);
    }

    /** The hand-over a button made; null: it made none. */
    public function handover(TelegramAction $button): ?CourierCashHandover
    {
        return CourierCashHandover::query()->where('store_id', $button->order?->store_id)->where('request_key', self::key($button))->first();
    }

    private function settled(TelegramAction $action, CashAsk $ask): string
    {
        $about = $this->about((string) $action->order?->short_code, $ask->courierId);
        $in = $ask->kind === TelegramOrderMessageKind::CASH_DUE;
        $handover = $this->handover($action) ?? $this->since($action, $ask, $in ? HandoverDirection::IN : HandoverDirection::OUT);
        if ($handover === null) {
            return "✅ Bu so'rov yopildi\n{$about}\n" . ($in ? "Hozir pul to'lash shart emas." : "Qaytariladigan pul yo'q.");
        }
        $sum = CashText::sum(Money::of($handover->counted_amount));
        $who = (string) User::query()->whereKey($handover->received_by)->value('name');

        return $in ? "✅ Kuryer to'lagan\n{$about}\nOlingan pul: {$sum}. Qabul qildi: {$who}." : "✅ Kuryerga pul qaytarildi\n{$about}\nBerilgan pul: {$sum}. Berdi: {$who}.";
    }

    /** The courier's own hand-over since the ask, at a till or on a screen. An order that went away unpaid was settled by none. */
    private function since(TelegramAction $action, CashAsk $ask, HandoverDirection $direction): ?CourierCashHandover
    {
        $delivery = Delivery::query()->where('order_id', $action->order_id)->first();
        if ($delivery === null || ($direction === HandoverDirection::IN && $delivery->cash_held_by !== $ask->courierId && ($delivery->courier_id !== $ask->courierId || $delivery->state->isFinal()))) {
            return null;
        }

        return CourierCashHandover::query()->where('store_id', $delivery->store_id)->where('courier_id', $ask->courierId)->where('direction', $direction->value)
            ->where('created_at', '>=', $action->created_at)->orderByDesc('id')->first();
    }

    private function resolved(TelegramOrderMessage $row, CourierSyncIssue $issue): string
    {
        $what = match ($issue->decision) {
            CourierIssueDecision::CASH_KEPT => 'Pul kuryer hisobiga yozildi.',
            CourierIssueDecision::CASH_RETURNED, CourierIssueDecision::CASH_SETTLED => 'Kuryer bilan hisob-kitob qilingan.',
            default => "Ko'rib chiqildi.",
        };
        $who = $issue->resolved_by !== null ? User::query()->whereKey($issue->resolved_by)->value('name') : null;

        return "✅ Kuryer muammosi hal qilindi\n" . $this->about((string) $row->order?->short_code, (int) $issue->courier_id) . "\n{$what}" . ($who !== null ? " Hal qildi: {$who}." : '');
    }

    /** The issue a message told of: the newest of its reason that was open by then. */
    private function issue(TelegramOrderMessage $row): ?CourierSyncIssue
    {
        return CourierSyncIssue::query()->whereIn('delivery_id', Delivery::query()->where('order_id', $row->order_id)->select('id'))
            ->where('reason', $row->kind->issue()?->value)->where('created_at', '<=', $row->created_at)->orderByDesc('id')->first();
    }

    public function about(string $code, int $courierId): string
    {
        return "Buyurtma: #{$code}. Kuryer: " . (User::query()->whereKey($courierId)->value('name') ?? '-') . '.';
    }

    /**
     * @param  array<string, mixed>|null  $keyboard  null: the last edit, no button is left
     * @return array{params: array<string, mixed>, last: bool}
     */
    private function params(string $text, ?array $keyboard): array
    {
        return ['params' => ['text' => $text, 'reply_markup' => json_encode($keyboard ?? ['inline_keyboard' => []])], 'last' => $keyboard === null];
    }
}
