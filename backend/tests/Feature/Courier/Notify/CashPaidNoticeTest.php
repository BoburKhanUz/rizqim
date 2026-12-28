<?php

namespace Tests\Feature\Courier\Notify;

use App\Domain\Courier\Cash\CashGlance;
use App\Domain\Courier\Cash\CashOffice;
use App\Domain\Courier\Cash\CashText;
use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Domain\Courier\Models\Delivery;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7, K2-FN (docs/PHASE7_PLAN.md 5.4): "Kuryer to'lagan" lets food out of the store. A notice says it only while every
 * order that waits for this courier may go out by the reckoning of the pickup, and takes it back when that is over; and
 * money that was taken is never left unbooked without a word.
 */
class CashPaidNoticeTest extends TestCase
{
    use CashNoticeFixtures;
    use RefreshDatabase;

    private const PAID = "Kuryer to'lagan";

    private const NOT_ALL = "puli hamma buyurtmasiga yetmaydi";

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpNotices();
    }

    public function test_one_payment_for_two_orders_is_not_the_payment_of_both(): void
    {
        [$one, $two] = $this->bothRefused();
        [$first, $second] = [$this->buttonOf($one), $this->buttonOf($two)];
        $this->assertSame('success', $this->press($this->manager, $first));
        foreach ([$one, $two] as $delivery) {
            $this->assertStringNotContainsString(self::PAID, $this->says($delivery));
            $this->assertStringContainsString(self::NOT_ALL, $this->says($delivery));
            $this->assertStringContainsString("yana to'laydi: 50 000 so'm", $this->says($delivery));
        }

        // The manager took the cash of both, and presses the second button: it is said where the first sum went and what is left
        $this->assertNotSame($second, $this->buttonOf($two));
        $this->assertSame('invalid_transition', $this->press($this->manager, $second));
        $this->assertSame("50 000 so'm #{$one->order->short_code} buyurtma uchun yozilgan. Yana 50 000 so'm kerak: pul sizda bo'lsa, yangi tugmani bosing. Hozir hech narsa yozilmadi.", $this->answered());
        $this->assertSame(1, CourierCashHandover::query()->count());

        // The first one pressed again says the same
        $this->assertSame('no_change', $this->press($this->manager, $first));
        $this->assertSame("Bu pul allaqachon qabul qilingan: 50 000 so'm. Yana 50 000 so'm kerak: pul sizda bo'lsa, yangi tugmani bosing.", $this->answered());

        $this->assertSame('success', $this->press($this->manager, $this->buttonOf($two)));
        $this->assertSame('-100000.00', $this->balance());
        foreach ([$one, $two] as $delivery) {
            $this->assertStringContainsString(self::PAID, $this->says($delivery));
            $this->assertNull($this->buttonOf($delivery));
        }
        $this->applied($this->phone, 'picked_up', $two);
        $this->applied($this->phone, 'picked_up', $one);
        $this->assertSame([], $this->remembered());
        $this->proven();
    }

    public function test_the_first_order_to_leave_takes_the_money_with_it(): void
    {
        [$one, $two] = $this->bothRefused();
        $second = $this->buttonOf($two);
        $this->receive($this->courier, '50000')->assertOk();
        $this->assertStringContainsString(self::NOT_ALL, $this->says($one));
        $this->applied($this->phone, 'picked_up', $one);
        $this->assertStringContainsString(self::PAID, $this->says($one));
        $this->assertStringContainsString("olib ketishdan oldin to'laydi: 50 000 so'm", $this->says($two));

        // Taken in the Mini App for no order in particular: the sum is the same as on the old button, and still it was not this order's
        $this->assertSame('invalid_transition', $this->press($this->manager, $second));
        $this->assertSame("50 000 so'm yozilgan, u kuryerning boshqa buyurtmasiga ketgan. Yana 50 000 so'm kerak: pul sizda bo'lsa, yangi tugmani bosing. Hozir hech narsa yozilmadi.", $this->answered());

        // Refused at the counter after all: that is news, an edit makes no sound
        $this->forgetMessages();
        $this->refuse($two);
        $this->assertCount(1, $this->telegram('sendMessage'));
        $this->refuse($two);
        $this->assertCount(1, $this->telegram('sendMessage'));
        $this->assertSame('success', $this->press($this->manager, $this->buttonOf($two)));
        $this->assertStringContainsString(self::PAID, $this->says($two));
        $this->applied($this->phone, 'picked_up', $two);
        $this->assertSame([], $this->remembered());
    }

    public function test_three_orders_and_the_money_of_two(): void
    {
        [$one, $two] = $this->bothRefused();
        $three = $this->accepted();
        $this->refuse($three);
        $this->receive($this->courier, '100000')->assertOk();
        foreach ([$one, $two, $three] as $delivery) {
            $this->assertStringContainsString("yana to'laydi: 50 000 so'm", $this->says($delivery));
        }
        $this->applied($this->phone, 'picked_up', $one);
        $this->assertStringContainsString("yana to'laydi: 50 000 so'm", $this->says($two));
        // The third goes back to the store unpaid for: what is left is the second one's
        $this->setStatus($three->order, $this->owner, 'canceled')->assertOk();
        $this->assertStringContainsString("Bu so'rov yopildi", $this->says($three));
        $this->assertStringContainsString(self::PAID, $this->says($two));
        $this->applied($this->phone, 'picked_up', $two);
    }

    /** Paid, and then another order of the courier takes the credit out of the door. */
    public function test_an_order_accepted_later_that_takes_the_credit_takes_the_word_back(): void
    {
        $delivery = $this->refusedPickup();
        $this->receive($this->courier, '50000')->assertOk();
        $this->assertStringContainsString(self::PAID, $this->says($delivery));
        $later = $this->accepted();
        $this->assertStringContainsString(self::NOT_ALL, $this->says($delivery));
        $this->applied($this->phone, 'picked_up', $later);
        $this->assertStringContainsString("Kuryer pul to'lashi kerak", $this->says($delivery));
        $this->assertSame('success', $this->press($this->manager, $this->buttonOf($delivery)));
        $this->assertStringContainsString(self::PAID, $this->says($delivery));
        $this->applied($this->phone, 'picked_up', $delivery);
    }

    public function test_money_given_back_takes_the_word_back(): void
    {
        $delivery = $this->refusedPickup();
        $first = $this->buttonOf($delivery);
        $this->receive($this->courier, '50000')->assertOk();
        $this->payout($this->courier, '50000', null, $this->owner)->assertOk();
        $this->assertStringContainsString("to'laydi: 50 000 so'm", $this->says($delivery));
        $this->assertNotNull($this->buttonOf($delivery));
        $this->assertSame('invalid_transition', $this->press($this->manager, $first));
        $this->assertStringStartsWith("50 000 so'm yozilgan, u bu buyurtmaga yetmaydi. Yana 50 000 so'm kerak:", $this->answered());
    }

    /** Point 12: a part was paid, and trust did the rest. */
    public function test_a_part_and_a_raised_limit_are_not_a_payment(): void
    {
        foreach (['20000', '30000'] as $part) {
            $delivery = $this->refusedPickup();
            $this->receive($this->courier, $part)->assertOk();
            $this->limit('100000');
            $this->assertStringNotContainsString(self::PAID, $this->says($delivery));
            $this->assertStringContainsString("Hozir pul to'lash shart emas.", $this->says($delivery));
            // The rest after all
            $this->receive($this->courier, bcsub('50000', $part))->assertOk();
            $this->assertStringContainsString(self::PAID, $this->says($delivery));
            $this->limit('0');
            $this->applied($this->phone, 'picked_up', $delivery);
            $this->applied($this->phone, 'delivered', $delivery);
        }
        // Two orders, the money of one, and trust for the other
        [$one, $two] = $this->bothRefused();
        $this->receive($this->courier, '50000')->assertOk();
        $this->limit('50000');
        foreach ([$one, $two] as $delivery) {
            $this->assertStringContainsString("Hozir pul to'lash shart emas.", $this->says($delivery));
        }
    }

    /** With a limit the ask is what goes above it: paid is what was asked, not the price of the food. */
    public function test_with_a_limit_the_sum_that_was_asked_is_the_payment(): void
    {
        $this->limit('20000');
        $delivery = $this->refusedPickup();
        $this->assertStringContainsString("to'laydi: 30 000 so'm", $this->says($delivery));
        $this->limit('30000');
        $this->assertStringContainsString("to'laydi: 20 000 so'm", $this->says($delivery));
        $this->assertSame('success', $this->press($this->manager, $this->buttonOf($delivery)));
        $this->assertStringContainsString(self::PAID, $this->says($delivery));
        $this->limit('0');
        $this->assertStringContainsString("to'laydi: 30 000 so'm", $this->says($delivery));
        $this->assertSame('success', $this->press($this->manager, $this->buttonOf($delivery)));
        $this->applied($this->phone, 'picked_up', $delivery);
    }

    public function test_food_handed_over_without_the_money_was_not_paid_for(): void
    {
        $delivery = $this->refusedPickup();
        $this->receive($this->courier, '20000')->assertOk();
        $this->dispatch($this->manager, 'POST', "deliveries/{$delivery->uuid}/pickup", ['override_limit' => true])->assertOk();
        $this->assertStringNotContainsString(self::PAID, $this->says($delivery));
        $this->assertStringContainsString('Buyurtma olib ketilgan.', $this->says($delivery));
        $this->assertSame([], $this->remembered());
    }

    public function test_a_payment_is_said_to_a_button_that_is_not_needed_any_more(): void
    {
        [$one, $two] = $this->bothRefused();
        $second = $this->buttonOf($two);
        $this->receive($this->courier, '100000')->assertOk();
        $this->assertSame('invalid_transition', $this->press($this->manager, $second));
        $this->assertSame("Kuryer hozir bu buyurtma uchun pul to'lashi shart emas: undan olingan 100 000 so'm yozilgan. Hozir hech narsa yozilmadi.", $this->answered());
        $this->assertStringContainsString(self::PAID, $this->says($one));
    }

    public function test_where_a_till_is_open_the_rest_goes_there(): void
    {
        [$one, $two] = $this->bothRefused();
        [$first, $second] = [$this->buttonOf($one), $this->buttonOf($two)];
        $this->press($this->manager, $first);
        $this->openTill();
        $this->assertSame('invalid_transition', $this->press($this->manager, $second));
        $this->assertSame("50 000 so'm #{$one->order->short_code} buyurtma uchun yozilgan. Yana 50 000 so'm kerak: kassa ochiq, pulni kassada qabul qiling. Hozir hech narsa yozilmadi.", $this->answered());
        $this->assertNull($this->buttonOf($two));
        $this->assertStringContainsString(self::NOT_ALL, $this->says($two));
    }

    /**
     * Whatever happened before: "paid" is said only while all the waiting orders fit in the limit together, and an order that
     * would be refused now says the very sum of the refusal.
     */
    public function test_the_word_and_the_pickup_never_disagree(): void
    {
        mt_srand(20261228);
        $orders = [];
        $said = ['paid' => 0, 'some' => 0, 'due' => 0];
        $waiting = function () use (&$orders) {
            return array_values(array_filter($orders, fn (Delivery $delivery) => $delivery->refresh()->state->value === 'accepted'));
        };
        for ($step = 0; $step < 80; $step++) {
            $here = $waiting();
            $pick = $here === [] ? null : $here[mt_rand(0, count($here) - 1)];
            $what = $pick === null ? 0 : mt_rand(0, 19);
            match (true) {
                $what < 5 && count($here) < 3 => $orders[] = $this->accepted(null, ['total_price' => mt_rand(1, 5) * 10000]),
                $what < 9 => $this->receive($this->courier, $this->missing($here)->isPositive() && mt_rand(0, 1) === 0 ? $this->missing($here)->toString() : (string) (mt_rand(1, 6) * 10000)),
                $what === 9 => $this->payout($this->courier, '10000', null, $this->owner),
                $what === 10 => $this->limit((string) (mt_rand(0, 2) * 20000)),
                $what === 11 => $this->setStatus($pick->order, $this->owner, 'canceled')->assertOk(),
                default => $this->act($this->phone, 'picked_up', $pick),
            };
            $this->travel(1)->minutes();

            $here = $waiting();
            foreach ($here as $delivery) {
                $text = $this->says($delivery, '');
                $due = app(CourierCashBook::class)->dueAtPickup($delivery->order, $delivery, $this->courier->id);
                app(CashGlance::class)->forget();
                if (str_contains($text, self::PAID)) {
                    $said['paid']++;
                    $this->assertTrue($this->missing($here)->isZero(), "step {$step}");
                } elseif ($text !== '' && Money::of($due)->isPositive()) {
                    $said['due']++;
                    $this->assertStringContainsString("olib ketishdan oldin to'laydi: " . CashText::sum(Money::of($due)), $text, "step {$step}");
                } elseif (str_contains($text, self::NOT_ALL)) {
                    $said['some']++;
                    $this->assertStringContainsString("yana to'laydi: " . CashText::sum($this->missing($here)), $text, "step {$step}");
                }
            }
        }
        $this->assertGreaterThan(2, min($said), 'the play says each of them now and then: ' . json_encode($said));
        $this->proven();
    }

    /** What the courier still pays before every one of $waiting may leave. */
    private function missing(array $waiting): Money
    {
        $position = app(CourierCashBook::class)->summary($this->store->id, $this->courier->id) ?? [];
        $all = Money::sum(...array_map(fn (Delivery $delivery) => (string) $delivery->order->total_price, $waiting));

        return Money::max($all->plus($position['balance'])->plus($position['held'])->minus($position['limit']), 0);
    }

    /** @return array{Delivery, Delivery} two orders of 50 000, both refused */
    private function bothRefused(): array
    {
        [$one, $two] = [$this->accepted(), $this->accepted()];
        $this->forgetMessages();
        $this->refuse($one);
        $this->refuse($two);

        return [$one, $two];
    }

    private function limit(string $limit): void
    {
        app(CashOffice::class)->setLimit($this->store->id, $this->courier->id, Money::of($limit), $this->owner);
    }
}
