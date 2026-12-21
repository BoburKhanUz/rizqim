<?php

namespace Tests\Feature\Statement;

use App\Enums\SubscriptionInvoiceStatus;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreTransaction;
use App\Models\StoreWalletTransaction;
use App\Models\SubscriptionInvoice;
use App\Services\Finance\Adjustments\AdjustmentKind;
use App\Services\Finance\InvoiceVoidException;
use App\Services\Finance\Reports\Statement\StatementLine;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * T2: a seeded random run of 320 money operations over about 120 days through the real writers (many of them a few
 * seconds either side of the store's midnight: 18:59 / 19:01 UTC), then 30 random cuts a ≤ b < c of the calendar:
 * every statement proves itself (I1–I5, I8), [a, b] + [b + 1, c] = [a, c] line by line (I7), one period closes where
 * the next opens, and the statement up to now ends at the store's balances (I6). The seed is in the failure message.
 */
class StatementReconciliationPropertyTest extends TestCase
{
    use RefreshDatabase;
    use StatementFixtures;

    private const OPERATIONS = 320;

    private const CUTS = 30;

    private Store $store;

    private CarbonImmutable $clock;

    private string $billedMonth = '2026-08';

    /** @var array<int, array{order: Order, refunded: Money}> delivered orders that still hold money, by id */
    private array $open = [];

    /** @var array<string, int> */
    private array $done = [];

    /**
     * @return array<string, array{0: int}>
     */
    public static function seeds(): array
    {
        return ['seed 11' => [11], 'seed 2026' => [2026], 'seed 31337' => [31337], 'seed 77' => [77], 'seed 424242' => [424242]];
    }

    #[DataProvider('seeds')]
    public function test_random_histories_reconcile_at_every_cut(int $seed): void
    {
        mt_srand($seed);
        $this->withoutTrials();
        $this->clock = CarbonImmutable::parse('2026-08-01 08:00:00', 'Asia/Tashkent');
        $this->travelTo($this->clock->utc());
        $this->store = $this->v2Store("Tasodif {$seed}");
        $this->billing()->assignPlan($this->store, $this->v2('start'), false, null, $this->at('2026-08-01 00:00'));

        for ($i = 0; $i < self::OPERATIONS; $i++) {
            $this->tick();
            $this->operation();
        }
        $first = CarbonImmutable::parse('2026-08-01', 'Asia/Tashkent');
        $lastDay = $this->clock->startOfDay();
        $this->assertGreaterThanOrEqual(100, $first->diffInDays($lastDay), "seed {$seed}: the run spans the months");
        foreach (['online', 'cash', 'refund', 'part', 'topup', 'payout', 'adjust', 'billing', 'midnight'] as $kind) {
            $this->assertGreaterThan(0, $this->done[$kind] ?? 0, "seed {$seed}: no {$kind} operation ran");
        }

        // "Now" is two days after the last operation: the statement up to today is open and ends at the live balances
        $this->clock = $this->clock->addDays(2);
        $this->travelTo($this->clock->utc());
        $store = $this->store->fresh();
        $toNow = $this->statement($store, '2026-08-01', $this->clock->format('Y-m-d'));
        $this->assertTrue($toNow->period['is_open']);
        $this->assertStatementProvesItself($toNow, $store);
        $this->assertSame('0.00', $toNow->accounts['wallet']['opening']);
        $this->assertSame(StoreWalletTransaction::where('store_id', $store->id)->count(), $toNow->accounts['wallet']['rows_count']);
        $this->assertSame(StoreTransaction::where('store_id', $store->id)->count(), $toNow->accounts['debt']['rows_count']);
        $this->assertSame([], $this->statements()->verifyHistory((int) $store->id), "seed {$seed}: the whole history proves itself");
        // The run really exercised the statement: nearly every line moved, and payouts netted debt on both sides
        $moved = array_filter(StatementLine::cases(), fn (StatementLine $line) => $toNow->lineCount($line) > 0);
        $this->assertGreaterThanOrEqual(14, count($moved), "seed {$seed}: only " . implode(', ', array_map(fn (StatementLine $line) => $line->value, $moved)) . ' moved');
        $this->assertGreaterThan(0, $toNow->lineCount(StatementLine::WALLET_PAYOUT_NETTING), "seed {$seed}");
        $this->assertSame($toNow->line(StatementLine::WALLET_PAYOUT_NETTING), $toNow->line(StatementLine::DEBT_PAYOUT_NETTING), "seed {$seed}: the netted part mirrors");
        $this->assertGreaterThan(0, $toNow->referralBonus['count'], "seed {$seed}: no referral bonus was paid");

        $days = $first->diffInDays($this->clock->startOfDay());
        for ($cut = 0; $cut < self::CUTS; $cut++) {
            // a ≤ b < c, from a week before the first row to a week after the last one
            $points = [mt_rand(-7, (int) $days + 7), mt_rand(-7, (int) $days + 7), mt_rand(-7, (int) $days + 7)];
            sort($points);
            [$a, $b, $c] = $points;
            if ($c === $b) {
                $c++;
            }
            $day = fn (int $offset): string => $first->addDays($offset)->format('Y-m-d');
            $label = "seed {$seed}, cut {$day($a)} / {$day($b)} / {$day($c)}";

            $head = $this->statement($store, $day($a), $day($b));
            $tail = $this->statement($store, $day($b + 1), $day($c));
            $whole = $this->statement($store, $day($a), $day($c));
            foreach ([$head, $tail, $whole] as $statement) {
                $this->assertStatementProvesItself($statement);
            }

            foreach (['wallet', 'debt'] as $account) {
                $this->assertSame($head->accounts[$account]['closing'], $tail->accounts[$account]['opening'], "{$label}: {$account} closes where the next period opens");
                $this->assertSame($whole->accounts[$account]['opening'], $head->accounts[$account]['opening'], $label);
                $this->assertSame($whole->accounts[$account]['closing'], $tail->accounts[$account]['closing'], $label);
                $this->assertSame($whole->accounts[$account]['rows_count'], $head->accounts[$account]['rows_count'] + $tail->accounts[$account]['rows_count'], $label);
            }
            foreach (StatementLine::cases() as $line) {
                $this->assertSame($whole->line($line), Money::of($head->line($line))->plus($tail->line($line))->toString(), "{$label}: {$line->value}");
                $this->assertSame($whole->lineCount($line), $head->lineCount($line) + $tail->lineCount($line), "{$label}: {$line->value} rows");
            }
            $this->assertSame($whole->net['change'], Money::of($head->net['change'])->plus($tail->net['change'])->toString(), $label);
            $this->assertSame($whole->referralBonus['amount'], Money::of($head->referralBonus['amount'])->plus($tail->referralBonus['amount'])->toString(), $label);
        }
    }

    /**
     * Time moves on by one to fourteen hours; one step in six lands a few seconds before or after the store's midnight.
     */
    private function tick(): void
    {
        $next = $this->clock->addMinutes(mt_rand(60, 14 * 60))->addSeconds(mt_rand(0, 59));
        if (mt_rand(1, 6) === 1) {
            $midnight = $next->addDay()->startOfDay();
            $next = mt_rand(0, 1) === 1 ? $midnight->subSeconds(mt_rand(1, 59)) : $midnight->addSeconds(mt_rand(0, 59));
            $this->done['midnight'] = ($this->done['midnight'] ?? 0) + 1;
        }
        $this->clock = $next;
        $this->travelTo($next->utc());

        // The first billing run after a month began invoices the month before
        if ($next->format('Y-m') !== $this->billedMonth) {
            $this->billedMonth = $next->format('Y-m');
            $before = SubscriptionInvoice::where('store_id', $this->store->id)->count();
            $this->billing()->run(now());
            $this->done['billing'] = ($this->done['billing'] ?? 0) + SubscriptionInvoice::where('store_id', $this->store->id)->count() - $before;
        }
    }

    private function operation(): void
    {
        $store = $this->store->fresh();
        $wallet = Money::of($store->wallet_balance);
        $debt = Money::of($store->debt_balance);
        $roll = mt_rand(1, 100);

        $kind = match (true) {
            $roll <= 26 => 'online',
            $roll <= 44 => 'cash',
            $roll <= 54 => 'refund',
            $roll <= 66 => 'part',
            $roll <= 73 => 'topup',
            $roll <= 83 => 'payout',
            $roll <= 93 => 'adjust',
            $roll <= 96 => 'legacy',
            default => 'void',
        };

        switch ($kind) {
            case 'online':
                $total = mt_rand(200, 6000) * 100 + mt_rand(0, 99) / 100;
                $rate = [0, 5, 10, 12.5, 15][mt_rand(0, 4)];
                $order = $this->onlineOrder(
                    $store,
                    ['click', 'payme', 'keshbek', 'paylov'][mt_rand(0, 3)],
                    Money::of((string) $total)->toString(),
                    Money::of((string) $total)->percent((string) $rate)->toString(),
                    mt_rand(1, 5) === 1 ? $this->referredCustomer() : null,
                );
                $this->open[$order->id] = ['order' => $order, 'refunded' => Money::zero()];
                break;

            case 'cash':
                $total = mt_rand(100, 3000) * 100;
                $order = $this->cashOrder($store, Money::of((string) $total)->toString(), Money::of((string) $total)->percent((string) [0, 7, 10][mt_rand(0, 2)])->toString());
                $this->open[$order->id] = ['order' => $order, 'refunded' => Money::zero()];
                break;

            case 'refund':
            case 'part':
                if ($this->open === []) {
                    return;
                }
                $id = array_keys($this->open)[mt_rand(0, count($this->open) - 1)];
                ['order' => $order, 'refunded' => $refunded] = $this->open[$id];
                $left = Money::of($order->total_price)->minus($refunded);
                if ($kind === 'refund') {
                    $this->refundFully($order->fresh());
                    unset($this->open[$id]);
                    break;
                }
                // A third, a half or all of what is left, to the tiyin
                $part = [$left->percent('33.33'), $left->percent('50'), $left][mt_rand(0, 2)];
                if (!$part->isPositive()) {
                    return;
                }
                $this->refundPart($order->fresh(), $part->toString(), $refunded->plus($part)->toString());
                if ($part->equals($left)) {
                    unset($this->open[$id]);
                } else {
                    $this->open[$id]['refunded'] = $refunded->plus($part);
                }
                break;

            case 'topup':
                if (!$debt->isPositive()) {
                    return;
                }
                // Sometimes more than the debt: the store is in credit (a negative debt) afterwards
                $this->ledger()->reduceDebt($store, mt_rand(1, 5) === 1 ? $debt->plus('12345.67') : $debt->percent((string) mt_rand(10, 100)), 'Online top-up via Click');
                break;

            case 'payout':
                $amount = $wallet->percent((string) mt_rand(10, 100));
                if (!$amount->isPositive()) {
                    return;
                }
                $this->completedPayout($store, $amount->toString());
                break;

            case 'adjust':
                $adjustment = AdjustmentKind::cases()[mt_rand(0, 4)];
                $amount = Money::of((string) (mt_rand(100, 2000000) / 100));
                if ($adjustment === AdjustmentKind::WALLET_DEBIT && $wallet->isLessThan($amount)) {
                    return;
                }
                $this->adjust($store, $adjustment, $amount->toString());
                break;

            case 'legacy':
                $this->legacyReferralRow($store);
                break;

            case 'void':
                $invoice = SubscriptionInvoice::where('store_id', $store->id)->where('status', '!=', SubscriptionInvoiceStatus::VOID->value)->inRandomOrder()->first();
                if ($invoice === null) {
                    return;
                }
                try {
                    $this->billing()->voidInvoice($invoice, null, 'Tasodifiy bekor qilish');
                } catch (InvoiceVoidException) {
                    // A paid (or partly paid) invoice is not voided: nothing is booked
                    return;
                }
                break;
        }

        $this->done[$kind] = ($this->done[$kind] ?? 0) + 1;
    }
}
