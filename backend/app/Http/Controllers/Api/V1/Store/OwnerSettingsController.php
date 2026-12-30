<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\IgnoreParam;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use App\Traits\ApiResponse;
use App\Domain\Delivery\SelfDelivery;
use App\Domain\Fleet\FleetDelivery;
use App\Models\Store;
use App\Enums\UserRole;
use App\Enums\StoreStatus;
use App\Rules\WholeSom;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

#[Group('Owner: settings', "Do'kon sozlamalari va fayl yuklash (ega).")]
class OwnerSettingsController extends Controller
{
    use ApiResponse;

    /** A payment provider as the owner sees it: secrets never, only whether one is set (has_secret_key...). */
    private const PROVIDER_OUT = 'array{enabled?: bool, merchant_id?: string|null, service_id?: string|null, available?: bool, unavailable_reason?: \'not_integrated\'|\'switched_off\', has_secret_key?: bool}';

    /** Wave P: Paylov as the owner sees it (its seven keys: PaylovAccount::KEYS), the secrets as has_* flags only */
    private const PAYLOV_OUT = 'array{enabled?: bool, merchant_id?: string|null, available?: bool, unavailable_reason?: \'not_integrated\'|\'switched_off\', has_consumer_key?: bool, has_consumer_secret?: bool, has_username?: bool, has_password?: bool, has_callback_login?: bool, has_callback_password?: bool}';

    /** The store's payment_settings JSON as GET /owner/settings sends it (a legacy provider may be a bare boolean). */
    private const SETTINGS_OUT = 'array{cash?: bool|' . self::PROVIDER_OUT . ', click?: bool|' . self::PROVIDER_OUT . ', payme?: bool|' . self::PROVIDER_OUT . ', uzum?: bool|' . self::PROVIDER_OUT . ', paynet?: bool|' . self::PROVIDER_OUT . ', paylov?: bool|' . self::PAYLOV_OUT . ', delivery_fee?: float|int|string, delivery_enabled?: bool, delivery_by?: \'store\'|\'rizqim\'|\'none\', delivery_by_options?: list<string>, pickup_enabled?: bool, working_hours?: array{open?: string|null, close?: string|null}, allowed_methods?: list<string>}';

    /** A provider in POST /owner/settings: `enabled`; with an own merchant account its credentials (a blank or masked secret keeps the stored one). */
    private const PROVIDER_IN = 'array{enabled?: bool, merchant_id?: string|null, service_id?: string|null, secret_key?: string|null}';

    /** Wave P: Paylov in POST /owner/settings: `enabled`; with an own merchant account its seven keys */
    private const PAYLOV_IN = 'array{enabled?: bool, merchant_id?: string|null, consumer_key?: string|null, consumer_secret?: string|null, username?: string|null, password?: string|null, callback_login?: string|null, callback_password?: string|null}';

    /** Review 2 (L4): the shortest webhook (callback) password an owner may set for its own Paylov account */
    private const PAYLOV_CALLBACK_PASSWORD_MIN = 16;

    /** Review: refusals of a platform credential a store may get per window (a guess oracle otherwise) */
    public const PLATFORM_CREDENTIAL_REFUSALS = 5;

    public const PLATFORM_CREDENTIAL_WINDOW_SECONDS = 86400;

    public const PLATFORM_CREDENTIAL_LIMITED = 'platform_credential_limited';

    /** Review: an identifier goes into a checkout link as it is (PaymentProviderSwitch): none of these in it */
    private const IDENTIFIER_FORBIDDEN = '/[\s\p{Z}\p{C}&;=?#\/]/u';

    /** Wave P: the own-account keys an owner may save per provider (Paylov's: PaylovAccount::KEYS) */
    private const OWN_FIELDS = ['merchant_id', 'service_id', 'secret_key'];


    /**
     * Get store settings.
     *
     * A provider not offered now is `{enabled: false, available: false, unavailable_reason}`: `not_integrated` (Uzum,
     * Paynet) or, P4-32, `switched_off` (the RIZQIM team switched it off for a while). `telegram.group_link`: the bot
     * link that routes the store's orders and notices to a Telegram group (null while the bot has no username);
     * `group_linked`: whether a group is linked.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{id: int, name: string, timezone: string, logo: string|null, logo_url: string|null, banner: string|null, banner_url: string|null, description: string|null, phone: string|null, address: string|null, location_url: string|null, is_open: bool, min_order_amount: float, payment_settings: ' . self::SETTINGS_OUT . ', payment_account_type: \'own_account\'|\'platform_account\', status: StoreStatus, is_order_locked: bool, allowed_methods: list<string>, tin: string|null, tax_regime: \'vat\'|\'vat_simplified\'|\'turnover\'|null, legal_name: string|null, legal_address: string|null, complaint_contact: string|null, return_policy: string|null, default_return_policy: string, telegram: array{group_link: string|null, group_linked: bool}, fiscal_settings: array{enabled: bool, driver: string, active_driver: string, charges: array<string, ' . \App\Http\Controllers\Api\V1\Fiscal\FiscalSettingsController::CHARGE . '>, sandbox: array{latency_ms: int, fail_attempts: int, failure_rate: int, reject: bool}, deposit_refund_receipt: bool|null, retained_deposit_receipt: bool|null}}}')]
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== UserRole::OWNER) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $store = $user->store;

        if (!$store) {
            return $this->error('Do\'kon topilmadi.', [], 404);
        }

        $paymentSettings = $this->settingsForOwner($store->payment_settings ?? []);
        if (SelfDelivery::on((int) $store->id)) {
            $paymentSettings['delivery_by'] = SelfDelivery::deliveryBy($store);
            $fleet = app(FleetDelivery::class);
            if ($fleet->isOfferedTo($store)) {
                $paymentSettings['delivery_by'] = $fleet->deliveryBy($store);
                $paymentSettings['delivery_by_options'] = ['store', FleetDelivery::RIZQIM, 'none'];
            }
        }
        // P4-32: `unavailable_reason` tells "not integrated yet" from "switched off by the RIZQIM team for a while"
        foreach (Store::unavailablePaymentMethods() as $method) {
            $paymentSettings[$method] = ['enabled' => false, 'available' => false, 'unavailable_reason' => Store::paymentMethodUnavailableReason($method) ?? 'not_integrated'];
        }

        return $this->success([
            'id' => $store->id,
            'name' => $store->name,
            'timezone' => $store->timezone ?: 'Asia/Tashkent', // P2-12: reports and branch hours use it
            'logo' => $store->logo,
            'logo_url' => $store->logo_url,
            'banner' => $store->banner,
            'banner_url' => $store->banner_url,
            'description' => $store->description,
            'phone' => $store->phone,
            'address' => $store->address,
            'location_url' => $store->location_url,
            'is_open' => (bool) $store->is_open,
            'min_order_amount' => (float) $store->min_order_amount,
            'payment_settings' => $paymentSettings,
            'payment_account_type' => $store->payment_account_type,
            'status' => $store->status->value ?? $store->status,
            'is_order_locked' => $store->is_order_locked,
            'allowed_methods' => array_values(array_filter(
                (array) ($store->payment_settings['allowed_methods'] ?? ['cash', 'click', 'payme', 'uzum', 'paynet', 'paylov']),
                fn ($method) => Store::isPaymentMethodAvailable((string) $method)
            )),
            // P3-11: the store as a taxpayer and its fiscal settings (also GET /owner/fiscal/settings)
            'tin' => $store->tin,
            'tax_regime' => $store->tax_regime,
            // Wave P (receipts): the seller's details customers see. The legal name is RIZQIM's to set (checked when the
            // store was admitted): shown, not editable here
            'legal_name' => $store->legal_name,
            'legal_address' => $store->legal_address,
            'complaint_contact' => $store->complaint_contact,
            // Wave Q1 (e-commerce law art. 16): the store's own return and refund conditions (null: customers see the
            // platform's default text, sent here so the panel can show what that is)
            'return_policy' => $store->return_policy,
            'default_return_policy' => \App\Domain\Receipts\SellerDetails::defaultReturnPolicy(),
            // P4-32 (was the old store panel's Telegram tab): the bot link that routes the store's orders and notices to a
            // Telegram group; the owner or a store-wide manager opens it in the group (TelegramMessageHandler)
            'telegram' => [
                'group_link' => filled(config('services.telegram.bot_username'))
                    ? 'https://t.me/' . config('services.telegram.bot_username') . '?start=store_' . $store->uuid
                    : null,
                'group_linked' => filled($store->telegram_admin_chat_id),
            ],
            'fiscal_settings' => \App\Domain\Fiscal\FiscalSettings::of($store)->toArray(),
        ]);
    }

    /**
     * Update store settings.
     *
     * `payment_settings` is an object (not a list): the delivery fee and switches, working hours and one entry per
     * provider. A provider that cannot be enabled yet (uzum, paynet) is a 422 on `payment_settings`. Wave P: with an own
     * merchant account, `paylov` takes merchant_id, consumer_key, consumer_secret, username, password, callback_login and
     * callback_password (every one of them, or Paylov orders are paid to the platform); none of them is ever sent back
     * (has_consumer_secret...).
     *
     * Delivery stage 1, in a store with `self_delivery`: `payment_settings.delivery_by` (`store` | `none`), who carries the
     * orders: the same switch as `delivery_enabled`, which both answers keep. `rizqim` (RIZQIM's
     * couriers, at RIZQIM's prices) only where `delivery_by_options` offers it; a 422 elsewhere.
     *
     * Owner decision 1: an own-account credential equal to the platform's own one for that provider (Payme merchant_id /
     * secret_key, Click service_id / merchant_id / secret_key, Paylov merchant_id / consumer_key / consumer_secret /
     * password / callback_password; never a login alone) is a 422 with `code` and `data.reason` `platform_credential`
     * and `data.fields` (the refused field names, never a value); nothing is saved. Identifiers are compared without
     * spaces or invisible characters, case-insensitively, a number without its leading zeros. Only a value sent now is
     * judged: one already stored and not sent again never blocks a save (App\Services\Payment\PlatformCredentialGuard,
     * run by the Store model on every write). After 5 such refusals in 24 hours a save that changes a credential is a
     * 429 `platform_credential_limited` (`data.retry_after` seconds) until the window passes; one that changes none is not
     * limited. A new merchant_id / service_id / consumer_key with whitespace, a control or invisible character or any of
     * & ; = ? # / is a 422 on that field.
     *
     * P3-11: optional `tin` (9 digits), `tax_regime` (vat | vat_simplified | turnover) and `fiscal_settings`, as
     * PUT /owner/fiscal/settings takes them; left out = kept.
     *
     * Wave P (receipts): optional `legal_address` and `complaint_contact` (the seller's details customers see; left out =
     * kept, empty = cleared); a change is written to the audit log (`store.seller_details_updated`). `legal_name` is
     * not taken here.
     *
     * Wave Q1 (e-commerce law O'RQ-1173 art. 16): optional `return_policy`, the store's own return and refund conditions
     * (up to 2000 characters; left out = kept, empty = cleared, and customers then see the platform's default text);
     * audited with the other seller details (`store.seller_details_updated`).
     */
    // The nested rules below describe the object (BodyParameter); left in, Scramble would fold them into a list
    #[IgnoreParam('payment_settings.delivery_fee')]
    #[IgnoreParam('payment_settings.delivery_enabled')]
    #[IgnoreParam('payment_settings.delivery_by')]
    #[IgnoreParam('payment_settings.pickup_enabled')]
    #[IgnoreParam('payment_settings.working_hours')]
    #[IgnoreParam('payment_settings.working_hours.open')]
    #[IgnoreParam('payment_settings.working_hours.close')]
    #[IgnoreParam('payment_settings.*.merchant_id')]
    #[IgnoreParam('payment_settings.*.service_id')]
    #[IgnoreParam('payment_settings.*.secret_key')]
    #[IgnoreParam('payment_settings.*.consumer_key')]
    #[IgnoreParam('payment_settings.*.consumer_secret')]
    #[IgnoreParam('payment_settings.*.username')]
    #[IgnoreParam('payment_settings.*.password')]
    #[IgnoreParam('payment_settings.*.callback_login')]
    #[IgnoreParam('payment_settings.*.callback_password')]
    #[IgnoreParam('payment_settings.paylov.callback_password')]
    #[BodyParameter('legal_address', description: "Wave P: yuridik manzil (mijozga \"Sotuvchi\" blokida ko'rinadi), ko'pi bilan 500 belgi.", required: false, type: 'string|null')]
    #[BodyParameter('complaint_contact', description: "Wave P: shikoyat uchun aloqa (telefon yoki Telegram), ko'pi bilan 255 belgi.", required: false, type: 'string|null')]
    #[BodyParameter('return_policy', description: "Wave Q1: qaytarish va pulni qaytarish shartlari (mijozga \"Sotuvchi haqida\" blokida ko'rinadi), ko'pi bilan 2000 belgi; bo'sh bo'lsa platformaning namunaviy matni ko'rsatiladi.", required: false, type: 'string|null')]
    #[BodyParameter('tin', description: "P3-11: STIR, 9 ta raqam.", required: false, type: 'string|null')]
    #[BodyParameter('tax_regime', description: 'P3-11: vat | vat_simplified | turnover.', required: false, type: "'vat'|'vat_simplified'|'turnover'|null")]
    #[BodyParameter('fiscal_settings', description: 'P3-11: fiskal sozlamalar (PUT /owner/fiscal/settings kabi).', required: false, infer: false, type: 'array{enabled?: bool, driver?: string|null, charges?: array<string, array{name?: string|null, mxik?: string|null, package_code?: string|null, unit?: string|null}>, sandbox?: array{latency_ms?: int, fail_attempts?: int, failure_rate?: int, reject?: bool}, deposit_refund_receipt?: bool|null, retained_deposit_receipt?: bool|null}')]
    #[BodyParameter('payment_settings', description: "To'lov va yetkazish sozlamalari (obyekt). Paylov callback_password (o'z hisobi): kamida 16 belgi.", required: true, infer: false, type: 'array{delivery_fee?: float|null, delivery_enabled?: bool|null, delivery_by?: \'store\'|\'rizqim\'|\'none\'|null, pickup_enabled?: bool|null, working_hours?: array{open?: string|null, close?: string|null}|null, cash?: ' . self::PROVIDER_IN . ', click?: ' . self::PROVIDER_IN . ', payme?: ' . self::PROVIDER_IN . ', uzum?: ' . self::PROVIDER_IN . ', paynet?: ' . self::PROVIDER_IN . ', paylov?: ' . self::PAYLOV_IN . '}')]
    public function update(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->role !== UserRole::OWNER) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $store = $user->store;

        if (!$store) {
            return $this->error('Do\'kon topilmadi.', [], 404);
        }

        // Review: an own-account identifier (merchant_id, service_id, consumer_key) goes into the checkout link as it is
        // (PaymentProviderSwitch joins it into the query): no whitespace, control or invisible character, none of
        // & ; = ? # /. No provider-specific format is imposed. Only a value sent now is judged: the one already stored,
        // sent back unchanged, never blocks a save (nor does one a platform-account store sends, which is not saved).
        // (as stored: never what an earlier refused save left on this instance)
        $storedSettings = Store::normalizePaymentSettings($store->getOriginal('payment_settings') ?? []);
        $identifier = function (string $attribute, mixed $value, \Closure $fail) use ($store, $storedSettings) {
            if (!is_string($value) || $store->payment_account_type !== 'own_account') {
                return;
            }
            $stored = data_get($storedSettings, substr($attribute, strlen('payment_settings.')));
            if (is_string($stored) && trim($stored) === trim($value)) {
                return;
            }
            if (preg_match(self::IDENTIFIER_FORBIDDEN, trim($value)) === 1) {
                $fail("Bu identifikatorda bo'sh joy, ko'rinmas belgi yoki & ; = ? # / belgilari bo'lishi mumkin emas: uni kabinetingizdan aynan nusxalang.");
            }
        };

        // Audit S7: the logo and banner are shown to every customer, so they are what POST /owner/settings/upload
        // stored (its `path`, or its `url` on this server) or an https URL on a host the platform lists
        // (filesystems.store_image_hosts); never any URL typed in. The value already stored, sent back unchanged,
        // never blocks a save
        $carries = SelfDelivery::on((int) $store->id);
        $fleet = app(FleetDelivery::class);
        // Chosen before and sent back with the whole form: kept, also when the zone has closed since
        $byRizqim = $carries && ($fleet->isOn($store) || $fleet->isOfferedTo($store));
        $storeImage = function (string $attribute, mixed $value, \Closure $fail) use ($store) {
            if (!is_string($value) || $value === $store->getOriginal($attribute) || self::isStoreImage($value)) {
                return;
            }
            $fail("Rasmni ilova orqali yuklang: tashqi havola qabul qilinmaydi.");
        };

        $request->validate([
            // P2-12: the store's name and timezone (the panel's settings page edits them too); left out = kept
            'name' => 'sometimes|required|string|max:255',
            'timezone' => 'sometimes|required|string|timezone:all',
            'logo' => ['nullable', 'string', 'max:500', $storeImage],
            'banner' => ['nullable', 'string', 'max:500', $storeImage],
            'description' => 'nullable|string|max:1000',
            'phone' => 'nullable|string|max:255',
            'address' => 'nullable|string|max:500',
            'location_url' => 'nullable|string|max:1000',
            'is_open' => 'required|boolean',
            'min_order_amount' => 'nullable|numeric|min:0',
            // Wave P (receipts): the seller's details (SellerDetails)
            'legal_address' => 'nullable|string|max:500',
            'complaint_contact' => 'nullable|string|max:255',
            // Wave Q1: the store's own return and refund conditions (SellerDetails::forStorePage)
            'return_policy' => 'nullable|string|max:' . \App\Domain\Receipts\SellerDetails::RETURN_POLICY_MAX,
            'payment_settings' => 'required|array',
            // Whole so'm; the panel and the Mini App send the whole form, so the stored fee sent back passes
            'payment_settings.delivery_fee' => ['nullable', 'numeric', 'min:0', new WholeSom($storedSettings['delivery_fee'] ?? null)],
            'payment_settings.delivery_enabled' => 'nullable|boolean',
            // Delivery stage 1: only where the store has it (`self_delivery`); elsewhere an unknown key, as before
            ...($carries ? ['payment_settings.delivery_by' => ['nullable', Rule::in(['store', 'none', ...($byRizqim ? [FleetDelivery::RIZQIM] : [])])]] : []),
            'payment_settings.pickup_enabled' => 'nullable|boolean',
            'payment_settings.working_hours' => 'nullable|array',
            'payment_settings.working_hours.open' => 'nullable|string',
            'payment_settings.working_hours.close' => 'nullable|string',
            'payment_settings.*.merchant_id' => ['nullable', 'string', 'max:255', $identifier],
            'payment_settings.*.service_id' => ['nullable', 'string', 'max:255', $identifier],
            'payment_settings.*.secret_key' => 'nullable|string|max:255',
            // Wave P: Paylov's own-account keys
            'payment_settings.*.consumer_key' => ['nullable', 'string', 'max:255', $identifier],
            'payment_settings.*.consumer_secret' => 'nullable|string|max:255',
            'payment_settings.*.username' => 'nullable|string|max:255',
            'payment_settings.*.password' => 'nullable|string|max:255',
            'payment_settings.*.callback_login' => 'nullable|string|max:255',
            'payment_settings.*.callback_password' => 'nullable|string|max:255',
            // Review 2 (L4): Paylov's webhook password is the only thing guarding the callbacks of the store's own
            // account: at least PAYLOV_CALLBACK_PASSWORD_MIN characters (a blank or masked value keeps the stored one)
            'payment_settings.paylov.callback_password' => [function (string $attribute, mixed $value, \Closure $fail) {
                if (is_string($value) && preg_match('/^[\s*•]*$/u', $value) !== 1 && mb_strlen(trim($value)) < self::PAYLOV_CALLBACK_PASSWORD_MIN) {
                    $fail("Paylov webhook paroli kamida " . self::PAYLOV_CALLBACK_PASSWORD_MIN . " belgidan iborat bo'lishi kerak.");
                }
            }],
        ], [
            'name.required' => "Do'kon nomini kiriting.",
            'payment_settings.delivery_by.in' => $request->input('payment_settings.delivery_by') === 'rizqim'
                ? "RIZQIM kuryerlari hali ishlamayapti: hozircha buni tanlab bo'lmaydi."
                : 'Yetkazishni kim qilishini tanlang.',
            'name.max' => "Do'kon nomi ko'pi bilan 255 belgi bo'lishi mumkin.",
            'timezone.required' => 'Vaqt mintaqasini kiriting.',
            'timezone.timezone' => "Vaqt mintaqasi noto'g'ri (masalan Asia/Tashkent).",
            'legal_address.max' => "Yuridik manzil ko'pi bilan 500 belgi bo'lishi mumkin.",
            'complaint_contact.max' => "Shikoyat uchun aloqa ko'pi bilan 255 belgi bo'lishi mumkin.",
            'return_policy.string' => "Qaytarish shartlari matn bo'lishi kerak.",
            'return_policy.max' => "Qaytarish shartlari ko'pi bilan " . \App\Domain\Receipts\SellerDetails::RETURN_POLICY_MAX . " belgi bo'lishi mumkin.",
        ]);

        // Wave P (receipts): only the fields sent; trimmed, an empty one cleared
        $sellerUpdate = [];
        foreach (['legal_address', 'complaint_contact', 'return_policy'] as $field) { // wave Q1: return_policy
            if ($request->exists($field)) {
                $value = trim((string) $request->input($field));
                $sellerUpdate[$field] = $value === '' ? null : $value;
            }
        }
        $sellerBefore = $store->only(array_keys($sellerUpdate));

        // P3-11: TIN, tax regime and fiscal settings (validated before anything is saved)
        $fiscalUpdate = \App\Domain\Fiscal\FiscalSettings::validatedUpdate($request->only(['tin', 'tax_regime', 'fiscal_settings']), $store);

        $currentSettings = $storedSettings;
        $newSettings = $request->payment_settings ?? [];

        foreach (Store::unavailablePaymentMethods() as $method) {
            $requested = $newSettings[$method] ?? null;
            if ((bool) (is_array($requested) ? ($requested['enabled'] ?? false) : $requested)) {
                throw ValidationException::withMessages([
                    'payment_settings' => Store::paymentMethodUnavailableReason($method) === 'switched_off'
                        ? ucfirst($method) . " orqali to'lovni RIZQIM vaqtincha o'chirgan, uni yoqib bo'lmaydi."
                        : ucfirst($method) . " orqali to'lov hozircha mavjud emas, uni yoqib bo'lmaydi.",
                ]);
            }
        }

        $currentSettings['delivery_fee'] = $newSettings['delivery_fee'] ?? ($currentSettings['delivery_fee'] ?? 0);
        $currentSettings['working_hours'] = $newSettings['working_hours'] ?? ($currentSettings['working_hours'] ?? []);

        // Whether checkout offers delivery / pickup (CreateOrderAction); a client that leaves a switch out keeps it
        foreach (['delivery_enabled', 'pickup_enabled'] as $switch) {
            if (isset($newSettings[$switch])) {
                $currentSettings[$switch] = (bool) $newSettings[$switch];
            }
        }

        // Delivery stage 1: `delivery_by` is the same switch in words. A client of before sends the whole form back, both of them:
        // the one that was changed counts
        $by = $carries ? ($newSettings['delivery_by'] ?? null) : null;
        $chosen = $store->delivery_by;
        if ($by !== null && $by !== $fleet->deliveryBy($store)) {
            $currentSettings['delivery_enabled'] = $by !== 'none';
            // "none" leaves the choice between the other two as it was
            $chosen = match ($by) {
                FleetDelivery::RIZQIM => FleetDelivery::RIZQIM,
                'store' => null,
                default => $chosen,
            };
        }

        foreach (['cash', 'click', 'payme', 'uzum', 'paynet', 'paylov'] as $provider) {
            // A method not offered yet keeps whatever the store saved for it
            if (isset($newSettings[$provider]) && Store::isPaymentMethodAvailable($provider)) {
                if (!isset($currentSettings[$provider]) || !is_array($currentSettings[$provider])) {
                    $currentSettings[$provider] = [];
                }
                $currentSettings[$provider]['enabled'] = (bool) ($newSettings[$provider]['enabled'] ?? false);

                // Own merchant credentials, as in the panel; a blank or masked secret keeps the stored one (see Store).
                if ($store->payment_account_type === 'own_account' && is_array($newSettings[$provider])) {
                    foreach ($provider === 'paylov' ? \App\Services\Payment\Paylov\PaylovAccount::KEYS : self::OWN_FIELDS as $field) {
                        if (array_key_exists($field, $newSettings[$provider])) {
                            $currentSettings[$provider][$field] = $newSettings[$provider][$field];
                        }
                    }
                }
            }
        }

        // Review: a store whose saves were refused as the platform's credential PLATFORM_CREDENTIAL_REFUSALS times in the
        // window changes no credential until it passes (429 platform_credential_limited); a save that changes none is
        // not limited. Counted per store (cache-backed RateLimiter), only on a refusal.
        $limiterKey = 'platform-credential-refusals:' . $store->id;
        $changesCredentials = \App\Services\Payment\PlatformCredentialGuard::changed($storedSettings, Store::normalizePaymentSettings($currentSettings)) !== [];
        if ($changesCredentials && \Illuminate\Support\Facades\RateLimiter::tooManyAttempts($limiterKey, self::PLATFORM_CREDENTIAL_REFUSALS)) {
            $retryAfter = max(1, \Illuminate\Support\Facades\RateLimiter::availableIn($limiterKey));

            return response()->json([
                'success' => false,
                'message' => "To'lov kalitlarini kiritishga urinishlar juda ko'p bo'ldi. To'lov kalitlarini " . (int) ceil($retryAfter / 3600) . " soatdan so'ng qayta o'zgartirishingiz mumkin; boshqa sozlamalarni hozir ham saqlash mumkin.",
                'code' => self::PLATFORM_CREDENTIAL_LIMITED,
                'data' => ['reason' => self::PLATFORM_CREDENTIAL_LIMITED, 'retry_after' => $retryAfter],
            ], 429, ['Retry-After' => (string) $retryAfter]);
        }

        try {
            $this->saveStore($store, $request, $currentSettings, $fiscalUpdate, $sellerUpdate, $chosen);
        } catch (\App\Services\Payment\PlatformCredentialException $e) {
            \Illuminate\Support\Facades\RateLimiter::hit($limiterKey, self::PLATFORM_CREDENTIAL_WINDOW_SECONDS);

            throw $e;
        }

        if ($sellerUpdate !== [] && $sellerBefore != $sellerUpdate) {
            app(\App\Services\Audit\AuditLogger::class)->record('store.seller_details_updated', $store, $sellerBefore, $sellerUpdate);
        }

        // The main (first) branch follows the store's address, and its location when the link holds one
        $branch = $store->branches()->oldest('id')->first();
        if (!$branch) {
            $branch = $store->branches()->create([
                'name' => 'Asosiy filial',
                'status' => \App\Enums\BranchStatus::ACTIVE,
            ]);
        }

        $branchUpdate = ['address' => $request->address];

        $point = $this->coordinatesFrom($request->location_url);
        if ($point !== null) {
            $branchUpdate['latitude'] = $point['lat'];
            $branchUpdate['longitude'] = $point['lng'];
        }

        $branch->update($branchUpdate);

        return $this->success($store, 'Do\'kon sozlamalari muvaffaqiyatli yangilandi.');
    }

    /**
     * @param  array<string, mixed>  $paymentSettings
     * @param  array<string, mixed>  $fiscalUpdate
     * @param  array<string, string|null>  $sellerUpdate
     */
    private function saveStore(Store $store, Request $request, array $paymentSettings, array $fiscalUpdate, array $sellerUpdate, ?string $deliveryBy): void
    {
        // Wave F review: under the store's row lock, with the RIZQIM team's fiscal keys as stored right now
        \App\Domain\Fiscal\FiscalSettings::saveKeepingTeamKeys($store, $fiscalUpdate, fn (array $fiscalUpdate) => $store->update([
            'logo' => $request->logo,
            'banner' => $request->banner,
            'description' => $request->description,
            'address' => $request->address,
            'location_url' => $request->location_url,
            'is_open' => $request->is_open,
            'min_order_amount' => $request->min_order_amount ?? 0,
            'payment_settings' => $paymentSettings,
        ] + ($request->has('phone') ? ['phone' => $request->phone] : []) // a client that never sends phone keeps it
            + $request->only(['name', 'timezone']) // P2-12
            + $fiscalUpdate // P3-11
            + $sellerUpdate // Wave P (receipts)
            + ['delivery_by' => $deliveryBy]));
    }

    /**
     * The point a map link shows: Yandex's pt= / ll= (longitude first), or Google's q= / query= / @ / place/ (latitude
     * first). Null when the link holds no real coordinates (nothing matched, or a value out of range), so the branch
     * keeps the location it has rather than getting a made-up one.
     *
     * @return array{lat: float, lng: float}|null
     */
    private function coordinatesFrom(?string $url): ?array
    {
        if (!$url) {
            return null;
        }

        $url = rawurldecode($url); // shared Yandex links write the comma as %2C
        $pair = '(-?\d{1,3}(?:\.\d+)?),\s*(-?\d{1,3}(?:\.\d+)?)';

        if (preg_match("~[?&](?:pt|ll)={$pair}~", $url, $matches)) {
            [$lng, $lat] = [(float) $matches[1], (float) $matches[2]];
        } elseif (preg_match("~(?:[?&](?:q|query)=|@|/place/){$pair}~", $url, $matches)) {
            [$lat, $lng] = [(float) $matches[1], (float) $matches[2]];
        } else {
            return null;
        }

        if (abs($lat) > 90 || abs($lng) > 180) {
            return null;
        }

        return ['lat' => $lat, 'lng' => $lng];
    }

    /**
     * Secrets are never sent back; the owner only sees which ones are configured (has_secret_key...).
     */
    private function settingsForOwner(array $settings): array
    {
        $public = [];

        foreach ($settings as $key => $value) {
            if (Store::isSecretKey($key)) {
                $public["has_{$key}"] = filled($value);
            } else {
                $public[$key] = is_array($value) ? $this->settingsForOwner($value) : $value;
            }
        }

        return $public;
    }

    /**
     * Whether $value is a logo / banner this server may show: the `path` of an upload (`store_assets/<file>`), that
     * upload's URL on this server, or an https URL on a listed host (filesystems.store_image_hosts).
     */
    private static function isStoreImage(string $value): bool
    {
        $file = '[A-Za-z0-9_-][A-Za-z0-9._-]*';
        if (str_contains($value, '..') || preg_match('/[\x00-\x20\\\\]/', $value) === 1) {
            return false;
        }
        if (preg_match('#^store_assets/' . $file . '$#', $value) === 1) {
            return true;
        }

        foreach ([asset('storage/store_assets'), \Illuminate\Support\Facades\Storage::disk('public')->url('store_assets')] as $own) {
            if (str_starts_with($value, $own . '/') && preg_match('#^' . $file . '$#', substr($value, strlen($own) + 1)) === 1) {
                return true;
            }
        }

        $parts = parse_url($value);

        return is_array($parts)
            && ($parts['scheme'] ?? null) === 'https'
            && !isset($parts['user']) && !isset($parts['pass']) && !isset($parts['port'])
            && in_array(strtolower((string) ($parts['host'] ?? '')), array_map('strtolower', (array) config('filesystems.store_image_hosts', [])), true);
    }

    /**
     * Upload store asset.
     */
    public function upload(Request $request): JsonResponse
    {
        if ($request->user()->role !== UserRole::OWNER) {
            return $this->error('Ruxsat etilmagan', [], 403);
        }

        $request->validate([
            'file' => 'required|image|mimes:jpeg,png,jpg,gif,webp|max:5120',
        ]);

        if ($request->hasFile('file')) {
            $path = \App\Services\ImageOptimizer::optimizeAndStore($request->file('file'), 'store_assets', 1000, 75);
            return $this->success([
                'path' => $path,
                'url' => asset('storage/' . $path),
            ], 'Fayl muvaffaqiyatli yuklandi.');
        }

        return $this->error('Fayl yuklashda xatolik yuz berdi.', [], 400);
    }
}
