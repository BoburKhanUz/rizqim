<?php

namespace Tests\Feature\Statement;

use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Services\Finance\Reports\Statement\StatementUnbalanced;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T2: a statement that does not prove itself is refused (owner decision: never shown, the RIZQIM team is told). Each
 * test breaks a healthy ledger by hand in one way and reads which invariant catches it and which row it names.
 */
class StatementUnbalancedTest extends TestCase
{
    use RefreshDatabase;
    use StatementFixtures;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();

        $this->moveTo('2026-09-01 09:00');
        $this->store = $this->v2Store('Buzilgan');
        $this->moveTo('2026-09-05 12:00');
        $this->onlineOrder($this->store, 'click', '300000.00', '30000.00');
        $this->moveTo('2026-09-12 12:00');
        $this->cashOrder($this->store, '100000.00', '10000.00');
        $this->legacyReferralRow($this->store, '50000.00');
        $this->moveTo('2026-09-20 12:00');
        $this->completedPayout($this->store, '80000.00');
        $this->moveTo('2026-10-08 12:00');
        $this->onlineOrder($this->store, 'payme', '200000.00', '20000.00');
        $this->moveTo('2026-10-20 12:00');

        // Healthy to begin with
        $this->statement($this->store, '2026-09-01', '2026-10-31');
        $this->assertSame([], $this->statements()->verifyHistory((int) $this->store->id));
    }

    /**
     * @return list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>
     */
    private function violations(string $from, string $to): array
    {
        try {
            $this->statement($this->store, $from, $to);
        } catch (StatementUnbalanced $e) {
            $this->assertSame((int) $this->store->id, $e->storeId);
            $this->assertStringContainsString("store {$this->store->id}", $e->getMessage());
            foreach ($e->violations as $violation) {
                $this->assertDoesNotMatchRegularExpression('/\d+\.\d{2}/', $violation['detail'], 'no figure leaves a refused statement');
            }

            return $e->violations;
        }

        $this->fail("The statement {$from}..{$to} was not refused");
    }

    /**
     * @param  list<array{invariant: string, account: string|null, row_id: int|null, detail: string}>  $violations
     * @return list<string>
     */
    private function names(array $violations): array
    {
        return array_map(fn (array $violation) => $violation['invariant'] . ':' . ($violation['account'] ?? '-'), $violations);
    }

    public function test_a_row_that_does_not_continue_the_chain(): void
    {
        // September's second wallet row is edited by hand: it no longer starts where the first one ended
        $row = StoreWalletTransaction::where('store_id', $this->store->id)->orderBy('id')->skip(1)->firstOrFail();
        DB::table('store_wallet_transactions')->where('id', $row->id)->update(['balance_before' => '1.00']);

        $violations = $this->violations('2026-09-01', '2026-09-30');
        $this->assertContains('chain:wallet', $this->names($violations));
        $this->assertSame((int) $row->id, collect($violations)->firstWhere('invariant', StatementUnbalanced::CHAIN)['row_id']);
        // The row's amount is no longer its movement either, and the period no longer adds up
        $this->assertContains('amount:wallet', $this->names($violations));
        $this->assertContains('balance:wallet', $this->names($violations));
        $this->assertNotContains('chain:debt', $this->names($violations));

        // A period without the row is still shown; the whole-history check names it
        $this->assertSame('2026-10-01', $this->statement($this->store, '2026-10-01', '2026-10-31')->period['from']);
        $this->assertContains('chain:wallet', $this->names($this->statements()->verifyHistory((int) $this->store->id)));
    }

    public function test_a_break_exactly_at_the_periods_start(): void
    {
        // October's first wallet row starts at a balance September did not end at (the amount edited with it, so the
        // row itself is whole and the rows after it still follow it)
        $row = StoreWalletTransaction::where('store_id', $this->store->id)->where('created_at', '>=', $this->at('2026-10-01 00:00'))->orderBy('id')->firstOrFail();
        $this->assertTrue(StoreWalletTransaction::where('store_id', $this->store->id)->where('id', '>', $row->id)->exists());
        DB::table('store_wallet_transactions')->where('id', $row->id)->update([
            'balance_before' => DB::raw('balance_before + 7'),
            'amount' => DB::raw('amount - 7'),
        ]);

        $violations = $this->violations('2026-10-01', '2026-10-31');
        $this->assertSame(['chain:wallet'], $this->names($violations));
        $this->assertNull($violations[0]['row_id']);
        $this->assertStringContainsString("period's first row", $violations[0]['detail']);
        // September, which ends before the edited row, is untouched
        $this->assertSame('2026-09-30', $this->statement($this->store, '2026-09-01', '2026-09-30')->period['to']);
    }

    public function test_an_amount_that_is_not_the_rows_movement(): void
    {
        $row = StoreTransaction::where('store_id', $this->store->id)->where('type', 'commission')->orderBy('id')->firstOrFail();
        DB::table('store_transactions')->where('id', $row->id)->update(['amount' => DB::raw('amount + 0.01')]);

        $violations = $this->violations('2026-09-01', '2026-09-30');
        $this->assertSame(['amount:debt'], $this->names($violations));
        $this->assertSame((int) $row->id, $violations[0]['row_id']);
    }

    public function test_a_platform_referral_bonus_row_must_not_move_the_debt(): void
    {
        $store = $this->store->fresh();
        StoreTransaction::create(['store_id' => $store->id, 'type' => 'referral_bonus', 'amount' => '5000.00', 'balance_before' => $store->debt_balance, 'balance_after' => $store->debt_balance, 'notes' => 'Referral bonus paid by the platform for referred user #1']);
        // As booked: the platform's cost, not the store's; the statement stands
        $statement = $this->statement($this->store, '2026-10-01', '2026-10-31');
        $this->assertSame(['amount' => '5000.00', 'count' => 1], $statement->referralBonus);
        $this->assertSame($store->debt_balance, $statement->accounts['debt']['closing']);

        $row = StoreTransaction::where('type', 'referral_bonus')->firstOrFail();
        DB::table('store_transactions')->where('id', $row->id)->update(['balance_after' => DB::raw('balance_after + 5000')]);
        $names = $this->names($this->violations('2026-10-01', '2026-10-31'));
        $this->assertContains('amount:debt', $names);
        $this->assertContains('live_balance:debt', $names);
    }

    public function test_a_row_of_an_unknown_type_or_shape(): void
    {
        $store = $this->store->fresh();
        $gift = StoreWalletTransaction::create(['store_id' => $store->id, 'type' => 'gift', 'amount' => '0.00', 'balance_before' => $store->wallet_balance, 'balance_after' => $store->wallet_balance]);
        $violations = $this->violations('2026-10-01', '2026-10-31');
        $this->assertSame(['partition:wallet'], $this->names($violations));
        $this->assertSame((int) $gift->id, $violations[0]['row_id']);
        $gift->delete();

        // A refund row of amount 0 says neither "commission returned" nor "money taken back"
        $refund = StoreTransaction::create(['store_id' => $store->id, 'type' => 'refund', 'amount' => '0.00', 'balance_before' => $store->debt_balance, 'balance_after' => $store->debt_balance]);
        $violations = $this->violations('2026-10-01', '2026-10-31');
        $this->assertSame(['partition:debt'], $this->names($violations));
        $this->assertSame((int) $refund->id, $violations[0]['row_id']);
        $refund->delete();

        // A wallet type on the debt ledger
        StoreTransaction::create(['store_id' => $store->id, 'type' => 'settlement', 'amount' => '0.00', 'balance_before' => $store->debt_balance, 'balance_after' => $store->debt_balance]);
        $this->assertSame(['partition:debt'], $this->names($this->violations('2026-10-01', '2026-10-31')));
    }

    public function test_a_balance_changed_without_a_ledger_row(): void
    {
        // Somebody edits the store's wallet by hand: the ledger no longer ends at it
        DB::table('stores')->where('id', $this->store->id)->update(['wallet_balance' => DB::raw('wallet_balance + 1000')]);

        $violations = $this->violations('2026-10-01', '2026-10-31');
        $this->assertSame(['live_balance:wallet'], $this->names($violations));
        // Also for a closed period after the last row, and for the whole history
        $this->assertSame(['live_balance:wallet'], $this->names($this->violations('2026-10-10', '2026-10-15')));
        $this->assertSame(['live_balance:wallet'], $this->names($this->statements()->verifyHistory((int) $this->store->id)));
        // A period that later rows follow is proven by those rows, not by the live balance
        $this->assertSame('2026-09-30', $this->statement($this->store, '2026-09-01', '2026-09-30')->period['to']);
    }

    public function test_a_payout_whose_netted_part_does_not_mirror(): void
    {
        // September's payout netted 50 000 of debt. A second "netted" pair is written by hand, each ledger whole in
        // itself, but the wallet gave 900 and the debt received 1 000
        $store = $this->store->fresh();
        $payout = $this->payout($store, '900.00');
        StoreWalletTransaction::create(['store_id' => $store->id, 'type' => 'payout', 'amount' => '-900.00', 'balance_before' => $store->wallet_balance, 'balance_after' => bcsub((string) $store->wallet_balance, '900', 2),
            'payout_request_id' => $payout->id, 'reference_id' => "payout:{$payout->id}", 'notes' => "Payout #{$payout->id}: netted against the store's debt"]);
        StoreTransaction::create(['store_id' => $store->id, 'type' => 'topup', 'amount' => '-1000.00', 'balance_before' => $store->debt_balance, 'balance_after' => bcsub((string) $store->debt_balance, '1000', 2),
            'payout_request_id' => $payout->id, 'reference_id' => "payout:{$payout->id}", 'notes' => "Payout #{$payout->id} netted: commission debt"]);
        DB::table('stores')->where('id', $store->id)->update(['wallet_balance' => DB::raw('wallet_balance - 900'), 'debt_balance' => DB::raw('debt_balance - 1000')]);

        $violations = $this->violations('2026-10-01', '2026-10-31');
        $this->assertSame(['netting_mirror:-'], $this->names($violations));
        $this->assertStringContainsString("payout #{$payout->id}", $violations[0]['detail']);
        $this->assertSame('2026-09-30', $this->statement($this->store, '2026-09-01', '2026-09-30')->period['to']);
    }
}
