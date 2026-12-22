<?php

namespace App\Domain\Fiscal\Ofd;

use App\Enums\OrderChannel;
use App\Models\Order;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Wave F (design 5.2): who issues the fiscal receipt of an online-paid marketplace order — orders.fiscal_route.
 *
 * Decided once, at checkout (CreateOrderAction, next to payment_owner), and stored on the order. Everything that
 * happens later reads the stored route and never the switches: the payment providers' receipt paths stand down for an
 * `ofd_marketplace` order (Payme's `detail`, Click's submit_items job, Paylov's fiscalization jobs), the PaymentPaid
 * listener queues RIZQIM's own receipt for it, and OnlineFiscalRecorder refuses to record a provider receipt on it.
 * So an order never gets a receipt from both sides, whatever is switched on or off between checkout and payment.
 *
 * `ofd_marketplace` only when ALL hold (v1, design 2.1):
 *  - the master switch is on (OFD_MARKETPLACE_ENABLED);
 *  - the order is a marketplace order (Mini App or mobile app), not a till order;
 *  - it is paid online by a method on the list (click, payme, paylov by default: never cash, never keshbek);
 *  - the money goes to the platform's account (payment_owner PLATFORM: RIZQIM really collects it as komissioner);
 *  - the store has fiscal receipts on and was switched on for the marketplace receipts by the RIZQIM team
 *    (stores.fiscal_settings.ofd_marketplace.enabled, set once its komitent registration is confirmed);
 *  - the platform can register a receipt right now (OfdReadiness::canRegister): a VFM is active, its certificate
 *    valid, its key file readable and its own, the OFD has not refused its signature, and there is an OFD address.
 *    An order routed here while none of that holds would only wait without a receipt; the provider's path gives it
 *    one today.
 * Anything else, and any error while deciding, is `payment_provider`: today's path. NULL on an order (placed before
 * the column, or by the till) reads as the provider path too.
 */
class MarketplaceFiscalRoute
{
    public const OFD_MARKETPLACE = 'ofd_marketplace';

    public const PAYMENT_PROVIDER = 'payment_provider';

    public function __construct(private readonly OfdReadiness $platform) {}

    /**
     * The route of an order being placed. Never throws: a checkout is never refused over a receipt setting.
     */
    public function decide(Store $store, string $paymentMethod, string $paymentOwner, OrderChannel $channel): string
    {
        // The cheap checks first: with the master switch off nothing is read at all
        if (!OfdMarketplace::enabled()
            || $paymentOwner !== 'PLATFORM'
            || !in_array($channel, [OrderChannel::TELEGRAM, OrderChannel::MOBILE], true)
            || in_array($paymentMethod, ['cash', 'keshbek'], true)
            || !in_array($paymentMethod, OfdMarketplace::methods(), true)
            || !self::storeEnabled($store)) {
            return self::PAYMENT_PROVIDER;
        }

        try {
            // In a savepoint of its own: a failed read never aborts the checkout's transaction
            return DB::transaction(fn () => $this->platform->canRegister()) ? self::OFD_MARKETPLACE : self::PAYMENT_PROVIDER;
        } catch (Throwable $e) {
            Log::error('OFD marketplace route could not be decided, the provider path is used: ' . $e->getMessage(), ['store_id' => $store->id]);

            return self::PAYMENT_PROVIDER;
        }
    }

    /**
     * Whether RIZQIM issues this order's receipt itself (the stored route; never the switches).
     */
    public static function isOfd(?Order $order): bool
    {
        return $order !== null && $order->getAttribute('fiscal_route') === self::OFD_MARKETPLACE;
    }

    /**
     * The store's own part: fiscal receipts on, and ready for the marketplace receipts as OfdReadiness keeps it in
     * stores.fiscal_settings.ofd_marketplace (switched on by the RIZQIM team, a TIN or PINFL to name as komitent, and
     * the last komitent check did not find it missing). Reads the store row only.
     */
    public static function storeEnabled(Store $store): bool
    {
        $settings = $store->getAttribute('fiscal_settings');
        if (is_string($settings)) {
            $settings = json_decode($settings, true);
        }

        return is_array($settings)
            && filter_var($settings['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN)
            && OfdReadiness::storeReady($store);
    }
}
