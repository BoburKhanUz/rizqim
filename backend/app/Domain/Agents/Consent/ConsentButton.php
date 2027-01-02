<?php

namespace App\Domain\Agents\Consent;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Places\PlaceSteps;
use App\Domain\CustomerApp\Identity\BotCode;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Support\Facades\DB;

/**
 * "Bu men emasman" under a consent code in the customers' bot (TelegramCallbackHandler). It counts once, from the Telegram of the
 * phone's own account and no other; until the office has approved the place, for then it has spoken to the owner itself. The agent
 * loses the place, its code is dead with it, no agent writes to the phone for a while (OwnerConsent::denied) and the office has a
 * task. Any other press gets the same "stale" answer and changes nothing.
 */
class ConsentButton
{
    private const PREFIX = 'agd:';

    public function __construct(
        private readonly BotCode $accounts,
        private readonly PlaceSteps $steps,
        private readonly TelegramMessenger $telegram,
    ) {}

    /**
     * @return array<int, array<int, array<string, mixed>>> inline keyboard rows
     */
    public static function under(AgentPlace $place): array
    {
        return [[['text' => ConsentText::NOT_ME, 'callback_data' => self::PREFIX . $place->uuid]]];
    }

    /**
     * @param  array<string, mixed>  $callbackQuery
     * @return array{status: string}|null null: not this button
     */
    public function handle(array $callbackQuery): ?array
    {
        $data = $callbackQuery['data'] ?? null;
        if (!Agents::enabled() || !is_string($data) || !str_starts_with($data, self::PREFIX)) {
            return null;
        }
        $uuid = strtolower(substr($data, strlen(self::PREFIX)));
        $from = $callbackQuery['from']['id'] ?? null;
        $done = preg_match('/\A[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\z/', $uuid) === 1 && (is_int($from) || is_string($from)) && $this->deny($uuid, (string) $from);

        $chatId = $callbackQuery['message']['chat']['id'] ?? null;
        $messageId = $callbackQuery['message']['message_id'] ?? null;
        if ($done && (is_int($chatId) || is_string($chatId)) && (is_int($messageId) || is_string($messageId))) {
            // The code and the button go with the text
            $this->telegram->editMessageText($chatId, $messageId, ConsentText::DENIED);
        }
        if (is_string($callbackQuery['id'] ?? null)) {
            $this->telegram->answerCallbackQuery($callbackQuery['id'], $done ? ConsentText::DENIED : ConsentText::STALE);
        }

        return ['status' => $done ? 'success' : 'ignored'];
    }

    private function deny(string $uuid, string $from): bool
    {
        return Agents::rows(fn () => DB::transaction(function () use ($uuid, $from) {
            $place = AgentPlace::query()->where('uuid', $uuid)->first();
            $place = $place !== null ? PlaceSteps::lock($place) : null;
            if ($place === null || $place->owner_phone === null || $place->consent_asked_at === null || in_array($place->step(), [AgentPlaceStep::APPROVED, AgentPlaceStep::OPEN, AgentPlaceStep::RELEASED], true)) {
                return false;
            }
            $holder = $this->accounts->addressee($place->owner_phone);
            if ($holder === null || !hash_equals((string) $holder->telegram_id, $from)) {
                return false;
            }

            $place->update(['consent_denied_at' => now()]);
            $by = $place->agent->user;
            // The office's task hangs on an application: one is made for it when there was none, and closed with the place
            $application = $place->application ?? $this->steps->application($place, $by);
            $this->steps->officeTask($application, $place, $by, "Restoran egasi «Bu men emasman» dedi: «{$place->name}», agent {$by->name}. Agent bilan gaplashing");
            $this->steps->release($place, AgentPlaceRelease::DENIED, "Telefon egasi «Bu men emasman» dedi.", null);

            return true;
        }));
    }
}
