<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Enums\CashEntryType;
use App\Domain\Courier\Enums\CourierEarningKind;
use App\Domain\Courier\Enums\HandoverDirection;
use App\Domain\Courier\Enums\HandoverSource;
use App\Domain\Courier\Models\CourierCashAccount;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\CourierEarning;
use App\Domain\Courier\Models\CourierSyncIssue;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Enums\CourierIssueDecision;
use App\Domain\Courier\Enums\CourierIssueReason;
use App\Domain\Courier\Enums\CourierOpType;
use App\Domain\Courier\Enums\DeliveryState;
use App\Enums\OrderStatus;
use App\Models\Store;
use App\Support\Tenancy\TenantRls;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 7, K2-S0 (docs/PHASE7_K2_PLAN.md 2.1): what the database itself holds the couriers' cash to, whoever writes it.
 */
class CashSchemaTest extends TestCase
{
    use HooksFixtures;
    use RefreshDatabase;

    private const TABLES = ['courier_cash_accounts', 'courier_cash_entries', 'courier_cash_handovers', 'courier_earnings'];

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    public function test_the_tables_are_a_stores_rows_under_row_level_security(): void
    {
        foreach (self::TABLES as $table) {
            $this->assertContains($table, TenantRls::TABLES);
            $this->assertFalse((bool) collect(Schema::getColumns($table))->firstWhere('name', 'store_id')['nullable'], $table);
            $this->assertTrue((bool) DB::scalar('SELECT relrowsecurity FROM pg_class WHERE oid = ?::regclass', [$table]), $table);
            $this->assertSame(1, (int) DB::scalar("SELECT count(*) FROM pg_policy WHERE polrelid = ?::regclass AND polname = 'tenant'", [$table]), $table);
            // Nothing of a store is deleted from under its money
            $this->assertSame(['a'], DB::table('pg_constraint')->whereRaw("conrelid = '{$table}'::regclass AND contype = 'f'")->distinct()->pluck('confdeltype')->all(), $table);
        }
    }

    public function test_one_account_per_courier_and_store(): void
    {
        $row = ['store_id' => $this->store->id, 'courier_id' => $this->courier->id];
        $account = CourierCashAccount::create($row)->refresh();
        $this->assertSame(['0.00', null, 0], [$account->balance, $account->cash_limit, $account->entries_count]);
        // Below zero: the store owes the courier
        $account->update(['balance' => '-85000.00', 'cash_limit' => '0']);
        $this->assertRefused('23505', fn () => CourierCashAccount::create($row));
        $this->assertRefused('23514', fn () => $account->update(['cash_limit' => -1]));
        CourierCashAccount::create(['store_id' => $this->makeStore('Boshqa')->id] + $row);
    }

    public function test_a_line_adds_up_and_has_the_sign_of_its_type(): void
    {
        foreach (CashEntryType::cases() as $type) {
            $needsHandover = in_array($type, [CashEntryType::HANDOVER, CashEntryType::PAYOUT], true);
            $sign = match ($type) {
                CashEntryType::COLLECTED, CashEntryType::GOODS_LOST, CashEntryType::PAYOUT => 1,
                CashEntryType::ADJUSTMENT => 0,
                default => -1,
            };
            foreach ([1, -1] as $side) {
                $write = fn () => $this->entry(['type' => $type, 'amount' => $side * 1000, 'handover_id' => $needsHandover ? $this->handover()->id : null]);
                $sign === 0 || $sign === $side ? $this->assertSame($side * 1000.0, (float) $write()->amount) : $this->assertRefused('23514', $write, "{$type->value} {$side}");
            }
            // A hand-over is of the two types that are one, and of no other
            $this->assertRefused('23514', fn () => $this->entry(['type' => $type, 'amount' => ($sign ?: 1) * 1000, 'handover_id' => $needsHandover ? null : $this->handover()->id]), $type->value);
        }
        $this->assertRefused('23514', fn () => $this->entry(['balance_after' => 999]));
        $this->assertRefused('23514', fn () => $this->entry(['amount' => 0]));
        $this->assertRefused('23514', fn () => DB::table('courier_cash_entries')->insert(['type' => 'tip'] + $this->entry()->replicate(['uuid'])->getAttributes() + ['uuid' => '0198c0de-1111-7000-8000-0000000000aa', 'created_at' => now()]));
    }

    public function test_the_journal_is_numbered_and_append_only(): void
    {
        $entry = $this->entry(['note' => 'Dilnozaga berdi']);
        $this->assertRefused('23505', fn () => $this->entry(['seq' => $entry->seq]));
        foreach ([['amount' => 5], ['type' => 'adjustment'], ['note' => 'boshqa'], ['note' => null, 'amount' => 5], ['created_at' => now()->subDay()]] as $change) {
            $this->assertRefused('23514', fn () => CourierCashEntry::whereKey($entry->id)->update($change), (string) json_encode($change));
        }
        $this->assertRefused('23514', fn () => CourierCashEntry::whereKey($entry->id)->delete());
        // An account erasure takes the words out, and nothing else
        $this->assertSame(1, CourierCashEntry::whereKey($entry->id)->update(['note' => null]));
        $this->assertSame([null, '1000.00'], [$entry->refresh()->note, $entry->amount]);
    }

    public function test_a_deliverys_cash_is_booked_once_and_given_back_once(): void
    {
        $delivery = $this->delivery();
        $of = fn (CashEntryType $type, int $amount) => $this->entry(['type' => $type, 'amount' => $amount, 'delivery_id' => $delivery->id, 'order_id' => $delivery->order_id]);
        $of(CashEntryType::COLLECTED, 50000);
        $this->assertRefused('23505', fn () => $of(CashEntryType::COLLECTED, 50000));
        $this->assertRefused('23505', fn () => $of(CashEntryType::GOODS_LOST, 50000), 'lost and then delivered is one debt');
        $of(CashEntryType::FEE_KEPT, -7000);
        $this->assertRefused('23505', fn () => $of(CashEntryType::FEE_KEPT, -7000));
        $of(CashEntryType::NON_CASH, -50000);
        $this->assertRefused('23505', fn () => $of(CashEntryType::NON_CASH, -50000));
        $this->assertRefused('23505', fn () => $of(CashEntryType::ADJUSTMENT, -50000));
        // A hand-over is one line
        $handover = $this->handover();
        $this->entry(['type' => CashEntryType::HANDOVER, 'amount' => -1000, 'handover_id' => $handover->id]);
        $this->assertRefused('23505', fn () => $this->entry(['type' => CashEntryType::HANDOVER, 'amount' => -1000, 'handover_id' => $handover->id]));
    }

    public function test_a_hand_over_is_counted_once_and_never_received_by_the_courier(): void
    {
        $handover = $this->handover(['request_key' => 'one']);
        $this->assertSame([HandoverDirection::IN, HandoverSource::STAFF], [$handover->direction, $handover->source]);
        $this->assertRefused('23505', fn () => $this->handover(['request_key' => 'one']));
        $this->assertRefused('23514', fn () => $this->handover(['counted_amount' => 0]));
        $this->assertRefused('23514', fn () => $this->handover(['received_by' => $this->courier->id]));
        // A manager who delivers: what they collected is with the store already
        $this->handover(['courier_id' => $this->manager->id, 'received_by' => $this->manager->id, 'source' => HandoverSource::SELF]);
        $this->assertRefused('23514', fn () => $this->handover(['courier_id' => $this->manager->id, 'source' => HandoverSource::SELF, 'direction' => HandoverDirection::OUT]));
        // Money of the till without its shift and its movement
        $this->assertRefused('23514', fn () => $this->handover(['source' => HandoverSource::TILL]));
    }

    public function test_an_earning_is_one_per_delivery(): void
    {
        $delivery = $this->delivery();
        $earn = fn (array $over = []) => CourierEarning::create($over + [
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $this->courier->id, 'kind' => CourierEarningKind::DELIVERY,
            'amount' => 7000, 'delivery_id' => $delivery->id, 'rule' => ['pay_mode' => 'per_delivery', 'pay_amount' => '7000.00'], 'business_date' => '2027-01-15',
        ])->refresh();
        $this->assertSame(['7000.00', ['pay_mode' => 'per_delivery', 'pay_amount' => '7000.00']], [$earn()->amount, CourierEarning::query()->firstOrFail()->rule]);
        $this->assertRefused('23505', fn () => $earn());
    }

    /** The trigger of K1 knows the new tables: a row never points at another store's. */
    public function test_a_row_cannot_point_at_another_stores(): void
    {
        $strange = $this->makeStore('Boshqa');
        $ours = $this->delivery();
        $theirs = ['store_id' => $strange->id, 'branch_id' => null];
        $this->assertRefused('23514', fn () => $this->entry(['branch_id' => $this->branch->id] + $theirs), 'branch');
        $this->assertRefused('23514', fn () => $this->entry(['order_id' => $ours->order_id] + $theirs), 'order');
        $this->assertRefused('23514', fn () => $this->entry(['delivery_id' => $ours->id] + $theirs), 'delivery');
        $this->assertRefused('23514', fn () => $this->entry(['type' => CashEntryType::HANDOVER, 'amount' => -1000, 'handover_id' => $this->handover()->id] + $theirs), 'hand-over');
        // Another courier's hand-over of the same store neither
        $this->assertRefused('23514', fn () => $this->entry(['courier_id' => $this->manager->id, 'type' => CashEntryType::HANDOVER, 'amount' => -1000, 'handover_id' => $this->handover()->id]), 'courier');
        $this->assertRefused('23514', fn () => $this->entry(['issue_id' => $this->issue($ours)->id] + $theirs), 'issue');
        $this->assertRefused('23514', fn () => $this->handover(['branch_id' => $this->branch->id, 'store_id' => $strange->id]), 'hand-over branch');
        $this->entry($theirs);
    }

    public function test_the_columns_and_decisions_that_joined_the_tables_of_k1(): void
    {
        $delivery = $this->delivery();
        $this->assertNull($delivery->cash_booking);
        foreach (CashBooking::cases() as $booking) {
            $delivery->update(['cash_booking' => $booking, 'cash_booked_at' => $booking === CashBooking::BOOKED ? now() : null]);
            $this->assertSame($booking, $delivery->refresh()->cash_booking);
        }
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['cash_booking' => 'booked', 'cash_booked_at' => null]), 'booked, and when');
        $this->assertRefused('23514', fn () => Delivery::whereKey($delivery->id)->update(['cash_booking' => 'maybe']));

        foreach (CourierIssueDecision::cases() as $decision) {
            $issue = $this->issue($delivery);
            $issue->update(['decision' => $decision, 'resolved_at' => now(), 'resolved_by' => $this->manager->id]);
            $this->assertSame($decision, $issue->refresh()->decision);
        }
        $this->assertRefused('23514', fn () => CourierSyncIssue::whereKey($this->issue($delivery)->id)->update(['decision' => 'forgiven', 'resolved_at' => now(), 'resolved_by' => $this->manager->id]));
    }

    private function entry(array $over = []): CourierCashEntry
    {
        $amount = $over['amount'] ?? 1000;

        return CourierCashEntry::create($over + [
            'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'courier_id' => $this->courier->id, 'seq' => ++$this->seq,
            'type' => CashEntryType::COLLECTED, 'amount' => $amount, 'balance_before' => 0, 'balance_after' => $amount,
        ])->refresh();
    }

    private function handover(array $over = []): CourierCashHandover
    {
        return CourierCashHandover::create($over + [
            'store_id' => $this->store->id, 'branch_id' => null, 'courier_id' => $this->courier->id, 'direction' => HandoverDirection::IN, 'balance_before' => 0,
            'counted_amount' => 1000, 'source' => HandoverSource::STAFF, 'received_by' => $this->manager->id, 'request_key' => 'key-' . ++$this->seq,
        ])->refresh();
    }

    private function delivery(): Delivery
    {
        $order = $this->deliveryOrder(OrderStatus::READY);

        return Delivery::create([
            'store_id' => $order->store_id, 'branch_id' => $order->branch_id, 'order_id' => $order->id, 'courier_id' => $this->courier->id,
            'state' => DeliveryState::OFFERED, 'offer_expires_at' => now()->addMinutes(3),
        ])->refresh();
    }

    private function issue(Delivery $delivery): CourierSyncIssue
    {
        return CourierSyncIssue::create([
            'store_id' => $delivery->store_id, 'branch_id' => $delivery->branch_id, 'courier_id' => $this->courier->id, 'delivery_id' => $delivery->id,
            'type' => CourierOpType::DELIVERED, 'reason' => CourierIssueReason::CASH_UNSETTLED, 'payload' => [],
        ])->refresh();
    }

    private function assertRefused(string $sqlState, \Closure $write, string $what = ''): void
    {
        try {
            DB::transaction(fn () => $write());
        } catch (QueryException $e) {
            $this->assertSame($sqlState, (string) $e->getCode(), $what . ': ' . $e->getMessage());

            return;
        }
        $this->fail("The database accepted what it must refuse ({$sqlState}): {$what}");
    }
}
