<?php

namespace Tests\Feature\Courier\Notify;

use App\Domain\Courier\Cash\CashAccounts;
use App\Domain\Courier\Models\CourierCashHandover;
use App\Models\NotificationLog;
use App\Models\TelegramAction;
use App\Models\User;
use Tests\Feature\Courier\Cash\CashRaces;
use Tests\Feature\Courier\DispatchMessageFixtures;
use Tests\TestCase;

/**
 * Phase 7, K2-S5 (I-6): two managers press "Pulni oldim" at the same moment, each on a connection of their own; and two
 * refusals at once are one notice.
 */
class CashButtonRaceTest extends TestCase
{
    use CashNoticeFixtures, CashRaces, DispatchMessageFixtures {
        CashRaces::tearDown as private leaveNoStore;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpRaces('0');
        $this->setUpMessages();
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            // Committed as everything here; the purge of the store would only take the person's name off them
            NotificationLog::query()->whereIn('user_id', User::query()->where('store_id', $this->store->id)->select('id'))->orWhere('user_id', $this->customer->id)->delete();
        }
        $this->leaveNoStore();
    }

    public function test_two_managers_at_once_book_the_money_once(): void
    {
        foreach (range(1, 3) as $round) {
            $delivery = $this->refusedPickup();
            $token = $this->token();
            // Both are at the account before either has it
            $results = $this->race(3, fn (int $i) => $this->press([$this->manager, $this->owner, $this->manager][$i], $token),
                fn () => app(CashAccounts::class)->lock($this->store->id, [$this->courier->id]), 400_000);
            sort($results);
            $this->assertSame(['no_change', 'no_change', 'success'], $results, "round {$round}");
            $this->assertSame([$round, '-50000.00'], [CourierCashHandover::query()->where('store_id', $this->store->id)->count(), $this->balance()]);
            $this->applied($this->phone, 'picked_up', $delivery);
            $this->applied($this->phone, 'delivered', $delivery);
            $this->assertSame('0.00', $this->balance());
        }
        $this->proven();
    }

    public function test_a_button_and_the_mini_app_do_not_take_the_same_debt_twice(): void
    {
        $this->refusedPickup();
        $token = $this->token();
        $results = $this->race(2, fn (int $i) => $i === 0 ? $this->press($this->manager, $token) : (string) $this->receive($this->courier, '50000', 'mini', $this->owner)->getStatusCode(),
            fn () => app(CashAccounts::class)->lock($this->store->id, [$this->courier->id]), 400_000);
        $this->assertContains($results, [['success', '422'], ['invalid_transition', '200']], json_encode($results) ?: '');
        $this->assertSame([1, '-50000.00'], [CourierCashHandover::query()->where('store_id', $this->store->id)->count(), $this->balance()]);
        $this->proven();
    }

    public function test_two_refusals_at_once_are_one_notice(): void
    {
        $delivery = $this->accepted();
        $this->race(3, fn (int $i) => (string) $this->setStatus($delivery->order, $this->courier, 'on_the_way')->getStatusCode());
        $this->assertSame(1, TelegramAction::query()->where('order_id', $delivery->order_id)->where('action', 'like', 'cash_due:%')->count());
    }
}
