<?php

namespace Tests\Feature\Courier\Cash;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Earnings\CourierPay;
use App\Domain\Courier\Enums\CashBooking;
use App\Domain\Courier\Models\CourierCashEntry;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Models\DeliveryEvent;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 7, K2-FF: a booking that failed at the door and is tried again later (courier:cash-retry, or the courier paying in) is
 * the one that failed: who its courier was then decides, not who they have become since.
 */
class LateBookingTest extends TestCase
{
    use CashFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCash('100000', ['pay_mode' => 'delivery_fee']);
    }

    protected function tearDown(): void
    {
        CourierCashEntry::flushEventListeners();
        CourierCashEntry::clearBootedModels();
        parent::tearDown();
    }

    /** The customer's cash is still in their pocket: it is a debt, less the fee they earned. */
    public function test_a_courier_promoted_before_the_retry_owes_what_they_collected(): void
    {
        $delivery = $this->away(null, ['delivery_price' => 7000]);
        $this->failing(fn () => $this->applied($this->phone, 'delivered', $delivery));
        $this->assertSame([CashBooking::DUE, []], [$delivery->refresh()->cash_booking, $this->lines()]);
        $this->becomes($this->courier, UserRole::MANAGER);
        // Not booked yet, and shown as what it will be
        $this->assertSame(['balance' => '43000.00', 'held' => '0.00'], app(CourierCashBook::class)->outstanding($this->courier->id));
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame([['collected:50000.00', 'fee_kept:-7000.00'], '43000.00', CashBooking::BOOKED], [$this->lines(), $this->balance(), $delivery->refresh()->cash_booking]);
        $this->proven();
    }

    /** What a manager took at the door is the store's already: made a courier since, they owe nothing of it and keep no fee. */
    public function test_a_manager_demoted_before_the_retry_owes_nothing(): void
    {
        $delivery = $this->deliveredBy($this->manager);
        $this->assertSame([CashBooking::DUE, []], [$delivery->refresh()->cash_booking, $this->lines($this->manager)]);
        $this->becomes($this->manager, UserRole::COURIER);
        $this->assertNull(app(CourierCashBook::class)->outstanding($this->manager->id));
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame([['collected:50000.00', 'handover:-50000.00'], '0.00', CashBooking::BOOKED], [$this->lines($this->manager), $this->balance($this->manager), $delivery->refresh()->cash_booking]);
        $this->proven();
    }

    /** Paid online: the fee alone, owed to the courier by the store. */
    public function test_the_fee_of_an_online_order_is_kept_by_a_courier_promoted_since(): void
    {
        $delivery = $this->away(null, ['delivery_price' => 7000, 'payment_method' => 'paylov', 'payment_status' => 'paid']);
        $this->failing(fn () => $this->applied($this->phone, 'delivered', $delivery));
        $this->becomes($this->courier, UserRole::MANAGER);
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame([['fee_kept:-7000.00'], '-7000.00'], [$this->lines(), $this->balance()]);
        $this->proven();
    }

    /** Nothing changed since: booked as before, and a line of the journal without the mark (older, or it could not be written) asks who they are now. */
    public function test_without_the_mark_who_they_are_now_decides(): void
    {
        $delivery = $this->away(null, ['delivery_price' => 7000]);
        $this->failing(fn () => $this->applied($this->phone, 'delivered', $delivery));
        $line = DeliveryEvent::query()->where('delivery_id', $delivery->id)->where('type', 'delivered')->sole();
        $line->update(['payload' => array_diff_key($line->payload, ['cash_due' => true])]);
        $this->assertTrue(CourierPay::paid($delivery->refresh()));
        $this->artisan('courier:cash-retry')->assertSuccessful();
        $this->assertSame([['collected:50000.00', 'fee_kept:-7000.00'], '43000.00'], [$this->lines(), $this->balance()]);
        $this->proven();
    }

    private function deliveredBy(User $staff): Delivery
    {
        $delivery = $this->assigned($staff, ['payment_method' => 'cash', 'total_price' => 50000, 'delivery_price' => 7000]);
        $this->setStatus($delivery->order, $staff, 'on_the_way')->assertOk();
        $this->failing(fn () => $this->setStatus($delivery->order, $staff, 'delivered')->assertOk());

        return $delivery;
    }

    /** No line can be written to the accounts while $work runs. */
    private function failing(\Closure $work): void
    {
        $refuse = true;
        CourierCashEntry::creating(function () use (&$refuse) {
            if ($refuse) {
                throw new \RuntimeException('no line today');
            }
        });
        $work();
        $refuse = false;
    }

    private function becomes(User $user, UserRole $role): void
    {
        $user->forceFill(['role' => $role])->save();
        app()->forgetScopedInstances();
    }
}
