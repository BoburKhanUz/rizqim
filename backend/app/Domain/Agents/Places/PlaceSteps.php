<?php

namespace App\Domain\Agents\Places;

use App\Domain\Agents\AgentRefusal;
use App\Domain\Agents\Agents;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceMissing;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Enums\AgentReason;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\StoreApplicationStage;
use App\Enums\StoreFormat;
use App\Enums\UserRole;
use App\Models\Store;
use App\Models\StoreApplication;
use App\Models\User;
use App\Services\Admin\Stores\ApplicationPipeline;
use App\Services\Admin\Stores\StoreCrm;
use App\Services\Admin\Today\PlatformStats;
use App\Services\Audit\AuditLogger;
use App\Services\Audit\AuditRedactor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What moves a place on or lets it go, short of the office's own part: sent, given up, taken from the agent. The application behind
 * it moves with it (ApplicationPipeline), in one transaction. Locks are always taken in this order: place (of two, by id), application, store.
 */
class PlaceSteps
{
    /** An owner's name the agent has not written: the application and the owner's account need one */
    private const NAMELESS = 'Restoran egasi';

    public function __construct(
        private readonly ApplicationPipeline $pipeline,
        private readonly StoreCrm $crm,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * The row, and its application's, for the rest of the transaction. First lock of it.
     *
     * @param  Agent|null  $holder  whose place it must be (it may have been moved a moment ago); null: whoever's
     *
     * @throws AgentRefusal not_found
     */
    public static function lock(AgentPlace $place, ?Agent $holder = null): AgentPlace
    {
        $locked = AgentPlace::query()->whereKey($place->id)->when($holder !== null, fn ($query) => $query->where('agent_id', $holder->id))->lockForUpdate()->first() ?? throw AgentRefusal::notFound();

        return $locked->setRelation('application', $locked->application_id !== null ? StoreApplication::query()->whereKey($locked->application_id)->lockForUpdate()->first() : null);
    }

    /**
     * @throws AgentRefusal not_editable, reservation_over, incomplete
     */
    public function submit(Agent $agent, AgentPlace $place): AgentPlace
    {
        return Agents::rows(fn () => DB::transaction(function () use ($agent, $place) {
            $place = self::lock($place, $agent);
            if (!$place->step()->editable()) {
                throw new AgentRefusal(AgentReason::NOT_EDITABLE);
            }
            if (self::reservationOver($place)) {
                throw new AgentRefusal(AgentReason::RESERVATION_OVER);
            }
            $missing = PlaceReadiness::missing($place) ?: (PlaceReadiness::staffIsAgent($place) ? [AgentPlaceMissing::STAFF_PHONE] : []);
            if ($missing !== []) {
                throw new AgentRefusal(AgentReason::INCOMPLETE, ['missing' => array_map(fn (AgentPlaceMissing $one) => ['key' => $one->value, 'label' => $one->label()], $missing)]);
            }

            $application = $this->agreedApplication($place, $agent->user);
            if ($application->stage !== StoreApplicationStage::REVIEW) {
                $this->pipeline->move($application, StoreApplicationStage::REVIEW, $agent->user);
            }
            $place->update(['submitted_at' => now(), 'returned_at' => null, 'return_reason' => null]);
            $place->record(AgentPlaceEventKind::SUBMITTED, $agent->user);
            $this->audit->record('agents.place_submitted', $place, [], ['application_id' => $application->id, 'version' => $place->version]);

            return $place;
        }));
    }

    /**
     * @throws AgentRefusal already_open, sent
     */
    public function giveUp(Agent $agent, AgentPlace $place, string $reason): AgentPlace
    {
        return Agents::rows(fn () => DB::transaction(function () use ($agent, $place, $reason) {
            $place = self::lock($place, $agent);

            return match ($place->step()) {
                AgentPlaceStep::OPEN => throw new AgentRefusal(AgentReason::ALREADY_OPEN),
                AgentPlaceStep::IN_REVIEW, AgentPlaceStep::APPROVED => throw new AgentRefusal(AgentReason::SENT),
                AgentPlaceStep::RELEASED => $place,
                default => $this->release($place, AgentPlaceRelease::GIVEN_UP, "Agent joydan voz kechdi: {$reason}", $agent->user, $reason),
            };
        }));
    }

    /**
     * The owner of an application from the site has been called.
     *
     * @throws AgentRefusal not_lead
     */
    public function contacted(Agent $agent, AgentPlace $place): AgentPlace
    {
        return Agents::rows(fn () => DB::transaction(function () use ($agent, $place) {
            $place = self::lock($place, $agent);
            $application = $place->application;
            if ($application === null || !$place->fromSite() || $place->step() === AgentPlaceStep::RELEASED) {
                throw new AgentRefusal(AgentReason::NOT_LEAD);
            }
            if (!isset($application->checklist['contacted'])) {
                $this->pipeline->tick($application, 'contacted', true, $agent->user);
                $place->record(AgentPlaceEventKind::CONTACTED, $agent->user);
            }

            return $place;
        }));
    }

    /**
     * The restaurant would like a till: a task for the office, once. Without an application there is nothing to hang it on yet: it
     * is made when the owner agrees (agreedApplication).
     *
     * @throws AgentRefusal not_editable the place is not the agent's any more
     */
    public function posWanted(Agent $agent, AgentPlace $place): AgentPlace
    {
        return Agents::rows(fn () => DB::transaction(function () use ($agent, $place) {
            $place = self::lock($place, $agent);
            if (self::wantsPos($place)) {
                return $place;
            }
            if ($place->step() === AgentPlaceStep::RELEASED) {
                throw new AgentRefusal(AgentReason::NOT_EDITABLE);
            }
            $place->record(AgentPlaceEventKind::POS_WANTED, $agent->user);
            if ($place->application !== null) {
                $this->posTask($place, $place->application, $agent->user);
            }
            $this->audit->record('agents.pos_wanted', $place);

            return $place;
        }));
    }

    /**
     * The application of a place whose owner agreed, as the place is now: made, or brought up to it.
     */
    public function agreedApplication(AgentPlace $place, User $by): StoreApplication
    {
        $application = $this->application($place, $by);
        if (!isset($application->checklist['contacted'])) {
            $application = $this->pipeline->tick($application, 'contacted', true, $by);
            $place->setRelation('application', $application);
        }

        return $application;
    }

    /**
     * The owner has agreed to a place without an application, and one of theirs from the site is open: it is the place's now, no
     * second one is made. $place is locked.
     *
     * @throws AgentRefusal phone_reserved it is an agent's already
     */
    public function takeFromSite(AgentPlace $place, string $phone, User $by): void
    {
        $left = self::leftOnSite($phone)->orderBy('id')->lockForUpdate()->get();
        if (self::siteApplicationHeld($phone)) {
            throw new AgentRefusal(AgentReason::PHONE_RESERVED);
        }
        $application = $left->first();
        if ($application === null) {
            return;
        }
        $place->update(['application_id' => $application->id]);
        $place->setRelation('application', $application);
        if (self::wantsPos($place)) {
            $this->posTask($place, $application, $by);
        }
    }

    /** An agent works already on what the owner of this phone wrote on the site. */
    public static function siteApplicationHeld(string $phone): bool
    {
        return AgentPlace::query()->whereNull('released_at')->whereIn('application_id', self::leftOnSite($phone)->select('id'))->exists();
    }

    /**
     * As far as an agent may come in (AgentOffice::giveApplication).
     *
     * @return Builder<StoreApplication>
     */
    private static function leftOnSite(string $phone): Builder
    {
        return StoreApplication::query()->where('phone', $phone)->where('source', '<>', StoreApplication::SOURCE_AGENT)
            ->whereIn('stage', [StoreApplicationStage::APPLICATION, StoreApplicationStage::REVIEW])->whereNull('store_id');
    }

    /**
     * The application a place has, or a new one, with what the agent has written. Whoever wrote one on the site stays in it: the
     * office calls them too when the agent's owner is somebody else (PlaceReview). $place is locked.
     */
    public function application(AgentPlace $place, User $by): StoreApplication
    {
        $fields = [
            'name' => $place->name,
            'format' => $place->kind->value,
            'region_id' => $place->district->region_id ?? $place->agent->region_id,
            // What the agent has not written does not wipe what the site's form, or the office, has
            ...array_filter(['owner_name' => $place->owner_name, 'phone' => ApplicationPipeline::normalizePhone((string) $place->owner_phone), 'tin' => $place->tin], filled(...)),
        ];
        $application = $place->application;
        if ($application === null) {
            $application = $this->pipeline->create([...$fields, 'owner_name' => $fields['owner_name'] ?? self::NAMELESS, 'phone' => (string) $place->owner_phone], StoreApplication::SOURCE_AGENT, $by);
            $place->update(['application_id' => $application->id]);
            if (self::wantsPos($place)) {
                $this->posTask($place, $application, $by);
            }
        } else {
            $this->pipeline->update($application, $place->fromSite() ? array_diff_key($fields, array_filter($application->only(['name', 'owner_name', 'phone', 'tin']), filled(...))) : $fields);
        }
        if ($application->stage === StoreApplicationStage::APPLICATION) {
            // The agent's time, not the day the office has for an application nobody has looked at
            $this->pipeline->update($application, ['due_on' => $place->reserved_until?->copy()->timezone(PlatformStats::TIMEZONE)->format('Y-m-d')]);
        }
        $place->setRelation('application', $application);

        return $application;
    }

    /** For a task about a place that has no application (a task hangs on one): made with the phone it is about, and closed at once. */
    public function closedApplication(AgentPlace $place, string $phone, User $by, string $words): StoreApplication
    {
        $application = $this->pipeline->create([
            'name' => $place->name, 'format' => $place->kind->value, 'region_id' => $place->district->region_id ?? $place->agent->region_id, 'owner_name' => self::NAMELESS, 'phone' => $phone,
        ], StoreApplication::SOURCE_AGENT, $by);

        return $this->pipeline->reject($application, $by, $words);
    }

    /**
     * The place is no agent's any more and the owner's phone is free. An application the agent brought is closed with it; one of the
     * site goes back to the office as it was: still to be called when the consent was not its applicant's. $place is locked (lock()).
     *
     * @param  string  $words  for the office, in the closed application
     * @param  string|null  $reason  the agent's own
     */
    public function release(AgentPlace $place, AgentPlaceRelease $why, string $words, ?User $by, ?string $reason = null): AgentPlace
    {
        $place->update(['released_at' => now(), 'release_reason' => $why, 'reserved_until' => null]);
        // (A denial has its own line: ConsentButton)
        if ($why !== AgentPlaceRelease::DENIED) {
            $place->record(AgentPlaceEventKind::RELEASED, $by, ['reason' => $why->value]);
        }
        $application = $place->application;
        if ($application !== null && !$place->fromSite() && $application->stage->isOpen()) {
            $place->setRelation('application', $this->pipeline->reject($application, $by ?? $place->agent->user, mb_substr($words, 0, 500)));
        }
        if ($application !== null && $place->fromSite() && $application->stage->isOpen() && $application->phone !== $place->owner_phone && $this->calledByConsent($place, $application)) {
            $place->setRelation('application', $this->pipeline->tick($application, 'contacted', false, $by ?? $place->agent->user));
        }
        $this->audit->record('agents.place_released', $place, [], ['release_reason' => $why->value], $reason !== null ? ['reason' => $reason] : [], ['actor' => $by]);

        return $place;
    }

    /** Whether "contacted" stands for the code alone, which somebody has told: neither the office nor the agent has said they called. */
    private function calledByConsent(AgentPlace $place, StoreApplication $application): bool
    {
        $by = $application->checklist['contacted']['by'] ?? null;

        return $by !== null && User::query()->whereKey($by)->where('role', UserRole::AGENT)->exists() && $place->events()->where('kind', AgentPlaceEventKind::CONTACTED)->doesntExist();
    }

    /** A reservation ends only while the place is with the agent: what the office does takes none of it. */
    public static function reservationOver(AgentPlace $place): bool
    {
        return $place->reserved_until?->isPast() === true && in_array($place->step(), [AgentPlaceStep::AGREED, AgentPlaceStep::RETURNED], true);
    }

    /** As an expired one is let go: by the sweep, or by another agent whom the owner has just told a code. */
    public function expire(AgentPlace $place): AgentPlace
    {
        return $this->release($place, AgentPlaceRelease::EXPIRED, 'Agentning joyni band qilish muddati tugadi.', null);
    }

    private static function wantsPos(AgentPlace $place): bool
    {
        return $place->events()->where('kind', AgentPlaceEventKind::POS_WANTED)->exists();
    }

    private function posTask(AgentPlace $place, StoreApplication $application, User $by): void
    {
        $this->officeTask($application->store ?? $application, $place, $by, "Kassa (POS) so'rashdi: «{$place->name}», agent {$place->agent->user->name}");
    }

    /** For today, to whoever has the application, else to who brought the agent in. */
    public function officeTask(Store|StoreApplication $about, AgentPlace $place, User $by, string $title): void
    {
        $this->taskForToday($about, $by, $title, $place->application->assignee_id ?? $place->agent->invited_by);
    }

    /** About an agent and no place of theirs: on an application closed at once (closedApplication), with their name and no whole phone. */
    public function agentTask(Agent $agent, string $title): void
    {
        $name = (string) $agent->user->name;
        $application = $this->pipeline->create([
            'name' => mb_substr("RIZQIM agenti {$name}", 0, 120), 'format' => StoreFormat::OTHER->value, 'region_id' => $agent->region_id, 'owner_name' => mb_substr($name, 0, 120), 'phone' => $agent->phone,
        ], StoreApplication::SOURCE_AGENT, $agent->user);
        $application->update(['phone' => AuditRedactor::maskPhone($agent->phone)]);
        $this->taskForToday($this->pipeline->reject($application, $agent->user, 'Restoran arizasi emas: agent haqidagi vazifa uchun.'), $agent->user, $title, $agent->invited_by);
    }

    private function taskForToday(Store|StoreApplication $about, User $by, string $title, int $assigneeId): void
    {
        $this->crm->addTask($about, $by, mb_substr($title, 0, 255), PlatformStats::dayStart(PlatformStats::now())->format('Y-m-d'), $assigneeId);
    }
}
