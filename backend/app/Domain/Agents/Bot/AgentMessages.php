<?php

namespace App\Domain\Agents\Bot;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentState;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Services\Telegram\TelegramBotApi;
use App\Services\Telegram\TelegramMessenger;

/**
 * What the agents' bot writes to an agent: one message per event, plain text, queued and sent once the caller's transaction has
 * committed, so each may be called inside it. Nothing goes out while the agents are switched off, to an agent who is blocked or
 * has not joined, or without the bot's token; the caller needs no check of its own. Never an owner's phone or name.
 */
final class AgentMessages
{
    public const OPEN_APP = 'Ilovani ochish';

    public function __construct(private readonly TelegramMessenger $messenger) {}

    /** The invitation was used. */
    public function joined(Agent $agent): void
    {
        $this->send($agent->id, "Xush kelibsiz! Siz endi RIZQIM agentisiz. Ishni boshlash uchun ilovani oching.");
    }

    /** The office gave them an application from the site. */
    public function applicationGiven(AgentPlace $place): void
    {
        $this->toHolder($place, "Ofis sizga yangi ariza berdi: «{$place->name}». Restoran egasiga qo'ng'iroq qilib, uchrashuvga vaqt belgilang.");
    }

    /** The office approved the place. */
    public function approved(AgentPlace $place): void
    {
        $this->toHolder($place, "«{$place->name}» tekshiruvdan o'tdi. Endi restoranga borib, uni ishga tushirishingiz mumkin.");
    }

    /** The office sent the place back: with `return_reason` as it is on $place now. */
    public function returned(AgentPlace $place): void
    {
        $reason = trim((string) $place->return_reason);
        $this->toHolder($place, "Ofis «{$place->name}» joyini qaytardi." . ($reason !== '' ? "\n\nSababi: {$reason}" : '') . "\n\nTuzatib, qayta yuboring.");
    }

    /** The office refused the place for good. What it wrote with that is its own note: nobody outside is shown it. */
    public function rejected(AgentPlace $place): void
    {
        $this->toHolder($place, "Ofis «{$place->name}» joyini rad etdi. Endi bu joy bilan shug'ullanishingiz shart emas. Savolingiz bo'lsa, ofisga yozing.");
    }

    /** The reservation ends tomorrow. Who calls it sees to it that it is once a day. */
    public function reservationEndsTomorrow(AgentPlace $place): void
    {
        $this->toHolder($place, "«{$place->name}» joyini band qilish muddati ertaga tugaydi. Ma'lumotlarni to'ldirib, tekshirishga yuboring.");
    }

    /**
     * Places went from one agent to another: one message to each of the two, however many places there are.
     *
     * @param  list<string>  $names  of the places
     */
    public function moved(Agent $from, Agent $to, array $names): void
    {
        if ($names === []) {
            return;
        }
        $what = count($names) === 1 ? "«{$names[0]}» joyi" : count($names) . ' ta joy';
        $this->send($from->id, "{$what} boshqa agentga o'tkazildi. Endi bu ish bilan shug'ullanishingiz shart emas.");
        $this->send($to->id, "Sizga {$what} o'tkazildi. «Joylarim» bo'limida ko'ring.");
    }

    /** The transfer of their pay was made. Without the sum: a chat is read over the shoulder. */
    public function paid(Agent $agent): void
    {
        $this->send($agent->id, "Haqingiz to'landi. Qancha ekanini ilovada, «Haqim» bo'limida ko'ring.");
    }

    /** The office answered what they wrote about their pay. */
    public function disputeAnswered(Agent $agent): void
    {
        $this->send($agent->id, "Ofis e'tirozingizga javob berdi. Javobni ilovada, «Haqim» bo'limida o'qing.");
    }

    private function toHolder(AgentPlace $place, string $text): void
    {
        $this->send($place->agent_id, $text);
    }

    private function send(int $agentId, string $text): void
    {
        if (!Agents::enabled()) {
            return;
        }
        $agent = Agents::rows(fn () => Agent::query()->find($agentId));
        if ($agent?->telegram_id !== null && $agent->state() === AgentState::ACTIVE) {
            $this->messenger->forBot(TelegramBotApi::AGENTS)->sendMessage($agent->telegram_id, $text, self::appButton());
        }
    }

    /**
     * sendMessage options: the button that opens the app, or none while its address is not set.
     *
     * @return array<string, mixed>
     */
    public static function appButton(): array
    {
        $url = Agents::appUrl();

        return $url !== null ? ['reply_markup' => ['inline_keyboard' => [[['text' => self::OPEN_APP, 'web_app' => ['url' => $url]]]]]] : [];
    }
}
