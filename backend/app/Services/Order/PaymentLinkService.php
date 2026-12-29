<?php

namespace App\Services\Order;

use App\Models\Order;
use App\Models\PaymentProvider;
use App\Models\Store;
use App\Services\Payment\PaymentProviderSwitch;
use App\Services\Payment\PaymentProviderUnconfiguredException;
use App\Support\Money;
use Illuminate\Support\Facades\Log;

class PaymentLinkService
{
    /** The platform credentials a checkout link names (the secret key only signs the webhooks) */
    public const LINK_CREDENTIALS = [
        'click' => ['service_id', 'merchant_id'],
        'payme' => ['merchant_id'],
        // Wave P: not only the link's merchant_id: a Paylov payment is settled only after the API confirms it, and the
        // webhook is refused without its Basic Auth, so an account missing any key would take money it cannot confirm
        'paylov' => \App\Services\Payment\Paylov\PaylovAccount::KEYS,
    ];

    public function __construct(
        private readonly PaymentProviderSwitch $providers,
    ) {}

    /**
     * The platform's link credentials of $provider that are not set (PaymentProvider::platformCredential: the
     * control center's value, else .env), as names.
     *
     * @return list<string>
     */
    public static function missingPlatformIds(string $provider): array
    {
        return array_values(array_filter(
            self::LINK_CREDENTIALS[$provider] ?? [],
            fn (string $key) => PaymentProvider::platformCredential($provider, $key) === null,
        ));
    }

    /**
     * Go-live review M2: refuse (422 payment_provider_unconfigured, before any row) a payment through the platform's
     * own merchant account while its ids are missing: the link would open nothing. Logged for the team, no values.
     *
     * @param  array<string, mixed>  $context
     */
    public static function assertPlatformConfigured(string $provider, string $field = 'payment_method', array $context = []): void
    {
        $missing = self::missingPlatformIds($provider);
        if ($missing === []) {
            return;
        }

        Log::error("Payment provider {$provider} is not configured: the platform merchant ids are missing, payment refused", [
            'provider' => $provider,
            'missing' => $missing,
        ] + $context);

        throw new PaymentProviderUnconfiguredException($provider, $missing, $field);
    }

    /**
     * Checkout: an online order the platform would collect (CreateOrderAction's payment_owner PLATFORM rule) needs the
     * platform ids; a store collecting into its own account has its own (Store::collectsOwnPayments).
     */
    public static function assertCheckoutConfigured(Store $store, string $method): void
    {
        if (!isset(self::LINK_CREDENTIALS[$method]) || $store->collectsOwnPayments($method)) {
            return;
        }

        self::assertPlatformConfigured($method, 'payment_method', ['store_id' => $store->id, 'flow' => 'order']);
    }

    /**
     * Until when an online order waits for its payment (audit au4 F2): CancelUnpaidOnlineOrdersJob cancels a new,
     * unpaid one config('orders.unpaid_online_ttl_minutes') after it was placed, or when its branch closes before that
     * (`payment_due_at`, PaymentWindow; the order is kept a little longer for a payment being made). Null for another payment method, a
     * paid order, one the store already took on (the job leaves it alone) or with the expiry switched off.
     */
    public static function expiresAt(Order $order): ?\Carbon\CarbonInterface
    {
        $ttl = (int) config('orders.unpaid_online_ttl_minutes', 30);
        if ($ttl < 1 || $order->created_at === null
            || !in_array($order->payment_method, (array) config('orders.online_payment_methods', []), true)
            || $order->status !== \App\Enums\OrderStatus::NEW
            || $order->payment_status === \App\Enums\PaymentStatus::PAID) {
            return null;
        }

        $usual = $order->created_at->copy()->addMinutes($ttl);

        return $order->payment_due_at !== null && $order->payment_due_at->lessThan($usual) ? $order->payment_due_at : $usual;
    }

    /**
     * The checkout link of the customer's own unpaid online order, again (audit au4 F2: the payment page was closed,
     * and the link was only ever in the answer of POST /orders). The same link forOrder() gave at checkout: nothing is
     * written, so asking twice changes nothing. Refused for an order that is not paid online, is paid, was cancelled,
     * rejected or refunded (the payment webhooks refuse those too), whose time to pay is over, whose Paylov payment is
     * still being confirmed (a second payment could take the money twice), or whose provider is switched off.
     *
     * @return array{payment_url: string, payment_method: string, expires_at: ?\Carbon\CarbonInterface}
     *
     * @throws PaymentLinkRefusedException
     */
    public function retryFor(Order $order): array
    {
        $method = (string) $order->payment_method;
        if (!isset(self::LINK_CREDENTIALS[$method])) {
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::NOT_ONLINE);
        }
        if ($order->payment_status === \App\Enums\PaymentStatus::PAID) {
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::ALREADY_PAID);
        }
        if (in_array($order->status, [\App\Enums\OrderStatus::CANCELED, \App\Enums\OrderStatus::REJECTED, \App\Enums\OrderStatus::REFUNDED], true)) {
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::ORDER_CLOSED);
        }

        $expiresAt = self::expiresAt($order);
        if ($expiresAt !== null && $expiresAt->isPast()) {
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::EXPIRED);
        }

        // A Paylov perform waiting for its status read may be money already taken (CancelUnpaidOnlineOrdersJob leaves
        // such an order alone for the same reason)
        if ($method === 'paylov' && \App\Models\Payment::where('order_id', $order->id)->where('provider', 'paylov')
            ->where('status', \App\Enums\PaymentStatus::PENDING->value)->whereNotNull('provider_transaction_id')->get()
            ->contains(fn ($payment) => \App\Services\Payment\Paylov\PaylovPayments::isUnconfirmed($payment)
                || (\App\Services\Payment\Paylov\PaylovPayments::state($payment)['state'] ?? null) === \App\Services\Payment\Paylov\PaylovPayments::STATE_MISMATCH)) {
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::IN_PROGRESS);
        }

        // Switched off by the RIZQIM team, or paid to the platform's account while its ids are not set
        $store = $order->store;
        $ownAccount = $order->payment_owner !== 'PLATFORM' && (bool) $store?->collectsOwnPayments($method);
        if (!Store::isPaymentMethodAvailable($method) || (!$ownAccount && self::missingPlatformIds($method) !== [])) {
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::UNAVAILABLE);
        }
        // Money review: an order placed to the store's own account whose store no longer collects its own payments
        // would get the platform's ids here (forOrder), and the webhook refuses a platform payment for a store-owned
        // order: no link, rather than one that takes the customer to a payment that cannot be accepted
        if ($order->payment_owner === 'STORE' && !$ownAccount) {
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::UNAVAILABLE);
        }

        $url = $this->forOrder($order);
        if ($url === null || $url === '') {
            // '' when the store has switched the provider off since
            throw new PaymentLinkRefusedException(PaymentLinkRefusedException::UNAVAILABLE);
        }

        return ['payment_url' => $url, 'payment_method' => $method, 'expires_at' => $expiresAt];
    }

    /**
     * The Click/Payme/Paylov checkout URL for a new online order: null for other payment methods, '' when the store
     * has switched the provider off.
     */
    public function forOrder(Order $order): ?string
    {
        if (!in_array($order->payment_method, ['click', 'payme', 'paylov'])) {
            return null;
        }

        // Exact decimal money (brick/math), never a float
        $amount = Money::of($order->total_price);
        // P4-32: back to the Mini App (it used to be the old store panel, /admin), or to the app the order came from
        $returnUrl = PaymentProviderSwitch::orderReturnUrl($order);

        $store = $order->store;
        $settings = $store->payment_settings ?? [];

        // Store merchant credentials only for a STORE-owned order of a store that can collect this provider itself;
        // everything else is paid to the platform merchant whose key the webhooks verify.
        $useStore = $order->payment_owner !== 'PLATFORM' && (bool) $store?->collectsOwnPayments((string) $order->payment_method);

        if ($order->payment_method === 'paylov') {
            $paylovConfig = is_array($settings['paylov'] ?? null) ? $settings['paylov'] : [];
            if (isset($paylovConfig['enabled']) && !$paylovConfig['enabled']) {
                return ''; // Disabled by store merchant
            }

            // Wave P: the account the order is paid into (payment_owner), as the webhook authorises it
            $merchantId = \App\Services\Payment\OrderMerchantAccount::credential('paylov', $order, 'merchant_id');

            return $this->providers->paylovUrl($merchantId, $amount->toTiyin(), (string) $order->uuid, $returnUrl);
        }

        if ($order->payment_method === 'click') {
            $clickConfig = is_array($settings['click'] ?? null) ? $settings['click'] : [];
            if (isset($clickConfig['enabled']) && !$clickConfig['enabled']) {
                return ''; // Disabled by store merchant
            }

            $serviceId = $useStore ? $clickConfig['service_id'] : PaymentProvider::platformCredential('click', 'service_id');
            $merchantId = $useStore ? $clickConfig['merchant_id'] : PaymentProvider::platformCredential('click', 'merchant_id');

            return $this->providers->clickUrl($serviceId, $merchantId, $amount, (string) $order->uuid, $returnUrl);
        }

        $paymeConfig = is_array($settings['payme'] ?? null) ? $settings['payme'] : [];
        if (isset($paymeConfig['enabled']) && !$paymeConfig['enabled']) {
            return ''; // Disabled by store merchant
        }

        $merchantId = $useStore ? $paymeConfig['merchant_id'] : PaymentProvider::platformCredential('payme', 'merchant_id');
        // Payme expects amount in tiyin (1 UZS = 100 tiyin); P4-32: the platform account's mode picks the sandbox host
        $tiyinAmount = $amount->toTiyin();

        return $this->providers->paymeUrl($merchantId, $tiyinAmount, (string) $order->uuid, $returnUrl, !$useStore);
    }
}
