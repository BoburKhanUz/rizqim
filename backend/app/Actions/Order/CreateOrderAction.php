<?php

namespace App\Actions\Order;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderStatusHistory;
use App\Models\ProductVariant;
use App\Models\Payment;
use App\Models\User;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\OrderType;
use App\Enums\MenuUnit;
use App\Enums\OrderChannel;
use App\Enums\StopListSubject;
use App\Models\Branch;
use App\Models\MenuBatch;
use App\Domain\CustomerApp\Orders\CheckoutRefusal;
use App\Domain\CustomerApp\Orders\KeshbekHold;
use App\Domain\Delivery\DeliveryPricing;
use App\Domain\Delivery\DeliveryPricingMode;
use App\Domain\Delivery\DeliveryQuote;
use App\Domain\Delivery\DeliveryQuoter;
use App\Domain\Delivery\DeliveryUnavailableException;
use App\Domain\Delivery\ZoneResolver;
use App\Domain\Fleet\FleetDelivery;
use App\Domain\Marketplace\BranchHours;
use App\Domain\Marketplace\ListedBranches;
use App\Domain\Marketplace\StoreSchedule;
use App\Domain\Marketplace\WorkingBranches;
use App\Services\Catalog\BatchService;
use App\Services\Catalog\ChannelMenu;
use App\Services\Catalog\MenuAvailability;
use App\Services\Order\DiningFeeCalculator;
use App\Services\Order\OrderLineBuilder;
use App\Support\Quantity;
use Illuminate\Support\Collection;
use App\Services\Promo\InvalidPromoCodeException;
use App\Services\Promo\PromoCodeService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Exception;

class CreateOrderAction
{
    public function __construct(
        protected PromoCodeService $promoCodes,
        // P1-21: menu lines (units, modifiers, channel prices), batch stock, service charge / place fee
        protected OrderLineBuilder $lines,
        protected BatchService $batches,
        protected DiningFeeCalculator $diningFees,
        // P1-32: delivery zones price and route delivery orders (docs/ZONES.md)
        protected DeliveryQuoter $deliveryQuoter,
        protected ZoneResolver $zones,
        protected DeliveryPricing $deliveryPricing,
        protected FleetDelivery $fleet,
    ) {}

    /**
     * @param \App\Models\User $user
     * @param array $items Array of ['variant_id' => uuid, 'quantity' => int]
     * @param array $payload Additional checkout data (type, address, notes, payment_method, promo_code)
     */
    public function execute($user, array $items, array $payload): Order
    {
        // Nothing could ever mark such an order paid (no webhook for it yet)
        $method = (string) ($payload['payment_method'] ?? 'cash');
        if (!\App\Models\Store::isPaymentMethodIntegrated($method)) {
            throw ValidationException::withMessages(['payment_method' => "Bu to'lov usuli hozircha mavjud emas"]);
        }
        // P4-32: a provider the RIZQIM team switched off (Tizim → To'lov tizimlari): 422 with code payment_provider_inactive
        if (!\App\Models\Store::isPaymentMethodAvailable($method)) {
            throw \App\Services\Payment\PaymentProviderSwitch::refusal($method);
        }
        // Go-live review M2: a Click/Payme/Paylov order the platform would collect needs the platform's merchant ids, else
        // its checkout link opens nothing: 422 payment_provider_unconfigured before any row
        $checkoutStore = isset($payload['store_id']) ? \App\Models\Store::find($payload['store_id']) : null;
        if ($checkoutStore !== null) {
            \App\Services\Order\PaymentLinkService::assertCheckoutConfigured($checkoutStore, $method);
        }

        $order = $this->checkout($user, $items, $payload, false);
        if (!$order instanceof Order) {
            throw new \LogicException('Checkout did not place an order.');
        }

        return $order;
    }

    /**
     * What the order would cost, without placing it (audit au4 F1, POST /orders/preview): the same checks and pricing as
     * execute() up to the total (store, branch routing, menu lines, stock, delivery fee, promo code, packaging lines,
     * pickup time), then it stops: no row is written, no stock or promo use is taken and no row lock is held. The
     * payment method is not part of it (it never changes the total). An order below the minimum is still priced and
     * reported (`meets_min_order` false) so the cart can show what is missing; every other refusal is thrown as
     * execute() throws it.
     *
     * @param \App\Models\User $user
     * @param array $items Array of ['variant_id' => uuid, 'quantity' => int]
     * @param array $payload store_id, type, branch_id / latitude and longitude, promo_code, pickup_at, channel
     * @return array{subtotal: Money, discount: Money, delivery_price: Money, packaging_amount: Money, packaging_lines: list<array<string, mixed>>, total: Money, branch_id: int, min_order_amount: Money, meets_min_order: bool}
     */
    public function preview($user, array $items, array $payload): array
    {
        $preview = $this->checkout($user, $items, $payload, true);
        if (!is_array($preview)) {
            throw new \LogicException('A checkout preview placed an order.');
        }

        return $preview;
    }

    /**
     * The checkout itself: with $preview it returns the figures right after the total is known, before anything is
     * written (see preview()); without, it places the order.
     *
     * @return Order|array{subtotal: Money, discount: Money, delivery_price: Money, packaging_amount: Money, packaging_lines: list<array<string, mixed>>, total: Money, branch_id: int, min_order_amount: Money, meets_min_order: bool}
     */
    private function checkout($user, array $items, array $payload, bool $preview): Order|array
    {
        // Phase 9 (C0-S2): the store reviewers' account sees every price and places nothing, whatever the store or cart
        if (!$preview && $user->is_app_review) {
            throw CheckoutRefusal::reviewAccount();
        }

        return DB::transaction(function () use ($user, $items, $payload, $preview) {
            
            $storeId = $payload['store_id'];
            $store = WorkingBranches::mark(\App\Models\Store::query())->findOrFail($storeId);

            // 1. Store Status & Working Hours Validation
            $storeStatus = $store->status->value ?? $store->status;
            // A suspended or rejected store, or one switched off, takes no Mini App orders (suspending only hid it from
            // the catalog, so a stale cart or a direct request still got through)
            if (!$store->is_active
                || $storeStatus === \App\Enums\StoreStatus::SUSPENDED->value
                || $storeStatus === \App\Enums\StoreStatus::REJECTED->value) {
                throw new Exception("Restoran hozircha buyurtma qabul qilmayapti.");
            }
            if ($storeStatus === \App\Enums\StoreStatus::PAYMENT_REQUIRED->value) {
                throw new Exception("Restoran vaqtincha to'lov qabul qilmayapti (Qarz limitidan oshgan).");
            }
            if ($storeStatus === \App\Enums\StoreStatus::FINANCE_HOLD->value) {
                throw new Exception("Restoran faoliyati moliyaviy tekshiruv tufayli to'xtatilgan.");
            }
            if ($store->exceedsCreditLimit()) {
                throw new Exception("Restoran vaqtincha to'lov qabul qilmayapti (Meyordagi qarz limitidan oshgan).");
            }

            // Phase 8 (H2-F): the hours are the branch's (BranchHours), asked where the branch is known; a store switched
            // off, or closed at this hour with no branch that has hours of its own, is refused before that, as ever
            $schedule = StoreSchedule::of($store);
            $now = \Carbon\CarbonImmutable::now();
            if (!$schedule['flag'] || (array_filter($schedule['branches'] ?? []) === [] && !StoreSchedule::isStoreHour($schedule, $now))) {
                throw new Exception("Uzr, ushbu restoran hozir yopiq yoki ish vaqtidan tashqari.");
            }

            // Wave M2 (OFF by default): a store whose paired terminals are all silent takes no marketplace orders
            app(\App\Domain\Marketplace\StoreReachability::class)->assertAcceptsOrders($store);

            // Payment Method Toggles (a preview has no payment method: none of the checks below applies to it)
            $paymentMethod = $preview ? null : ($payload['payment_method'] ?? 'cash');
            $settings = $store->payment_settings ?? [];
            $acceptCash = (bool) ($settings['cash']['enabled'] ?? ($settings['cash'] ?? true));
            $acceptClick = (bool) ($settings['click']['enabled'] ?? ($settings['click'] ?? false));
            $acceptPayme = (bool) ($settings['payme']['enabled'] ?? ($settings['payme'] ?? false));
            $acceptUzum = (bool) ($settings['uzum']['enabled'] ?? ($settings['uzum'] ?? false));
            $acceptPaynet = (bool) ($settings['paynet']['enabled'] ?? ($settings['paynet'] ?? false));
            $acceptPaylov = (bool) ($settings['paylov']['enabled'] ?? ($settings['paylov'] ?? false));

            // Validate Order Type (Delivery / Pickup)
            $orderType = $payload['type'] ?? 'delivery';
            $deliveryEnabled = (bool) ($settings['delivery_enabled'] ?? true);
            $pickupEnabled = (bool) ($settings['pickup_enabled'] ?? true);

            if ($orderType === 'delivery' && !$deliveryEnabled) {
                throw new Exception("Ushbu restoranda yetkazib berish xizmati vaqtincha to'xtatilgan.");
            }
            if ($orderType === 'pickup' && !$pickupEnabled) {
                throw new Exception("Ushbu restoranda olib ketish (takeaway) xizmati vaqtincha to'xtatilgan.");
            }

            if ($paymentMethod === 'cash') {
                if (!$acceptCash) {
                    throw new Exception("Restoran naqd to'lov qabul qilmaydi.");
                }

                // Check for recent uncollected/customer-canceled cash pickup orders
                if (Order::cashPickupBanApplies($user->id)) {
                    throw new Exception("Sizda olib ketish buyurtmasini bekor qilish holatlari aniqlanganligi sababli, naqd pulda buyurtma berish taqiqlangan. Iltimos, onlayn to'lov turlaridan foydalaning.");
                }
            }
            if ($paymentMethod === 'click' && !$acceptClick) {
                throw new Exception("Restoran Click orqali to'lov qabul qilmaydi.");
            }
            if ($paymentMethod === 'payme' && !$acceptPayme) {
                throw new Exception("Restoran Payme orqali to'lov qabul qilmaydi.");
            }
            if ($paymentMethod === 'uzum' && !$acceptUzum) {
                throw new Exception("Restoran Uzum Bank orqali to'lov qabul qilmaydi.");
            }
            if ($paymentMethod === 'paynet' && !$acceptPaynet) {
                throw new Exception("Restoran Paynet orqali to'lov qabul qilmaydi.");
            }
            if ($paymentMethod === 'paylov' && !$acceptPaylov) {
                throw new Exception("Restoran Paylov orqali to'lov qabul qilmaydi.");
            }
            // Phase 9 (C0-S2): keshbek waits 24 hours on a new install of the customer app (`device`: OrderController)
            if ($paymentMethod === 'keshbek' && ($payload['device'] ?? null) !== null && app(KeshbekHold::class)->until($user, $payload['device']) !== null) {
                throw CheckoutRefusal::newDeviceHold();
            }

            // 2. Branch Routing Engine
            $branch = null;
            $customerAddress = $payload['address'] ?? null;
            // P1-32: a store with active delivery zones routes and prices delivery by them; without zones, the radius rule
            $deliveryQuote = null;
            // (or by the kilometre): DeliveryPricing says which, the quoter does the rest
            $pricing = $payload['type'] === 'delivery' ? $this->deliveryPricing->modeOf($store) : null;
            if ($pricing === DeliveryPricingMode::SINGLE && $this->fleet->isOn($store)) {
                $deliveryQuote = $this->fleetQuote($store, $payload);
                $branch = $deliveryQuote?->branch;
            }
            
            if ($payload['type'] === 'pickup') {
                $branch = \App\Models\Branch::where('id', $payload['branch_id'])
                    ->where('store_id', $storeId)
                    ->where('status', \App\Enums\BranchStatus::ACTIVE->value)
                    ->first();
                if (!$branch || !BranchHours::works($branch)) {
                    throw new Exception("Tanlangan filial ushbu restoranga tegishli emas yoki hozir ishlamayapti.");
                }
                // A pickup for later is judged at its own time (ScheduledPickup, below); of the present moment only what
                // was asked before is: the store's hours, unless its branch is open anyway
                if (!$this->zones->isBranchOpen($branch, $now, $store) && (empty($payload['pickup_at']) || !StoreSchedule::isStoreHour($schedule, $now))) {
                    throw self::branchClosed($branch, $store, $now);
                }
                $customerAddress = $branch->address ?? $store->address ?? 'Restoran filiali';
            } elseif ($pricing !== null && $pricing !== DeliveryPricingMode::SINGLE) {
                $deliveryQuote = $this->deliveryQuote($store, $payload, $pricing);
                $branch = $deliveryQuote->branch;
            } elseif ($payload['type'] === 'delivery' && $deliveryQuote === null) {
                $lat = $payload['latitude'] ?? null;
                $lng = $payload['longitude'] ?? null;
                
                [$branches, $paused] = ListedBranches::only(Branch::query()->where('store_id', $storeId))
                    // Two branches at the same distance: the lower id, as ZoneResolver::nearestOpenBranch
                    ->orderBy('id')
                    ->get()
                    ->partition(fn (Branch $b) => BranchHours::works($b));

                if ($branches->isEmpty()) {
                    // Nobody works: closed, in the words of a store closed at this hour (with zones: DeliveryQuoter)
                    throw new Exception("Uzr, ushbu restoran hozir yopiq yoki ish vaqtidan tashqari.");
                }

                $closestBranch = null;
                // Phase 8 (H2-F): the nearest one that is open; one closed at this hour is remembered for the refusal alone
                $closedBranch = null;

                if ($lat && $lng) {
                    $minDistance = INF;
                    $minClosed = INF;
                    foreach ($branches as $b) {
                        if (!$b->latitude || !$b->longitude || !$b->radius_km) continue;
                        
                        $distance = $this->calculateDistance($lat, $lng, $b->latitude, $b->longitude);
                        if ($distance > $b->radius_km) continue;
                        if (!$this->zones->isBranchOpen($b, $now, $store)) {
                            if ($distance < $minClosed) {
                                $minClosed = $distance;
                                $closedBranch = $b;
                            }
                        } elseif ($distance < $minDistance) {
                            $minDistance = $distance;
                            $closestBranch = $b;
                        }
                    }
                } else {
                    // Fallback to the first branch only if coordinates are missing
                    $closestBranch = $branches->first(fn (Branch $b) => $this->zones->isBranchOpen($b, $now, $store));
                    $closedBranch = $branches->first();
                }
                if (!$closestBranch && !$closedBranch) {
                    // A paused one in reach: closed now, not too far
                    $closedBranch = $paused->first(fn (Branch $b) => $b->latitude && $b->longitude && $b->radius_km
                        && $this->calculateDistance($lat, $lng, $b->latitude, $b->longitude) <= $b->radius_km);
                }

                if (!$closestBranch) {
                    throw $closedBranch !== null
                        ? self::branchClosed($closedBranch, $store, $now)
                        : new Exception("Uzr, siz kiritgan manzil ushbu restoranning yetkazib berish hududidan tashqarida joylashgan.");
                }

                $branch = $closestBranch;
            }

            // Audit au4 F3: the apartment and floor of a delivery, as their own fields and at the end of the address line,
            // so every screen, ticket and message that shows the address (staff, courier, kitchen) shows them
            $addressDetails = $payload['type'] === 'delivery' ? self::addressDetails($payload) : [];
            if ($addressDetails !== []) {
                $customerAddress = self::addressWithDetails((string) $customerAddress, $addressDetails);
            }

            // P1-34: every line is checked against a branch's stop-list and batches; an order no branch was resolved for
            // (a hall order, which is the staff/POS path's) would skip both, so it is never placed
            if ($branch === null) {
                throw ValidationException::withMessages([
                    'type' => "Buyurtma uchun filial aniqlanmadi. Yetkazib berish yoki olib ketishni tanlang.",
                ]);
            }

            // 3. Validate variants and calculate total securely (P1-21: units, modifiers, channel prices, stop-list,
            // batches; App\Services\Order\OrderLineBuilder, docs/MENU.md)
            $totalAmount = Money::zero();
            $orderItemsData = [];
            $channel = $payload['channel'] ?? OrderChannel::TELEGRAM;
            $channel = $channel instanceof OrderChannel ? $channel : (OrderChannel::tryFrom((string) $channel) ?? OrderChannel::TELEGRAM);
            $channelMenu = ChannelMenu::for((int) $storeId, $channel);
            $lines = $this->lines->parse($items);

            // The same variant may be sent on several lines; stock is checked against the combined quantity
            $requestedQuantities = [];
            foreach ($lines as $line) {
                $uuid = $line['variant_uuid'];
                $requestedQuantities[$uuid] = ($requestedQuantities[$uuid] ?? Quantity::zero())->plus($line['quantity']);
            }

            // Review M2 (40P01): every variant the order may touch (its combos' part variants too: their kitchen lines'
            // foreign keys share-lock them) and then its open batches, each table in one statement in id order (StockLocks)
            // (a preview writes nothing, so it locks nothing: it reads the rows as they are)
            if (!$preview) {
                app(\App\Services\Catalog\StockLocks::class)->lock((int) $branch->id, array_keys($requestedQuantities));
            }

            // Fetch variants securely by uuid for the active store, locked in id order so concurrent orders can't oversell or deadlock
            $variants = ProductVariant::with('product')
                ->whereIn('uuid', array_keys($requestedQuantities))
                ->where('is_active', true)
                ->whereHas('product', function($q) use ($storeId) {
                    $q->where('store_id', $storeId)->where('status', 'active');
                })
                ->orderBy('id')
                ->when(!$preview, fn ($query) => $query->lock(\App\Services\Catalog\StockLocks::mode()))
                ->get()
                ->keyBy(fn ($variant) => strtolower($variant->uuid));

            // Identical piece lines become one order line; weighed lines stay as sent (OrderLineBuilder::merge)
            $lines = $this->lines->merge($lines, $variants);

            $stopList = $this->lines->stopList($branch);

            foreach ($requestedQuantities as $uuid => $quantity) {
                $variant = $variants->get($uuid);
                
                if (!$variant) {
                    throw new Exception("Product variant not found or unavailable.");
                }

                // Check branch product variant availability override
                $branchOverride = \App\Models\BranchProductVariant::where('branch_id', $branch->id)
                    ->where('variant_id', $variant->id)
                    ->first();

                if ($branchOverride && !$branchOverride->is_active) {
                    $reason = $branchOverride->hidden_reason ? " ({$branchOverride->hidden_reason})" : "";
                    throw new Exception("Uzr, '{$variant->product->name} ({$variant->name})' mahsuloti ushbu filialda vaqtincha mavjud emas{$reason}.");
                }

                $this->assertSellable($variant, $channelMenu, $stopList);

                // Not under stock control (stock NULL): never refused for it
                if ($variant->stock !== null && Quantity::of($variant->stock)->isLessThan($quantity)) {
                    throw $this->outOfStock($variant, $variant->stock);
                }
            }

            // Batch / kazan stock: the open batch of each line's product on the branch, locked in id order after the variants
            $batchNeeds = $this->batchNeeds($lines, $variants, $branch, !$preview);

            $modifierRules = $this->lines->modifierRules($variants->map(fn ($variant) => (int) $variant->product_id)->unique()->values()->all());
            $comboBlocked = null;

            foreach ($lines as $line) {
                $variant = $variants->get($line['variant_uuid']);
                $this->lines->checkQuantity($variant, $line['quantity'], $line['index']);
                $modifiers = $this->lines->resolveModifiers(
                    $variant,
                    $line['modifiers'],
                    $modifierRules[(int) $variant->product_id] ?? [],
                    $stopList[StopListSubject::MODIFIER->value],
                    $line['index'],
                );

                // P6-31: a combo's picks checked (required slots, options of the slot, limits, availability) and priced
                $combo = null;
                $combos = app(\App\Domain\Pos\Menu\Combos::class);
                if (isset($line['combo']) || $combos->hasCombos((int) $storeId)) {
                    $comboBlocked ??= $combos->blockedFor($branch, $stopList);
                    $combo = $combos->resolve($variant, (array) ($line['combo'] ?? []), $comboBlocked, $channelMenu, (int) $line['index']);
                }
                if ($combo !== null) {
                    $modifiers['total'] = $modifiers['total']->plus($combo['delta']);
                }

                $price = $channelMenu->priceOf($variant);
                $lineTotal = $this->lines->lineTotal($price, $line['quantity'], $modifiers['total'], $variant->unit);
                
                $totalAmount = $totalAmount->plus($lineTotal);
                $batch = $batchNeeds['line_batches'][$line['index']] ?? null;
                
                // Prepare snapshot data
                $orderItemsData[] = [
                    'product_variant_id' => $variant->id,
                    'product_name' => $variant->product->name,
                    'variant_name' => $variant->name,
                    'quantity' => $line['quantity'],
                    'unit' => $variant->unit->value,
                    'unit_price' => $price->toString(),
                    'modifiers' => $modifiers['snapshot'] ?: null,
                    'modifiers_total' => $modifiers['total']->toString(),
                    'total_price' => $lineTotal->toString(),
                    'batch_id' => $batch?->id,
                    'batch_quantity' => $batch ? $line['quantity']->times(MenuAvailability::consumptionOf($variant))->toString() : null,
                    'set_parts' => app(\App\Domain\Pos\Menu\MealSets::class)->partsFor($variant), // P6-15: a kompleks keeps its parts
                    'combo_parts' => $combo['parts'] ?? null, // P6-31: a combo keeps its parts as sold
                    'fiscal' => OrderItem::fiscalSnapshot($variant->product), // Wave T1: MXIK, package code, VAT rate as sold
                    'variant_model' => $variant, // Temporary reference for stock deduction
                ];
            }
            
            if (!$totalAmount->isPositive()) {
                throw new Exception("Buyurtma summasi noldan katta bo'lishi kerak.");
            }

            // 4. Minimum Order Validation
            // (a preview is priced all the same, and says the minimum is not met)
            $minOrderAmount = Money::of($store->min_order_amount);
            $meetsMinOrder = true;
            if ($deliveryQuote !== null) {
                // The zone's minimum replaces the store's (by the kilometre it is the store's); the same zone or tariff
                // instance, so fee, minimum and snapshot agree
                $deliveryQuote = $this->deliveryQuoter->reprice($deliveryQuote, $totalAmount);
                $minOrderAmount = $deliveryQuote->minOrderAmount;
                if ($deliveryQuote->meetsMinOrder === false) {
                    if (!$preview) {
                        throw $deliveryQuote->zone === null
                            ? DeliveryUnavailableException::belowStoreMinOrder($deliveryQuote->minOrderAmount, $totalAmount)
                            : DeliveryUnavailableException::belowMinOrder($deliveryQuote->minOrderAmount, $totalAmount);
                    }
                    $meetsMinOrder = false;
                }
            } elseif ($minOrderAmount->isPositive() && $totalAmount->isLessThan($minOrderAmount)) {
                if (!$preview) {
                    throw new Exception("Eng kam buyurtma summasi: " . number_format($minOrderAmount->toFloat(), 0, '.', ' ') . " UZS.");
                }
                $meetsMinOrder = false;
            }

            // 5. Radius validation is now handled during Branch Routing Engine (above)
            // Fetch delivery fee from store payment settings
            $deliveryFee = Money::zero();
            $configuredFee = $store->payment_settings['delivery_fee'] ?? 0;
            if ($deliveryQuote !== null) {
                // The zone's or the tariff's price (zero past its free-delivery threshold); whatever the client sent is never read
                $deliveryFee = $deliveryQuote->deliveryPrice;
            } elseif ($payload['type'] === 'delivery' && is_numeric($configuredFee)) {
                $deliveryFee = Money::of($configuredFee);
            }

            // 2. Create Order
            // Wave X (au1 F2): drawn again while another order holds it (the unique index spans every store)
            $shortCode = Order::drawShortCode('ORD-');
            
            // Determine payment owner: PLATFORM or STORE
            $paymentOwner = 'STORE';
            if ($paymentMethod === 'keshbek') {
                $paymentOwner = 'PLATFORM';
            } elseif ($paymentMethod !== null && $paymentMethod !== 'cash' && !$store->collectsOwnPayments($paymentMethod)) {
                // Platform accounts, and own accounts without complete merchant credentials for this provider, are paid to
                // the platform (URL + webhook key) and settled to the store's wallet, so the store never loses the money.
                $paymentOwner = 'PLATFORM';
            }

            // Wave F: who issues the order's fiscal receipt, fixed here like the payment owner (RIZQIM's own OFD
            // receipt, or the payment provider's as before); every later step reads it from the order
            $fiscalRoute = $preview ? null : app(\App\Domain\Fiscal\Ofd\MarketplaceFiscalRoute::class)->decide($store, (string) $paymentMethod, $paymentOwner, $channel);

            // Discount is computed only on the server, from a promo code locked for the rest of the transaction
            $discount = Money::zero();
            $promoCodeId = null;
            $promoCode = trim((string) ($payload['promo_code'] ?? ''));
            if ($promoCode !== '') {
                try {
                    $promo = $this->promoCodes->find($promoCode, !$preview);
                    $discount = $this->promoCodes->discountFor($promo, (int) $storeId, $totalAmount, $user->id);
                } catch (InvalidPromoCodeException $e) {
                    throw ValidationException::withMessages(['promo_code' => $e->getMessage()]);
                }
                $promoCodeId = $promo->id;
            }

            // P1-21: service charge and place fee, separate lines for the POS hall; never on Telegram orders
            $guests = isset($payload['guests_count']) ? (int) $payload['guests_count'] : null;
            $diningFees = $this->diningFees->calculate((int) $storeId, $branch->id, $channel, Money::max(Money::zero(), $totalAmount->minus($discount)), $guests);

            // P6-34: the branch's packaging lines for a pickup or delivery (module packaging), never discounted; a pickup
            // for later (module scheduled_pickup) is checked and gets its kitchen time
            $packaging = app(\App\Domain\Pos\Takeaway\PackagingRules::class)->forCheckout($branch, (string) $payload['type'], $orderItemsData);
            $pickup = app(\App\Domain\Pos\Takeaway\ScheduledPickup::class)->forCheckout($branch, (string) $payload['type'], $payload['pickup_at'] ?? null, $orderItemsData);

            $totalPrice = Money::max(Money::zero(), $totalAmount->minus($discount)->plus($deliveryFee))
                ->plus($diningFees['service_charge'])
                ->plus($diningFees['place_fee'])
                ->plus($packaging['amount']);

            // Audit au4 F1: the preview ends here, with the figures the order below would be stored with
            if ($preview) {
                return [
                    'subtotal' => $totalAmount,
                    'discount' => $discount,
                    'delivery_price' => $deliveryFee,
                    'packaging_amount' => $packaging['amount'],
                    'packaging_lines' => $packaging['lines'],
                    'total' => $totalPrice,
                    'branch_id' => (int) $branch->id,
                    'min_order_amount' => $minOrderAmount,
                    'meets_min_order' => $meetsMinOrder,
                ];
            }

            // Audit au4 F5: the total the customer confirmed (the preview's). A different one (a price, the packaging, a
            // promo or the delivery fee changed since) places nothing: the app shows the new total and asks again. The
            // amount charged is always the server's own, never this value
            $expectedTotal = $payload['expected_total'] ?? null;
            if (is_numeric($expectedTotal) && !Money::of((string) $expectedTotal)->equals($totalPrice)) {
                throw new \App\Services\Order\OrderTotalChangedException($totalPrice);
            }

            // The stored snapshot is exactly what the ledger charges at delivery. P4-21: the rate of the order's channel
            // (courier, own delivery, pickup; docs/BILLING.md "Komissiya"), snapshotted with the channel, so a later
            // rate change never reaches this order. Of the food, never of the delivery fee (CommissionPolicy::baseOf)
            $commissionPolicy = app(\App\Services\Finance\Billing\CommissionPolicy::class);
            $commissionChannel = $commissionPolicy->channelFor($store, $channel, (string) $payload['type'], $deliveryQuote?->isByFleet() === true);
            $commissionRate = $commissionPolicy->rateFor($store, $commissionChannel);
            $commissionAmount = $commissionPolicy::amountOf($totalPrice, $deliveryFee, $commissionRate);

            $paymentStatus = PaymentStatus::PENDING;
            if ($paymentMethod === 'keshbek') {
                // Re-read under lock: the authenticated user instance may hold a stale balance. Review H1: the order's
                // insert below then takes FOR KEY SHARE on the store, which the ledger's store lock (FOR NO KEY UPDATE,
                // Store::ledgerLock) does not block, so a referral grant waiting on this users row cannot deadlock it
                $balance = Money::of(User::whereKey($user->id)->lockForUpdate()->value('balance'));
                $insufficientBalance = "Keshbek balansi yetarli emas (Mavjud: " . number_format($balance->toFloat(), 0, '.', ' ') . " ball, Kerak: " . number_format($totalPrice->toFloat(), 0, '.', ' ') . " UZS).";
                if ($balance->isLessThan($totalPrice)) {
                    throw new Exception($insufficientBalance);
                }
                $debited = User::whereKey($user->id)
                    ->where('balance', '>=', $totalPrice->toString())
                    ->decrement('balance', $totalPrice->toString());
                if ($debited !== 1) {
                    throw new Exception($insufficientBalance);
                }
                $paymentStatus = PaymentStatus::PAID;
            }

            $order = Order::create([
                'user_id' => $user->id,
                'store_id' => $storeId,
                'branch_id' => $branch->id,
                'short_code' => $shortCode,
                'total_price' => $totalPrice->toString(),
                'subtotal' => $totalAmount->toString(),
                'delivery_price' => $deliveryFee->toString(),
                'discount' => $discount->toString(),
                'promo_code_id' => $promoCodeId,
                'commission_amount' => $commissionAmount->toString(),
                'commission_channel' => $commissionChannel->value,
                'commission_rate' => $commissionRate,
                'status' => OrderStatus::NEW,
                'order_type' => $payload['type'],
                'payment_method' => $paymentMethod,
                'payment_owner' => $paymentOwner,
                'fiscal_route' => $fiscalRoute,
                'payment_status' => $paymentStatus,
                'shipping_address' => [
                    'address' => $customerAddress,
                    'latitude' => $payload['type'] === 'pickup' ? ($branch->latitude ?? null) : ($payload['latitude'] ?? null),
                    'longitude' => $payload['type'] === 'pickup' ? ($branch->longitude ?? null) : ($payload['longitude'] ?? null),
                ] + $addressDetails,
                'notes' => $payload['notes'] ?? null,
                // P1-21: channel and the POS hall's fee lines (zero for the Mini App)
                'channel' => $channel->value,
                'service_charge_amount' => $diningFees['service_charge']->toString(),
                'place_fee_amount' => $diningFees['place_fee']->toString(),
                'guests_count' => $guests,
                // P1-32: the zone as it was at checkout, so later zone edits never rewrite this order's history
                'delivery_zone_id' => $deliveryQuote?->zone?->id,
                'delivery_zone_name' => $deliveryQuote?->zone?->name,
                'delivery_zone_price' => $deliveryQuote?->zone?->deliveryPrice()->toString(),
                'delivery_min_order_amount' => $deliveryQuote?->minOrderAmount->toString(),
                // By the kilometre: the tariff and the distance, likewise
                'delivery_fee_breakdown' => $deliveryQuote?->breakdown(),
                'delivery_by' => $deliveryQuote?->isByFleet() === true ? FleetDelivery::RIZQIM : null,
                // P6-34: packaging lines and the pickup time
                'packaging_amount' => $packaging['amount']->toString(),
                'packaging_lines' => $packaging['lines'] !== [] ? $packaging['lines'] : null,
                'pickup_at' => $pickup['pickup_at'] ?? null,
                'kitchen_fire_at' => $pickup['kitchen_fire_at'] ?? null,
                'payment_due_at' => \App\Services\Order\PaymentWindow::cutAt($branch, $store, $paymentMethod, $pickup['pickup_at'] ?? null, now()),
                // Wave P (receipts): the seller as it is now, for the customer's history (consumer law art. 28-1)
                'seller_snapshot' => \App\Domain\Receipts\SellerDetails::of($store, $branch->phone),
            ]);

            // Create initial payment log for consistent transaction records
            Payment::create([
                'order_id' => $order->id,
                'store_id' => $order->store_id,
                'provider' => $order->payment_method,
                'amount' => $totalPrice->toString(),
                'status' => $paymentStatus,
            ]);

            // 3. Create Order Items & Deduct Stock
            foreach ($orderItemsData as $data) {
                $created = OrderItem::create([
                    'order_id' => $order->id,
                    'product_variant_id' => $data['product_variant_id'],
                    'product_name' => $data['product_name'],
                    'variant_name' => $data['variant_name'],
                    'quantity' => $data['quantity']->toString(),
                    'unit' => $data['unit'],
                    'unit_price' => $data['unit_price'],
                    'modifiers' => $data['modifiers'],
                    'modifiers_total' => $data['modifiers_total'],
                    'total_price' => $data['total_price'],
                    'batch_id' => $data['batch_id'],
                    'batch_quantity' => $data['batch_quantity'],
                    // What the line takes from the variant stock below (null: not under stock control)
                    'stock_taken' => $data['variant_model']->stock !== null ? $data['quantity']->toString() : null,
                    'set_parts' => $data['set_parts'],
                    'combo_parts' => $data['combo_parts'],
                ] + $data['fiscal']);
                // P6-31: one kitchen line per combo part, each to its own station
                if ($data['combo_parts']) {
                    app(\App\Domain\Pos\Menu\ComboKitchen::class)->createParts($created, $data['combo_parts']);
                }
                
                // Deduct stock (conditional: never below zero, even if the row changed after it was read); only of a
                // variant under stock control
                if ($data['variant_model']->stock !== null) {
                    $deducted = ProductVariant::whereKey($data['product_variant_id'])
                        ->where('stock', '>=', $data['quantity']->toString())
                        ->decrement('stock', $data['quantity']->toString()); // @phpstan-ignore argument.type
                    if ($deducted !== 1) {
                        throw $this->outOfStock($data['variant_model']);
                    }
                }
            }

            // Take each batch's portions at once, so two lines of one kazan are checked against their sum
            foreach ($batchNeeds['batches'] as $need) {
                if (!$this->batches->consume($need['batch'], $need['quantity'], $need['variants'])) {
                    throw $this->soldOut($need['variants']->first(), $need['batch']);
                }
            }

            // 4. Create Status History
            OrderStatusHistory::create([
                'order_id' => $order->id,
                'user_id' => $user->id,
                'status' => OrderStatus::NEW->value,
                'notes' => 'Order created via Mini App',
            ]);
            
            // After commit: a rolled-back order is never announced, nor its Telegram cards built under the row locks
            // Each announcement on its own: one that fails is reported, and silences neither the next nor the order
            DB::afterCommit(function () use ($order) {
                rescue(fn () => event(new \App\Events\OrderCreated($order)));
                // Real-time hint for the store's staff (Reverb; queued, ids and status only). Not of an order that waits for
                // its payment: the store hears of it when it is paid (StoreOrderNews)
                if (!\App\Services\Admin\Orders\OrderSla::awaitsPayment($order)) {
                    rescue(fn () => event(new \App\Events\Broadcast\OrderCreatedBroadcast($order)));
                }
            });

            // Create notification logs for the customer
            \App\Models\NotificationLog::create([
                'user_id' => $user->id,
                'order_id' => $order->id,
                'type' => 'new_order',
                'status' => 'sent',
                'sent_at' => now(),
            ]);

            // Create notification logs for store owners and managers (an unpaid online order's come with its payment)
            \App\Services\Notifications\StoreOrderNews::remember($order);
 
            return $order;
        });
    }

    /**
     * The apartment and floor sent with a delivery address (audit au4 F3), trimmed; only the ones given.
     *
     * @return array{apartment?: string, floor?: string}
     */
    private static function addressDetails(array $payload): array
    {
        $details = [];
        foreach (['apartment', 'floor'] as $field) {
            $value = $payload[$field] ?? null;
            $value = is_scalar($value) ? trim((string) preg_replace('/\s+/u', ' ', (string) $value)) : '';
            if ($value !== '') {
                $details[$field] = mb_substr($value, 0, 20);
            }
        }

        return $details;
    }

    /**
     * "Chilonzor 12, 45-xonadon, 3-qavat": the address line with the apartment and floor after it.
     *
     * @param  array{apartment?: string, floor?: string}  $details
     */
    private static function addressWithDetails(string $address, array $details): string
    {
        $parts = [rtrim(trim($address), ',')];
        if (isset($details['apartment'])) {
            $parts[] = $details['apartment'] . '-xonadon';
        }
        if (isset($details['floor'])) {
            $parts[] = $details['floor'] . '-qavat';
        }

        return implode(', ', array_filter($parts, fn (string $part) => $part !== ''));
    }

    /**
     * Zone delivery (P1-32) and delivery by the kilometre: the zone covering the point (or the tariff) and the branch that
     * cooks it, through the same DeliveryQuoter as GET /delivery/quote. Without branch_id the quoter picks (the zone's
     * branch, else the nearest open one); with it, that branch must serve a zone covering the point (by the kilometre it is
     * not read). Unpriced here: the cart is priced after the branch is known.
     *
     * @throws DeliveryUnavailableException
     */
    private function deliveryQuote(\App\Models\Store $store, array $payload, DeliveryPricingMode $mode): DeliveryQuote
    {
        $lat = $payload['latitude'] ?? null;
        $lng = $payload['longitude'] ?? null;
        if (!is_numeric($lat) || !is_numeric($lng)) {
            throw ValidationException::withMessages(['latitude' => "Yetkazib berish manzilining xaritadagi joylashuvi kerak."]);
        }

        $chosen = null;
        if (!empty($payload['branch_id'])) {
            // Another store's branch reads as one that does not deliver here
            $chosen = Branch::query()->where('store_id', $store->id)->find($payload['branch_id']);
            if ($chosen === null) {
                throw DeliveryUnavailableException::branchOutsideZone();
            }
        }

        return $this->deliveryQuoter->quote($store, (float) $lat, (float) $lng, null, null, $chosen, $mode);
    }

    /**
     * A store with one fee that RIZQIM delivers for: RIZQIM's price. Null when the branch that cooks is outside RIZQIM's
     * zones: the order is then priced by the one fee.
     *
     * @throws DeliveryUnavailableException
     */
    private function fleetQuote(\App\Models\Store $store, array $payload): ?DeliveryQuote
    {
        try {
            return $this->deliveryQuote($store, ['branch_id' => null] + $payload, DeliveryPricingMode::SINGLE);
        } catch (DeliveryUnavailableException $e) {
            if ($e->reason === DeliveryUnavailableException::NO_ZONES) {
                return null;
            }

            throw $e;
        }
    }

    /** Phase 8 (H2-F): the branch does not take orders at this hour, and the hours it does. */
    private static function branchClosed(Branch $branch, \App\Models\Store $store, \Carbon\CarbonImmutable $now): Exception
    {
        $hours = BranchHours::whenClosed($branch, $store, $now);

        return new Exception('Uzr, filial hozir yopiq.' . ($hours !== null ? " Filial {$hours} ishlaydi." : ''));
    }

    private function outOfStock(ProductVariant $variant, int|float|null $available = null): ValidationException
    {
        $name = $variant->product->name . ($variant->name ? " ({$variant->name})" : '');
        $unit = $variant->unit->isMeasured() ? $variant->unit->label() : 'ta';
        $availableText = $available !== null ? " (mavjud: " . Quantity::of(max(0, $available))->format() . " {$unit})" : '';

        return ValidationException::withMessages([
            'items' => "Uzr, '{$name}' mahsulotidan yetarli miqdorda qolmagan{$availableText}. Iltimos, savatni yangilang.",
        ]);
    }

    /**
     * Hidden on the order's channel, or on the branch's stop-list (P1-21): a 422 the app shows as is.
     *
     * @param  array<string, array<int, ?string>>  $stopList
     */
    private function assertSellable(ProductVariant $variant, ChannelMenu $channelMenu, array $stopList): void
    {
        $name = $this->lines->nameOf($variant);

        if ($channelMenu->isVariantHidden($variant)) {
            throw ValidationException::withMessages([
                'items' => "Uzr, '{$name}' bu kanal orqali sotilmaydi. Iltimos, savatni yangilang.",
            ]);
        }

        $product = $stopList[StopListSubject::PRODUCT->value];
        $variants = $stopList[StopListSubject::VARIANT->value];
        if (array_key_exists((int) $variant->product_id, $product) || array_key_exists((int) $variant->id, $variants)) {
            $reason = $variants[(int) $variant->id] ?? $product[(int) $variant->product_id] ?? null;

            throw ValidationException::withMessages([
                'items' => "Uzr, '{$name}' hozir ushbu filialda mavjud emas" . ($reason ? " ({$reason})" : '') . ". Iltimos, savatni yangilang.",
            ]);
        }
    }

    /**
     * The batches the order takes from (P1-21): for each line, the branch's open batch of its variant (else of its
     * product), locked in id order after the variants; refused ("tugadi") when a batch-tracked product has no open
     * batch or a batch has less left than its lines need. The decrement itself is conditional (BatchService::consume).
     *
     * @param  list<array{index: int, variant_uuid: string, quantity: Quantity, modifiers: array<string, int>}>  $lines
     * @param  Collection<string, ProductVariant>  $variants
     * @return array{line_batches: array<int, MenuBatch>, batches: list<array{batch: MenuBatch, quantity: Quantity, variants: Collection<int, ProductVariant>}>}
     */
    private function batchNeeds(array $lines, Collection $variants, ?Branch $branch, bool $lock = true): array
    {
        $none = ['line_batches' => [], 'batches' => []];
        $productIds = $variants->map(fn (ProductVariant $variant) => (int) $variant->product_id)->unique()->values()->all();
        if ($productIds === []) {
            return $none;
        }

        if (!$branch) {
            // No branch, no batch to take from: a batch-tracked product is sold out, never sold without stock (P1-34)
            foreach ($variants as $variant) {
                if ($variant->product->batch_tracked) {
                    throw $this->soldOut($variant);
                }
            }

            return $none;
        }

        $open = MenuBatch::query()
            ->where('branch_id', $branch->id)
            ->whereIn('product_id', $productIds)
            ->open()
            ->orderBy('id')
            ->when($lock, fn ($query) => $query->lock(\App\Services\Catalog\StockLocks::mode()))
            ->get();

        $lineBatches = [];
        $needs = [];
        foreach ($lines as $line) {
            $variant = $variants->get($line['variant_uuid']);
            $batch = MenuAvailability::batchFor($variant, $open->where('product_id', $variant->product_id));

            if ($batch === null) {
                if ($variant->product->batch_tracked) {
                    throw $this->soldOut($variant);
                }
                continue;
            }

            $lineBatches[$line['index']] = $batch;
            $needs[$batch->id] ??= ['batch' => $batch, 'quantity' => Quantity::zero(), 'variants' => collect()];
            $needs[$batch->id]['quantity'] = $needs[$batch->id]['quantity']->plus($line['quantity']->times(MenuAvailability::consumptionOf($variant)));
            $needs[$batch->id]['variants']->push($variant);
        }

        ksort($needs);
        foreach ($needs as $need) {
            if ($need['batch']->left()->isLessThan($need['quantity'])) {
                throw $this->soldOut($need['variants']->first(), $need['batch']);
            }

            // Every variant the batch serves, for the "now sold out" announcement
            $need['variants'] = $need['batch']->product_variant_id !== null
                ? $need['variants']->unique('id')->values()
                : ProductVariant::where('product_id', $need['batch']->product_id)->get(['id', 'product_id', 'batch_consumption']);
            $needs[$need['batch']->id] = $need;
        }

        return ['line_batches' => $lineBatches, 'batches' => array_values($needs)];
    }

    private function soldOut(ProductVariant $variant, ?MenuBatch $batch = null): ValidationException
    {
        $name = $this->lines->nameOf($variant);
        $left = $batch ? $batch->left() : Quantity::zero();
        $consumption = MenuAvailability::consumptionOf($variant);

        // What is left, in this variant's units (e.g. 2 portions of 0.7 from 1.5 left)
        $units = $consumption->isPositive() ? intdiv((int) $left->toBigDecimal()->multipliedBy(1000)->toInt(), max(1, (int) $consumption->toBigDecimal()->multipliedBy(1000)->toInt())) : 0;
        if ($variant->unit->isMeasured()) {
            $text = $left->isPositive() ? " (faqat {$left->format()} {$variant->unit->label()} qoldi)" : '';
        } else {
            $text = $units > 0 ? " (faqat {$units} ta qoldi)" : '';
        }

        return ValidationException::withMessages([
            'items' => $units > 0 || ($variant->unit->isMeasured() && $left->isPositive())
                ? "Uzr, '{$name}' yetarli emas{$text}. Iltimos, savatni yangilang."
                : "Uzr, '{$name}' tugadi. Iltimos, savatni yangilang.",
        ]);
    }

    /**
     * Calculate distance between two coordinates in kilometers using Haversine formula
     */
    private function calculateDistance(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371; // km
        
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        
        $a = sin($dLat/2) * sin($dLat/2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon/2) * sin($dLon/2);
             
        $c = 2 * atan2(sqrt($a), sqrt(1-$a));
        
        return $earthRadius * $c;
    }
}
