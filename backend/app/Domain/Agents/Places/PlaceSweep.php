<?php

namespace App\Domain\Agents\Places;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Review\AgentApplications;
use App\Enums\StoreApplicationStage;
use App\Models\StoreApplication;
use App\Services\Admin\Today\PlatformStats;
use App\Support\RedisAway\StandIn;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * What time does to the places (agents:sweep): a reservation ends, an agent is reminded of one that ends tomorrow, the owner's
 * phone and name go. Each place in a transaction of its own and looked at again under its lock: one that fails is reported, holds
 * up no other and is taken by the next run.
 */
class PlaceSweep
{
    public function __construct(
        private readonly PlaceSteps $steps,
        private readonly AgentMessages $messages,
    ) {}

    /** Reservations that are over: how many were let go. */
    public function expire(): int
    {
        return $this->each(
            fn () => $this->reserved()->where('agent_places.reserved_until', '<', now()),
            function (AgentPlace $place) {
                if (!PlaceSteps::reservationOver($place)) {
                    return false;
                }
                $this->steps->expire($place);

                return true;
            },
        );
    }

    /** Places whose application the office refused while the agents were switched off: nobody let them go then. */
    public function rejected(): int
    {
        $refused = fn (Builder $application) => $application->where('stage', StoreApplicationStage::REJECTED);

        return $this->each(fn () => AgentPlace::query()->whereNull('released_at')->whereHas('application', $refused), function (AgentPlace $place) {
            if ($place->released_at !== null || $place->application?->stage !== StoreApplicationStage::REJECTED) {
                return false;
            }
            AgentApplications::rejected($place, null);

            return true;
        });
    }

    /** Agents are told of the reservations that end tomorrow: once a place a day, however often this runs. */
    public function remind(): int
    {
        $tomorrow = PlatformStats::dayStart(PlatformStats::now())->addDay();
        $ending = fn () => $this->reserved()->where('agent_places.reserved_until', '>=', PlatformStats::column($tomorrow))->where('agent_places.reserved_until', '<', PlatformStats::column($tomorrow->addDay()));

        return $this->each($ending, function (AgentPlace $place) use ($tomorrow) {
            if (!StandIn::memory()->add("agents:ends-tomorrow:{$place->id}:{$tomorrow->format('Y-m-d')}", 1, 2 * 86400)) {
                return false;
            }
            $this->messages->reservationEndsTomorrow($place);

            return true;
        });
    }

    /**
     * The owner's phone and name, the staff's, where the agent stood and both pictures: gone some time after the last change of a
     * place nobody agreed to, and after the release of any. Its name, its menu and its history stay; so does whom to call about an
     * application of the site that is still open.
     */
    public function forget(): int
    {
        $unagreed = now()->subDays((int) config('agents.retention.unagreed_days'));
        $released = now()->subDays((int) config('agents.retention.released_days'));
        $kept = fn (Builder $query) => $query->whereNotNull('owner_phone')->orWhereNotNull('owner_name')->orWhereNotNull('seen_at')->orWhereNotNull('photo_path')->orWhereNotNull('stand_photo_path')
            ->orWhereRaw("COALESCE(work->'staff'->>'name', work->'staff'->>'phone') IS NOT NULL");
        $lead = fn (Builder $application) => $application->where('source', '<>', StoreApplication::SOURCE_AGENT)->whereNotIn('stage', [StoreApplicationStage::ACTIVE, StoreApplicationStage::REJECTED]);
        $over = fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNull('consent_at')->whereNull('released_at')->where('updated_at', '<', $unagreed)->whereDoesntHave('application', $lead))
            ->orWhere('released_at', '<', $released);

        return $this->each(fn () => AgentPlace::query()->where($kept)->where($over), function (AgentPlace $place) use ($unagreed, $released) {
            $stillOver = $place->released_at !== null ? $place->released_at->lt($released) : $place->consent_at === null && $place->updated_at?->lt($unagreed) && !($place->fromSite() && $place->application->stage->isOpen());
            if (!$stillOver) {
                return false;
            }
            $work = $place->work;
            if (isset($work['staff'])) {
                $work['staff'] = ['self' => $work['staff']['self'], 'name' => null, 'phone' => null];
            }
            // The files first: a row without its path would leave them for good
            Storage::disk(AgentPlace::PHOTO_DISK)->delete(array_values(array_filter([$place->photo_path, $place->stand_photo_path])));

            return $place->update([
                'owner_phone' => null, 'owner_name' => null, 'work' => $work, 'seen_lat' => null, 'seen_lng' => null, 'seen_accuracy_m' => null, 'seen_at' => null,
                'photo_path' => null, 'photo_at' => null, 'stand_photo_path' => null, 'stand_photo_at' => null, 'version' => $place->version + 1,
            ]);
        });
    }

    /**
     * Places still with their agent whose owner agreed for a time.
     *
     * @return Builder<AgentPlace>
     */
    private function reserved(): Builder
    {
        return AgentPlace::query()->whereNotNull('agent_places.reserved_until')
            ->where(fn (Builder $query) => $query->whereIn('agent_places.id', AgentPlace::query()->inStep(AgentPlaceStep::AGREED)->select('agent_places.id'))
                ->orWhereIn('agent_places.id', AgentPlace::query()->inStep(AgentPlaceStep::RETURNED)->select('agent_places.id')));
    }

    /**
     * @param  \Closure(): Builder<AgentPlace>  $places
     * @param  \Closure(AgentPlace): bool  $work  with the place locked; whether anything was done
     */
    private function each(\Closure $places, \Closure $work): int
    {
        $done = 0;
        /** @var Collection<int, AgentPlace> $found */
        $found = Agents::rows(fn () => $places()->orderBy('agent_places.id')->get());
        foreach ($found as $place) {
            try {
                $done += Agents::rows(fn () => DB::transaction(fn () => $work(PlaceSteps::lock($place)))) ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $done;
    }
}
