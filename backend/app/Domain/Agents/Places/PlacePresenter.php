<?php

namespace App\Domain\Agents\Places;

use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceMissing;
use App\Domain\Agents\Enums\AgentPlaceStep;
use App\Domain\Agents\Http\AdminAgentShapes;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Agents\Models\AgentPlaceEvent;
use App\Domain\Agents\Opening\OpeningChecks;
use App\Domain\Agents\Pay\AgentPayPage;
use App\Enums\StoreFormat;
use App\Models\District;
use App\Models\StoreApplication;
use App\Services\Admin\Today\PlatformStats;
use Illuminate\Support\Carbon;

/**
 * A place as its agent sees it: every answer of the agents' app that holds one is made here (AgentShapes). Called inside
 * App\Domain\Agents\Agents::rows(): it reads the place's application, district and events.
 */
final class PlacePresenter
{
    /** For a list: load `application` and `district` with the places. */
    public const WITH = ['application', 'district'];

    /**
     * @return array<string, mixed> AgentShapes::PLACE_ROW
     *
     * @see AgentShapes::PLACE_ROW
     */
    public static function row(AgentPlace $place): array
    {
        $step = $place->step();

        return [
            'uuid' => $place->uuid,
            'name' => $place->name,
            'kind' => $place->kind->value,
            'kind_label' => self::kindLabel($place->kind),
            'address' => $place->address,
            'district' => self::district($place->district),
            'lat' => $place->lat,
            'lng' => $place->lng,
            'step' => $step->value,
            'step_label' => $step->label(),
            'reserved_until' => self::iso($place->reserved_until),
            'submitted_at' => self::iso($place->submitted_at),
            'returned_at' => self::iso($place->returned_at),
            'return_reason' => $place->return_reason,
            'updated_at' => self::iso($place->updated_at),
            'contacted' => isset(($place->application->checklist ?? [])['contacted']),
        ];
    }

    /**
     * @return array<string, mixed> AgentShapes::PLACE
     *
     * @see AgentShapes::PLACE
     */
    public static function place(AgentPlace $place): array
    {
        $step = $place->step();
        $application = $place->application;
        // The owner's number, and the staff's, is the agent's only while there is something to do with it
        $over = in_array($step, [AgentPlaceStep::OPEN, AgentPlaceStep::RELEASED], true);
        $ownerPhone = $over ? null : $place->owner_phone;

        return [
            ...self::row($place),
            'version' => $place->version,
            'editable' => $step->editable(),
            'owner_name' => $ownerPhone === null && !$step->editable() ? null : $place->owner_name,
            'owner_phone' => $ownerPhone,
            'tin' => $place->tin,
            'menu' => $place->menu ?? [],
            'work' => $over ? $place->workWithoutStaff() : $place->work,
            'photo_at' => self::iso($place->photo_at),
            'stand_photo_at' => self::iso($place->stand_photo_at),
            'consent' => ['asked_at' => self::iso($place->consent_asked_at), 'given_at' => self::iso($place->consent_at)],
            'missing' => $step->editable() ? self::missing($place) : [],
            'checks' => $step === AgentPlaceStep::APPROVED ? OpeningChecks::of($place) : null,
            'call_phone' => $step === AgentPlaceStep::OPEN ? $application?->store?->phone : $ownerPhone,
            'pos_wanted' => $place->events->contains('kind', AgentPlaceEventKind::POS_WANTED),
            'from_site' => $place->fromSite(),
            'due_on' => self::dueOn($place),
            'events' => $place->events->map(fn (AgentPlaceEvent $event) => ['kind' => $event->kind->value, 'label' => $event->kind->label(), 'at' => $event->created_at->toIso8601String()])->values()->all(),
            'pay' => $step === AgentPlaceStep::OPEN ? AgentPayPage::ofPlace($place) : null,
            'created_at' => self::iso($place->created_at),
        ];
    }

    /**
     * Who works on an application, for its card in the control centre; null: nobody.
     *
     * @return array{id: int, name: string, place_uuid: string, step: string, step_label: string}|null
     *
     * @see AdminAgentShapes::APPLICATION_AGENT
     */
    public static function agentOf(StoreApplication $application): ?array
    {
        $place = AgentPlace::query()->with(['agent.user:id,name', ...self::WITH])->where('application_id', $application->id)->whereNull('released_at')->first();
        if ($place === null) {
            return null;
        }
        $step = $place->step();

        return ['id' => $place->agent_id, 'name' => (string) $place->agent->user->name, 'place_uuid' => $place->uuid, 'step' => $step->value, 'step_label' => $step->label()];
    }

    /**
     * @return list<array{key: string, label: string}>
     */
    public static function missing(AgentPlace $place): array
    {
        return array_map(fn (AgentPlaceMissing $missing) => ['key' => $missing->value, 'label' => $missing->label()], PlaceReadiness::missing($place));
    }

    /** The day by which the agent has something to do: an application of the site has the office's own, a reserved place its end. */
    public static function dueOn(AgentPlace $place): ?string
    {
        return match ($place->step()) {
            AgentPlaceStep::LEAD => $place->application?->due_on?->format('Y-m-d'),
            AgentPlaceStep::AGREED, AgentPlaceStep::RETURNED => $place->reserved_until?->copy()->timezone(PlatformStats::TIMEZONE)->format('Y-m-d'),
            default => null,
        };
    }

    /**
     * The kinds to choose from, those an agent meets most first.
     *
     * @return list<array{key: string, label: string}>
     */
    public static function kinds(): array
    {
        $first = [StoreFormat::CANTEEN, StoreFormat::BAKERY, StoreFormat::CAFE, StoreFormat::FAST_FOOD];
        $rest = array_filter(StoreFormat::cases(), fn (StoreFormat $kind) => !in_array($kind, $first, true));

        return array_map(fn (StoreFormat $kind) => ['key' => $kind->value, 'label' => self::kindLabel($kind)], [...$first, ...array_values($rest)]);
    }

    /** As the office calls it, but for a place that makes somsa: it looks for that word. */
    public static function kindLabel(StoreFormat $kind): string
    {
        return $kind === StoreFormat::BAKERY ? 'Somsaxona, novvoyxona' : $kind->label();
    }

    /**
     * @return array{id: int, name: string}|null
     */
    private static function district(?District $district): ?array
    {
        return $district !== null ? ['id' => (int) $district->id, 'name' => (string) $district->name_uz] : null;
    }

    private static function iso(?Carbon $at): ?string
    {
        return $at?->toIso8601String();
    }
}
