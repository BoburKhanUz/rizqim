<?php

namespace Tests\Feature\BillingV2;

use App\Enums\DeviceApp;
use App\Models\Device;
use App\Models\Payment;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Admin\Metrics\MrrCalculator;
use App\Services\Admin\Monitoring\TerminalBusinessHours;
use App\Services\Admin\Stores\StoreHealthCalculator;
use App\Services\Finance\Billing\Entitlements;
use App\Services\Finance\TerminalCounter;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\PosBilling\PosBillingFixtures;
use Tests\TestCase;

/**
 * docs/BILLING.md: waiters' phones are unlimited and free. A waiter's phone pairs with a "Kassa (POS)" code like a till,
 * and says it runs the waiter app; only its word makes it a waiter's phone, so it is free until it does a till's work (a
 * shift, a payment, a refund, a cash movement: devices.till_since), and a till from then on.
 */
class WaiterPhoneBillingTest extends TestCase
{
    use BillingV2Fixtures;
    use PosBillingFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo($this->at('2026-10-02 12:00'));
        $this->setUpPosBilling();
        $this->withoutTrials();
        $this->billing()->assignPlan($this->store, $this->v2('start'), false, null, $this->at('2026-10-01 00:00'));
    }

    public function test_waiter_phones_paired_with_a_till_code_are_not_on_the_invoice(): void
    {
        $this->pairApp('waiter');
        $this->pairApp('waiter');

        $this->assertSame('149000.00', $this->invoiceOfOctober()->amount);
        $this->assertSame(1, SubscriptionInvoice::sole()->terminals_count);
    }

    public function test_a_second_till_still_is_on_the_invoice(): void
    {
        $this->pairApp('cashier');
        $this->pairApp(null);   // an app that does not say what it is: a till, as before

        $this->assertSame('267000.00', $this->invoiceOfOctober()->amount); // 149 000 + 2 × 59 000
    }

    public function test_a_till_that_says_it_is_a_waiters_phone_is_billed_from_its_first_shift(): void
    {
        $claimed = $this->pairApp('waiter');
        $this->assertNull($claimed['device']->refresh()->till_since);

        $this->travelTo($this->at('2026-10-15 09:00'));
        $token = $this->pinSession($claimed, $this->cashier);
        $this->pos('POST', '/shifts', ['opening_cash' => '100000'], $token)->assertCreated();   // never refused

        $this->assertEquals($this->at('2026-10-15 09:00'), $claimed['device']->refresh()->till_since);
        $this->assertArrayNotHasKey('till_since', $claimed['device']->toArray());
        $counter = app(TerminalCounter::class);
        $this->assertSame(1, $counter->maxConcurrent($this->store->id, $this->at('2026-10-01 00:00'), $this->at('2026-10-15 09:00')));
        $this->assertSame(2, $counter->maxConcurrent($this->store->id, $this->at('2026-10-01 00:00'), $this->at('2026-10-15 09:01')));
        $this->assertSame('208000.00', $this->invoiceOfOctober()->amount);
    }

    public function test_a_card_payment_into_another_tills_shift_makes_it_a_till_too(): void
    {
        $shift = $this->openShift();
        $claimed = $this->pairApp('waiter');
        $token = $this->pinSession($claimed, $this->cashier);
        $bill = $this->bill($this->posOrder([['Osh', '1', '50000']]), 'single', [], $token)->assertCreated()->json('data.bills.0.uuid');
        $this->assertSame(1, app(TerminalCounter::class)->activeNow($this->store->id));

        $this->pay($bill, [['tender' => 'card', 'amount' => '50000', 'card_type' => 'Humo', 'transaction_id' => '004512']], ['shift_uuid' => $shift->uuid], $token)->assertOk();

        $this->assertSame($claimed['device']->id, (int) Payment::whereNotNull('bill_id')->sole()->getAttribute('device_id'));
        $this->assertSame(2, app(TerminalCounter::class)->activeNow($this->store->id));
    }

    public function test_what_a_waiters_phone_does_itself_keeps_it_free(): void
    {
        $phone = $this->pairApp('waiter');
        $token = $this->pinSession($phone, $this->waiter);
        $order = $this->posOrder([['Osh', '1', '50000']], ['waiter_id' => $this->waiter->id]);
        $this->withBearer($token)->withHeaders(['X-Rizqim-App' => 'waiter'])->getJson('/api/v1/pos/bootstrap')->assertOk();
        $this->pos('POST', "/orders/{$order->uuid}/request-bill", [], $token)->assertOk();
        $this->bill($order->refresh(), 'single', [], $token)->assertSuccessful();

        $this->assertNull($phone['device']->refresh()->till_since);
        $this->assertSame('149000.00', $this->invoiceOfOctober()->amount);
    }

    public function test_an_old_phone_is_free_once_it_says_its_app_and_an_old_till_does_not_become_free_so(): void
    {
        $phone = $this->pairApp(null);
        $till = $this->pairApp(null);
        $this->openShift('0', $till['device']);
        $this->assertSame(3, app(TerminalCounter::class)->activeNow($this->store->id));

        foreach ([$phone, $till] as $terminal) {
            $token = $this->pinSession($terminal, $this->cashier);
            $this->withBearer($token)->withHeaders(['X-Rizqim-App' => 'waiter'])->getJson('/api/v1/pos/bootstrap')->assertOk();
            $this->assertSame(DeviceApp::WAITER, $terminal['device']->refresh()->app);
        }

        $this->assertSame(2, app(TerminalCounter::class)->activeNow($this->store->id));
        $this->assertSame('208000.00', $this->invoiceOfOctober()->amount);
    }

    public function test_a_device_that_changes_its_app_counts_by_the_pairings_that_live(): void
    {
        // The cashier app installed on a former waiter's phone pairs anew: one till more, the old pairing stays free
        $this->pairApp('waiter');
        $till = $this->pairApp('cashier');
        $this->assertSame(2, app(TerminalCounter::class)->activeNow($this->store->id));

        // The waiter app on a former till: a till until its old pairing is revoked
        $this->pairApp('waiter');
        $this->assertSame(2, app(TerminalCounter::class)->activeNow($this->store->id));
        $till['device']->forceFill(['revoked_at' => now()])->save();
        $this->assertSame(1, app(TerminalCounter::class)->activeNow($this->store->id));
    }

    public function test_the_panel_the_admin_and_the_mrr_do_not_count_waiter_phones(): void
    {
        $this->pairApp('waiter');
        $this->pairApp('waiter');

        $this->bearerless($this->owner)->getJson('/api/v1/owner/billing/entitlements')->assertOk()
            ->assertJsonPath('data.devices.pos.active', 1)->assertJsonPath('data.devices.pos.extra', 0)
            ->assertJsonPath('data.devices.waiter.unlimited', true);
        $overview = $this->billing()->overview($this->store);
        $this->assertSame(['active_now' => 1, 'counted' => 1], $overview['terminals']);
        $this->assertEquals(149000, $overview['next_invoice']['amount']);
        $this->assertSame('149000.00', $this->mrr());

        $this->pairApp('cashier');
        $this->assertSame('208000.00', $this->mrr());
    }

    public function test_waiter_phones_do_not_take_the_place_of_a_till_in_a_locked_store(): void
    {
        $this->pairApp('waiter');
        $this->billing()->run($this->at('2026-11-01 00:15'));
        $this->travelTo($this->at('2026-11-25 12:00'));
        app(Entitlements::class)->forget();   // one application for every request of a test
        $this->till['device']->forceFill(['revoked_at' => now()])->save();

        // The broken till is replaced although a waiter's phone is paired; a second till is refused
        $this->pairApp('cashier');
        $this->bearerless($this->owner)->postJson('/api/v1/owner/devices/pairing-codes', ['type' => 'pos', 'branch_id' => $this->branch->id])
            ->assertForbidden()->assertJsonPath('code', 'device_limit')->assertJsonPath('data.active', 1);
    }

    public function test_health_and_offline_monitoring_watch_tills_not_waiter_phones(): void
    {
        $phone = $this->pairApp('waiter');
        $phone['device']->forceFill(['last_seen_at' => now()->subDays(9)])->save();

        $watched = app(TerminalBusinessHours::class)->constrain(Device::query()->where('store_id', $this->store->id))->pluck('id')->all();
        $this->assertSame([$this->till['device']->id], $watched);
        $metrics = app(StoreHealthCalculator::class)->compute([$this->store->refresh()], CarbonImmutable::now())[$this->store->id]['metrics'];
        $this->assertSame([1, 0], [$metrics['terminals'], $metrics['terminals_silent']]);
    }

    public function test_the_migration_dates_the_terminals_that_had_a_shift(): void
    {
        $claimed = $this->pairApp('waiter');
        $phone = $this->pairApp('waiter');
        $this->openShift('0', $claimed['device']);
        Device::query()->update(['till_since' => null]);
        $this->assertSame(1, app(TerminalCounter::class)->activeNow($this->store->id));

        (require database_path('migrations/2027_01_17_100100_add_till_since_to_devices_table.php'))->up();

        $this->assertEquals($this->at('2026-10-02 12:00'), $claimed['device']->refresh()->till_since);
        $this->assertNull($phone['device']->refresh()->till_since);
        $this->assertSame(2, app(TerminalCounter::class)->activeNow($this->store->id));
    }

    private function mrr(): string
    {
        return (string) app(MrrCalculator::class)->at([CarbonImmutable::now()])[0]->byStore[$this->store->id];
    }

    private function bearerless(User $user): static
    {
        $this->withBearer(null);

        return $this->actingAs($user, 'sanctum');
    }

    /**
     * @return array{device: Device, token: string}
     */
    private function pairApp(?string $app): array
    {
        $code = $this->bearerless($this->owner)
            ->postJson('/api/v1/owner/devices/pairing-codes', ['type' => 'pos', 'branch_id' => $this->branch->id])
            ->assertCreated()->json('data.code');
        $paired = $this->withBearer(null)->postJson('/api/v1/devices/pair', ['code' => $code] + ($app !== null ? ['app' => $app] : []))->assertCreated();

        return ['device' => Device::where('uuid', $paired->json('data.device.uuid'))->sole(), 'token' => $paired->json('data.token')];
    }

    private function invoiceOfOctober(): SubscriptionInvoice
    {
        $this->billing()->run($this->at('2026-11-01 00:15'));

        return SubscriptionInvoice::where('period', '2026-10')->sole();
    }
}
