<?php

namespace App\Domain\Agents\Consent;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentConsentChannel;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\Places\PlaceSteps;
use App\Domain\CustomerApp\Identity\BotCode;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Stores\StoreProvisioner;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PhoneOtpService;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The consent of a restaurant's owner: a code sent to their phone with the terms (ConsentText), told to the agent, typed by them.
 * The customers' bot first, when the phone has one account there that it reaches; else, or when the agent asks for it, by SMS.
 * Which way it went is the office's to know and never the agent's: a phone's Telegram is its holder's own business.
 *
 * The code is a kind of its own (AgentPlace::consentPurpose()): good for this place and nothing else. The first agent whose code
 * fits has the restaurant, by a unique index of PostgreSQL (agent_places_owner_unique).
 */
class OwnerConsent
{
    private const UNIQUE = 'agent_places_owner_unique';

    /** How long the codes of one place are counted, and the longest count of one phone */
    private const MONTH_SECONDS = 30 * 86400;

    public function __construct(
        private readonly PhoneOtpService $codes,
        private readonly BotCode $accounts,
        private readonly TelegramBotApi $bot,
        private readonly CommissionPolicy $commission,
        private readonly PlaceSteps $steps,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @throws AgentRefusal not_editable, already_agreed, phone_invalid, own_phone, phone_connected, phone_reserved, too_many_codes, sms_unavailable
     */
    public function send(Agent $agent, AgentPlace $place, AgentConsentChannel $channel): void
    {
        Agents::rows(function () use ($agent, $place, $channel) {
            if (!$place->step()->editable()) {
                throw new AgentRefusal(AgentReason::NOT_EDITABLE);
            }
            if ($place->consent_at !== null) {
                throw new AgentRefusal(AgentReason::ALREADY_AGREED);
            }
            self::try($agent, $place);
            $phone = self::freePhone($place);
            $counted = self::count($agent, $place, $phone, $channel);

            $text = ConsentText::of($place->name, (string) $agent->user->name, $this->commission);
            $byBot = $channel === AgentConsentChannel::AUTO && $this->byBot($place, $phone, $text);
            if (!$byBot) {
                $sent = $this->codes->send($phone, $place->consentPurpose(), $text->sms(...));
                if (!$sent['sent'] && $channel === AgentConsentChannel::AUTO) {
                    // To say so would be to say that the phone has no Telegram. A code that nobody has answers a guess as one that
                    // went does; the SMS, asked for next, says it
                    $sent['rate_limited'] && $this->codes->keep($phone, $sent['code'], $place->consentPurpose());
                } elseif (!$sent['sent']) {
                    // Nothing went: neither this phone nor this agent has had a code
                    $sent['rate_limited'] && self::giveBack($counted);
                    throw new AgentRefusal(AgentReason::SMS_UNAVAILABLE);
                }
            }

            DB::transaction(function () use ($place, $phone, $byBot, $text) {
                $now = PlaceSteps::lock($place);
                if ($now->consent_at === null && $now->owner_phone === $place->owner_phone) {
                    $now->update(['consent_asked_at' => now(), 'consent_via' => $byBot ? 'bot' : 'sms', 'consent_terms' => $text->terms($byBot)]);
                }
                $this->audit->record('agents.consent_asked', $place, [], ['owner_phone' => $phone], ['via' => $byBot ? 'bot' : 'sms']);
            });
        });
    }

    /**
     * @throws AgentRefusal code_invalid, code_expired, phone_reserved, not_editable, too_many_codes
     */
    public function give(Agent $agent, AgentPlace $place, string $code): AgentPlace
    {
        return Agents::rows(function () use ($agent, $place, $code) {
            if (!$place->step()->editable()) {
                throw new AgentRefusal(AgentReason::NOT_EDITABLE);
            }
            if ($place->consent_at !== null) {
                // The answer was lost: what they ask for is done
                return $place;
            }
            if ($place->consent_asked_at === null) {
                // Nothing went to this phone, and nothing is said of it: that takes a try of send()
                throw new AgentRefusal(AgentReason::CODE_EXPIRED);
            }
            $phone = self::freePhone($place);
            try {
                // Outside the transaction: a guess is counted whatever becomes of the rest
                $refused = $this->codes->verifyFor($place->consentPurpose(), $phone, $code);
            } catch (ThrottleRequestsException $e) {
                throw new AgentRefusal(AgentReason::TOO_MANY_CODES, ['retry_in' => (int) ($e->getHeaders()['Retry-After'] ?? 0) ?: null]);
            }
            if ($refused !== null) {
                throw new AgentRefusal($refused === PhoneOtpService::CODE_EXPIRED ? AgentReason::CODE_EXPIRED : AgentReason::CODE_INVALID);
            }

            try {
                return DB::transaction(fn () => $this->agreed($agent, $place, $phone));
            } catch (UniqueConstraintViolationException $e) {
                throw str_contains($e->getMessage(), self::UNIQUE) ? new AgentRefusal(AgentReason::PHONE_RESERVED) : $e;
            }
        });
    }

    private function agreed(Agent $agent, AgentPlace $place, string $phone): AgentPlace
    {
        // Of two places the lower id first, as AgentOffice::movePlaces() takes them
        AgentPlace::query()->whereKey(array_filter([$place->id, self::holder($place, $phone)?->id]))->orderBy('id')->lockForUpdate()->get();
        $place = PlaceSteps::lock($place, $agent);
        if (!$place->step()->editable()) {
            throw new AgentRefusal(AgentReason::NOT_EDITABLE);
        }
        if (ApplicationPipeline::normalizePhone((string) $place->owner_phone) !== $phone) {
            // Another phone was typed meanwhile: this was not its owner's word
            throw new AgentRefusal(AgentReason::CODE_EXPIRED);
        }
        $holder = self::holder($place, $phone);
        if ($holder !== null) {
            // (One that has agreed since the two were locked is not waited for: it is not over)
            $holder = PlaceSteps::reservationOver($holder) ? PlaceSteps::lock($holder) : $holder;
            // Its time is over and the sweep has not come yet
            PlaceSteps::reservationOver($holder) ? $this->steps->expire($holder) : throw new AgentRefusal(AgentReason::PHONE_RESERVED);
        }

        $days = AgentSettings::reserveDays();
        $until = $days !== null ? PlatformStats::now()->addDays($days)->endOfDay()->setTimezone((string) config('app.timezone')) : null;
        $place->update(['owner_phone' => $phone, 'consent_at' => now(), 'reserved_until' => $until]);
        if ($place->application === null) {
            $this->steps->takeFromSite($place, $phone, $agent->user);
        }
        $application = $this->steps->agreedApplication($place, $agent->user);
        $place->record(AgentPlaceEventKind::CONSENTED);
        $this->audit->record('agents.consent_given', $place, [], ['owner_phone' => $phone, 'application_id' => $application->id]);

        return $place;
    }

    /**
     * The draft's phone, when an owner may be asked there.
     *
     * @throws AgentRefusal phone_invalid, own_phone, phone_connected, phone_reserved
     */
    private static function freePhone(AgentPlace $place): string
    {
        $phone = ApplicationPipeline::normalizePhone((string) $place->owner_phone) ?? throw new AgentRefusal(AgentReason::PHONE_INVALID);
        if (Agent::hasPhone($phone)) {
            throw new AgentRefusal(AgentReason::OWN_PHONE);
        }
        // As StoreProvisioner asks at the approval: what it would refuse there is said before anybody has worked on it
        if (StoreProvisioner::phoneTaken($phone, employees: false)) {
            throw new AgentRefusal(AgentReason::PHONE_CONNECTED);
        }
        $holder = self::holder($place, $phone);
        // (What a place whose time is over holds comes free with it)
        if ($holder !== null ? !PlaceSteps::reservationOver($holder) : $place->application_id === null && PlaceSteps::siteApplicationHeld($phone)) {
            throw new AgentRefusal(AgentReason::PHONE_RESERVED);
        }

        return $phone;
    }

    /** The other place this owner has agreed to: what the unique index counts. */
    private static function holder(AgentPlace $place, string $phone): ?AgentPlace
    {
        return AgentPlace::query()->with('application')->whereKeyNot($place->id)->where('owner_phone', $phone)->whereNotNull('consent_at')->whereNull('released_at')->first();
    }

    /** "Bu men emasman" was said at this phone, to whichever agent: nobody writes there for a while. */
    private static function denied(string $phone): bool
    {
        return AgentPlaceEvent::query()->denied($phone)->where('created_at', '>', now()->subDays((int) config('agents.limits.consent.denied_days')))->exists();
    }

    /**
     * One more code, if everybody's limits have room: the phone's own, whichever agents ask, the agent's and the place's. The
     * minute is counted for each channel, so that an SMS may follow half a minute after a first code whichever way that one went,
     * and the refusal says nothing about it. Nor does it say that somebody there has said no: their phone has no code left today.
     *
     * @return list<string> what was counted
     *
     * @throws AgentRefusal too_many_codes
     */
    private static function count(Agent $agent, AgentPlace $place, string $phone, AgentConsentChannel $channel): array
    {
        $limits = (array) config('agents.limits.consent');
        $holder = 'agents:consent:phone:' . PhoneOtpService::phoneKey($phone);

        return self::hit([
            ["{$holder}:gap", 1, (int) $limits['resend_seconds']],
            ["{$holder}:minute:{$channel->value}", (int) $limits['phone']['minute'], 60],
            ["{$holder}:hour", (int) $limits['phone']['hour'], 3600],
            ["{$holder}:day", self::denied($phone) ? 0 : (int) $limits['phone']['day'], 86400],
            ["{$holder}:month", (int) $limits['phone']['month'], self::MONTH_SECONDS],
            ["agents:consent:agent:{$agent->id}:hour", (int) $limits['agent']['hour'], 3600],
            ["agents:consent:agent:{$agent->id}:day", (int) $limits['agent']['day'], 86400],
            ["agents:consent:place:{$place->id}", (int) $limits['place'], self::MONTH_SECONDS],
        ]);
    }

    /**
     * Before any word about the phone, whatever the word is: each tells the agent something about its holder.
     *
     * @throws AgentRefusal too_many_codes
     */
    private static function try(Agent $agent, AgentPlace $place): void
    {
        $limits = (array) config('agents.limits.consent.tries');
        self::hit([
            ["agents:consent:tries:place:{$place->id}", (int) $limits['place'], 86400],
            ["agents:consent:tries:agent:{$agent->id}", (int) $limits['agent'], 86400],
        ]);
    }

    /**
     * @param  list<array{string, int, int}>  $limits  key, how many, in how many seconds
     * @return list<string> what was counted
     *
     * @throws AgentRefusal too_many_codes, and nothing is counted
     */
    private static function hit(array $limits): array
    {
        $counted = [];
        foreach ($limits as [$key, $most, $seconds]) {
            $counted[] = $key;
            // An atomic increment: requests side by side do not go past it either
            if (RateLimiter::hit($key, $seconds) > $most) {
                $wait = RateLimiter::availableIn($key);
                self::giveBack($counted);
                throw new AgentRefusal(AgentReason::TOO_MANY_CODES, ['retry_in' => max(1, $wait)]);
            }
        }

        return $counted;
    }

    /**
     * @param  list<string>  $keys
     */
    private static function giveBack(array $keys): void
    {
        foreach ($keys as $key) {
            if (RateLimiter::attempts($key) > 0) {
                RateLimiter::decrement($key);
            }
        }
    }

    /** False: Telegram did not take it, for whatever reason, and no code of it can be used. */
    private function byBot(AgentPlace $place, string $phone, ConsentText $text): bool
    {
        $holder = $this->bot->isConfigured() ? $this->accounts->addressee($phone) : null;
        if ($holder === null || $holder->blocked_at !== null) {
            return false;
        }
        $code = PhoneOtpService::newCode();
        $words = $text->bot($code);
        // A touch copies the code. In UTF-16 units, as Telegram counts
        $before = (int) mb_strrpos($words, $code);
        $entity = ['type' => 'code', 'offset' => intdiv(strlen((string) mb_convert_encoding(mb_substr($words, 0, $before), 'UTF-16LE', 'UTF-8')), 2), 'length' => strlen($code)];
        try {
            $response = $this->bot->call('sendMessage', [
                'chat_id' => (string) $holder->telegram_id,
                'text' => $words,
                'entities' => json_encode([$entity]),
                'reply_markup' => json_encode(['inline_keyboard' => ConsentButton::under($place, $phone)]),
            ], null, max(1.0, (float) config('customer_app.bot_code.timeout', 2.5)));
        } catch (\Throwable $e) {
            // No chat, text or token in the log (a transport error quotes the URL with the token)
            Log::warning("A restaurant owner's consent code could not be handed to Telegram: " . $e::class);

            return false;
        }
        if (!$response->successful() || $response->json('ok') !== true) {
            return false;
        }
        $this->codes->keep($phone, $code, $place->consentPurpose());

        return true;
    }
}
