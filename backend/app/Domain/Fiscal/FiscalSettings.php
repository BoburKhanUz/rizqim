<?php

namespace App\Domain\Fiscal;

use App\Domain\Fiscal\Gateways\SandboxLostAnswer;
use App\Domain\Fiscal\Gateways\SmartKassaRouting;
use App\Models\Device;
use App\Models\Store;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A store's fiscal settings (stores.fiscal_settings, jsonb) read with their defaults:
 *
 *     {
 *       "enabled": false,                 // fiscal mode: receipts go to `driver`; off: the `null` driver ("fiskal emas")
 *       "driver": "sandbox",              // a key of config('fiscal.drivers'); null: config('fiscal.default_driver')
 *       "smart_kassa_driver": null,       // P6-16: the driver of POS terminals flagged smart_kassa (the provider's
 *                                         // virtual kassa bound to the device); null: `driver`
 *       "charges": {                      // receipt lines that are not menu items (FiscalLineBuilder::forCharge)
 *         "room_fee": {"mxik": "1020200…", "package_code": null, "unit": "xizmat", "name": "Xona puli"},
 *         …                               // also place_fee, min_spend_topup, service_charge, deposit, booking_fee,
 *       },                                // credit, delivery, packaging (P6-34: the default code of the packaging
 *                                         // lines whose rule has none)
 *       "sandbox": {"latency_ms": 0, "fail_attempts": 0, "failure_rate": 0, "reject": false},
 *                                         // and sandboxTroubles()
 *       "deposit_refund_receipt": null,   // P3-17 booking deposits (FLAGS); null: their default
 *       "retained_deposit_receipt": null,
 *       "combo_fiscal_mode": "single",    // P6-31 (ComboFiscalMode): a combo as one line, or split by its parts
 *       "uzqr": {"driver": null}          // P6-42: the dynamic UzQR gateway at the till (config qr_payments.uzqr.drivers;
 *                                         // null: UzQR not offered); App\Domain\Pos\QrPayments\QrProviders
 *     }
 *
 * A charge field left out (or null) takes config('fiscal.charges.<key>.<field>').
 */
final class FiscalSettings
{
    /** The charges FiscalLineBuilder::forCharge knows, in display order */
    public const CHARGES = ['room_fee', 'place_fee', 'min_spend_topup', 'service_charge', 'deposit', 'booking_fee', 'credit', 'delivery', 'packaging'];

    /**
     * Receipt choices of the booking deposit flow (P3-17, App\Domain\Pos\Booking\PosSettingsReader): a REFUND
     * receipt when a deposit is given back, a SALE receipt (booking service) when it is retained. null: P3-17's
     * defaults (config/pos_bookings.php).
     */
    public const FLAGS = ['deposit_refund_receipt', 'retained_deposit_receipt'];

    public const MXIK_PATTERN = '/^\d{17}$/';

    public const PACKAGE_CODE_PATTERN = '/^\d{1,20}$/';

    public const TIN_PATTERN = '/^\d{9}$/';

    /**
     * @param  array<string, mixed>  $raw
     */
    private function __construct(private readonly array $raw) {}

    public static function of(Store $store): self
    {
        $raw = $store->fiscal_settings;

        return new self(is_array($raw) ? $raw : []);
    }

    public function enabled(): bool
    {
        return (bool) ($this->raw['enabled'] ?? false);
    }

    /**
     * The driver chosen for fiscal mode (whether or not it is on).
     */
    public function configuredDriver(): string
    {
        $driver = $this->raw['driver'] ?? null;
        $drivers = array_keys((array) config('fiscal.drivers', []));

        return is_string($driver) && in_array($driver, $drivers, true) ? $driver : (string) config('fiscal.default_driver', 'sandbox');
    }

    /**
     * The driver receipts go to now: the configured one in fiscal mode, else `null`.
     */
    public function driver(): string
    {
        return $this->enabled() ? $this->configuredDriver() : 'null';
    }

    /**
     * P6-16 (D5 b): the driver chosen for smart kassas (Rizqim on an Android smart kassa: the provider's virtual kassa
     * bound to the device), the configured one when none is chosen.
     */
    public function smartKassaDriver(): string
    {
        $driver = $this->raw['smart_kassa_driver'] ?? null;
        $drivers = array_keys((array) config('fiscal.drivers', []));

        return is_string($driver) && in_array($driver, $drivers, true) ? $driver : $this->configuredDriver();
    }

    /**
     * The driver a receipt from $device of $store goes to now: in fiscal mode a smart kassa's receipts go to the smart
     * kassa driver once its provider confirms the kassa is the store's (review P6 S#4, SmartKassaRouting::kassaFor),
     * every other one to the configured driver; `null` while fiscal mode is off.
     */
    public function driverFor(?Device $device, Store $store): string
    {
        if (!$this->enabled()) {
            return 'null';
        }

        return app(SmartKassaRouting::class)->kassaFor($device, $store) !== null ? $this->smartKassaDriver() : $this->configuredDriver();
    }

    /**
     * @return array{name: string, mxik: string|null, package_code: string|null, unit: string}
     */
    public function charge(string $charge): array
    {
        if (!in_array($charge, self::CHARGES, true)) {
            throw FiscalException::unknownCharge($charge);
        }

        $own = is_array($this->raw['charges'][$charge] ?? null) ? $this->raw['charges'][$charge] : [];
        $default = (array) config("fiscal.charges.{$charge}", []);
        $pick = fn (string $field) => filled($own[$field] ?? null) ? (string) $own[$field] : (filled($default[$field] ?? null) ? (string) $default[$field] : null);

        return [
            'name' => $pick('name') ?? $charge,
            'mxik' => $pick('mxik'),
            'package_code' => $pick('package_code'),
            'unit' => $pick('unit') ?? 'xizmat',
        ];
    }

    /**
     * P6-31: how a combo goes on the fiscal receipt (owner decision 30.10.2026: `single` unless the accountant asks).
     */
    public function comboFiscalMode(): ComboFiscalMode
    {
        return ComboFiscalMode::tryFrom((string) ($this->raw['combo_fiscal_mode'] ?? '')) ?? ComboFiscalMode::SINGLE;
    }

    /**
     * @return array{latency_ms: int, fail_attempts: int, failure_rate: int, reject: bool}
     */
    public function sandbox(): array
    {
        $own = is_array($this->raw['sandbox'] ?? null) ? $this->raw['sandbox'] : [];

        return [
            'latency_ms' => max(0, min((int) config('fiscal.sandbox.max_latency_ms', 3000), (int) ($own['latency_ms'] ?? 0))),
            'fail_attempts' => max(0, (int) ($own['fail_attempts'] ?? 0)),
            'failure_rate' => max(0, min(100, (int) ($own['failure_rate'] ?? 0))),
            'reject' => (bool) ($own['reject'] ?? false),
        ];
    }

    /**
     * How the sandbox provider refuses and loses receipts (config('fiscal.refused_ways_out'): set, shown and documented
     * with it only). `reject_mxik`: a receipt with a line of one of these codes is refused, the line named;
     * `lose_answer`: the first `lose_answer_attempts` sends of a receipt get no answer; `status_down`: "do you have this
     * receipt" gets none either.
     *
     * @return array{reject_mxik: list<string>, lose_answer: SandboxLostAnswer|null, lose_answer_attempts: int, status_down: bool}
     */
    public function sandboxTroubles(): array
    {
        $own = is_array($this->raw['sandbox'] ?? null) ? $this->raw['sandbox'] : [];

        return [
            'reject_mxik' => array_values(array_filter((array) ($own['reject_mxik'] ?? []), 'is_string')),
            'lose_answer' => SandboxLostAnswer::tryFrom((string) ($own['lose_answer'] ?? '')),
            'lose_answer_attempts' => max(1, (int) ($own['lose_answer_attempts'] ?? 1)),
            'status_down' => (bool) ($own['status_down'] ?? false),
        ];
    }

    /**
     * Everything with its defaults, as the settings endpoints return it.
     *
     * @return array{enabled: bool, driver: string, active_driver: string, smart_kassa_driver: string, charges: array<string, array{name: string, mxik: string|null, package_code: string|null, unit: string}>, sandbox: array{latency_ms: int, fail_attempts: int, failure_rate: int, reject: bool, reject_mxik?: list<string>, lose_answer?: SandboxLostAnswer|null, lose_answer_attempts?: int, status_down?: bool}, deposit_refund_receipt: bool|null, retained_deposit_receipt: bool|null, combo_fiscal_mode: ComboFiscalMode, uzqr: array{driver: string|null}}
     */
    public function toArray(): array
    {
        $charges = [];
        foreach (self::CHARGES as $charge) {
            $charges[$charge] = $this->charge($charge);
        }

        return [
            'enabled' => $this->enabled(),
            'driver' => $this->configuredDriver(),
            'active_driver' => $this->driver(),
            'smart_kassa_driver' => $this->smartKassaDriver(),
            'charges' => $charges,
            'sandbox' => $this->sandbox() + (RefusedWaysOut::on() ? $this->sandboxTroubles() : []),
            'deposit_refund_receipt' => $this->flag('deposit_refund_receipt'),
            'retained_deposit_receipt' => $this->flag('retained_deposit_receipt'),
            'combo_fiscal_mode' => $this->comboFiscalMode(),
            // P6-42: the UzQR gateway (a known driver), else null
            'uzqr' => ['driver' => $this->uzqrDriver()],
        ];
    }

    /**
     * P6-42: the dynamic UzQR gateway the store chose (a key of QrProviders::uzqrDrivers(): the sandbox one only on a
     * sandbox stand, review P6W4 S3), else null.
     */
    public function uzqrDriver(): ?string
    {
        $driver = is_array($this->raw['uzqr'] ?? null) ? ($this->raw['uzqr']['driver'] ?? null) : null;

        return is_string($driver) && array_key_exists($driver, \App\Domain\Pos\QrPayments\QrProviders::uzqrDrivers()) ? $driver : null;
    }

    /**
     * One of FLAGS as the store set it; null when it has not.
     */
    public function flag(string $flag): ?bool
    {
        $value = $this->raw[$flag] ?? null;

        return is_bool($value) ? $value : null;
    }

    /** Keys of stores.fiscal_settings only the RIZQIM team writes (OfdReadiness::SETTINGS_KEY); see saveKeepingTeamKeys() */
    public const TEAM_KEYS = ['ofd_marketplace'];

    /**
     * Validates the fiscal part of a settings request (`tin`, `tax_regime`, `fiscal_settings`; each optional, left
     * out = kept) and returns the store attributes to save. Turning fiscal mode on needs the TIN and the tax regime.
     *
     * @param  array<string, mixed>  $input
     * @return array{tin?: string|null, tax_regime?: string|null, fiscal_settings?: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public static function validatedUpdate(array $input, Store $store): array
    {
        $validator = Validator::make($input, [
            'tin' => ['sometimes', 'nullable', 'string', 'regex:' . self::TIN_PATTERN],
            'tax_regime' => ['sometimes', 'nullable', 'string', Rule::in(TaxRegime::values())],
            'fiscal_settings' => ['sometimes', 'array'],
            'fiscal_settings.enabled' => ['sometimes', 'boolean'],
            'fiscal_settings.driver' => ['sometimes', 'nullable', 'string', Rule::in(array_keys((array) config('fiscal.drivers', [])))],
            'fiscal_settings.smart_kassa_driver' => ['sometimes', 'nullable', 'string', Rule::in(array_keys((array) config('fiscal.drivers', [])))],
            'fiscal_settings.charges' => ['sometimes', 'array'],
            'fiscal_settings.charges.*' => ['array'],
            'fiscal_settings.charges.*.name' => ['sometimes', 'nullable', 'string', 'max:128'],
            'fiscal_settings.charges.*.mxik' => ['sometimes', 'nullable', 'string', 'regex:' . self::MXIK_PATTERN],
            'fiscal_settings.charges.*.package_code' => ['sometimes', 'nullable', 'string', 'regex:' . self::PACKAGE_CODE_PATTERN],
            'fiscal_settings.charges.*.unit' => ['sometimes', 'nullable', 'string', 'max:32'],
            'fiscal_settings.sandbox' => ['sometimes', 'array'],
            'fiscal_settings.sandbox.latency_ms' => ['sometimes', 'integer', 'between:0,' . (int) config('fiscal.sandbox.max_latency_ms', 3000)],
            'fiscal_settings.sandbox.fail_attempts' => ['sometimes', 'integer', 'between:0,50'],
            'fiscal_settings.sandbox.failure_rate' => ['sometimes', 'integer', 'between:0,100'],
            'fiscal_settings.sandbox.reject' => ['sometimes', 'boolean'],
            ...(RefusedWaysOut::on() ? [
                'fiscal_settings.sandbox.reject_mxik' => ['sometimes', 'array', 'max:50'],
                'fiscal_settings.sandbox.reject_mxik.*' => ['string', 'regex:' . self::MXIK_PATTERN],
                'fiscal_settings.sandbox.lose_answer' => ['sometimes', 'nullable', 'string', Rule::enum(SandboxLostAnswer::class)],
                'fiscal_settings.sandbox.lose_answer_attempts' => ['sometimes', 'integer', 'between:1,50'],
                'fiscal_settings.sandbox.status_down' => ['sometimes', 'boolean'],
            ] : []),
            'fiscal_settings.deposit_refund_receipt' => ['sometimes', 'nullable', 'boolean'],
            'fiscal_settings.retained_deposit_receipt' => ['sometimes', 'nullable', 'boolean'],
            // P6-31: a combo as one fiscal line (single) or by its parts (split)
            'fiscal_settings.combo_fiscal_mode' => ['sometimes', 'nullable', 'string', Rule::enum(ComboFiscalMode::class)],
            // P6-42: the UzQR gateway at the till
            'fiscal_settings.uzqr' => ['sometimes', 'array'],
            'fiscal_settings.uzqr.driver' => ['sometimes', 'nullable', 'string', Rule::in(array_keys(\App\Domain\Pos\QrPayments\QrProviders::uzqrDrivers()))],
        ], \App\Support\UzValidation::messages([
            'tin.regex' => "STIR 9 ta raqamdan iborat bo'lishi kerak.",
            'tax_regime.in' => "Soliq rejimi noto'g'ri: vat, vat_simplified yoki turnover.",
            'fiscal_settings.driver.in' => "Chek chiqarish usuli noto'g'ri.",
            'fiscal_settings.smart_kassa_driver.in' => "Smart-kassa turi noto'g'ri.",
            'fiscal_settings.uzqr.driver.in' => "UzQR turi noto'g'ri.",
            'fiscal_settings.charges.*.mxik.regex' => "MXIK kodi 17 ta raqamdan iborat bo'lishi kerak.",
            'fiscal_settings.charges.*.package_code.regex' => "Qadoq kodi faqat raqamlardan iborat bo'lishi kerak (ko'pi bilan 20 ta).",
        ]), [
            'tin' => 'STIR',
            'tax_regime' => 'Soliq rejimi',
            'fiscal_settings.enabled' => 'Fiskal rejim',
            'fiscal_settings.charges.*.name' => 'Xizmat nomi',
            'fiscal_settings.charges.*.unit' => "O'lchov birligi",
            'fiscal_settings.sandbox.latency_ms' => 'Kechikish (ms)',
            'fiscal_settings.sandbox.fail_attempts' => 'Xato urinishlar soni',
            'fiscal_settings.sandbox.failure_rate' => 'Xato ehtimoli (%)',
            'fiscal_settings.deposit_refund_receipt' => 'Zaklad qaytarilganda chek',
            'fiscal_settings.retained_deposit_receipt' => 'Zaklad ushlab qolinganda chek',
            'fiscal_settings.combo_fiscal_mode' => 'Kombo fiskal chekda',
        ]);

        $validator->after(function (\Illuminate\Validation\Validator $validator) use ($input, $store) {
            foreach (array_keys((array) ($input['fiscal_settings']['charges'] ?? [])) as $charge) {
                if (!in_array($charge, self::CHARGES, true)) {
                    $validator->errors()->add("fiscal_settings.charges.{$charge}", "Noma'lum xizmat turi: {$charge}.");
                }
            }

            $enabling = (bool) ($input['fiscal_settings']['enabled'] ?? self::of($store)->enabled());
            if ($enabling) {
                $tin = array_key_exists('tin', $input) ? $input['tin'] : $store->tin;
                $regime = array_key_exists('tax_regime', $input) ? $input['tax_regime'] : $store->tax_regime;
                if (blank($tin)) {
                    $validator->errors()->add('tin', "Fiskal rejimni yoqish uchun restoran STIRini kiriting.");
                }
                if (blank($regime)) {
                    $validator->errors()->add('tax_regime', 'Fiskal rejimni yoqish uchun soliq rejimini tanlang.');
                }
            }
        });

        $data = $validator->validate();

        $update = [];
        foreach (['tin', 'tax_regime'] as $field) {
            if (array_key_exists($field, $data)) {
                $update[$field] = filled($data[$field]) ? (string) $data[$field] : null;
            }
        }
        if (array_key_exists('fiscal_settings', $data)) {
            $update['fiscal_settings'] = self::merged(is_array($store->fiscal_settings) ? $store->fiscal_settings : [], (array) $data['fiscal_settings']);
        }

        return $update;
    }

    /**
     * Wave F review: saves a validatedUpdate() without losing what the RIZQIM team (or its nightly komitent check)
     * wrote into the same JSON meanwhile. validatedUpdate() merged the owner's keys into the settings as the request
     * read them; the team's keys (TEAM_KEYS: the OFD marketplace switch and komitent state, written under the store's
     * row lock by OfdReadiness) may be newer in the database by the time this saves. So the save runs under the same
     * row lock and those keys are taken from the row as it is then: the owner's form never owns them.
     *
     * @param  array<string, mixed>  $update  what validatedUpdate() returned (plus anything else $save stores)
     * @param  \Closure(array<string, mixed>): mixed  $save
     */
    public static function saveKeepingTeamKeys(Store $store, array $update, \Closure $save): mixed
    {
        if (!is_array($update['fiscal_settings'] ?? null)) {
            return $save($update);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($store, $update, $save) {
            $row = Store::withTrashed()->whereKey($store->id)->lockForUpdate()->first(['id', 'fiscal_settings']);
            $stored = $row !== null && is_array($row->fiscal_settings) ? $row->fiscal_settings : [];
            foreach (self::TEAM_KEYS as $key) {
                if (array_key_exists($key, $stored)) {
                    $update['fiscal_settings'][$key] = $stored[$key];
                } else {
                    unset($update['fiscal_settings'][$key]);
                }
            }

            return $save($update);
        });
    }

    /**
     * The stored settings with the validated input applied: given keys replace, charges and sandbox merge field by
     * field (a null field goes back to the default).
     *
     * @param  array<string, mixed>  $stored
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private static function merged(array $stored, array $input): array
    {
        if (array_key_exists('enabled', $input)) {
            $stored['enabled'] = (bool) $input['enabled'];
        }
        if (array_key_exists('driver', $input)) {
            $stored['driver'] = $input['driver'];
        }
        if (array_key_exists('smart_kassa_driver', $input)) {
            if ($input['smart_kassa_driver'] === null) {
                unset($stored['smart_kassa_driver']);
            } else {
                $stored['smart_kassa_driver'] = $input['smart_kassa_driver'];
            }
        }

        foreach ((array) ($input['charges'] ?? []) as $charge => $fields) {
            $current = is_array($stored['charges'][$charge] ?? null) ? $stored['charges'][$charge] : [];
            foreach (['name', 'mxik', 'package_code', 'unit'] as $field) {
                if (array_key_exists($field, (array) $fields)) {
                    $current[$field] = filled($fields[$field]) ? (string) $fields[$field] : null;
                }
            }
            $stored['charges'][$charge] = array_filter($current, fn ($value) => $value !== null);
        }

        foreach (self::FLAGS as $flag) {
            if (array_key_exists($flag, $input)) {
                if ($input[$flag] === null) {
                    unset($stored[$flag]);
                } else {
                    $stored[$flag] = (bool) $input[$flag];
                }
            }
        }

        if (array_key_exists('combo_fiscal_mode', $input)) {
            if ($input['combo_fiscal_mode'] === null) {
                unset($stored['combo_fiscal_mode']);
            } else {
                $stored['combo_fiscal_mode'] = (string) $input['combo_fiscal_mode'];
            }
        }

        // P6-42: the UzQR gateway (null: none)
        if (is_array($input['uzqr'] ?? null) && array_key_exists('driver', $input['uzqr'])) {
            if ($input['uzqr']['driver'] === null) {
                unset($stored['uzqr']);
            } else {
                $stored['uzqr'] = ['driver' => (string) $input['uzqr']['driver']];
            }
        }

        $sandbox = (array) ($input['sandbox'] ?? []);
        foreach (['latency_ms', 'fail_attempts', 'failure_rate', 'reject'] as $field) {
            if (array_key_exists($field, $sandbox)) {
                $stored['sandbox'][$field] = $field === 'reject' ? (bool) $sandbox[$field] : (int) $sandbox[$field];
            }
        }
        // Only validated input comes here, so these are there with the flag on only
        foreach (['reject_mxik', 'lose_answer', 'lose_answer_attempts', 'status_down'] as $field) {
            if (array_key_exists($field, $sandbox)) {
                $stored['sandbox'][$field] = match ($field) {
                    'reject_mxik' => array_values((array) $sandbox[$field]),
                    'lose_answer' => $sandbox[$field] !== null ? (string) $sandbox[$field] : null,
                    'lose_answer_attempts' => (int) $sandbox[$field],
                    default => (bool) $sandbox[$field],
                };
            }
        }

        return $stored;
    }
}
