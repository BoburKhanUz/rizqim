<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Wave L (finding 5): before two tables are merged the till is told what the merged-in one loses (its discount, a waived
 * service charge) and what the guests pay then: to the tiyin what the merge makes of it.
 */
class PosMergePreviewTest extends TestCase
{
    use PosHallFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosHall();
        $this->serviceFee('10');
    }

    /** @return array{0: Order, 1: Order} the discounted order with ten shashliks, and another with one */
    private function twoTables(): array
    {
        $promised = $this->openedOrder($this->openPos($this->cashier, $this->table, 2, ['items' => [$this->line($this->shashlik, 10)]]));
        $other = $this->openedOrder($this->openPos($this->cashier, $this->tapchan, 2, ['items' => [$this->line($this->shashlik, 1)]]));
        $this->pos($this->manager, 'POST', "/pos/orders/{$promised->uuid}/discount", ['version' => (int) $promised->version, 'kind' => 'percent', 'value' => '20', 'reason' => 'Ega ruxsati'])->assertSuccessful();

        return [$promised->refresh(), $other];
    }

    /** @return array<string, mixed> */
    private function previewed(Order $target, Order $source): array
    {
        $preview = $this->pos($this->cashier, 'GET', "/pos/orders/{$target->uuid}/merge-preview?source_uuid={$source->uuid}")->assertOk()->json('data');
        // Asking changed nothing
        $this->assertSame([(int) $target->version, (int) $source->version], [(int) $target->refresh()->version, (int) $source->refresh()->version]);
        $this->pos($this->cashier, 'POST', "/pos/orders/{$target->uuid}/merge", ['version' => (int) $target->version, 'source_uuid' => $source->uuid, 'source_version' => (int) $source->version])->assertOk();
        $this->assertSame((string) $target->refresh()->total_price, $preview['total_after'], 'the merge made what was said');
        $this->assertSame((string) $target->discount, $preview['discount']['after']);

        return $preview;
    }

    public function test_the_lost_discount_and_the_waived_service_charge_are_named_with_the_new_total(): void
    {
        [$promised, $other] = $this->twoTables();
        $this->pos($this->manager, 'POST', "/pos/orders/{$promised->uuid}/charges/service_charge/waive", ['version' => (int) $promised->version, 'reason' => 'uzr'])->assertSuccessful();
        $promised->refresh();
        $this->assertSame(['36000.00', '144000.00', '19800.00'], [(string) $promised->discount, (string) $promised->total_price, (string) $other->total_price]);

        // By hand: 163 800 + 36 000 + 18 000 = 217 800
        $this->assertSame([
            'total_before' => '163800.00',
            'total_after' => '217800.00',
            'lost' => ['discount' => '36000.00', 'discount_reason' => 'Ega ruxsati', 'waived' => [['charge' => 'service_charge', 'label' => 'Xizmat haqi', 'amount' => '18000.00']]],
            'discount' => ['before' => '0.00', 'after' => '0.00'],
        ], $this->previewed($other, $promised));
    }

    public function test_the_targets_own_percent_covers_the_added_dishes_and_nothing_is_lost(): void
    {
        [$promised, $other] = $this->twoTables();
        $preview = $this->previewed($promised, $other);
        $this->assertSame(['discount' => '0.00', 'discount_reason' => null, 'waived' => []], $preview['lost']);
        $this->assertSame(['before' => '36000.00', 'after' => '39600.00'], $preview['discount']);
    }

    public function test_a_charge_waived_on_both_is_not_lost(): void
    {
        [$promised, $other] = $this->twoTables();
        foreach ([$promised, $other] as $order) {
            $this->pos($this->manager, 'POST', "/pos/orders/{$order->uuid}/charges/service_charge/waive", ['version' => (int) $order->version, 'reason' => 'uzr'])->assertSuccessful();
            $order->refresh();
        }
        $this->assertSame([], $this->previewed($other, $promised)['lost']['waived']);
    }

    public function test_the_other_table_must_be_one_the_caller_sees(): void
    {
        [$promised] = $this->twoTables();
        $this->pos($this->cashier, 'GET', "/pos/orders/{$promised->uuid}/merge-preview?source_uuid=" . \Illuminate\Support\Str::uuid())->assertNotFound();
        $this->pos($this->cashier, 'GET', "/pos/orders/{$promised->uuid}/merge-preview")->assertUnprocessable();
    }

    public function test_the_journal_keeps_what_the_merge_dropped(): void
    {
        [$promised, $other] = $this->twoTables();
        $this->previewed($other, $promised);
        $meta = (array) AuditLog::where('action', 'pos.orders_merged')->latest('id')->firstOrFail()->payload_json;
        $this->assertSame('36000.00', $meta['source_discount'] ?? null);
    }
}
