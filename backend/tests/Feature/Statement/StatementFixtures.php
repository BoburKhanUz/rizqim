<?php

namespace Tests\Feature\Statement;

use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Enums\StoreTransactionType;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\PayoutRequest;
use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\User;
use App\Services\Finance\Adjustments\AdjustmentKind;
use App\Services\Finance\Adjustments\AdjustmentService;
use App\Services\Finance\LedgerService;
use App\Services\Finance\Payouts\PayoutService;
use App\Services\Finance\Reports\Statement\StatementAccount;
use App\Services\Finance\Reports\Statement\StatementLine;
use App\Services\Finance\Reports\Statement\StatementResult;
use App\Services\Finance\Reports\Statement\StatementSummaryRow;
use App\Services\Finance\Reports\Statement\StoreStatementService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Tests\Feature\AdminFinance\FinanceFixtures;

/**
 * T2: money operations through the real ledger writers (LedgerService, NettingService, PayoutService,
 * AdjustmentService) at chosen Tashkent moments, and the statement's invariants as assertions. Nothing here writes a
 * balance by hand, except legacyReferralRow (a row no writer produces any more), which keeps the chain itself.
 */
trait StatementFixtures
{
    use FinanceFixtures;

    private ?User $statementMember = null;

    private int $statementCustomers = 0;

    protected function statements(): StoreStatementService
    {
        return app(StoreStatementService::class);
    }

    /** Every ledger row booked from now on carries this Tashkent moment. */
    protected function moveTo(string $tashkent): void
    {
        $this->travelTo($this->at($tashkent));
    }

    protected function statement(Store $store, string $from, string $to): StatementResult
    {
        return $this->statements()->build($store->fresh(), $from, $to);
    }

    /** A delivered cash order (the store took the money itself): delivery books only the commission. */
    protected function cashOrder(Store $store, string $total, string $commission, array $attributes = []): Order
    {
        $order = $this->financeOrder($store, $attributes + ['total_price' => $total, 'commission_amount' => $commission]);
        $this->ledger()->processOrderDelivered($order);

        return $order->refresh();
    }

    /** A delivered order paid online to RIZQIM: commission, then the money to the debt first and the wallet. */
    protected function onlineOrder(Store $store, string $provider, string $total, string $commission, ?User $customer = null): Order
    {
        $order = $this->platformOrder($store, $provider, $total, $commission);
        if ($customer !== null) {
            $order->forceFill(['user_id' => $customer->id])->save();
        }
        $this->ledger()->processOrderDelivered($order->refresh());

        return $order->refresh();
    }

    /** An approved refund request for a part of the order: $refundedSoFar is everything given back including this part. */
    protected function refundPart(Order $order, string $part, string $refundedSoFar): void
    {
        $request = OrderRefundRequest::create([
            'order_id' => $order->id,
            'store_id' => $order->store_id,
            'amount' => $part,
            'status' => OrderRefundRequest::APPROVED,
            'reason' => 'Qisman qaytarish',
            'decided_at' => now(),
        ]);
        $this->ledger()->reverseDeliveredOrderShare($order, (int) $request->id, Money::of($refundedSoFar), Money::of($order->total_price));
    }

    protected function refundFully(Order $order): void
    {
        $this->ledger()->reverseDeliveredOrder($order);
        $order->forceFill(['status' => OrderStatus::REFUNDED])->saveQuietly();
    }

    /** A payout request completed now (the debt netted first, the rest to the card). */
    protected function completedPayout(Store $store, string $amount): PayoutRequest
    {
        $payout = $this->payout($store, $amount);

        return DB::transaction(fn () => app(PayoutService::class)->complete(PayoutRequest::whereKey($payout->id)->lockForUpdate()->firstOrFail(), null, 'Tasdiqlandi'));
    }

    protected function adjust(Store $store, AdjustmentKind $kind, string $amount): void
    {
        $this->statementMember ??= $this->makeMember(PlatformRole::FINANCE);
        $adjustment = app(AdjustmentService::class)->create($store->fresh(), $this->statementMember, $kind, Money::of($amount), 'Akt testi');
        $this->assertSame('applied', $adjustment->status, 'the adjustment is under the four-eyes threshold');
    }

    /**
     * A referral reward charged to the store, as it was booked before owner decision 3's addition: a COMMISSION row on
     * the debt with the referral note. No writer books it any more, so the row (and the balance) is written here.
     */
    protected function legacyReferralRow(Store $store, string $amount = '5000.00'): void
    {
        DB::transaction(function () use ($store, $amount) {
            $locked = Store::whereKey($store->id)->lock(Store::ledgerLock())->firstOrFail();
            $before = Money::of($locked->debt_balance);
            StoreTransaction::create([
                'store_id' => $locked->id,
                'type' => StoreTransactionType::COMMISSION->value,
                'amount' => Money::of($amount)->toString(),
                'balance_before' => $before->toString(),
                'balance_after' => $before->plus($amount)->toString(),
                'notes' => LedgerService::referralNote(77),
            ]);
            $locked->forceFill(['debt_balance' => $before->plus($amount)->toString()])->save();
        });
    }

    /** A customer somebody invited: their first qualifying order earns the referrer the platform's bonus. */
    protected function referredCustomer(): User
    {
        $n = ++$this->statementCustomers;
        $referrer = User::create(['name' => "Taklif qilgan {$n}", 'phone' => '+99890222' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => bcrypt('x')]);
        $customer = User::create(['name' => "Do'st {$n}", 'phone' => '+99890333' . str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'password' => bcrypt('x')]);
        $customer->forceFill(['referred_by' => $referrer->id])->save();

        return $customer->refresh();
    }

    /**
     * The statement's own invariants, re-derived from the JSON it answers (I1, I2, I8) and from the store row (I6).
     */
    protected function assertStatementProvesItself(StatementResult $statement, ?Store $liveStore = null): void
    {
        $data = $statement->toArray(true);
        $effects = Money::zero();

        foreach (StatementAccount::cases() as $account) {
            $view = $data['accounts'][$account->value];
            $lines = Money::zero();
            $count = 0;
            foreach ($view['lines'] as $line) {
                $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $line['amount']);
                $lines = $lines->plus($line['amount']);
                $count += $line['count'];
            }
            // I1 and I2: the shown lines alone carry the whole movement, and every row is in one of them
            $this->assertSame($view['closing'], Money::of($view['opening'])->plus($lines)->toString(), "{$account->value}: opening + lines = closing");
            $this->assertSame($view['movement'], $lines->toString(), "{$account->value}: movement");
            $platformRows = $account === StatementAccount::DEBT ? $data['platform']['referral_bonus']['count'] : 0;
            $this->assertSame($view['rows_count'], $count + $platformRows, "{$account->value}: every row is in exactly one line");

            if ($liveStore !== null) {
                $this->assertSame(Money::of($liveStore->getRawOriginal($account->balanceColumn()))->toString(), $view['closing'], "{$account->value}: closing is the live balance");
            }
        }

        // I8
        foreach ($data['summary'] as $row) {
            $effects = $effects->plus($row['net_effect']);
            if (!StatementSummaryRow::from($row['key'])->isTransfer()) {
                $this->assertSame($row['amount'], $row['net_effect']);
            }
        }
        $this->assertSame($data['net']['change'], $effects->toString(), 'the summary adds up to the change of the net position');
        $this->assertSame($data['net']['opening'], Money::of($data['accounts']['wallet']['opening'])->minus($data['accounts']['debt']['opening'])->toString());
        $this->assertSame($data['net']['closing'], Money::of($data['accounts']['wallet']['closing'])->minus($data['accounts']['debt']['closing'])->toString());
        $this->assertSame($data['net']['change'], Money::of($data['net']['closing'])->minus($data['net']['opening'])->toString());
        // I5 over the whole period (no payout straddles a boundary unless a test says so)
        $this->assertTrue(['balanced' => true] === $data['checks']);
    }

    /**
     * @return array<string, string> line key => amount, the lines that moved only
     */
    protected function movedLines(StatementResult $statement, StatementAccount $account): array
    {
        $moved = [];
        foreach (StatementLine::shownFor($account) as $line) {
            if ($statement->lineCount($line) > 0) {
                $moved[$line->value] = $statement->line($line) . ' x' . $statement->lineCount($line);
            }
        }

        return $moved;
    }
}
