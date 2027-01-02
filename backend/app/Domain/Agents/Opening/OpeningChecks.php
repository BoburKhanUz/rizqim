<?php

namespace App\Domain\Agents\Opening;

use App\Domain\Agents\Http\AgentShapes;
use App\Domain\Agents\Models\AgentPlace;
use App\Domain\Partner\Alerts\AlertAudience;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/**
 * The four checks before the opening. Two are the agent's word: the staff are trained, and the stand is on its table, with a
 * picture. Two the server sees for itself: that the restaurant's phone rings, and that a test order was taken on.
 */
final class OpeningChecks
{
    /**
     * Called inside App\Domain\Agents\Agents::rows().
     *
     * @return array<string, mixed> AgentShapes::CHECKS
     *
     * @phpstan-return array{staff_trained: array{done: bool, at: string|null}, alarm: array{done: bool, staff_name: string|null}, stand: array{done: bool, at: string|null}, test_order: array{state: string, expires_at: string|null, passed_at: string|null}, can_open: bool}
     *
     * @see AgentShapes::CHECKS
     */
    public static function of(AgentPlace $place): array
    {
        $trained = $place->staff_trained_at !== null;
        $stand = $place->stand_photo_at !== null;
        $passed = $place->test_passed_at !== null;
        $alarm = self::alarm($place);

        return [
            'staff_trained' => ['done' => $trained, 'at' => $place->staff_trained_at?->toIso8601String()],
            'alarm' => ['done' => $alarm, 'staff_name' => self::staffName($place)],
            'stand' => ['done' => $stand, 'at' => $place->stand_photo_at?->toIso8601String()],
            'test_order' => app(OpeningTest::class)->state($place),
            'can_open' => $trained && $alarm && $stand && $passed,
        ];
    }

    /**
     * Who takes the orders: as the agent wrote it, and once there is a restaurant, as its manager's account says.
     *
     * @param  array<int, string>|null  $managers  managers() of many places, asked for already
     */
    public static function staffName(AgentPlace $place, ?array $managers = null): ?string
    {
        $staff = $place->work['staff'] ?? null;
        if ($staff['self'] ?? true) {
            return $place->owner_name;
        }
        $storeId = $place->application?->store_id;

        return $staff['name'] ?? ($storeId !== null ? ($managers ?? self::managers([(int) $storeId]))[(int) $storeId] ?? null : null);
    }

    /**
     * @param  list<int>  $storeIds
     * @return array<int, string> the first manager's name by the store
     */
    public static function managers(array $storeIds): array
    {
        return User::query()->whereIn('store_id', $storeIds)->where('role', UserRole::MANAGER)->orderByDesc('id')->pluck('name', 'store_id')->all();
    }

    /**
     * Somebody of the staff has heard the alarm on their phone and it can still ring. Where nobody has the app at all, they work
     * in Telegram: that they took the test order there shows it reaches them.
     */
    private static function alarm(AgentPlace $place): bool
    {
        $storeId = $place->application?->store_id;
        if ($storeId === null) {
            return false;
        }

        return app(TenantContext::class)->runAs((int) $storeId, function () use ($place, $storeId) {
            $branches = Branch::query()->where('store_id', $storeId)->orderBy('id')->pluck('id')->map(intval(...))->all();
            $audience = app(AlertAudience::class);

            return $audience->readyBranches((int) $storeId, $branches) !== []
                || ($place->test_passed_at !== null && array_filter($branches, fn (int $branch) => $audience->listeners((int) $storeId, $branch) !== []) === []);
        });
    }
}
