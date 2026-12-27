<?php

namespace Tests\Feature\PosSync;

use App\Domain\Pos\Sync\TransientDatabaseError;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Wave X (audit fixes) in the offline queue: a short_code collision never drops an offline sale (au1 F2), the order's
 * version is read under its row lock (au3 H2), the round's `fire_mode` is the default of its lines (au5 F1).
 */
class PosSyncAuditFixesTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
    }

    protected function tearDown(): void
    {
        Str::createRandomStringsNormally();

        parent::tearDown();
    }

    public function test_an_offline_sale_survives_a_short_code_collision(): void
    {
        $first = $this->walkInSale('K1-001');
        $this->sync($first['ops'])->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $taken = substr((string) Order::where('external_id', $first['order'])->value('short_code'), 3);

        // The next six-character draws all give the code another order holds
        Str::createRandomStringsUsing(fn (int $length) => $length === 6 ? $taken : substr(bin2hex(random_bytes($length)), 0, $length));
        $second = $this->walkInSale('K1-002');
        $results = $this->sync($second['ops'])->assertOk()->json('data.results');
        Str::createRandomStringsNormally();

        $this->assertSame(['applied', 'applied', 'applied', 'applied'], array_column($results, 'status'));
        $order = Order::where('external_id', $second['order'])->firstOrFail();
        $this->assertMatchesRegularExpression('/^POS[A-Z0-9]{8}$/', (string) $order->short_code);
        $this->assertSame(1, Payment::where('order_id', $order->id)->whereNotNull('bill_id')->count());
        $this->assertNotNull($order->closed_at);
    }

    public function test_a_short_code_unique_violation_is_retried_never_a_permanent_rejection(): void
    {
        $sale = $this->walkInSale();
        $this->sync([$sale['ops'][0]])->assertOk();
        $order = Order::where('external_id', $sale['order'])->firstOrFail();

        // Two orders drew the same code at the same moment: the second insert fails on the unique index
        $violation = null;
        try {
            DB::transaction(fn () => Order::whereKey($order->id)->firstOrFail()->replicate(['uuid', 'external_id', 'local_number'])->save());
        } catch (UniqueConstraintViolationException $e) {
            $violation = $e;
        }

        $this->assertNotNull($violation);
        $this->assertTrue(TransientDatabaseError::is($violation), 'the operation must come again, not be rejected for good');
        // ...and only that index: another unique violation is the operation's own content
        try {
            DB::transaction(fn () => Order::whereKey($order->id)->firstOrFail()->replicate(['uuid', 'short_code', 'local_number'])->save());
            $this->fail('a duplicate external_id was saved');
        } catch (UniqueConstraintViolationException $e) {
            $this->assertFalse(TransientDatabaseError::is($e));
        }
    }

    public function test_the_order_version_is_read_under_its_row_lock(): void
    {
        $sale = $this->walkInSale();
        $this->sync([$sale['ops'][0]])->assertOk();
        $order = Order::where('external_id', $sale['order'])->firstOrFail();

        // What another device's change commits between an unlocked read of the order and the lock the domain service
        // takes: a read that holds the row lock leaves no such moment
        $unlocked = 0;
        DB::listen(function ($query) use (&$unlocked, $order) {
            if (str_contains($query->sql, 'from "orders"') && str_contains($query->sql, '"external_id" = ?') && str_contains($query->sql, '"uuid" = ?') && !str_contains($query->sql, 'for update')) {
                if ($unlocked++ === 0) {
                    DB::table('orders')->where('id', $order->id)->increment('version');
                }
            }
        });

        $results = $this->sync([$sale['ops'][1]])->assertOk()->json('data.results');

        $this->assertSame('applied', $results[0]['status'], (string) ($results[0]['reason'] ?? ''));
        $this->assertSame(0, $unlocked, 'bill.create read the order without its row lock');
    }

    public function test_every_versioned_operation_locks_the_order_before_it_reads_the_version(): void
    {
        $order = (string) Str::uuid();
        $line = (string) Str::uuid();
        $this->sync([$this->op('order.open', ['order' => $order, 'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2,
            'items' => [$this->line($this->shashlik, '2', null, $line), ['fire_mode' => 'hold', 'course_no' => 2] + $this->line($this->tea, '1')]])])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        $unlocked = [];
        DB::listen(function ($query) use (&$unlocked) {
            if (str_contains($query->sql, 'from "orders"') && str_contains($query->sql, '"external_id" = ?') && str_contains($query->sql, '"uuid" = ?') && !str_contains($query->sql, 'for update')) {
                $unlocked[] = $query->sql;
            }
        });
        $results = $this->sync([
            $this->op('order.round', ['order' => $order, 'items' => [$this->line($this->tea, '1')]]),
            $this->op('order.send', ['order' => $order]),
            $this->op('order.course_send', ['order' => $order, 'course_no' => 2]),
            $this->op('order.served', ['order' => $order, 'line' => $line]),
            $this->op('bill.request', ['order' => $order]),
            $this->op('bill.create', ['order' => $order, 'bill' => (string) Str::uuid()]),
        ])->assertOk()->json('data.results');

        $this->assertSame(array_fill(0, 6, 'applied'), array_column($results, 'status'), json_encode(array_column($results, 'reason')));
        $this->assertSame([], $unlocked);
    }

    public function test_the_rounds_fire_mode_is_the_default_of_its_lines(): void
    {
        $order = (string) Str::uuid();
        $this->sync([$this->op('order.open', ['order' => $order, 'channel' => 'pos_hall', 'table_id' => $this->room->id, 'guests_count' => 2, 'items' => [$this->line($this->tea, '1')], 'send' => true])])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        $held = (string) Str::uuid();
        $now = (string) Str::uuid();
        // "Keyinroq" for the whole round (PosOffline.addRound writes the mode on the round); one line names its own
        $this->sync([$this->op('order.round', ['order' => $order, 'fire_mode' => 'hold', 'send' => true, 'items' => [
            $this->line($this->shashlik, '2', null, $held),
            ['fire_mode' => 'now'] + $this->line($this->tea, '1', null, $now),
        ]])])->assertOk()->assertJsonPath('data.results.0.status', 'applied');

        $heldLine = OrderItem::where('client_line_id', $held)->firstOrFail();
        $this->assertSame('hold', $heldLine->fire_mode->value);
        $this->assertNull($heldLine->sent_at, 'a held round went to the kitchen at sync');
        $nowLine = OrderItem::where('client_line_id', $now)->firstOrFail();
        $this->assertSame('now', $nowLine->fire_mode->value);
        $this->assertNotNull($nowLine->sent_at);

        // ...and the round an order is opened with
        $second = (string) Str::uuid();
        $line = (string) Str::uuid();
        $this->sync([$this->op('order.open', ['order' => $second, 'channel' => 'pos_takeaway', 'fire_mode' => 'hold', 'send' => true, 'items' => [$this->line($this->shashlik, '1', null, $line)]])])
            ->assertOk()->assertJsonPath('data.results.0.status', 'applied');
        $this->assertNull(OrderItem::where('client_line_id', $line)->firstOrFail()->sent_at);
        $this->assertSame(OrderStatus::ACCEPTED, Order::where('external_id', $second)->firstOrFail()->status);
    }
}
