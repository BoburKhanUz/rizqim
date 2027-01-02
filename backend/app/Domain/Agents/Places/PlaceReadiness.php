<?php

namespace App\Domain\Agents\Places;

use App\Domain\Agents\AgentSettings;
use App\Domain\Agents\Enums\AgentPlaceMissing;
use App\Domain\Agents\Models\Agent;
use App\Domain\Agents\Models\AgentPlace;
use App\Services\Admin\Stores\ApplicationPipeline;

/** What a place still needs before it can be sent to the office: for the app's page and for the sending itself alike. */
final class PlaceReadiness
{
    /**
     * @return list<AgentPlaceMissing>
     */
    public static function missing(AgentPlace $place): array
    {
        $menu = $place->menu ?? [];
        $work = $place->work;
        $staff = $work['staff'] ?? null;
        // The office makes an account of this phone: one that is no phone is as good as none
        $staffPhone = self::staffPhone($place);
        $without = [
            AgentPlaceMissing::POINT->value => $place->lat === null,
            AgentPlaceMissing::ADDRESS->value => blank($place->address),
            AgentPlaceMissing::DISTRICT->value => $place->district_id === null,
            AgentPlaceMissing::PHOTO->value => $place->photo_path === null,
            // Nor of an owner who has deleted their account since (AccountEraser)
            AgentPlaceMissing::CONSENT->value => $place->consent_at === null || $place->owner_phone === null,
            AgentPlaceMissing::DISHES->value => count($menu) < (AgentSettings::minDishes() ?? 1),
            AgentPlaceMissing::DISH_PRICE->value => in_array(null, array_column($menu, 'price'), true),
            AgentPlaceMissing::DISH_CATEGORY->value => in_array(null, array_column($menu, 'category_id'), true),
            // A typed 0 is free delivery; an empty fee would be one that nobody has chosen
            AgentPlaceMissing::DELIVERY->value => ($work['delivery'] ?? false) && blank($work['delivery_fee'] ?? null),
            AgentPlaceMissing::HOURS->value => blank($work['open'] ?? null) || blank($work['close'] ?? null),
            AgentPlaceMissing::WAY->value => !($work['delivery'] ?? false) && !($work['pickup'] ?? false),
            AgentPlaceMissing::STAFF->value => $staff === null || (!$staff['self'] && (blank($staff['name'] ?? null) || $staffPhone === null)),
        ];

        return array_map(AgentPlaceMissing::from(...), array_keys(array_filter($without)));
    }

    /** Told to one who sends a place that is otherwise whole, and not by the draft: an agent could try a list of numbers on it. */
    public static function staffIsAgent(AgentPlace $place): bool
    {
        return Agent::hasPhone(self::staffPhone($place));
    }

    private static function staffPhone(AgentPlace $place): ?string
    {
        $staff = $place->work['staff'] ?? null;

        return $staff !== null && !$staff['self'] ? ApplicationPipeline::normalizePhone((string) ($staff['phone'] ?? '')) : null;
    }
}
