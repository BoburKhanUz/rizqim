<?php

namespace App\Features;

use App\Domain\MenuPhoto\MenuPhoto;
use App\Domain\StockPhoto\StockPhoto;
use App\Models\Store;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Pennant\Events as FlagEvents;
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
     * Phase 7, K3 (docs/PHASE7_PLAN.md 5.1, `gps.enabled`): the store's couriers are tracked during a shift. Works only with
     * COURIER_APP and the server's own switch (App\Domain\Courier\Tracking\Gps). Off: as before wave K3.
     */
    public const COURIER_GPS = 'courier_gps';

    /** Phase 8 (docs/PHASE8_PLAN.md 3): the partner's mobile app: the alarm of a new order (/staff/alerts*). */
    public const PARTNER_APP = 'partner_app';

    /**
     * docs/PHASE8_COURIERS_PLAN.md 3: the store may price its deliveries by the kilometre (App\Domain\Delivery\DeliveryPricing).
     * Off: the owner's choice of a way of pricing is not read, the routes answer 403 `delivery_by_distance_off`.
     */
    public const DELIVERY_BY_DISTANCE = 'delivery_by_distance';

    /**
     * Delivery stage 1 (docs/PHASE8_COURIERS_PLAN.md 4): whoever of the staff sends a delivery order without a courier on
     * its way carries it themself (App\Domain\Delivery\SelfDelivery), and one message about a ready order nobody took.
     */
    public const SELF_DELIVERY = 'self_delivery';

    /**
     * docs/MENU_PHOTO.md: the store enters its menu from photos (App\Domain\MenuPhoto). Works only with the server's own
     * switch and a configured reader (MenuPhoto::ready). Off: /owner/menu-imports* answer 403 `menu_photo_off`.
     */
    public const MENU_PHOTO = 'menu_photo';

    /**
     * docs/STOCK_PHOTO.md: a stock receipt is entered from a photo of its paper (App\Domain\StockPhoto). Works only with the
     * server's own switch and a configured reader (StockPhoto::ready). Off: /owner/stock/imports* answer 403 `stock_photo_off`.
     */
    public const STOCK_PHOTO = 'stock_photo';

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
            'description' => "Restoranning o'z kuryerlari uchun ilova: smena, yetkazish, naqd pul. O'chiq bo'lsa kuryer va dispetcher yo'llari yopiq, buyurtmalar avvalgidek ishlaydi.",
            'default' => false,
            // K0 changes no answer of a store without the app (plan D6), GET /features included: its clients learn
            // it from the courier routes themselves (403 `courier_app_off`); the till from its bootstrap (K2)
            'client' => false,
        ],
        self::COURIER_GPS => [
            'label' => 'Kuryer joylashuvi',
            'description' => "Smenadagi kuryerning joylashuvi: restoran va mijoz uni xaritada ko'radi, ilova to'xtab qolsa ogohlantiradi. Kuryer ilovasi yoqiq bo'lgan restoranda ishlaydi. O'chiq bo'lsa joylashuv so'ralmaydi, smena o'zi yopilmaydi.",
            'default' => false,
            'client' => false,
        ],
        self::PARTNER_APP => [
            'label' => 'Hamkor ilovasi',
            'description' => "Biznes egasi va menejer telefonidagi ilova: yangi buyurtma signali (takroriy qo'ng'iroq, Telegram va SMS eslatma). O'chiq bo'lsa ilovaning yo'llari yopiq, buyurtma xabarlari avvalgidek keladi.",
            'default' => false,
            // As courier_app: no answer of a store without the app changes, GET /features included
            'client' => false,
        ],
        self::DELIVERY_BY_DISTANCE => [
            'label' => 'Km bo\'yicha yetkazish narxi',
            'description' => "Restoran o'zi yetkazganda narxni masofaga qarab belgilaydi: boshlang'ich narx, ichidagi km, 1 km narxi va eng ko'p haq. O'chiq bo'lsa narx avvalgidek: hududlar yoki bitta narx.",
            'default' => false,
            // As courier_app: the panel learns it from the routes themselves (403 `delivery_by_distance_off`)
            'client' => false,
        ],
        self::SELF_DELIVERY => [
            'label' => "Restoran o'zi yetkazadi",
            'description' => "Kuryer biriktirilmagan yetkazish buyurtmasini kim \"Yo'lga chiqdi\" qilsa, o'sha xodim yetkazadi. Tayyor buyurtma 5 daqiqa kutib qolsa menejer va biznes egasiga bitta xabar boradi. O'chiq bo'lsa avval kuryer biriktiriladi.",
            'default' => false,
            // The apps see it in the answers about an order and the store's settings
            'client' => false,
        ],
        self::MENU_PHOTO => [
            'label' => 'Menyuni rasmdan kiritish',
            'description' => "Restoran menyusining rasmini yuklaydi, taomlar va narxlar ro'yxat bo'lib chiqadi, xodim tekshirib saqlaydi. Serverda bu xizmat sozlangan bo'lsa ishlaydi. O'chiq bo'lsa taomlar avvalgidek bittadan kiritiladi.",
            'default' => false,
            // Not the flag alone decides: forStore() names it when everything it needs is on
            'client' => false,
        ],
        self::STOCK_PHOTO => [
            'label' => 'Kirimni rasmdan kiritish',
            'description' => "Xodim yuk xatining yoki bozor ro'yxatining rasmini yuklaydi, masalliqlar miqdori va summasi bilan ro'yxat bo'lib chiqadi, xodim ko'rib omborga kirim qiladi. Serverda bu xizmat sozlangan bo'lsa ishlaydi. O'chiq bo'lsa kirim avvalgidek qo'lda yoziladi.",
            'default' => false,
            // As MENU_PHOTO: forStore() names it
            'client' => false,
        ],
    ];

    /** The container's name for what enabledFor() read in this request or job (scoped: the next one starts empty) */
    private const READ = 'features.read';

    /**
     * Registers every flag with Pennant and resolves the default scope to the signed-in user's store.
     */
    public static function register(): void
    {
        app()->scoped(self::READ, fn () => new \ArrayObject());
        // Switched in this very request (the control center): read again
        Event::listen([FlagEvents\FeatureUpdated::class, FlagEvents\FeatureUpdatedForAllScopes::class, FlagEvents\FeatureDeleted::class,
            FlagEvents\FeaturesPurged::class, FlagEvents\AllFeaturesPurged::class], fn () => app()->forgetInstance(self::READ));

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
     * `menu_photo` and `stock_photo` are there only while they work for the store (left out: off).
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

        return array_map(fn (mixed $value): bool => $value === true, $values)
            + (MenuPhoto::onFor($store) ? [self::MENU_PHOTO => true] : [])
            + (StockPhoto::onFor($store) ? [self::STOCK_PHOTO => true] : []);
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

        $on = $value !== null ? json_decode((string) $value, true) === true : $default;
        app(self::READ)["{$flag}:{$scope->id}"] = $on;

        return $on;
    }

    /**
     * enabledFor(), read once per store in a request or a job: for the hooks of an order's move, which run under the
     * order's lock, and more than once in a request that moves several orders. Whoever needs the value of this very moment
     * asks enabledFor().
     */
    public static function enabledInRequest(string $flag, int $storeId): bool
    {
        return app(self::READ)["{$flag}:{$storeId}"] ?? self::enabledFor($flag, $storeId);
    }

    /**
     * enabledInRequest() for several stores with one read: which of them have the flag on. No store, no read.
     *
     * @param  array<int>  $storeIds
     * @return list<int>
     */
    public static function enabledAmong(string $flag, array $storeIds): array
    {
        $storeIds = array_values(array_unique($storeIds));
        $read = app(self::READ);
        $unread = array_values(array_filter($storeIds, fn (int $id) => !isset($read["{$flag}:{$id}"])));
        if ($unread !== []) {
            $scopes = array_map(fn (int $id) => Feature::serializeScope((new Store)->forceFill(['id' => $id])), $unread);
            $values = DB::table('features')->where('name', $flag)->whereIn('scope', $scopes)->pluck('value', 'scope');
            foreach ($unread as $i => $id) {
                $value = $values[$scopes[$i]] ?? null;
                $read["{$flag}:{$id}"] = $value !== null ? json_decode((string) $value, true) === true : (bool) (self::FLAGS[$flag]['default'] ?? false);
            }
        }

        return array_values(array_filter($storeIds, fn (int $id) => $read["{$flag}:{$id}"] === true));
    }

    /**
     * When each of these stores had its own value of the flag written last; a store that follows the default is not in it.
     *
     * @param  list<int>  $storeIds
     * @return array<int, Carbon>
     */
    public static function switchedAt(string $flag, array $storeIds): array
    {
        if ($storeIds === []) {
            return [];
        }
        $scopes = [];
        foreach ($storeIds as $id) {
            $scopes[Feature::serializeScope((new Store)->forceFill(['id' => $id]))] = $id;
        }

        return DB::table('features')->where('name', $flag)->whereIn('scope', array_keys($scopes))->whereNotNull('updated_at')->pluck('updated_at', 'scope')
            ->mapWithKeys(fn ($at, $scope) => [$scopes[$scope] => Carbon::parse($at)])->all();
    }

    /**
     * @return array<string, bool>
     */
    public static function defaults(): array
    {
        return array_map(fn (array $definition): bool => $definition['default'], self::FLAGS);
    }
}
