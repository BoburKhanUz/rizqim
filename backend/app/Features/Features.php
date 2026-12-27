<?php

namespace App\Features;

use App\Models\Store;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * Single place where feature flags are declared (Laravel Pennant, database driver).
 *
 * Flags are scoped to a Store: a feature can be switched on for one restaurant first and rolled out later. A store
 * without an explicit override gets the flag's default below. Overrides are stored in the `features` table and are
 * toggled in Superadmin > Feature flaglar. Without a store (guest, super admin) the default applies.
 *
 * To add a flag: add it to FLAGS, check it with `Feature::active('name')` (scope = the signed-in user's store) or
 * `Feature::for($store)->active('name')`. Remove it from FLAGS (and `php artisan pennant:purge name`) once rolled out.
 */
final class Features
{
    /** Copy tweak behind a flag; changes no behaviour. Used to demonstrate and test the mechanism. */
    public const NEW_CHECKOUT_COPY = 'new-checkout-copy';

    /**
     * Phase 7 (docs/PHASE7_PLAN.md 4): the courier app of a store. Off: /courier/* and /dispatch/* answer 403
     * `courier_app_off` (the `feature` middleware) and the order hooks (DeliveryTracker) are not called.
     */
    public const COURIER_APP = 'courier_app';

    /**
     * name => label (Uzbek, shown in the panel), description and the value for stores without an override.
     * `client: false` keeps a flag out of GET /features (forStore): the server alone reads it.
     *
     * @var array<string, array{label: string, description: string, default: bool, client?: bool}>
     */
    public const FLAGS = [
        self::NEW_CHECKOUT_COPY => [
            'label' => 'Yangi buyurtma matni',
            'description' => 'Buyurtmani rasmiylashtirish sahifasidagi yangi matnlar (namunaviy flag, xatti-harakatni o\'zgartirmaydi).',
            'default' => false,
        ],
        self::COURIER_APP => [
            'label' => 'Kuryer ilovasi',
            'description' => "Do'konning o'z kuryerlari uchun ilova: smena, yetkazish, naqd pul. O'chiq bo'lsa kuryer va dispetcher yo'llari yopiq, buyurtmalar avvalgidek ishlaydi.",
            'default' => false,
            // K0 changes no answer of a store without the app (plan D6), GET /features included: its clients learn
            // it from the courier routes themselves (403 `courier_app_off`); the till from its bootstrap (K2)
            'client' => false,
        ],
    ];

    /**
     * Registers every flag with Pennant and resolves the default scope to the signed-in user's store.
     */
    public static function register(): void
    {
        Feature::resolveScopeUsing(fn (): ?Store => Auth::user()?->store);

        foreach (self::FLAGS as $name => $definition) {
            // The resolver runs once per (flag, store) and the result is persisted, so a changed default only
            // reaches stores that have no stored value yet; use `pennant:purge` to re-resolve.
            Feature::define($name, fn (?Store $store): bool => $definition['default']);
        }
    }

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::FLAGS);
    }

    /**
     * The flags the apps read through GET /features (every flag but those declared `client: false`).
     *
     * @return list<string>
     */
    public static function clientNames(): array
    {
        return array_keys(array_filter(self::FLAGS, fn (array $definition): bool => $definition['client'] ?? true));
    }

    /**
     * Every client flag's current value for one store (or the defaults when null). Safe for the API: only booleans.
     *
     * @return array<string, bool>
     */
    public static function forStore(?Store $store): array
    {
        // No store, no scope to persist a value for: skip the database
        if ($store === null) {
            return array_intersect_key(self::defaults(), array_flip(self::clientNames()));
        }

        $values = Feature::for($store)->values(self::clientNames());

        return array_map(fn (mixed $value): bool => $value === true, $values);
    }

    /**
     * Whether the flag is on for the store, read without writing: the stored override, else the flag's default.
     *
     * Pennant's own check (`Feature::for($store)->active()`) stores the value the first time it resolves a flag for a
     * scope: an INSERT, and on a race a unique violation, which would abort a PostgreSQL transaction it happens in.
     * This is the read for the places that must write nothing for a store whose flag was never touched: inside
     * OrderStatusService::transition (under the order's row lock) and in the `feature` middleware. Like
     * FeatureFlagAdmin it reads the `features` table (the `database` Pennant store, the default).
     */
    public static function enabledFor(string $flag, Store|int|null $store): bool
    {
        $default = (bool) (self::FLAGS[$flag]['default'] ?? false);
        if ($store === null) {
            return $default;
        }

        $scope = $store instanceof Store ? $store : (new Store)->forceFill(['id' => $store]);
        $value = DB::table('features')->where('name', $flag)->where('scope', Feature::serializeScope($scope))->value('value');

        return $value !== null ? json_decode((string) $value, true) === true : $default;
    }

    /**
     * @return array<string, bool>
     */
    public static function defaults(): array
    {
        return array_map(fn (array $definition): bool => $definition['default'], self::FLAGS);
    }
}
