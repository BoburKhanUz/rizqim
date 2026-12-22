<?php

namespace App\Domain\Fiscal\Ofd;

use App\Domain\Fiscal\FiscalSettings;
use App\Domain\Fiscal\TaxRegime;
use App\Models\Product;
use App\Models\Store;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave F: whether RIZQIM's own marketplace receipts can be issued — for the platform (the VFM, its key, the OFD
 * address) and for one store (its komitent registration, VAT payer status, MXIK codes).
 *
 * Nothing here ever stops a payment or a till: a store that is not ready simply keeps the payment provider's receipt
 * (MarketplaceFiscalRoute asks storeReady() when an order is placed), and a platform that is not ready raises the
 * `ofd_marketplace` alert (OfdCertificateCheck) and keeps every store on the provider's receipt.
 *
 * The store's state lives in stores.fiscal_settings.ofd_marketplace (a key the owner's settings form never writes:
 * FiscalSettings::merged copies the keys it knows and leaves this one as it is):
 *   enabled              the per-store switch, set by the RIZQIM team
 *   komitent_status      registered (the tax committee lists the store as RIZQIM's komitent) | missing (it does
 *                        not: no row, the contract is over, or the row was deleted) | manual (confirmed by the RIZQIM
 *                        team by hand, while the helper API has no credentials); absent: never checked
 *   komitent_checked_at  when that was last learned (ISO 8601)
 *   komitent_detail      one Uzbek sentence for the screens
 *
 * The komitent check (checkKomitent, the nightly ofd:komitent-check) writes the state only when the tax committee
 * answered: an API that cannot be reached leaves the stored state as it is ("not checked", never "missing").
 * The VAT and MXIK checks are warnings, asked live for a screen (report()); they never change the route.
 */
class OfdReadiness
{
    public const SETTINGS_KEY = 'ofd_marketplace';

    public const KOMITENT_REGISTERED = 'registered';

    public const KOMITENT_MISSING = 'missing';

    public const KOMITENT_MANUAL = 'manual';

    /** How long an MXIK code's catalogue answer is reused (the catalogue is the same for every store) */
    private const MXIK_CACHE_SECONDS = 86_400;

    /** At most this many distinct MXIK codes are looked up for one report */
    private const MXIK_LIMIT = 300;

    /** The komitent API answered with an empty list while stores were known to be registered */
    public const EMPTY_LIST_TEXT = "Soliq qo'mitasi komitentlar ro'yxatini bo'sh qaytardi, holbuki ovqatxonalar ro'yxatda edi: javob hisobga olinmadi, holat o'zgartirilmadi.";

    /** How long the route decision trusts its last look at the VFM's key file (canRegister()) */
    private const KEY_CHECK_SECONDS = 60;

    public function __construct(
        private readonly OfdCatalogClient $catalog,
        private readonly OfdTerminals $terminals,
        private readonly OfdSigner $signer,
        private readonly OfdClient $client,
    ) {}

    // --- the store, as the route decision reads it --------------------------------------------------------------

    /**
     * Whether new marketplace orders of $store may take RIZQIM's own receipt: its switch is on, it has a TIN (or
     * PINFL) to put on the receipt as the komitent, and the last komitent check did not find it missing. Reads the
     * store row only (no query, no API): safe on the checkout path. A store never checked (no helper API
     * credentials yet) is ready once the RIZQIM team switched it on.
     */
    public static function storeReady(Store $store): bool
    {
        $state = self::state($store);

        return $state['enabled'] && self::komitentId($store) !== null && $state['komitent_status'] !== self::KOMITENT_MISSING;
    }

    /**
     * The stored state of $store.
     *
     * @return array{enabled: bool, komitent_status: string|null, komitent_checked_at: string|null, komitent_detail: string|null}
     */
    public static function state(Store $store): array
    {
        $settings = $store->getAttribute('fiscal_settings');
        if (is_string($settings)) {
            $settings = json_decode($settings, true);
        }
        $raw = is_array($settings) && is_array($settings[self::SETTINGS_KEY] ?? null) ? $settings[self::SETTINGS_KEY] : [];
        $status = $raw['komitent_status'] ?? null;

        return [
            'enabled' => filter_var($raw['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'komitent_status' => in_array($status, [self::KOMITENT_REGISTERED, self::KOMITENT_MISSING, self::KOMITENT_MANUAL], true) ? $status : null,
            'komitent_checked_at' => is_string($raw['komitent_checked_at'] ?? null) ? $raw['komitent_checked_at'] : null,
            'komitent_detail' => is_string($raw['komitent_detail'] ?? null) ? $raw['komitent_detail'] : null,
        ];
    }

    /**
     * The store's TIN (9 digits) or PINFL (14) as the receipt names it (OnlineFiscalReceiptBuilder::commissionerTin:
     * stores.tin, else the older stores.tax_number); null when neither is a valid number.
     */
    public static function komitentId(Store $store): ?string
    {
        foreach (['tin', 'tax_number'] as $column) {
            $value = preg_replace('/\D/', '', (string) $store->getAttribute($column)) ?? '';
            if (strlen($value) === 9 || strlen($value) === 14) {
                return $value;
            }
        }

        return null;
    }

    // --- the store's switch and state (written by the RIZQIM team's screens and the nightly check) ----------------

    /**
     * The per-store switch. Switching a store on does not check anything: the caller shows report() first.
     */
    public function setEnabled(Store $store, bool $enabled): void
    {
        $this->write($store, ['enabled' => $enabled]);
    }

    /**
     * The RIZQIM team confirms (or withdraws) the komitent registration by hand: for the time the helper API has no
     * credentials. The next successful check replaces it with what the tax committee says.
     */
    public function confirmKomitent(Store $store, bool $registered, ?string $detail = null): void
    {
        $this->write($store, [
            'komitent_status' => $registered ? self::KOMITENT_MANUAL : self::KOMITENT_MISSING,
            'komitent_checked_at' => now()->toIso8601String(),
            'komitent_detail' => $detail !== null && trim($detail) !== '' ? mb_substr(trim($detail), 0, 300)
                : ($registered ? "RIZQIM jamoasi qo'lda tasdiqladi." : "RIZQIM jamoasi qo'lda bekor qildi."),
        ]);
    }

    /**
     * Asks the tax committee whether $store is a komitent of RIZQIM today and stores the answer. Returns the status
     * now stored: `registered`, `missing`, or — when the API could not be asked — whatever was stored before (the
     * state is not touched; $error then says why).
     *
     * @param  list<array<string, mixed>>|null  $commitents  the list already fetched (the nightly check asks once)
     */
    public function checkKomitent(Store $store, ?array $commitents = null, ?string &$error = null): ?string
    {
        $error = null;
        try {
            $commitents ??= $this->catalog->commitents();
        } catch (OfdCatalogException $e) {
            $error = $e->getMessage();

            return self::state($store)['komitent_status'];
        }

        $before = self::state($store)['komitent_status'];
        // Review: an answer with no komitent at all (HTTP 200, an empty list) while this store was found registered or
        // was confirmed by hand is an API that did not really answer, not every store dropping out at once: nothing is
        // written, the store keeps RIZQIM's receipt, and the caller is told
        if ($commitents === [] && in_array($before, [self::KOMITENT_REGISTERED, self::KOMITENT_MANUAL], true)) {
            $error = self::EMPTY_LIST_TEXT;

            return $before;
        }

        [$status, $detail] = $this->komitentVerdict($store, $commitents);
        $this->write($store, [
            'komitent_status' => $status,
            'komitent_checked_at' => now()->toIso8601String(),
            'komitent_detail' => $detail,
        ]);
        if ($status === self::KOMITENT_MISSING && $before !== self::KOMITENT_MISSING && self::state($store)['enabled']) {
            // Flagged: its new orders take the payment provider's receipt again (storeReady() is false from now on)
            Log::warning('OFD marketplace: a store is no longer a komitent of the platform; its new orders go back to the provider receipt', [
                'store_id' => $store->id, 'detail' => $detail,
            ]);
        }

        return $status;
    }

    /**
     * The nightly check (ofd:komitent-check): one question to the tax committee, then every store that is switched on
     * or was checked before gets its state renewed. An API that cannot be asked changes nothing, and neither does an
     * empty list while stores are registered or confirmed by hand.
     *
     * @return array{asked: bool, error: string|null, checked: int, registered: int, missing: int, dropped: list<int>}
     */
    public function checkAllKomitents(): array
    {
        $result = ['asked' => false, 'error' => null, 'checked' => 0, 'registered' => 0, 'missing' => 0, 'dropped' => []];
        try {
            $commitents = $this->catalog->commitents();
        } catch (OfdCatalogException $e) {
            $result['error'] = $e->getMessage();

            return $result;
        }
        // An empty list while stores of the rollout are registered (or confirmed by hand): not asked, nothing written
        if ($commitents === [] && Store::query()->whereIn('fiscal_settings->' . self::SETTINGS_KEY . '->komitent_status', [self::KOMITENT_REGISTERED, self::KOMITENT_MANUAL])->exists()) {
            $result['error'] = self::EMPTY_LIST_TEXT;
            Log::warning('OFD marketplace: the komitent list came back empty while stores are registered; nothing was changed');

            return $result;
        }
        $result['asked'] = true;

        // Platform job (scheduler, unbound): every store that takes part in the rollout, one by one
        Store::query()->whereNotNull('fiscal_settings->' . self::SETTINGS_KEY)->orderBy('id')->select(['id', 'tin', 'tax_number', 'fiscal_settings'])
            ->chunkById(200, function ($stores) use (&$result, $commitents) {
                foreach ($stores as $store) {
                    $before = self::state($store);
                    $status = $this->checkKomitent($store, $commitents);
                    $result['checked']++;
                    $result[$status === self::KOMITENT_REGISTERED ? 'registered' : 'missing']++;
                    if ($status === self::KOMITENT_MISSING && $before['enabled'] && $before['komitent_status'] !== self::KOMITENT_MISSING) {
                        $result['dropped'][] = (int) $store->id;
                    }
                }
            });

        return $result;
    }

    /**
     * The stores that are switched on but whose komitent registration was found missing (for the alert).
     *
     * @return list<array{id: int, name: string}>
     */
    public function droppedStores(int $limit = 20): array
    {
        return Store::query()
            ->where('fiscal_settings->' . self::SETTINGS_KEY . '->komitent_status', self::KOMITENT_MISSING)
            ->orderBy('id')
            ->limit(500)
            ->get(['id', 'name', 'fiscal_settings'])
            ->filter(fn (Store $store) => self::state($store)['enabled'])
            ->take($limit)
            ->map(fn (Store $store) => ['id' => (int) $store->id, 'name' => (string) $store->name])
            ->values()
            ->all();
    }

    // --- the store's readiness card -----------------------------------------------------------------------------

    /**
     * Everything a screen shows about $store. With $live the helper APIs are asked now: the komitent check (stored),
     * the VAT payer status against the store's tax regime and the MXIK codes of its menu and charges against the
     * catalogue (warnings, not stored). Without it only the stored state and what the store row itself says.
     *
     * Check statuses: `ok`, `warning`, `not_checked` (the API has no credentials or did not answer; `detail` says).
     *
     * @return array{
     *   store_id: int, enabled: bool, ready: bool, commissioner_tin: string|null, komitent_id: string|null,
     *   komitent: array{status: string|null, checked_at: string|null, detail: string|null},
     *   vat: array{status: string, payer: bool|null, tax_regime: string, detail: string|null},
     *   mxik: array{status: string, detail: string|null, checked: int, problems: list<array<string, mixed>>},
     * }
     */
    public function report(Store $store, bool $live = false): array
    {
        $komitentError = null;
        if ($live) {
            $this->checkKomitent($store, null, $komitentError);
        }
        $state = self::state($store);

        return [
            'store_id' => (int) $store->id,
            'enabled' => $state['enabled'],
            'ready' => self::storeReady($store),
            // What the restaurant registers on my.soliq.uz as its komissioner
            'commissioner_tin' => $this->catalog->commissionerTin(),
            'komitent_id' => self::komitentId($store),
            'komitent' => [
                'status' => $state['komitent_status'],
                'checked_at' => $state['komitent_checked_at'],
                'detail' => $komitentError !== null ? "Tekshirilmadi: {$komitentError}" : $state['komitent_detail'],
            ],
            'vat' => $live ? $this->vatCheck($store) : ['status' => 'not_checked', 'payer' => null, 'tax_regime' => TaxRegime::ofStore($store->tax_regime)->value, 'detail' => null],
            'mxik' => $live ? $this->mxikCheck($store) : ['status' => 'not_checked', 'detail' => null, 'checked' => 0, 'problems' => []],
        ];
    }

    /**
     * The store's VAT payer status at the tax committee against the regime its receipts are built with: a store on
     * the turnover tax must not be a VAT payer, a store charging VAT must be one.
     *
     * @return array{status: string, payer: bool|null, tax_regime: string, detail: string|null}
     */
    public function vatCheck(Store $store): array
    {
        $regime = TaxRegime::ofStore($store->tax_regime);
        $notChecked = fn (string $detail): array => ['status' => 'not_checked', 'payer' => null, 'tax_regime' => $regime->value, 'detail' => $detail];
        $id = self::komitentId($store);
        if ($id === null) {
            return $notChecked("Ovqatxonaning STIRi (yoki JShShIR) ko'rsatilmagan.");
        }

        try {
            $payer = $this->catalog->isVatPayer($id);
        } catch (OfdCatalogException $e) {
            return $notChecked($e->getMessage());
        }

        $matches = $payer === $regime->chargesVat();

        return [
            'status' => $matches ? 'ok' : 'warning',
            'payer' => $payer,
            'tax_regime' => $regime->value,
            'detail' => $matches ? null : ($payer
                ? "Soliq qo'mitasida QQS to'lovchi, lekin soliq rejimi \"{$regime->label()}\": cheklarda QQS chiqmaydi."
                : "Soliq qo'mitasida QQS to'lovchi emas, lekin soliq rejimi \"{$regime->label()}\": cheklarda QQS chiqadi."),
        ];
    }

    /**
     * The MXIK codes of the store's menu (products that are not deleted) and of its charges against the catalogue:
     * a code the catalogue does not know, a code that was replaced by another, a package code that does not belong to
     * the code, a missing package code (the OFD receipt needs one). Lines without any MXIK code are FiscalReadiness's
     * list (missingMxik), not repeated here.
     *
     * @return array{status: string, detail: string|null, checked: int, problems: list<array{mxik: string, package_code: string|null, problem: string, text: string, replacement: string|null, products: list<array{id: int, name: string}>, charges: list<string>}>}
     */
    public function mxikCheck(Store $store): array
    {
        // [mxik => [package|'' => ['products' => [...], 'charges' => [...]]]]
        $uses = [];
        Product::where('store_id', $store->id)->whereNotNull('mxik_code')->orderBy('id')->limit(5000)->get(['id', 'name', 'mxik_code', 'package_code'])
            ->each(function (Product $product) use (&$uses) {
                $code = trim((string) $product->mxik_code);
                if (preg_match(FiscalSettings::MXIK_PATTERN, $code) === 1) {
                    $uses[$code][trim((string) $product->package_code)]['products'][] = ['id' => (int) $product->id, 'name' => (string) $product->name];
                }
            });
        $settings = FiscalSettings::of($store);
        foreach (FiscalSettings::CHARGES as $charge) {
            $line = $settings->charge($charge);
            if (is_string($line['mxik']) && preg_match(FiscalSettings::MXIK_PATTERN, $line['mxik']) === 1) {
                $uses[$line['mxik']][trim((string) $line['package_code'])]['charges'][] = $charge;
            }
        }

        $problems = [];
        $checked = 0;
        try {
            foreach (array_slice($uses, 0, self::MXIK_LIMIT, true) as $code => $packages) {
                $code = (string) $code;
                $known = $this->catalogued($code);
                $checked++;
                foreach ($packages as $package => $who) {
                    $package = (string) $package;
                    $problem = match (true) {
                        $known['replacement'] !== null => ['replaced', "MXIK kodi o'zgargan: yangisi {$known['replacement']}."],
                        !$known['exists'] => ['unknown', 'MXIK kodi katalogda (tasnif.soliq.uz) topilmadi.'],
                        $package === '' => ['package_missing', "Qadoq kodi ko'rsatilmagan (OFD cheki uchun majburiy)."],
                        $known['packages'] !== [] && !in_array($package, $known['packages'], true) => ['package_mismatch', "Qadoq kodi {$package} bu MXIK kodiga tegishli emas."],
                        default => null,
                    };
                    if ($problem !== null) {
                        $problems[] = [
                            'mxik' => $code,
                            'package_code' => $package !== '' ? $package : null,
                            'problem' => $problem[0],
                            'text' => $problem[1],
                            'replacement' => $known['replacement'],
                            'products' => array_slice($who['products'] ?? [], 0, 50),
                            'charges' => $who['charges'] ?? [],
                        ];
                    }
                }
            }
        } catch (OfdCatalogException $e) {
            return ['status' => 'not_checked', 'detail' => $e->getMessage(), 'checked' => $checked, 'problems' => []];
        }

        return ['status' => $problems === [] ? 'ok' : 'warning', 'detail' => null, 'checked' => $checked, 'problems' => $problems];
    }

    // --- the platform -------------------------------------------------------------------------------------------

    /**
     * What stops RIZQIM's receipts from being issued right now, whatever the store: code => Uzbek text. Empty: an
     * active VFM of the configured environment whose certificate is valid and whose key file matches it, and an OFD
     * address to send to. Does not look at the master switch (the callers do) and asks no API.
     *
     * Codes: terminal_missing, certificate_expired, certificate_not_yet_valid, key_mismatch, base_url_missing,
     * numbers_exhausted.
     *
     * @return array<string, string>
     */
    public function platformProblems(): array
    {
        $environment = OfdMarketplace::environment();
        $problems = [];

        $terminal = $this->terminals->active($environment);
        if ($terminal === null) {
            $problems['terminal_missing'] = "OFD marketpleys: \"{$environment}\" muhiti uchun faol VFM (sertifikat) yo'q: php artisan ofd:cert:install, so'ng ofd:cert:activate.";
        } else {
            if ($terminal->not_after->lte(now())) {
                $problems['certificate_expired'] = "OFD marketpleys: VFM {$terminal->terminal_id} sertifikati muddati tugagan ({$terminal->not_after->toDateString()}): yangi sertifikat oling (ofd:csr).";
            } elseif ($terminal->not_before->gt(now())) {
                $problems['certificate_not_yet_valid'] = "OFD marketpleys: VFM {$terminal->terminal_id} sertifikati hali kuchga kirmagan ({$terminal->not_before->toDateString()}).";
            }
            if (!$this->signer->keyMatches($terminal->certificate_pem, $terminal->key_name)) {
                // The file's name only: where the keys are mounted is the server's business (this text is shown on
                // the admin screens and in alerts). The directory goes to the log, at most every ten minutes
                $problems['key_mismatch'] = "OFD marketpleys: VFM {$terminal->terminal_id} yopiq kaliti ({$terminal->key_name}" . OfdSigner::KEY_EXTENSION
                    . ") kalitlar papkasida topilmadi, o'qilmadi yoki sertifikatga mos emas (papka: server sozlamasi OFD_MARKETPLACE_KEY_DIR).";
                if (Cache::add('ofd-marketplace:key-mismatch-logged:' . $terminal->fingerprint, true, 600)) {
                    Log::error('OFD marketplace: the VFM private key is missing, unreadable or does not match the certificate', [
                        'terminal_id' => $terminal->terminal_id, 'key_file' => $terminal->key_name . OfdSigner::KEY_EXTENSION, 'key_dir' => OfdMarketplace::keyDir(),
                    ]);
                }
            }
            if ((int) $terminal->last_receipt_seq >= OfdMarketplace::MAX_RECEIPT_SEQ) {
                $problems['numbers_exhausted'] = "OFD marketpleys: VFM {$terminal->terminal_id} chek raqamlari tugadi: yangi sertifikat kerak.";
            }
        }

        // Not set, or (test / production) not https://: a signed receipt never travels in the clear
        $address = $this->client->baseUrlProblem($environment);
        if ($address !== null) {
            $problems['base_url_missing'] = "OFD marketpleys: {$address}";
        }

        return $problems;
    }

    /**
     * Review S4, for the route decision at checkout (MarketplaceFiscalRoute): whether a receipt written now could be
     * registered — an active VFM of the configured environment with a valid certificate and numbers left, whose
     * signature the OFD has not refused (code 5) since its last acceptance, a usable OFD address, and a key file that
     * is readable and belongs to the certificate. The key is asked at most once a minute per VFM (the answer is
     * cached: reading and matching a key on every checkout is not free); everything else is read now. Does not look
     * at the master switch.
     */
    public function canRegister(): bool
    {
        $environment = OfdMarketplace::environment();
        $terminal = $this->terminals->active($environment);
        if ($terminal === null || !$terminal->isValidAt() || $terminal->signature_rejected_at !== null
            || (int) $terminal->last_receipt_seq >= OfdMarketplace::MAX_RECEIPT_SEQ
            || $this->client->baseUrlProblem($environment) !== null) {
            return false;
        }

        return (bool) Cache::remember(
            'ofd-marketplace:key-ok:' . $terminal->fingerprint . ':' . sha1(OfdMarketplace::keyDir() . '|' . $terminal->key_name),
            self::KEY_CHECK_SECONDS,
            fn () => $this->signer->keyMatches($terminal->certificate_pem, $terminal->key_name),
        );
    }

    /**
     * Whether RIZQIM's receipts can be issued right now for any store: the master switch is on and nothing in
     * platformProblems().
     */
    public function platformReady(): bool
    {
        return OfdMarketplace::enabled() && $this->platformProblems() === [];
    }

    // --- internals ----------------------------------------------------------------------------------------------

    /**
     * @param  list<array<string, mixed>>  $commitents
     * @return array{0: string, 1: string}
     */
    private function komitentVerdict(Store $store, array $commitents): array
    {
        $id = self::komitentId($store);
        if ($id === null) {
            return [self::KOMITENT_MISSING, "Ovqatxonaning STIRi (yoki JShShIR) ko'rsatilmagan."];
        }

        $rows = array_values(array_filter($commitents, fn (array $row) => ($row['tin'] ?? null) === $id || ($row['pinfl'] ?? null) === $id));
        if ($rows === []) {
            return [self::KOMITENT_MISSING, "Soliq qo'mitasi ro'yxatida bu ovqatxona RIZQIM komitenti sifatida yo'q: my.soliq.uz da RIZQIMni komissioner qilib ro'yxatdan o'tkazsin."];
        }
        foreach ($rows as $row) {
            /** @var array{begins_at: CarbonImmutable|null, ends_at: CarbonImmutable|null, deleted_at: CarbonImmutable|null} $row */
            if (OfdCatalogClient::covers($row)) {
                $until = $row['ends_at'] !== null && $row['ends_at']->year < 3000 ? " (shartnoma {$row['ends_at']->toDateString()} gacha)" : '';

                return [self::KOMITENT_REGISTERED, "Soliq qo'mitasi ro'yxatida bor{$until}."];
            }
        }

        return [self::KOMITENT_MISSING, "Komitent yozuvi bor, lekin kuchda emas: shartnoma muddati tugagan yoki yozuv o'chirilgan."];
    }

    /**
     * What the catalogue says about one MXIK code (cached: the same for every store).
     *
     * @return array{exists: bool, packages: list<string>, replacement: string|null}
     *
     * @throws OfdCatalogException
     */
    private function catalogued(string $code): array
    {
        $key = 'ofd:mxik:' . OfdMarketplace::environment() . ':' . $code;
        $cached = Cache::get($key);
        if (is_array($cached) && isset($cached['exists'], $cached['packages'])) {
            return ['exists' => (bool) $cached['exists'], 'packages' => array_values(array_map('strval', (array) $cached['packages'])), 'replacement' => isset($cached['replacement']) ? (string) $cached['replacement'] : null];
        }

        $info = $this->catalog->mxik($code);
        $current = $this->catalog->currentMxik($code);
        $answer = [
            'exists' => $info !== null,
            'packages' => $info['packages'] ?? [],
            'replacement' => $current !== null && $current !== $code ? $current : null,
        ];
        Cache::put($key, $answer, self::MXIK_CACHE_SECONDS);

        return $answer;
    }

    /**
     * Writes keys of stores.fiscal_settings.ofd_marketplace under the store row's lock (the owner's settings form
     * writes the same column), without model events: this is not a change the owner made.
     *
     * @param  array<string, mixed>  $changes
     */
    private function write(Store $store, array $changes): void
    {
        $settings = DB::transaction(function () use ($store, $changes) {
            $row = Store::withTrashed()->whereKey($store->id)->lockForUpdate()->first(['id', 'fiscal_settings']);
            if ($row === null) {
                return null;
            }
            $settings = is_array($row->fiscal_settings) ? $row->fiscal_settings : [];
            $current = is_array($settings[self::SETTINGS_KEY] ?? null) ? $settings[self::SETTINGS_KEY] : [];
            $settings[self::SETTINGS_KEY] = array_filter(array_replace($current, $changes), fn ($value) => $value !== null);

            $row->timestamps = false;
            $row->fiscal_settings = $settings;
            $row->saveQuietly();

            return $settings;
        });

        if ($settings !== null) {
            try {
                // The caller's instance sees what was stored (without marking it dirty)
                $store->setAttribute('fiscal_settings', $settings);
                $store->syncOriginalAttribute('fiscal_settings');
            } catch (Throwable) {
                // A partially loaded model: the next read gets it from the database
            }
        }
    }
}
