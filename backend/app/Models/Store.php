<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;

use App\Traits\Auditable;

/**
 * Cast attributes, declared because Larastan does not read casts from the casts() method:
 *
 * @property array<string, mixed>|null $payment_settings
 * @property \App\Enums\StoreStatus $status
 * @property numeric-string $debt_balance
 * @property numeric-string $wallet_balance
 * @property numeric-string $credit_limit
 * @property numeric-string $min_payout_reserve
 * @property numeric-string $min_order_amount
 *
 * P4-21: Billing v2 (docs/BILLING.md)
 * @property numeric-string $subscription_debt the part of debt_balance that is unpaid subscription invoices
 * @property array<string, mixed>|null $commission_overrides the store's own commission per App\Enums\CommissionChannel
 * @property \App\Enums\CourierType $delivery_courier who delivers its Mini App delivery orders
 * @property string|null $delivery_by the owner's choice of RIZQIM ('rizqim', App\Domain\Fleet\FleetDelivery); null: not chosen
 *
 * P3-11: the store as a taxpayer (App\Domain\Fiscal)
 * @property string|null $tin STIR, 9 digits
 * @property string|null $tax_regime vat | vat_simplified | turnover (App\Domain\Fiscal\TaxRegime); null: not chosen
 * @property array<string, mixed>|null $fiscal_settings App\Domain\Fiscal\FiscalSettings
 *
 * Loaded with withCount('branches'):
 *
 * @property-read int|null $branches_count
 *
 * Wave M5 S3: the signed offline queue (App\Domain\Pos\Sync\SignaturePolicy)
 * @property bool $pos_sync_enforce_signatures false: observe (record only); true: enforce
 *
 * Wave P (receipts): the seller's details shown to customers (App\Domain\Receipts\SellerDetails)
 * @property string|null $legal_name set by RIZQIM (the application check), never by the owner
 * @property string|null $legal_address
 * @property string|null $complaint_contact a phone or a Telegram handle for complaints
 * @property string|null $return_policy wave Q1: the store's own return and refund conditions; null: the platform default
 */
class Store extends Model
{
    use SoftDeletes;
    use \App\Traits\HasPublicUuid;
    use Auditable;
    
    // Ledger balances change only through LedgerService (explicit forceFill), never via mass assignment.
    protected $guarded = ['id', 'debt_balance', 'wallet_balance', 'subscription_debt'];

    // Security review F6: the digest of the store's own Payme key (App\Services\Payment\PaymeCashbox) never leaves the server
    protected $hidden = ['telegram_bot_token', 'payme_key_digest'];

    protected $appends = ['logo_url', 'banner_url', 'min_order', 'delivery_fee', 'is_order_locked'];

    /**
     * Internal and financial columns left out of serialized stores (API responses, relations). Not $hidden (a form or
     * export that reads attributesToArray() still gets them); owner endpoints list them explicitly.
     */
    public const INTERNAL_ATTRIBUTES = [
        'debt_balance', 'wallet_balance', 'credit_limit', 'low_balance_threshold', 'min_payout_reserve',
        'commission_rate', 'payment_account_type', 'settlement_type',
        'legal_name', 'tax_number', 'bank_account', 'moderation_note', 'telegram_admin_chat_id',
        'fiscal_settings', // P3-11: shown through GET /owner/settings and /owner/fiscal/settings only
        'subscription_debt', 'commission_overrides', 'delivery_courier', // P4-21
        'delivery_pricing_mode', // the owner's choice; what is in force is DeliveryPricing::modeOf's answer
        'delivery_by', // likewise: FleetDelivery::deliveryBy's answer, in GET /owner/settings only
        'marketplace_offline_minutes', // wave M2: the reachability rule's limit (App\Domain\Marketplace\StoreReachability)
        'pos_sync_enforce_signatures', // wave M5 S3: shown through GET /owner/pos/sync-signing only
        // Wave P (receipts): reach customers only inside `seller` (App\Domain\Receipts\SellerDetails), the owner
        // through GET /owner/settings
        'legal_address', 'complaint_contact',
        'return_policy', // wave Q1: inside `seller` too (SellerDetails::forStorePage, with the platform default)
        \App\Domain\Marketplace\WorkingBranches::COLUMN, // Phase 8 (H2): no column of the table; is_open reads it
    ];

    /**
     * Review H1: the lock every money path takes on the store row before it books (LedgerService, refund approval,
     * finance adjustments, payouts), for ->lock(): FOR NO KEY UPDATE on PostgreSQL, FOR UPDATE elsewhere.
     *
     * Two such lockers still exclude each other (NO KEY UPDATE conflicts with itself and with FOR UPDATE), so the
     * ledger stays serialized per store, and a DELETE of the store still waits. What no longer waits is a foreign key
     * check's FOR KEY SHARE: an insert that references the store (a new order at checkout). A keshbek checkout locks
     * the customer's users row and then inserts its order; the referral grant and clawback, a refund approval's
     * keshbek share and a refund's keshbek return lock the store and then users rows. With FOR UPDATE on the store
     * the two waited on each other (40P01, ReferralConcurrencyTest). The statements relying on this lock write only
     * non-key columns of the store (debt_balance, wallet_balance, subscription_debt, status...), which takes the same
     * NO KEY UPDATE lock, and nothing relies on keeping new orders of the store out while it is held.
     */
    public static function ledgerLock(): string|bool
    {
        return \Illuminate\Support\Facades\DB::connection()->getDriverName() === 'pgsql' ? 'for no key update' : true;
    }

    /**
     * Whether new orders are refused: the rule CreateOrderAction applies (payment_required / finance_hold, or debt
     * over the credit limit).
     */
    public function getIsOrderLockedAttribute(): bool
    {
        $status = $this->status->value ?? $this->status;

        if (in_array($status, [\App\Enums\StoreStatus::PAYMENT_REQUIRED->value, \App\Enums\StoreStatus::FINANCE_HOLD->value], true)) {
            return true;
        }

        // Only decidable when the debt columns were selected
        if (!array_key_exists('debt_balance', $this->attributes) || !array_key_exists('credit_limit', $this->attributes)) {
            return false;
        }

        return $this->exceedsCreditLimit();
    }

    /**
     * Whether a debt (the store's own by default) is over its credit limit, the most the store may owe the platform.
     * The limit is kept as a negative balance floor (-100000 = up to 100 000 UZS of debt), so its absolute value
     * counts, and a debt equal to it is still allowed: with a limit of 0 a debt-free store sells, any debt blocks it.
     * Every refusal, block and unblock (CreateOrderAction, LedgerService, is_order_locked) uses this one rule.
     */
    public function exceedsCreditLimit(\App\Support\Money|string|int|float|null $debt = null): bool
    {
        return $this->commissionDebt(func_num_args() > 0 ? $debt : $this->debt_balance)
            ->isGreaterThan(\App\Support\Money::of($this->credit_limit)->abs());
    }

    /**
     * P4-21 (owner decision 28.10.2026): the part of a debt (the store's own debt_balance by default) the credit limit
     * counts: everything but the unpaid subscription invoices (subscription_debt), which never stop Mini App orders.
     * A store read without the subscription_debt column counts its whole debt, as before Billing v2.
     */
    public function commissionDebt(\App\Support\Money|string|int|float|null $debt = null): \App\Support\Money
    {
        $subscription = array_key_exists('subscription_debt', $this->attributes) ? ($this->attributes['subscription_debt'] ?? 0) : 0;

        return \App\Support\Money::of(func_num_args() > 0 ? $debt : $this->debt_balance)->minus($subscription);
    }

    /**
     * Whether a payment_settings key holds secret material (secret_key, api_key, password, token...).
     */
    public static function isSecretKey($key): bool
    {
        // Wave P: Paylov's API login (`username`) and webhook login (`callback_login`) are credentials too
        // (developer.paylov.uz/subscribe/authorization: "Keep all four credentials strictly confidential")
        return is_string($key) && preg_match('/secret|password|passwd|token|private|(^|_)key$|(^|_)(username|login)$/i', $key) === 1;
    }

    /**
     * Payment settings with every secret removed, at any depth.
     */
    public static function withoutSecrets(array $settings): array
    {
        foreach ($settings as $key => $value) {
            if (static::isSecretKey($key)) {
                unset($settings[$key]);
            } elseif (is_array($value)) {
                $settings[$key] = static::withoutSecrets($value);
            }
        }

        return $settings;
    }

    /**
     * Payment providers: each has a section in payment_settings ({enabled, merchant credentials...}).
     */
    public const PAYMENT_PROVIDERS = ['cash', 'click', 'payme', 'uzum', 'paynet', 'paylov'];

    /**
     * Older rows (the first creation wizard) hold a provider as a bare boolean (`cash: true`), which every reader takes
     * as {enabled: true}; forms and saves work on that section form instead.
     */
    public static function normalizePaymentSettings(array $settings): array
    {
        foreach (self::PAYMENT_PROVIDERS as $provider) {
            if (isset($settings[$provider]) && !is_array($settings[$provider])) {
                $settings[$provider] = ['enabled' => (bool) $settings[$provider]];
            }
        }

        return $settings;
    }

    /**
     * Payment settings as the panel forms edit them: a switch that is missing gets what checkout makes of a missing
     * key (cash, delivery and pickup on; online methods off), so saving a form never turns anything off by itself.
     */
    public static function paymentSettingsForForm(array $settings): array
    {
        $settings = static::normalizePaymentSettings($settings);

        foreach (self::PAYMENT_PROVIDERS as $provider) {
            if (!is_array($settings[$provider] ?? null)) {
                $settings[$provider] = ['enabled' => $provider === 'cash'];
            }
        }

        $settings['delivery_enabled'] ??= true;
        $settings['pickup_enabled'] ??= true;

        return $settings;
    }

    /**
     * Settings a new store starts with: every provider as a section (one not offered yet stays off), delivery and pickup on.
     *
     * @param list<string> $enabledMethods
     */
    public static function initialPaymentSettings(array $enabledMethods): array
    {
        $settings = [];
        foreach (self::PAYMENT_PROVIDERS as $provider) {
            // Not isPaymentMethodAvailable(): a provider the team switched off for a while still starts on
            $settings[$provider] = ['enabled' => in_array($provider, $enabledMethods, true) && static::isPaymentMethodIntegrated($provider)];
        }

        return $settings + ['delivery_enabled' => true, 'pickup_enabled' => true];
    }

    /**
     * Payment methods not offered now: not integrated yet (config orders.unavailable_payment_methods) or, P4-32, a
     * platform provider the team switched off (payment_providers.is_active, PaymentProviderSwitch). Checkout refuses
     * them and clients see them switched off, whatever a store saved for them (which is kept).
     *
     * @return list<string>
     */
    public static function unavailablePaymentMethods(): array
    {
        $switch = app(\App\Services\Payment\PaymentProviderSwitch::class);
        $off = array_filter(self::PAYMENT_PROVIDERS, fn (string $method) => static::isPaymentMethodIntegrated($method) && !$switch->isActive($method));

        return array_values(array_unique([...(array) config('orders.unavailable_payment_methods', []), ...$off]));
    }

    public static function isPaymentMethodAvailable(string $method): bool
    {
        return !in_array($method, static::unavailablePaymentMethods(), true);
    }

    /**
     * Whether the platform can process the method at all (it has a webhook), whatever the team's switch says.
     */
    public static function isPaymentMethodIntegrated(string $method): bool
    {
        return !in_array($method, (array) config('orders.unavailable_payment_methods', []), true);
    }

    /**
     * Why a method is not offered: `not_integrated`, `switched_off` (the team's switch), null when it is.
     */
    public static function paymentMethodUnavailableReason(string $method): ?string
    {
        if (!static::isPaymentMethodIntegrated($method)) {
            return 'not_integrated';
        }

        return static::isPaymentMethodAvailable($method) ? null : 'switched_off';
    }

    /**
     * Serialized stores (API responses, relations) never carry payment secrets, and show methods not offered yet as
     * {enabled: false, available: false}; internal reads are unaffected.
     */
    public function toArray()
    {
        $array = array_diff_key(parent::toArray(), array_flip(self::INTERNAL_ATTRIBUTES));

        if (array_key_exists('payment_settings', $array)) {
            $settings = is_array($array['payment_settings']) ? static::withoutSecrets($array['payment_settings']) : [];

            foreach (static::unavailablePaymentMethods() as $method) {
                $settings[$method] = ['enabled' => false, 'available' => false];
            }

            // Wave P: Paylov is offered only once its payments can be confirmed (every key of the account it would be
            // paid into), never shown and then refused like an unconfigured Click / Payme
            if (isset($settings['paylov']) && ($settings['paylov']['available'] ?? true) !== false && !$this->paylovConfigured()) {
                $settings['paylov'] = ['enabled' => false, 'available' => false];
            }

            $array['payment_settings'] = $settings;
        }

        return $array;
    }

    /**
     * Wave P: whether a Paylov order of this store can be paid and confirmed: its own account complete (and "o'z hisobi"),
     * or every platform key set (PaymentLinkService::LINK_CREDENTIALS, the control centre or .env).
     */
    public function paylovConfigured(): bool
    {
        // A store read without the column (the marketplace's card select) cannot collect into its own account
        if (array_key_exists('payment_account_type', $this->attributes) && $this->collectsOwnPayments('paylov')) {
            return true;
        }

        return \App\Services\Order\PaymentLinkService::missingPlatformIds('paylov') === [];
    }

    /**
     * Merchant credentials a store needs to collect a provider's online payments into its own account:
     * the ids its payment URL uses and the key its webhooks are verified with.
     */
    public const OWN_MERCHANT_CREDENTIALS = [
        'click' => ['service_id', 'merchant_id', 'secret_key'],
        'payme' => ['merchant_id', 'secret_key'],
        'uzum' => ['merchant_id', 'secret_key'],
        'paynet' => ['merchant_id', 'secret_key'],
        // Wave P: the link's merchant id, the API keys that confirm and refund each payment, the webhook's Basic Auth
        'paylov' => \App\Services\Payment\Paylov\PaylovAccount::KEYS,
    ];

    /**
     * Whether this store's online payments via $provider go to its own merchant account; otherwise the platform collects them.
     */
    public function collectsOwnPayments(string $provider): bool
    {
        $config = $this->payment_settings[$provider] ?? null;

        if ($this->payment_account_type !== 'own_account' || !is_array($config) || !isset(self::OWN_MERCHANT_CREDENTIALS[$provider])) {
            return false;
        }

        foreach (self::OWN_MERCHANT_CREDENTIALS[$provider] as $credential) {
            if (blank($config[$credential] ?? null)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Merge incoming payment settings into the stored ones: keys a writer leaves out (e.g. form sections that were
     * hidden) keep their stored value, nested sections merge the same way, lists are replaced whole, and a secret
     * is only replaced by a new non-empty value (clients only ever see secrets removed).
     */
    protected static function mergeSettings(array $stored, array $incoming): array
    {
        foreach ($stored as $key => $value) {
            if (!array_key_exists($key, $incoming)) {
                $incoming[$key] = $value;
            } elseif (static::isSecretKey($key)) {
                $new = $incoming[$key];
                if (filled($value) && ($new === null || (is_string($new) && preg_match('/^[\s*•]*$/u', $new)))) {
                    $incoming[$key] = $value;
                }
            } elseif (is_array($value) && !array_is_list($value) && is_array($incoming[$key])
                && ($incoming[$key] === [] || !array_is_list($incoming[$key]))) {
                $incoming[$key] = static::mergeSettings($value, $incoming[$key]);
            }
        }

        return $incoming;
    }

    public function getMinOrderAttribute(): float
    {
        return (float) ($this->min_order_amount ?? 0);
    }

    public function getDeliveryFeeAttribute(): float
    {
        return (float) ($this->payment_settings['delivery_fee'] ?? 0);
    }

    /**
     * Who changes the status and why, for the StoreStatusLog row the next save writes (see booted()); not an attribute.
     *
     * @var array{admin_id: int|null, comment: string}|null
     */
    public ?array $statusLogContext = null;

    /**
     * Name the member and the reason of the status change the next save() makes; without it the change is logged as "system".
     */
    public function logStatusChangeAs(?User $member, string $comment): static
    {
        $this->statusLogContext = ['admin_id' => $member?->id, 'comment' => mb_substr(trim($comment), 0, 1000)];

        return $this;
    }

    protected static function booted()
    {
        // P1-34: a deleted store's subscription is closed once its ended months are billed (docs/BILLING.md); if this
        // fails, the daily billing run closes it the same way
        static::softDeleted(function (Store $store) {
            try {
                $actor = auth()->user();
                app(\App\Services\Finance\SubscriptionService::class)->closeForDeletedStore($store, $actor instanceof User ? $actor : null);
            } catch (\Throwable $e) {
                report($e);
            }
        });

        // Review W3 C#3: every status change is logged here, in one place, whoever makes it (StoreActions, LedgerService,
        // AdjustmentService, NettingService, PlanMigration...); the Ko'rsatkichlar history (StoreActivity) is rebuilt from
        // these rows. The member and reason come from logStatusChangeAs(), else the change is "system".
        // T3 step 4: a store switched off, on, deleted or restored takes effect on its campaign links at once (their
        // 60-second cache entries are forgotten once the change is committed)
        static::updated(function (Store $store) {
            if ($store->wasChanged('is_active') || $store->wasChanged('deleted_at')) {
                \App\Services\Admin\Marketing\Campaigns::forgetStore((int) $store->id);
            }
        });
        static::deleted(fn (Store $store) => \App\Services\Admin\Marketing\Campaigns::forgetStore((int) $store->id));

        static::updated(function (Store $store) {
            $context = $store->statusLogContext;
            $store->statusLogContext = null;

            // Plan step 5: the availability journal (the owner's switch, and the status / is_active flips whoever
            // makes them). Never throws and never fails this save (AvailabilityJournal::record)
            \App\Domain\Stores\AvailabilityJournal::storeUpdated($store, $context);

            if (!$store->wasChanged('status')) {
                return;
            }

            $from = $store->getOriginal('status');

            StoreStatusLog::create([
                'store_id' => $store->id,
                'from_status' => $from instanceof \BackedEnum ? $from->value : $from,
                'to_status' => $store->status->value,
                'admin_id' => $context['admin_id'] ?? null,
                'comment' => $context['comment'] ?? 'system',
            ]);
        });

        // Plan step 5: where the store's availability journal starts
        static::created(fn (Store $store) => \App\Domain\Stores\AvailabilityJournal::storeCreated($store));

        static::creating(function ($store) {
            if (empty($store->slug)) {
                $store->slug = \Illuminate\Support\Str::slug($store->name) . '-' . uniqid();
            }
        });

        static::saving(function ($store) {
            // Both sides in section form, so a legacy `cash: true` merges with what a form sends for cash
            if ($store->exists && $store->isDirty('payment_settings')) {
                $store->payment_settings = static::mergeSettings(
                    static::normalizePaymentSettings($store->getOriginal('payment_settings') ?? []),
                    static::normalizePaymentSettings($store->payment_settings ?? [])
                );
            } elseif (!$store->exists && is_array($store->payment_settings)) {
                $store->payment_settings = static::normalizePaymentSettings($store->payment_settings);
            }

            // Owner decision 1: never the platform's own provider credentials as the store's (every write path: this
            // hook; a value already stored and not submitted again is not judged here, payments:own-credentials-check)
            if (!$store->exists || $store->isDirty('payment_settings')) {
                \App\Services\Payment\PlatformCredentialGuard::assertNone(
                    $store->exists ? static::normalizePaymentSettings($store->getOriginal('payment_settings') ?? []) : [],
                    is_array($store->payment_settings) ? $store->payment_settings : [],
                    $store->exists ? (int) $store->id : null,
                );
            }

            // Two-way sync: JSON payment_settings.working_hours <-> open_time/close_time columns
            
            // 1. JSON -> Columns
            if (isset($store->payment_settings['working_hours'])) {
                $hours = $store->payment_settings['working_hours'];
                if (!empty($hours['open'])) {
                    $open = $hours['open'];
                    if (strlen($open) === 5) {
                        $open .= ':00';
                    }
                    $store->open_time = $open;
                }
                if (!empty($hours['close'])) {
                    $close = $hours['close'];
                    if (strlen($close) === 5) {
                        $close .= ':00';
                    }
                    $store->close_time = $close;
                }
            }
            
            // 2. Columns -> JSON (only if columns are changed)
            if ($store->isDirty(['open_time', 'close_time'])) {
                $settings = $store->payment_settings ?? [];
                if (!isset($settings['working_hours'])) {
                    $settings['working_hours'] = [];
                }
                if ($store->open_time) {
                    $settings['working_hours']['open'] = substr($store->open_time, 0, 5);
                }
                if ($store->close_time) {
                    $settings['working_hours']['close'] = substr($store->close_time, 0, 5);
                }
                $store->payment_settings = $settings;
            }

            // Security review F6: the cashbox key's digest follows every save of the settings (PaymeCashbox), so a
            // Payme call finds its store through an index instead of decrypting every store's settings
            if (array_key_exists('payment_settings', $store->getAttributes())
                && (!$store->exists || $store->isDirty('payment_settings') || $store->getAttribute('payme_key_digest') === null)) {
                $store->payme_key_digest = \App\Services\Payment\PaymeCashbox::digestOf($store->payment_settings);
            }

            // 3. Sync payment_settings JSON to columns for query compatibility
            $settings = $store->payment_settings ?? [];
            $store->accept_cash = (bool) ($settings['cash']['enabled'] ?? ($settings['cash'] ?? true));
            $store->accept_click = (bool) ($settings['click']['enabled'] ?? ($settings['click'] ?? false));
            $store->accept_payme = (bool) ($settings['payme']['enabled'] ?? ($settings['payme'] ?? false));
        });
    }

    public function getIsOpenAttribute($value): bool
    {
        if (!$value) {
            return false;
        }
        // Phase 8 (H2): only where the customer's lists ask for it (WorkingBranches::mark): is one of its branches open?
        if (\App\Domain\Marketplace\WorkingBranches::of($this) !== null) {
            return \App\Domain\Marketplace\StoreSchedule::isOpen(\App\Domain\Marketplace\StoreSchedule::of($this));
        }

        $openTime = $this->open_time ?? null;
        $closeTime = $this->close_time ?? null;

        if ($openTime && $closeTime) {
            // Normalize formatting
            if (strlen($openTime) === 5) $openTime .= ':00';
            if (strlen($closeTime) === 5) $closeTime .= ':00';

            // 24/7 open: if open time equals close time (e.g. 00:00:00 and 00:00:00)
            if ($openTime === $closeTime) {
                return true;
            }

            $now = now()->setTimezone(\App\Support\StoreTimezone::of($this))->format('H:i:s');

            if ($closeTime > $openTime) {
                // Standard hours: e.g. 09:00:00 to 22:00:00
                if ($now < $openTime || $now > $closeTime) {
                    return false;
                }
            } else {
                // Overnight hours: e.g. 18:00:00 to 02:00:00 (next day)
                if ($now < $openTime && $now > $closeTime) {
                    return false;
                }
            }
        }

        return true;
    }

    public function getLogoUrlAttribute(): ?string
    {
        if (!$this->logo) return null;
        if (filter_var($this->logo, FILTER_VALIDATE_URL)) return $this->logo;
        return asset('storage/' . $this->logo);
    }

    public function getBannerUrlAttribute(): ?string
    {
        if (!$this->banner) return null;
        if (filter_var($this->banner, FILTER_VALIDATE_URL)) return $this->banner;
        return asset('storage/' . $this->banner);
    }

    protected function casts(): array
    {
        return [
            // Go-live review: a restaurant's own Click / Payme keys are encrypted at rest (APP_KEY), as the platform's
            // (payment_providers.credentials); migration 2026_12_01_100000. Not queryable as JSON in SQL any more.
            'payment_settings' => 'encrypted:array',
            'status' => \App\Enums\StoreStatus::class,
            'debt_balance' => 'decimal:2',
            'wallet_balance' => 'decimal:2',
            'credit_limit' => 'decimal:2',
            'min_payout_reserve' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
            'fiscal_settings' => 'array', // P3-11
            // P4-21
            'subscription_debt' => 'decimal:2',
            'commission_overrides' => 'array',
            'delivery_courier' => \App\Enums\CourierType::class,
            'pos_sync_enforce_signatures' => 'boolean', // wave M5 S3 (App\Domain\Pos\Sync\SignaturePolicy)
        ];
    }
    
    public function getActivePaymentMethodsAttribute(): array
    {
        $settings = $this->payment_settings ?? [];
        $active = [];
        
        // Fallback for old data structure
        if (isset($settings['allowed_methods']) && is_array($settings['allowed_methods'])) {
            return array_values(array_filter($settings['allowed_methods'], fn ($method) => static::isPaymentMethodAvailable((string) $method)));
        }
        
        foreach (self::PAYMENT_PROVIDERS as $provider) {
            if (!static::isPaymentMethodAvailable($provider)) {
                continue;
            }

            $isEnabled = false;
            if (isset($settings[$provider])) {
                if (is_array($settings[$provider])) {
                    $isEnabled = $settings[$provider]['enabled'] ?? false;
                } else {
                    $isEnabled = (bool) $settings[$provider];
                }
            }
            // Wave P: Paylov only once it can be confirmed (paylovConfigured)
            if ($isEnabled && ($provider !== 'paylov' || $this->paylovConfigured())) {
                $active[] = $provider;
            }
        }
        return $active;
    }

    public function setActivePaymentMethodsAttribute(?array $methods): void
    {
        $methods = $methods ?? [];
        $currentSettings = $this->payment_settings ?? [];
        
        foreach (self::PAYMENT_PROVIDERS as $provider) {
            if (!static::isPaymentMethodAvailable($provider)) {
                continue; // what the store saved for a method not offered yet is kept
            }

            if (!isset($currentSettings[$provider]) || !is_array($currentSettings[$provider])) {
                // If it was a boolean, convert/wrap it into an array
                $oldValue = $currentSettings[$provider] ?? false;
                $currentSettings[$provider] = is_bool($oldValue) ? ['enabled' => $oldValue] : [];
            }
            $currentSettings[$provider]['enabled'] = in_array($provider, $methods);
        }
        
        $this->payment_settings = $currentSettings; // through the encrypted cast
    }
    
    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
    
    /**
     * @return HasMany<Product, $this>
     */
    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }
    
    /**
     * @return HasMany<Branch, $this>
     */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }
    
    /**
     * @return HasMany<Order, $this>
     */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * @return HasMany<PayoutRequest, $this>
     */
    public function payoutRequests(): HasMany
    {
        return $this->hasMany(PayoutRequest::class);
    }

    /**
     * @return HasMany<StoreWalletTransaction, $this>
     */
    public function walletTransactions(): HasMany
    {
        return $this->hasMany(StoreWalletTransaction::class);
    }

    /**
     * @return HasMany<StoreRating, $this>
     */
    public function ratings(): HasMany
    {
        return $this->hasMany(StoreRating::class);
    }

    // --- P1-23: tariffs and subscription billing (docs/BILLING.md) ---

    /**
     * The commission percentage of this store's own-delivery online orders (P4-21: App\Services\Finance\Billing\
     * CommissionPolicy, by channel). Kept for the screens that show one rate (GET /owner/finance, /owner/subscription):
     * a legacy flat rate or plan rate when the store has one, else its own-delivery rate. CreateOrderAction snapshots
     * the order's own channel rate and the ledger charges that snapshot.
     *
     * @return numeric-string
     */
    public function commissionRate(): string
    {
        return app(\App\Services\Finance\Billing\CommissionPolicy::class)->rateFor($this, \App\Enums\CommissionChannel::OWN_DELIVERY);
    }

    /**
     * Every subscription the store has had, the current one included.
     *
     * @return HasMany<StoreSubscription, $this>
     */
    public function subscriptions(): HasMany
    {
        return $this->hasMany(StoreSubscription::class);
    }

    /**
     * @return HasMany<SubscriptionInvoice, $this>
     */
    public function subscriptionInvoices(): HasMany
    {
        return $this->hasMany(SubscriptionInvoice::class);
    }

    // --- end P1-23 ---
}
