<?php

namespace Tests\Unit\Finance;

use App\Enums\StoreTransactionType;
use App\Services\Finance\LedgerService;
use App\Services\Finance\Payouts\PayoutService;
use App\Services\Finance\Reports\Statement\StatementAccount;
use App\Services\Finance\Reports\Statement\StatementLine;
use App\Services\Finance\Reports\Statement\StatementSummaryRow;
use PHPUnit\Framework\TestCase;

/**
 * T2: every ledger row falls in exactly one statement line, and every line in exactly one summary row.
 */
class StatementLineTest extends TestCase
{
    /**
     * The whole table of docs/BILLING.md "Davr akti", row shape by row shape, as the writers book them.
     */
    public function test_every_shape_a_writer_books_maps_to_its_line(): void
    {
        $w = StatementAccount::WALLET;
        $d = StatementAccount::DEBT;
        //         account, type, sign, order, payout, referral note, netted note
        $cases = [
            [StatementLine::WALLET_COLLECTED, $w, 'settlement', 1, true, false, false, false],
            [StatementLine::WALLET_DELIVERY_SERVICE, $w, 'delivery_service', -1, true, false, false, false],
            [StatementLine::WALLET_COMMISSION, $w, 'commission', -1, true, false, false, false],
            [StatementLine::WALLET_COMMISSION_RETURNED, $w, 'refund', 1, true, false, false, false],
            [StatementLine::WALLET_REFUND_CLAWBACK, $w, 'refund', -1, true, false, false, false],
            [StatementLine::WALLET_PAYOUT_NETTING, $w, 'payout', -1, false, true, false, true],
            [StatementLine::WALLET_PAYOUTS, $w, 'payout', -1, false, true, false, false],
            // A payout from before P4-23: no payout link, no netting
            [StatementLine::WALLET_PAYOUTS, $w, 'payout', -1, false, false, false, false],
            [StatementLine::WALLET_ADJUSTMENTS, $w, 'adjustment', 1, false, false, false, false],
            [StatementLine::WALLET_ADJUSTMENTS, $w, 'adjustment', -1, false, false, false, false],
            [StatementLine::DEBT_DELIVERY_SERVICE, $d, 'delivery_service', 1, true, false, false, false],
            [StatementLine::DEBT_DELIVERY_SERVICE_RETURNED, $d, 'delivery_service', -1, true, false, false, false],
            [StatementLine::DEBT_COMMISSION, $d, 'commission', 1, true, false, false, false],
            [StatementLine::DEBT_REFERRAL_LEGACY, $d, 'commission', 1, true, false, true, false],
            [StatementLine::DEBT_COMMISSION_RETURNED, $d, 'refund', -1, true, false, false, false],
            [StatementLine::DEBT_REFUND_CLAWBACK, $d, 'refund', 1, true, false, false, false],
            [StatementLine::DEBT_COLLECTED_NETTING, $d, 'topup', -1, true, false, false, false],
            [StatementLine::DEBT_PAYOUT_NETTING, $d, 'topup', -1, false, true, false, false],
            [StatementLine::DEBT_STORE_TOPUPS, $d, 'topup', -1, false, false, false, false],
            [StatementLine::DEBT_SUBSCRIPTIONS, $d, 'subscription', 1, false, false, false, false],
            [StatementLine::DEBT_SUBSCRIPTION_VOIDS, $d, 'subscription', -1, false, false, false, false],
            [StatementLine::DEBT_ADJUSTMENTS, $d, 'adjustment', 1, false, false, false, false],
            [StatementLine::DEBT_ADJUSTMENTS, $d, 'adjustment', -1, false, false, false, false],
            [StatementLine::PLATFORM_REFERRAL_BONUS, $d, 'referral_bonus', 1, true, false, false, false],
            [StatementLine::PLATFORM_REFERRAL_BONUS, $d, 'referral_bonus', -1, true, false, false, false],
            // Shapes no writer books: the statement refuses itself
            [StatementLine::OTHER, $w, 'refund', 0, true, false, false, false],
            [StatementLine::OTHER, $d, 'refund', 0, true, false, false, false],
            [StatementLine::OTHER, $d, 'subscription', 0, false, false, false, false],
            [StatementLine::OTHER, $w, 'topup', -1, false, false, false, false],
            [StatementLine::OTHER, $w, 'subscription', 1, false, false, false, false],
            [StatementLine::OTHER, $w, 'referral_bonus', 1, true, false, false, false],
            [StatementLine::OTHER, $d, 'settlement', 1, true, false, false, false],
            [StatementLine::OTHER, $d, 'payout', -1, false, true, false, false],
            [StatementLine::OTHER, $w, 'delivery_service', 1, true, false, false, false],
            [StatementLine::OTHER, $d, 'delivery_service', 0, true, false, false, false],
            [StatementLine::OTHER, $w, 'gift', 1, false, false, false, false],
            [StatementLine::OTHER, $d, '', 1, false, false, false, false],
        ];

        $covered = [];
        foreach ($cases as [$expected, $account, $type, $sign, $order, $payout, $referral, $netted]) {
            $this->assertSame($expected, StatementLine::classify($account, $type, $sign, $order, $payout, $referral, $netted), "{$account->value} {$type} sign {$sign}");
            $covered[$expected->value] = true;
        }
        $this->assertSame([], array_values(array_filter(StatementLine::cases(), fn (StatementLine $line) => !isset($covered[$line->value]))), 'every line has a case here');
    }

    /**
     * The full grid: every type (also one the enum does not know yet) × account × sign × links × notes gives exactly
     * one line, of that account (or OTHER). A new StoreTransactionType case without a mapping makes classify() throw
     * (UnhandledMatchError), so it fails here before it reaches a statement.
     */
    public function test_the_whole_grid_is_total_and_stays_on_its_account(): void
    {
        $types = [...array_map(fn (StoreTransactionType $type) => $type->value, StoreTransactionType::cases()), 'unknown_type'];
        $booleans = [false, true];
        $seen = 0;

        foreach (StatementAccount::cases() as $account) {
            foreach ($types as $type) {
                foreach ([-1, 0, 1] as $sign) {
                    foreach ($booleans as $order) {
                        foreach ($booleans as $payout) {
                            foreach ($booleans as $referral) {
                                foreach ($booleans as $netted) {
                                    $line = StatementLine::classify($account, $type, $sign, $order, $payout, $referral, $netted);
                                    $this->assertContains($line->account(), [$account, null], "{$account->value} {$type}: {$line->value}");
                                    $seen++;
                                }
                            }
                        }
                    }
                }
            }
        }

        $this->assertSame(2 * 10 * 3 * 16, $seen);
        // Order beats payout on a debt top-up (a platform-collected order's netting), whatever else is set
        $this->assertSame(StatementLine::DEBT_COLLECTED_NETTING, StatementLine::classify(StatementAccount::DEBT, 'topup', -1, true, true, false, false));
        // A referral bonus is the platform's whatever its sign; an unknown type is never guessed
        $this->assertSame(StatementLine::OTHER, StatementLine::classify(StatementAccount::DEBT, 'unknown_type', 1, true, true, true, true));
    }

    public function test_a_row_from_the_database_is_classified_by_the_same_rules(): void
    {
        $row = fn (array $attributes) => (object) ($attributes + ['type' => 'topup', 'amount' => '-100.00', 'order_id' => null, 'payout_request_id' => null, 'reference_id' => null, 'notes' => null]);

        $this->assertSame(StatementLine::DEBT_STORE_TOPUPS, StatementLine::ofRow(StatementAccount::DEBT, $row([])));
        $this->assertSame(StatementLine::DEBT_PAYOUT_NETTING, StatementLine::ofRow(StatementAccount::DEBT, $row(['payout_request_id' => 4])));
        // The payout request was deleted since: the reference still names it
        $this->assertSame(StatementLine::DEBT_PAYOUT_NETTING, StatementLine::ofRow(StatementAccount::DEBT, $row(['reference_id' => 'payout:4'])));
        $this->assertSame(StatementLine::DEBT_COLLECTED_NETTING, StatementLine::ofRow(StatementAccount::DEBT, $row(['order_id' => 9, 'reference_id' => 'a-uuid'])));
        $this->assertSame(StatementLine::DEBT_REFERRAL_LEGACY, StatementLine::ofRow(StatementAccount::DEBT, $row(['type' => 'commission', 'amount' => '5000.00', 'notes' => LedgerService::referralNote(12)])));
        $this->assertSame(StatementLine::DEBT_COMMISSION, StatementLine::ofRow(StatementAccount::DEBT, $row(['type' => 'commission', 'amount' => '5000.00', 'notes' => 'Commission deduction for order #AB12'])));
        $this->assertSame(StatementLine::WALLET_PAYOUT_NETTING, StatementLine::ofRow(StatementAccount::WALLET, $row(['type' => 'payout', 'payout_request_id' => 4, 'notes' => 'Payout #4: ' . PayoutService::NETTED_NOTE])));
        $this->assertSame(StatementLine::WALLET_PAYOUTS, StatementLine::ofRow(StatementAccount::WALLET, $row(['type' => 'payout', 'payout_request_id' => 4, 'notes' => 'Payout completed to card: 8600123456789012'])));
        $this->assertSame(StatementLine::OTHER, StatementLine::ofRow(StatementAccount::WALLET, $row(['type' => 'refund', 'amount' => '0.00'])));

        // The SQL patterns say the same as the PHP checks
        $this->assertSame('Referral cashback reward cost%', StatementLine::referralNoteLike());
        $this->assertSame("%: netted against the store's debt", StatementLine::nettedNoteLike());
        $this->assertTrue(StatementLine::isNettedNote("Payout #12: netted against the store's debt"));
        $this->assertFalse(StatementLine::isNettedNote('Payout completed to card: 8600 **** **** 9012'));
    }

    public function test_every_shown_line_belongs_to_exactly_one_summary_row(): void
    {
        $owners = [];
        foreach (StatementSummaryRow::cases() as $row) {
            foreach ($row->lines() as $line) {
                $this->assertArrayNotHasKey($line->value, $owners, "{$line->value} is in two summary rows");
                $owners[$line->value] = $row;
            }
        }

        $shown = [...StatementLine::shownFor(StatementAccount::WALLET), ...StatementLine::shownFor(StatementAccount::DEBT)];
        $this->assertCount(20, $shown);
        foreach ($shown as $line) {
            $this->assertArrayHasKey($line->value, $owners, "{$line->value} is in no summary row");
        }
        $this->assertCount(20, $owners);
        $this->assertNotContains(StatementLine::OTHER, $shown);
        $this->assertNotContains(StatementLine::PLATFORM_REFERRAL_BONUS, $shown);
        $this->assertSame([StatementSummaryRow::PAYOUT_NETTING], array_values(array_filter(StatementSummaryRow::cases(), fn (StatementSummaryRow $row) => $row->isTransfer())));
    }
}
