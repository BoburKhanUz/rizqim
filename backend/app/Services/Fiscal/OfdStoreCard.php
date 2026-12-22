<?php

namespace App\Services\Fiscal;

use App\Domain\Fiscal\FiscalReadiness;
use App\Domain\Fiscal\FiscalSettings;
use App\Domain\Fiscal\Ofd\OfdReadiness;
use App\Models\Product;
use App\Models\Store;
use Illuminate\Support\Facades\Cache;

/**
 * Wave F step D: what the screens show about one store's readiness for RIZQIM's marketplace receipts — for the
 * RIZQIM team (the control center: App\Services\Admin\Pos\PosOfd) and, read-only, for the store's owner (the partner
 * web's fiscal page). The state itself is OfdReadiness's (stores.fiscal_settings.ofd_marketplace); this class adds
 *  - what the store row and its menu say without asking anyone (`local`): the komitent number, products and
 *    marketplace charges without an MXIK or a package code (the OFD receipt needs both);
 *  - the last live check the team ran (`last_check`: the VAT payer status and the catalogue's verdict on the MXIK and
 *    package codes), kept in the cache for the owner's card. A check is live only when the team asks: the owner's
 *    card never calls the tax committee.
 *
 * A PINFL (a sole proprietor's 14-digit number) is a personal number: it is only ever shown masked.
 */
class OfdStoreCard
{
    /** The charges an online marketplace order can carry (OnlineFiscalReceiptBuilder) */
    public const MARKETPLACE_CHARGES = ['service_charge', 'place_fee', 'delivery', 'packaging'];

    /** How long the last live check is kept for the screens */
    private const CHECK_TTL_DAYS = 30;

    private const SAMPLE = 30;

    public const LOCAL = 'array{fiscal_enabled: bool, komitent_id_kind: string|null, komitent_id: string|null, products_missing_mxik: int, products_missing_package: int, products_missing_package_sample: list<array{id: int, name: string}>, charges_missing_mxik: list<string>, charges_missing_package: list<string>}';

    public const MXIK_PROBLEM = 'array{mxik: string, package_code: string|null, problem: string, text: string, replacement: string|null, products: list<array{id: int, name: string}>, charges: list<string>}';

    public const CHECK = 'array{checked_at: string, vat: array{status: string, payer: bool|null, tax_regime: string, detail: string|null}, mxik: array{status: string, detail: string|null, checked: int, problems: list<' . self::MXIK_PROBLEM . '>}}';

    public const KOMITENT = 'array{status: string|null, checked_at: string|null, detail: string|null}';

    public function __construct(private readonly FiscalReadiness $fiscal) {}

    /**
     * The komitent number as a screen may show it: a company's TIN as it is, a PINFL with only its last 4 digits.
     */
    public static function maskedId(?string $id): ?string
    {
        return $id !== null && strlen($id) === 14 ? str_repeat('*', 10) . substr($id, -4) : $id;
    }

    /**
     * @return 'tin'|'pinfl'|null
     */
    public static function idKind(?string $id): ?string
    {
        return $id === null ? null : (strlen($id) === 14 ? 'pinfl' : 'tin');
    }

    /**
     * What the store row and its menu say (no API is asked).
     *
     * @return array{fiscal_enabled: bool, komitent_id_kind: 'tin'|'pinfl'|null, komitent_id: string|null, products_missing_mxik: int, products_missing_package: int, products_missing_package_sample: list<array{id: int, name: string}>, charges_missing_mxik: list<string>, charges_missing_package: list<string>}
     */
    public function local(Store $store): array
    {
        $id = OfdReadiness::komitentId($store);
        $settings = FiscalSettings::of($store);

        // Products that have an MXIK code but no package code: the OFD receipt cannot be built with them
        $withoutPackage = Product::where('store_id', $store->id)
            ->whereNotNull('mxik_code')->where('mxik_code', '<>', '')
            ->where(fn ($query) => $query->whereNull('package_code')->orWhere('package_code', ''));

        $missingMxikCharges = [];
        $missingPackageCharges = [];
        foreach (self::MARKETPLACE_CHARGES as $charge) {
            $line = $settings->charge($charge);
            if (blank($line['mxik'])) {
                $missingMxikCharges[] = $charge;
            } elseif (blank($line['package_code'])) {
                $missingPackageCharges[] = $charge;
            }
        }

        return [
            'fiscal_enabled' => $this->fiscal->enabled($store),
            'komitent_id_kind' => self::idKind($id),
            'komitent_id' => self::maskedId($id),
            'products_missing_mxik' => count($this->fiscal->missingMxik($store)),
            'products_missing_package' => (clone $withoutPackage)->count(),
            'products_missing_package_sample' => $withoutPackage->orderBy('id')->limit(self::SAMPLE)->get(['id', 'name'])
                ->map(fn (Product $product) => ['id' => (int) $product->id, 'name' => (string) $product->name])->values()->all(),
            'charges_missing_mxik' => $missingMxikCharges,
            'charges_missing_package' => $missingPackageCharges,
        ];
    }

    /**
     * Keeps the warnings of a live check (OfdReadiness::report($store, true)) for the screens.
     *
     * @param  array<string, mixed>  $report
     */
    public function remember(Store $store, array $report): void
    {
        Cache::put(self::cacheKey($store), [
            'checked_at' => now()->toIso8601String(),
            'vat' => $report['vat'] ?? null,
            'mxik' => $report['mxik'] ?? null,
        ], now()->addDays(self::CHECK_TTL_DAYS));
    }

    /**
     * The last live check, or null when none was run (or it is older than 30 days).
     *
     * @return array{checked_at: string, vat: array<string, mixed>, mxik: array<string, mixed>}|null
     */
    public function lastCheck(Store $store): ?array
    {
        $cached = Cache::get(self::cacheKey($store));
        if (!is_array($cached) || !is_string($cached['checked_at'] ?? null) || !is_array($cached['vat'] ?? null) || !is_array($cached['mxik'] ?? null)) {
            return null;
        }

        return ['checked_at' => $cached['checked_at'], 'vat' => $cached['vat'], 'mxik' => $cached['mxik']];
    }

    private static function cacheKey(Store $store): string
    {
        return 'ofd:store-check:' . $store->id;
    }
}
