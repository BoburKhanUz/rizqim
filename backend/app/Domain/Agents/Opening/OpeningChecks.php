<?php

namespace App\Domain\Agents\Opening;

use App\Domain\Agents\Enums\AgentTestState;
use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\AgentPlace;

/**
 * The four checks before the opening. What the place's own columns say is here; the alarm of the restaurant's phone and a test
 * order that still waits are the opening's to read (they are in the store's tables).
 */
final class OpeningChecks
{
    /**
     * @param bool $alarm a member of the restaurant's staff has heard the new-order alarm on their phone
     * @return array<string, mixed> AgentShapes::CHECKS
     *
     * @phpstan-return array{staff_trained: array{done: bool, at: string|null}, alarm: array{done: bool, staff_name: string|null}, stand: array{done: bool, at: string|null}, test_order: array{state: string, expires_at: string|null, passed_at: string|null}, can_open: bool}
     *
     * @see AgentShapes::CHECKS
     */
    public static function of(AgentPlace $place, bool $alarm = false): array
    {
        $staff = $place->work['staff'] ?? null;
        $trained = $place->staff_trained_at !== null;
        $stand = $place->stand_photo_at !== null;
        $passed = $place->test_passed_at !== null;

        return [
            'staff_trained' => ['done' => $trained, 'at' => $place->staff_trained_at?->toIso8601String()],
            'alarm' => ['done' => $alarm, 'staff_name' => ($staff['self'] ?? true) ? $place->owner_name : $staff['name']],
            'stand' => ['done' => $stand, 'at' => $place->stand_photo_at?->toIso8601String()],
            'test_order' => ['state' => ($passed ? AgentTestState::PASSED : AgentTestState::NONE)->value, 'expires_at' => null, 'passed_at' => $place->test_passed_at?->toIso8601String()],
            'can_open' => $trained && $alarm && $stand && $passed,
        ];
    }
}
