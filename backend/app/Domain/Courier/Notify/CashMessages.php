<?php

namespace App\Domain\Courier\Notify;

use App\Domain\Courier\Cash\CashText;
use App\Domain\Courier\Cash\RequestKey;
use App\Domain\Courier\Enums\CourierIssueDecision;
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
            return "↩️ Kuryerga pul qaytarish kerak\n{$about}\nQaytariladigan pul, jami: {$sum}.\nPulni bergach, Mini App, hamkor paneli yoki kassada belgilang.";
        }

        $what = $ask->state === CashAsk::SOME ? "Kuryerning to'lagan puli hamma buyurtmasiga yetmaydi. Hammasini olib ketish uchun yana to'laydi: {$sum}."
            : "Buyurtmani olib ketishdan oldin to'laydi: {$sum}.";

        return "💵 Kuryer pul to'lashi kerak\n{$about}\n{$what}\n"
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

            return $issue?->resolved_at === null ? null : $this->params($this->resolved($row, $issue), [], true);
        }
        $action = $this->asks->latest($row->order_id, $row->kind);
        $ask = $action !== null ? CashAsk::of((string) $action->action) : null;
        if ($action === null || $ask === null) {
            return null;
        }

        if ($ask->end === null) {
            return $this->params($this->text($action, $ask), $this->keyboard($action, $ask));
        }

        return $this->params($this->settled($action, $ask, $ask->end), [], $ask->end->isFinal());
    }

    /**
     * The hand-over a button made; null: it made none (yet: another press may be making it).
     *
     * @phpstan-impure
     */
    public function handover(TelegramAction $button): ?CourierCashHandover
    {
        return CourierCashHandover::query()->where('store_id', $button->order?->store_id)->where('request_key', self::key($button))->first();
    }

    private function settled(TelegramAction $action, CashAsk $ask, CashAskEnd $end): string
    {
        $about = $this->about((string) $action->order?->short_code, $ask->courierId);
        $in = $ask->kind === TelegramOrderMessageKind::CASH_DUE;
        $handover = !$in || $end === CashAskEnd::PAID || $end === CashAskEnd::SENT ? $this->asks->handedOver((int) $action->order?->store_id, $ask)->last() : null;
        if ($handover === null) {
            return "✅ Bu so'rov yopildi\n{$about}\n" . match (true) {
                !$in => "Qaytariladigan pul yo'q.",
                $end === CashAskEnd::TAKEN => 'Buyurtma olib ketilgan.',
                default => "Hozir pul to'lash shart emas.",
            };
        }
        $sum = CashText::sum(Money::of($handover->counted_amount));
        $who = (string) User::query()->whereKey($handover->received_by)->value('name');

        return $in ? "✅ Kuryer to'lagan\n{$about}\nOlingan pul: {$sum}. Qabul qildi: {$who}." : "✅ Kuryerga pul qaytarildi\n{$about}\nBerilgan pul: {$sum}. Berdi: {$who}.";
    }

    private function resolved(TelegramOrderMessage $row, CourierSyncIssue $issue): string
    {
        // The words of the decisions' buttons (packages/ts/staff, i18n/dispatch.ts)
        $what = match ($issue->decision) {
            CourierIssueDecision::CASH_KEPT => 'Pul kuryerda: hisobiga yozildi.',
            CourierIssueDecision::CASH_RETURNED => 'Pul mijozga qaytarildi.',
            CourierIssueDecision::CASH_SETTLED => 'Kuryer pulni bergan.',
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
     * @param  array<string, mixed>  $keyboard  empty: no button
     * @param  bool  $last  nothing is to be edited after this
     * @return array{params: array<string, mixed>, last: bool}
     */
    private function params(string $text, array $keyboard, bool $last = false): array
    {
        return ['params' => ['text' => $text, 'reply_markup' => json_encode($keyboard !== [] ? $keyboard : ['inline_keyboard' => []])], 'last' => $last];
    }
}
