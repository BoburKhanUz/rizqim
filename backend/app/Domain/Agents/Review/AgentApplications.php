<?php

namespace App\Domain\Agents\Review;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Bot\AgentMessages;
use App\Domain\Agents\Enums\AgentPlaceEventKind;
use App\Domain\Agents\Enums\AgentPlaceRelease;
use App\Domain\Agents\Models\AgentPlace;
use App\Models\StoreApplication;
use App\Models\User;

/**
 * What the pipeline of applications (App\Services\Admin\Stores\ApplicationPipeline) asks about the field agents. While they are
 * switched off nobody is an agent's and nothing is read.
 */
final class AgentApplications
{
    /** Whether an agent brings the restaurant: an application of theirs, or one of the site whose owner has agreed through them. */
    public static function ofAgent(StoreApplication $application): bool
    {
        return Agents::enabled() && ($application->source === StoreApplication::SOURCE_AGENT
            || Agents::rows(fn () => AgentPlace::query()->where('application_id', $application->id)->whereNull('released_at')->whereNotNull('consent_at')->exists()));
    }

    /** The place an application is for, locked: before the application itself, in the order everybody takes the two. */
    public static function lockPlace(StoreApplication $application): ?AgentPlace
    {
        return Agents::enabled() ? Agents::rows(fn () => AgentPlace::query()->where('application_id', $application->id)->whereNull('released_at')->lockForUpdate()->first()) : null;
    }

    /** @param  bool  $sent  one that its agent has sent to the office */
    public static function hasPlace(StoreApplication $application, bool $sent = false): bool
    {
        return Agents::enabled() && Agents::rows(fn () => AgentPlace::query()->where('application_id', $application->id)->whereNull('released_at')->when($sent, fn ($query) => $query->whereNotNull('submitted_at'))->exists());
    }

    /**
     * The office has refused the application for good: the place is nobody's. One released already keeps its own reason.
     *
     * @param  User|null  $member  null: found out later (PlaceSweep::rejected)
     */
    public static function rejected(AgentPlace $place, ?User $member): void
    {
        Agents::rows(function () use ($place, $member) {
            $place->forceFill(['released_at' => now(), 'release_reason' => AgentPlaceRelease::REJECTED])->save();
            $place->record(AgentPlaceEventKind::REJECTED, $member);
            app(AgentMessages::class)->rejected($place);
        });
    }
}
