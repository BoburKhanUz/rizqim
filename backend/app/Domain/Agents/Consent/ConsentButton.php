<?php

namespace App\Domain\Agents\Consent;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Places\PlaceSteps;
use App\Domain\CustomerApp\Identity\BotCode;
use App\Enums\StoreApplicationStage;
use App\Models\StoreApplication;
use App\Models\User;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Audit\AuditRedactor;
use App\Services\Auth\PhoneOtpService;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Support\Facades\DB;

/**
 * "Bu men emasman" under a consent code in the customers' bot (TelegramCallbackHandler). It counts once, from the Telegram of the
 * phone's own account and no other, and for the phone the message went to, whatever the agent has made of the place since: no agent
 * writes there for a while (OwnerConsent::denied) and the office has a task. A place that still has the phone is lost to the agent,
 * its code dead with it; not once the office has approved it, for then it has spoken to the owner itself. Any other press gets the
 * same "stale" answer and changes nothing.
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
     * @param  string  $phone  where the message goes
     * @return array<int, array<int, array<string, mixed>>> inline keyboard rows
     */
    public static function under(AgentPlace $place, string $phone): array
    {
        return [[['text' => ConsentText::NOT_ME, 'callback_data' => self::PREFIX . $place->uuid . ':' . self::proof($place->uuid, $phone, $place->agent_id)]]];
    }

    /** That this agent's message went to this phone: kept in the button itself, for the place may have another of each by the time of the press. */
    private static function proof(string $uuid, string $phone, int $agentId): string
    {
        return substr(PhoneOtpService::phoneKey("{$uuid}:{$phone}:{$agentId}"), 0, 20);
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
        $from = $callbackQuery['from']['id'] ?? null;
        $done = preg_match('/\A([0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}):([0-9a-f]{20})\z/', substr($data, strlen(self::PREFIX)), $of) === 1
            && (is_int($from) || is_string($from)) && $this->deny($of[1], $of[2], (string) $from);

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

    private function deny(string $uuid, string $proof, string $from): bool
    {
        return Agents::rows(fn () => DB::transaction(function () use ($uuid, $proof, $from) {
            $place = AgentPlace::query()->where('uuid', $uuid)->first();
            $sent = $place !== null ? $this->messageOf($place, $from, $proof) : null;
            if ($sent === null) {
                return false;
            }
            [$phone, $sender] = $sent;
            $place = PlaceSteps::lock($place);
            $has = ApplicationPipeline::normalizePhone((string) $place->owner_phone) === $phone;
            $step = $place->step();
            if (($has && in_array($step, [AgentPlaceStep::APPROVED, AgentPlaceStep::OPEN], true)) || $place->events()->denied($phone)->exists()) {
                return false;
            }

            $place->record(AgentPlaceEventKind::DENIED, null, ['phone' => PhoneOtpService::phoneKey($phone)], $sender);
            $by = $sender->user;
            $words = 'Telefon egasi «Bu men emasman» dedi.';
            $application = $place->application ?? $this->steps->closedApplication($place, $phone, $by, $words);
            $this->steps->officeTask($application, $place, $by, "Restoran egasi «Bu men emasman» dedi: «{$place->name}», agent {$by->name}. Agent bilan gaplashing");
            if ($has && $step !== AgentPlaceStep::RELEASED) {
                $this->steps->release($place, AgentPlaceRelease::DENIED, $words, null);
            }
            $application->refresh();
            if ($application->stage === StoreApplicationStage::REJECTED && $application->source === StoreApplication::SOURCE_AGENT && $application->phone === $phone) {
                // Somebody who has nothing to do with RIZQIM: enough of it stays for the office to know which one it talks about
                $application->update(['phone' => AuditRedactor::maskPhone($phone)]);
            }

            return true;
        }));
    }

    /**
     * The phone of whoever presses and the agent who wrote there, if a message of this place did.
     *
     * @return array{string, Agent}|null
     */
    private function messageOf(AgentPlace $place, string $from, string $proof): ?array
    {
        // Everybody who has held the place has a line in its history, at the latest the move that took it from them
        $holders = $place->events()->pluck('agent_id')->push($place->agent_id)->unique();
        foreach (User::query()->where('telegram_id', $from)->whereNotNull('phone')->pluck('phone') as $phone) {
            foreach ($holders as $id) {
                if (hash_equals(self::proof($place->uuid, $phone, (int) $id), $proof) && (string) $this->accounts->addressee($phone)?->telegram_id === $from) {
                    return [$phone, Agent::query()->with('user')->findOrFail($id)];
                }
            }
        }

        return null;
    }
}
