<?php

namespace Tests\Feature\Courier;

use App\Domain\Courier\Dispatch\OrderDispatcher;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\Auth\StaffPhoneLoginService;
use App\Services\Auth\StaffReview;
use App\Services\Order\OrderTransitionException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Phase 7, K3 (docs/PHASE7_PLAN.md "Play tekshiruvchisi"): the reviewers' courier whose account was closed in the middle of a shift is followed no more. */
class ClosedReviewerTest extends TestCase
{
    use RefreshDatabase;
    use TrackingFixtures;

    private User $reviewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpCourierApp(['offer_mode' => 'assign']);
        $this->gps();
        $this->reviewer = User::factory()->create(['role' => UserRole::COURIER, 'store_id' => $this->store->id, 'branch_id' => $this->branch->id, 'phone' => null, 'telegram_id' => null]);
        app(StaffPhoneLoginService::class)->vouch($this->reviewer, '+998900000072');
        $this->reviewer->refresh()->forceFill(['is_app_review' => true])->save();
        config(['staff_review.store_id' => (string) $this->store->id, 'staff_review.apps.courier' => ['enabled' => true, 'phone' => '+998900000072', 'code' => '926405']]);
    }

    private function close(): void
    {
        config(['staff_review.apps.courier.enabled' => false]);
        $this->app->forgetScopedInstances();
        $this->assertTrue(app(StaffReview::class)->isClosed($this->reviewer->refresh()));
    }

    /** @return array<string, mixed>|null */
    private function row(): ?array
    {
        $this->app['auth']->forgetGuards();

        return collect($this->flushHeaders()->actingAs($this->manager, 'sanctum')->getJson('/api/v1/dispatch/couriers/live')->assertOk()->json('data'))->firstWhere('courier.id', $this->reviewer->id);
    }

    public function test_the_shift_ends_and_nothing_is_taken_from_the_phone(): void
    {
        $this->onShift($this->reviewer);
        $token = $this->ingest($this->reviewer);
        $this->locate($token, [$this->at(41.28)])->assertOk();
        // While the account is open the sweeps leave it alone
        $this->artisan('courier:signals-sweep');
        $this->artisan('courier:shifts-sweep');
        $this->assertTrue($this->shiftOf($this->reviewer)?->isOpen());
        $this->assertSame(41.28, $this->row()['position']['lat'] ?? null);

        $this->close();
        $this->travel(60)->seconds();
        $this->artisan('courier:signals-sweep');
        $this->assertFalse($this->shiftOf($this->reviewer)?->isOpen());
        $this->locate($token, [$this->at(41.2801)])->assertStatus(401);
        $this->assertNull($this->geo->read([$this->reviewer->id])->records[$this->reviewer->id] ?? null, 'nothing of where they were is left');
        $this->assertNull($this->row(), 'gone from the list of the staff');
    }

    /** With tracking off on the server the other sweep does it. */
    public function test_the_shift_ends_where_nobody_is_tracked(): void
    {
        $this->gps(false, false);
        $this->onShift($this->reviewer);
        $this->close();
        $this->artisan('courier:shifts-sweep');
        $this->assertFalse($this->shiftOf($this->reviewer)?->isOpen());
        $this->assertNull($this->row());
    }

    /** Offered to nobody and given nothing: not by the list the staff choose from, not by hand, not by the system. */
    public function test_a_closed_account_is_given_no_order(): void
    {
        $this->onShift($this->reviewer);
        $order = $this->deliveryOrder(OrderStatus::READY);
        $offered = function () use ($order): array {
            $this->app['auth']->forgetGuards();
            $listed = $this->flushHeaders()->actingAs($this->manager, 'sanctum')->getJson('/api/v1/couriers')->assertOk()->json('data');

            return [
                in_array($this->reviewer->id, array_column($listed, 'id'), true),
                app(OrderDispatcher::class)->candidates($order, $this->manager)->contains('id', $this->reviewer->id),
                $this->statuses()->leastLoadedCourier($order)?->is($this->reviewer),
            ];
        };
        User::query()->where('store_id', $this->store->id)->where('role', UserRole::COURIER->value)->whereKeyNot($this->reviewer->id)->update(['blocked_at' => now()]);
        $this->assertSame([true, true, true], $offered(), 'an open account works as any courier');

        $this->close();
        $this->assertSame([false, false, false], $offered());
        $this->expectException(OrderTransitionException::class);
        $this->statuses()->transition($order, OrderStatus::COURIER_ASSIGNED, $this->manager, ['courier_id' => $this->reviewer->id]);
    }

    /** Food on the way is nobody's to lose: the staff see whose it is and give it on, as with a blocked courier. */
    public function test_food_on_the_way_waits_for_the_staff(): void
    {
        $phone = $this->onShift($this->reviewer);
        $token = $this->ingest($this->reviewer);
        $delivery = $this->bring($phone, $this->assigned($this->reviewer), 'picked_up');
        $this->close();
        $this->artisan('courier:signals-sweep');
        $this->locate($token, [$this->at(41.2801)])->assertStatus(401);
        $this->assertSame([true, true, null], [$this->row()['needs_reassign'], $this->row()['on_shift'], $this->row()['position']]);
        $this->assertSame('picked_up', $delivery->refresh()->state->value);
    }
}
