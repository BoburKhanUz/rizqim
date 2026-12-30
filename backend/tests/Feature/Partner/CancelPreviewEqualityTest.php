<?php

namespace Tests\Feature\Partner;

use App\Domain\Courier\Deliveries\DeliveryAdoption;
use App\Domain\Courier\Enums\DeliveryState;
use App\Domain\Partner\Orders\CancelPreview;
use App\Enums\OrderStatus;
use App\Events\Broadcast\OrderStatusChangedBroadcast;
use App\Events\OrderCancelled;
use App\Events\OrderStatusUpdated;
use App\Features\Features;
use App\Jobs\RefundPaylovPayment;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Payment\StoreOwnRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Phase 8, H1-S2 (docs/PHASE8_PLAN.md 5.6): what GET /staff/orders/{uuid}/cancel-preview says is what a cancellation
 * does. Both read one decision (RefundPlan), so this asks for the preview, then really cancels, and compares the
 * preview with the TRACES the cancellation left (the customer's balance, the refund job, the flags on the payments,
 * the history note), never with the decision itself: every status, both targets, every state of money (CancelMatrix),
 * delivery, pickup, dine-in and the till's orders, paid into the store's account and into RIZQIM's.
 *
 * The cancellation of a new order meets the whole product. Elsewhere every status × target × state of money × account is
 * cancelled once, the fulfilments taking turns (each meets every state of money and account there too), and a refusal,
 * which comes before the money is looked at, takes the two accounts in turns.
 */
class CancelPreviewEqualityTest extends TestCase
{
    use CancelMatrix;
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        Log::spy();
        Event::fake([OrderCancelled::class, OrderStatusUpdated::class, OrderStatusChangedBroadcast::class]);
    }

    /**
     * @return array<string, array{0: OrderStatus}>
     */
    public static function statuses(): array
    {
        return array_combine(array_column(OrderStatus::cases(), 'value'), array_map(fn (OrderStatus $status) => [$status], OrderStatus::cases()));
    }

    #[DataProvider('statuses')]
    public function test_the_preview_says_what_the_cancellation_does(OrderStatus $from): void
    {
        $seen = [];
        foreach ([OrderStatus::CANCELED, OrderStatus::REJECTED] as $target => $to) {
            $fulfilments = $this->fulfilments();
            $possible = array_filter($fulfilments, fn (array $attributes) => !isset($attributes['channel']) && $from->canTransitionTo($to, $attributes['order_type']));
            $turn = $target + (int) array_search($from, OrderStatus::cases(), true);
            foreach ($this->moneyStates() as $name => $money) {
                $turn++;
                foreach (['STORE', 'PLATFORM'] as $account => $owner) {
                    $cancelled = ($from === OrderStatus::NEW && $to === OrderStatus::CANCELED) || $possible === [] ? $possible : array_slice($possible, ($turn + $account) % count($possible), 1, true);
                    foreach ($cancelled as $fulfilment => $attributes) {
                        $seen[$this->compare($from, $to, $fulfilment, $name, $money, $owner, true)] = true;
                    }
                }
                if (!str_ends_with($name, ', paid') && !str_starts_with($name, 'keshbek')) {
                    continue; // Refused whatever the money is: each payment method once is enough
                }
                foreach (array_keys(array_diff_key($fulfilments, $possible)) as $place => $fulfilment) {
                    $seen[$this->compare($from, $to, $fulfilment, $name, $money, ['STORE', 'PLATFORM'][($turn + $place) % 2], false)] = true;
                }
            }
        }
        $live = $from->allowedTransitions('delivery') !== [] && $from !== OrderStatus::DELIVERED;
        $this->assertEqualsCanonicalizing($live ? ['none', 'balance', 'provider_auto', 'manual', 'store_own'] : ['none'], array_keys($seen));
    }

    /**
     * With the courier app too: an order whose delivery is offered, out with the food, or failed at the door is cancelled
     * with the money the preview named. The delivery ends with it, and food that has left the store is not put back (K2-FM2).
     */
    #[DataProvider('deliveries')]
    public function test_a_delivery_under_way_changes_nothing_of_the_money(OrderStatus $from, DeliveryState $state): void
    {
        Feature::for($this->store)->activate(Features::COURIER_APP);
        $money = $this->moneyStates();
        foreach (['cash, not paid', 'keshbek', 'paylov, paid', 'click, paid', 'paylov and click'] as $turn => $name) {
            DB::beginTransaction();
            Bus::fake([RefundPaylovPayment::class]);
            $order = $this->orderWithMoney($from, $money[$name], [], ['STORE', 'PLATFORM'][$turn % 2]);
            OrderItem::create(['order_id' => $order->id, 'product_variant_id' => $this->variant->id, 'product_name' => 'Osh', 'variant_name' => 'Regular', 'quantity' => 2, 'unit_price' => 1000, 'total_price' => 2000, 'stock_taken' => 2, 'kitchen_status' => 'ready']);
            $stock = $this->variant->refresh()->stock;
            $delivery = app(DeliveryAdoption::class)->adopt($order);
            $delivery->forceFill(['state' => $state] + ($state === DeliveryState::OFFERED ? ['offer_expires_at' => now()->addMinute()] : [])
                + ($state === DeliveryState::FAILED ? ['failed_at' => now(), 'fail_reason' => 'absent'] : []))->save();
            $case = "{$name}, {$state->value}";
            $preview = app(CancelPreview::class)->of($order->fresh(), OrderStatus::CANCELED);
            $this->assertTrue($preview['allowed'], $case);
            $this->assertSame($this->traces($order, OrderStatus::CANCELED, $case), $this->claims($preview, $case), $case);
            $this->assertSame(DeliveryState::CANCELED, $delivery->refresh()->state, $case);
            $this->assertSame($from === OrderStatus::ON_THE_WAY, $delivery->return_pending, $case);
            $this->assertEquals($from === OrderStatus::ON_THE_WAY ? $stock : $stock + 2, $this->variant->refresh()->stock, $case);
            DB::rollBack();
        }
    }

    /**
     * @return array<string, array{0: OrderStatus, 1: DeliveryState}>
     */
    public static function deliveries(): array
    {
        return [
            'offered' => [OrderStatus::COURIER_ASSIGNED, DeliveryState::OFFERED],
            'accepted' => [OrderStatus::COURIER_ASSIGNED, DeliveryState::ACCEPTED],
            'on the way' => [OrderStatus::ON_THE_WAY, DeliveryState::PICKED_UP],
            'failed at the door' => [OrderStatus::ON_THE_WAY, DeliveryState::FAILED],
        ];
    }

    /**
     * One order: the preview, then the cancellation. Nothing of it stays.
     *
     * @param  array{0: string, 1: \App\Enums\PaymentStatus, 2: list<array{0: string, 1: \App\Enums\PaymentStatus, 2: int, 3: array<string, mixed>, 4: bool}>}  $money
     * @return string the way back the preview names
     */
    private function compare(OrderStatus $from, OrderStatus $to, string $fulfilment, string $name, array $money, string $owner, bool $possible): string
    {
        DB::beginTransaction();
        Bus::fake([RefundPaylovPayment::class]);
        $order = $this->orderWithMoney($from, $money, $this->fulfilments()[$fulfilment], $owner);
        $preview = app(CancelPreview::class)->of($order->fresh(), $to);
        $case = "{$from->value} -> {$to->value}, {$fulfilment}, {$name}, {$owner}";
        $this->assertSame($this->traces($order, $to, $case), $this->claims($preview, $case), $case);
        $this->assertSame($possible, $preview['allowed'], $case);
        DB::rollBack();

        return $preview['refund'];
    }

    /**
     * What the preview promises, in the words of traces().
     *
     * @param  array<string, mixed>  $preview
     * @return array<string, mixed>
     */
    private function claims(array $preview, string $case): array
    {
        $parts = array_column($preview['refunds'], 'amount', 'kind');
        $this->assertCount(count($preview['refunds']), $parts, "{$case}: a way back is listed once");
        $this->assertSame(array_reduce($parts, fn (string $sum, string $part) => bcadd($sum, $part, 2), '0.00'), $preview['paid_amount'], $case);
        $this->assertSame($parts !== [], $preview['hold_required'], $case);
        // The one that asks most of the store
        foreach (['store_own', 'manual', 'provider_auto', 'balance', 'none'] as $kind) {
            if (isset($parts[$kind]) || $kind === 'none') {
                $this->assertSame($kind, $preview['refund'], $case);
                break;
            }
        }
        // The person reads the text only: every amount is in it
        foreach ($parts as $amount) {
            $this->assertStringContainsString(number_format((float) $amount, 0, '.', ' ') . " so'm", $preview['text'], $case);
        }

        return [
            'refused' => $preview['allowed'] ? null : $preview['text'],
            'balance' => $parts['balance'] ?? '0.00',
            'provider_auto' => $parts['provider_auto'] ?? '0.00',
            'by hand' => $parts['store_own'] ?? $parts['manual'] ?? null,
            'by the store' => isset($parts['store_own']),
        ];
    }

    /**
     * What really happened to the money.
     *
     * @return array<string, mixed>
     */
    private function traces(Order $order, OrderStatus $to, string $case): array
    {
        $real = $this->cancelled($order, $to, $this->owner);
        $jobs = Bus::dispatched(RefundPaylovPayment::class)->map(fn (RefundPaylovPayment $job) => $job->paymentId)->all();
        $byProvider = $order->payments()->whereIn('id', $jobs)->pluck('amount')->reduce(fn (string $sum, $amount) => bcadd($sum, (string) $amount, 2), '0.00');

        $note = (string) $real['note'];
        $noted = preg_match("/To'lov avtomatik qaytarilmadi: ([\d ]+) so'm/", $note, $m) === 1 ? str_replace(' ', '', $m[1]) . '.00' : null;
        $this->assertSame($real['manual'], $noted !== null, "{$case}: the note and the result agree");
        $flagged = array_filter($real['payments'], fn (array $payment) => ($payment['payload']['manual_refund_reason'] ?? null) === "order_{$to->value}");
        $this->assertSame($noted !== null && $real['payments'] !== [] && in_array('paid', array_column($real['payments'], 'status'), true), $flagged !== [], "{$case}: the payments are flagged");
        // How much by hand is told by the payments the cancellation flagged, not by the note: the note carries the sum
        // RefundPlan worked out, the very number under test. An order marked paid without a paid row: its total
        $byHand = match (true) {
            $flagged !== [] => array_reduce(array_column($flagged, 'amount'), fn (string $sum, $amount) => bcadd($sum, (string) $amount, 2), '0.00'),
            $real['manual'] => bcadd((string) $order->total_price, '0', 2),
            default => null,
        };
        $this->assertSame($byHand, $noted, "{$case}: the note names what was flagged");

        return [
            'refused' => $real['refused'] !== null ? substr($real['refused'], strpos($real['refused'], ': ') + 2) : ($real['changed'] ? null : 'Buyurtma allaqachon shu holatda.'),
            'balance' => $real['balance'],
            'provider_auto' => $byProvider,
            'by hand' => $byHand,
            'by the store' => str_contains($note, StoreOwnRefund::LABEL),
        ];
    }
}
