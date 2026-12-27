<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\Jobs\SendAlertTest;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\DeviceType;
use App\Enums\UserRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Testing\TestResponse;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H0-S1 (docs/PHASE8_PLAN.md 4.5, 4.7, 5.3): a person's own alarms and their own phone.
 */
class AlertSettingsTest extends TestCase
{
    use AlertEngineFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
    }

    // --- subscriptions and "not at work" ------------------------------------------------------------------------------

    public function test_the_list_holds_what_the_person_changed_and_is_replaced_whole(): void
    {
        $this->actingAs($this->owner, 'sanctum');
        $this->assertSame(PartnerContract::response('subscriptions.show.default'), $this->getJson('/api/v1/me/order-alert-subscriptions')->assertOk()->json());
        $one = $this->branch->id;
        $two = $this->otherBranch->id;

        $body = $this->save([[$two, 'off'], [null, 'escalation'], [$one, 'ring']])->assertOk()->json();
        PartnerContract::assertMatches('subscriptions.update', $body);
        $this->assertSame([['branch_id' => null, 'mode' => 'escalation'], ['branch_id' => $one, 'mode' => 'ring'], ['branch_id' => $two, 'mode' => 'off']], $body['data']['subscriptions']);
        $this->away(['minutes' => 120])->assertOk()->assertExactJson(['success' => true, 'message' => 'OK', 'data' => ['away_until' => '2027-01-15T10:00:00.000Z']]);

        // Left out, or null: the default again. "Not at work" is not touched
        $body = $this->save([[$one, 'ring'], [$two, null]])->assertOk()->json();
        $this->assertSame([[['branch_id' => $one, 'mode' => 'ring']], '2027-01-15T10:00:00.000Z'], [$body['data']['subscriptions'], $body['data']['away_until']]);
        $this->assertSame([null, $one], OrderAlertSubscription::query()->orderByRaw('branch_id nulls first')->pluck('branch_id')->all());

        $this->away(['until' => null])->assertOk()->assertJsonPath('data.away_until', null);
        $this->save([])->assertOk()->assertJsonPath('data.subscriptions', []);
        $this->assertSame(0, OrderAlertSubscription::query()->count());
    }

    public function test_away_that_is_over_is_not_shown(): void
    {
        $this->actingAs($this->owner, 'sanctum');
        $this->away(['until' => '2027-01-15T13:30:00+05:00'])->assertOk()->assertJsonPath('data.away_until', '2027-01-15T08:30:00.000Z');
        Carbon::setTestNow($this->start->copy()->addMinutes(31));
        $this->getJson('/api/v1/me/order-alert-subscriptions')->assertJsonPath('data.away_until', null);
    }

    public function test_only_a_branch_of_the_callers_can_be_named(): void
    {
        $foreign = $this->makeBranch($this->makeStore('Other'), 'B');
        $this->actingAs($this->owner, 'sanctum');
        $this->save([[$this->branch->id, 'ring'], [$foreign->id, 'ring']])->assertStatus(422)->assertJsonPath('data.reason', 'validation')
            ->assertJsonStructure(['errors' => ['subscriptions.1.branch_id']]);
        $this->actingAs($this->manager, 'sanctum');
        $this->save([[$this->otherBranch->id, 'ring']])->assertStatus(422);
        $this->assertSame(0, OrderAlertSubscription::query()->count());
        $this->save([[$this->branch->id, 'escalation'], [null, 'ring']])->assertOk();
    }

    public function test_the_last_one_who_hears_a_branch_can_neither_leave_nor_switch_it_off(): void
    {
        $this->ready($this->manager);
        $this->actingAs($this->manager, 'sanctum');
        $refusal = fn (string $name) => array_replace_recursive(PartnerContract::response($name), ['data' => ['branches' => [['id' => $this->branch->id, 'name' => 'Main Branch']]]]);

        $this->assertSame($refusal('away.409.last_listener'), $this->away(['minutes' => 60])->assertStatus(409)->json());
        $this->assertSame($refusal('subscriptions.update.409.last_listener'), $this->save([[$this->branch->id, 'off']])->assertStatus(409)->json());
        $this->assertSame($refusal('subscriptions.update.409.last_listener'), $this->save([[null, 'off']])->assertStatus(409)->json());
        $this->assertSame(0, OrderAlertSubscription::query()->count(), 'nothing changed');
        // Later in the escalation is still hearing it
        $this->save([[null, 'escalation']])->assertOk();

        // The owner has the app too, but no push token: nobody hears it there
        $phone = $this->phone($this->owner, DeviceType::PARTNER_MOBILE, null);
        $this->away(['minutes' => 60])->assertStatus(409);
        $phone->update(['push_token' => 'owners-token']);
        $this->away(['minutes' => 60])->assertOk();

        // Now the owner is the last one: of this branch, not of the other (which only they ever heard: that one too)
        $this->actingAs($this->owner, 'sanctum');
        $both = [['id' => $this->branch->id, 'name' => 'Main Branch'], ['id' => $this->otherBranch->id, 'name' => 'Second Branch']];
        $this->assertSame($both, $this->away(['minutes' => 60])->assertStatus(409)->json('data.branches'));
        $this->assertSame([$both[1]], $this->save([[$this->otherBranch->id, 'off']])->assertStatus(409)->json('data.branches'));

        // Close the branch first: then it may be left
        $this->otherBranch->update(['status' => 'inactive']);
        $this->save([[$this->otherBranch->id, 'off']])->assertOk();
    }

    public function test_someone_who_does_not_hear_the_branch_anyway_can_always_save(): void
    {
        // No phone yet: they set their hours before they install the app; nobody hears the branch before and after
        $this->actingAs($this->manager, 'sanctum');
        $this->away(['minutes' => 60])->assertOk();
        $this->save([[null, 'off']])->assertOk();
        // Already away with a phone: a longer absence takes nobody away
        $this->ready($this->manager);
        $this->away(['minutes' => 600])->assertOk();
        $this->away(['until' => null])->assertOk();
        $this->save([[null, 'off']])->assertOk();
        $this->save([[null, 'ring']])->assertOk();
        $this->save([[null, 'off']])->assertStatus(409);
        // Someone without orders.manage was never one of the branch's listeners
        $cook = $this->makeStaff(UserRole::COOK, $this->branch);
        $this->ready($cook, 'cook');
        $this->actingAs($cook, 'sanctum');
        $this->away(['minutes' => 60])->assertOk();
    }

    public function test_a_blocked_or_a_waiting_colleague_does_not_count_nor_does_a_cashier(): void
    {
        $this->ready($this->manager);
        $second = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $this->ready($second, 'second');
        $this->actingAs($this->manager, 'sanctum');
        $second->forceFill(['blocked_at' => now()])->save();
        $this->away(['minutes' => 60])->assertStatus(409);
        $second->forceFill(['blocked_at' => null])->save();
        $row = OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $second->id, 'away_until' => now()->addMinute()]);
        $this->away(['minutes' => 60])->assertStatus(409);
        $row->delete();
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $this->ready($cashier, 'cashier');
        $second->update(['branch_id' => $this->otherBranch->id]);
        $this->away(['minutes' => 60])->assertStatus(409);
        // Nor one who asked for it before: the app does not let them in to answer (this counted them)
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $cashier->id, 'mode' => 'ring']);
        $this->away(['minutes' => 60])->assertStatus(409);
        $second->update(['branch_id' => $this->branch->id]);
        $this->away(['minutes' => 60])->assertOk();
    }

    /** The app is the owner's and the managers': whoever it answers 403 cannot ask for its alarm either. */
    public function test_a_role_the_app_does_not_serve_cannot_subscribe(): void
    {
        foreach ([UserRole::CASHIER, UserRole::WAITER] as $role) {
            $person = $this->makeStaff($role, $this->branch);
            $this->actingAs($person, 'sanctum');
            foreach (['ring', 'escalation'] as $mode) {
                foreach ([[[null, $mode]], [[null, 'off'], [$this->branch->id, $mode]]] as $rows) {
                    $answer = $this->save($rows)->assertStatus(403)->json();
                    $this->assertSame(PartnerContract::response('app.bootstrap.403.role_not_supported'), $answer);
                }
            }
            $this->assertSame(0, OrderAlertSubscription::query()->where('user_id', $person->id)->count());
            // What an old row says can still be taken back
            OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $person->id, 'mode' => 'ring']);
            $this->save([[null, 'off']])->assertOk()->assertJsonPath('data.subscriptions.0.mode', 'off');
            $this->save([])->assertOk()->assertJsonPath('data.subscriptions', []);
        }
        foreach ([$this->owner, $this->manager] as $person) {
            $this->actingAs($person, 'sanctum');
            $this->save([[null, 'ring']])->assertOk();
        }
    }

    // --- the phone ------------------------------------------------------------------------------------------------------

    public function test_the_test_alarm_rings_the_callers_own_phones_after_fifteen_seconds(): void
    {
        $this->actingAs($this->manager, 'sanctum');
        $this->assertSame(PartnerContract::response('alerts.test.no_device')['data']['devices'], $this->postJson('/api/v1/staff/alerts/test')->assertOk()->json('data.devices'));
        $first = $this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'one');
        $second = $this->phone($this->manager, DeviceType::PARTNER_MOBILE, 'two');
        $this->phone($this->manager, DeviceType::PARTNER_MOBILE, null);
        $this->phone($this->manager, DeviceType::WEB);
        $this->phone($this->owner);

        Bus::fake([SendAlertTest::class]);
        $body = $this->postJson('/api/v1/staff/alerts/test')->assertOk()->json();
        PartnerContract::assertMatches('alerts.test', $body);
        $this->assertSame(['2027-01-15T08:00:15.000Z', 2], [$body['data']['send_at'], $body['data']['devices']]);
        $jobs = Bus::dispatched(SendAlertTest::class);
        $this->assertSame([$first->id, $second->id], $jobs->map(fn (SendAlertTest $job) => $job->deviceId)->all());
        $this->assertSame(15, (int) now()->diffInSeconds($jobs[0]->delay));

        Carbon::setTestNow($this->start->copy()->addSeconds(15));
        app()->call([$jobs[0], 'handle']);
        [$push] = $this->pushes('test');
        $this->assertSame(array_keys(PartnerContract::fixture('push.test')['data']), array_keys($push['data']));
        $this->assertSame([(string) now()->getTimestampMs(), $first->push_token, '30s'], [$push['data']['seq'], $push['token'], $push['android']['ttl']]);
        $this->assertSame(0, OrderAlertDelivery::query()->count());
    }

    public function test_heard_it_makes_the_phone_ready_and_a_report_of_a_blocked_alarm_takes_it_back(): void
    {
        $phone = $this->phone($this->manager);
        $this->actingAs($this->manager, 'sanctum');
        $body = $this->postJson('/api/v1/staff/alerts/test/confirm', ['device_uuid' => $phone->uuid])->assertOk()->json();
        PartnerContract::assertMatches('alerts.test_confirm', $body);
        $this->assertSame('2027-01-15T08:00:00.000Z', $body['data']['alert_ready_at']);
        $this->assertTrue($phone->refresh()->alert_ready_at->equalTo($this->start));

        $report = fn (bool $enabled) => $this->postJson('/api/v1/staff/alerts/receipts', ['device_uuid' => $phone->uuid, 'channel_enabled' => $enabled, 'items' => []])->assertOk();
        $report(false)->assertExactJson(['success' => true, 'message' => 'OK', 'data' => ['server_time' => '2027-01-15T08:00:00.000Z']]);
        $this->assertNotNull($phone->refresh()->alert_blocked_at);
        Carbon::setTestNow($this->start->copy()->addMinute());
        $report(false);
        $this->assertTrue($phone->refresh()->alert_blocked_at->equalTo($this->start), 'since when');
        $report(true);
        $this->assertNull($phone->refresh()->alert_blocked_at);
        $report(false);
        $this->postJson('/api/v1/staff/alerts/test/confirm', ['device_uuid' => $phone->uuid])->assertOk();
        $this->assertNull($phone->refresh()->alert_blocked_at, 'it was just heard');
    }

    public function test_a_phone_that_is_not_the_callers_is_refused_and_nothing_is_applied(): void
    {
        $alert = $this->alertOf($this->placed());
        $revoked = $this->phone($this->manager);
        $revoked->forceFill(['revoked_at' => now()])->save();
        $others = [$revoked, $this->phone($this->owner), $this->phone($this->manager, DeviceType::WEB)];
        $refusal = PartnerContract::response('alerts.mute.403.device_mismatch');
        $this->actingAs($this->manager, 'sanctum');
        foreach ([...array_map(fn ($device) => $device->uuid, $others), '0198c0de-3333-7000-8000-000000000001'] as $uuid) {
            $this->assertSame($refusal, $this->postJson("/api/v1/staff/alerts/{$alert->id}/mute", ['device_uuid' => $uuid])->assertStatus(403)->json());
            $this->assertSame($refusal, $this->postJson('/api/v1/staff/alerts/test/confirm', ['device_uuid' => $uuid])->assertStatus(403)->json());
            $this->assertSame($refusal, $this->postJson('/api/v1/staff/alerts/receipts', ['device_uuid' => $uuid, 'channel_enabled' => false, 'items' => []])->assertStatus(403)->json());
        }
        foreach ($others as $device) {
            $this->assertSame([null, null], [$device->refresh()->alert_ready_at, $device->alert_blocked_at]);
        }
        $this->assertSame(0, OrderAlertDelivery::query()->where('seq', 0)->count());
    }

    public function test_muting_is_this_phone_only_before_its_first_ring_too_and_twice(): void
    {
        $this->till();
        $phone = $this->ready($this->manager);
        $alert = $this->alertOf($order = $this->placed()); // the till is first: the phone has not rung yet
        $this->actingAs($this->manager, 'sanctum');
        for ($i = 0; $i < 2; $i++) {
            $response = $this->postJson("/api/v1/staff/alerts/{$alert->id}/mute", ['device_uuid' => $phone->uuid])->assertOk();
            $this->assertStringContainsString('"data":{}', (string) $response->getContent());
        }
        $this->runTo(60);
        $this->assertSame([], $this->rung());
        $this->assertSame(2, $alert->refresh()->rings_sent, 'the alert itself goes on');
        $this->setStatus($order, $this->manager, 'accepted')->assertOk();
        $other = $this->ready($this->owner);
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/staff/alerts/{$alert->id}/mute", ['device_uuid' => $other->uuid])->assertOk();
        $this->assertSame(1, OrderAlertDelivery::query()->where('seq', 0)->count(), 'a closed alert has nothing to mute');
    }

    public function test_receipts_are_of_rings_this_phone_was_sent_and_the_first_report_stays(): void
    {
        $phone = $this->ready($this->manager);
        $colleague = $this->ready($this->makeStaff(UserRole::MANAGER, $this->branch), 'colleague');
        $alert = $this->alertOf($this->placed());
        $this->runTo(30);
        $item = fn (array $over = []) => $over + ['alert_id' => $alert->id, 'seq' => 1, 'received_at' => '2027-01-15T13:00:01.250+05:00', 'clock' => 'corrected', 'shown' => true, 'priority' => 'high', 'dnd' => false];
        $this->actingAs($this->manager, 'sanctum');
        $send = fn (array ...$items) => $this->postJson('/api/v1/staff/alerts/receipts', ['device_uuid' => $phone->uuid, 'channel_enabled' => true, 'items' => $items])->assertOk()->json();
        PartnerContract::assertMatches('alerts.receipts', $send($item(), $item(['seq' => 7]), $item(['alert_id' => 999999])));
        $send($item(['received_at' => '2027-01-15T09:00:00Z', 'shown' => false]));

        $row = fn ($device, int $seq) => OrderAlertDelivery::query()->where('device_id', $device->id)->where('seq', $seq)->sole();
        $first = $row($phone, 1);
        $this->assertSame(['2027-01-15 08:00:01.250', 'corrected', true, 'high', false], [$first->received_at?->format('Y-m-d H:i:s.v'), $first->received_clock?->value, $first->shown, $first->priority_delivered?->value, $first->dnd]);
        $this->assertSame(1250, (int) $first->sent_at->diffInMilliseconds($first->received_at), 'the delay of the ring');
        foreach ([$row($phone, 2), $row($colleague, 1)] as $untouched) {
            $this->assertNull($untouched->received_at);
        }
    }

    public function test_the_field_test_queues_alarms_the_holder_cannot_guess(): void
    {
        $phone = $this->phone($this->manager);
        Bus::fake([SendAlertTest::class]);
        $this->artisan('alerts:field-test', ['device_uuid' => $phone->uuid, '--count' => 30])->assertSuccessful();
        $delays = Bus::dispatched(SendAlertTest::class)->map(fn (SendAlertTest $job) => $job->delay->getTimestamp())->all();
        $this->assertCount(30, $delays);
        $last = now()->getTimestamp();
        foreach ($delays as $at) {
            $this->assertGreaterThanOrEqual(120, $at - $last);
            $this->assertLessThanOrEqual(420, $at - $last);
            $last = $at;
        }
        foreach ([['device_uuid' => 'x'], ['device_uuid' => $this->phone($this->owner, DeviceType::WEB)->uuid], ['device_uuid' => $phone->uuid, '--count' => 0]] as $bad) {
            $this->assertNotSame(0, $this->artisan('alerts:field-test', $bad)->run());
        }
        Bus::assertDispatchedTimes(SendAlertTest::class, 30);
    }

    /**
     * @param  list<array{0: int|null, 1: string|null}>  $rows
     */
    private function save(array $rows): TestResponse
    {
        return $this->putJson('/api/v1/me/order-alert-subscriptions', ['subscriptions' => array_map(fn (array $row) => ['branch_id' => $row[0], 'mode' => $row[1]], $rows)]);
    }

    private function away(array $body): TestResponse
    {
        return $this->putJson('/api/v1/me/order-alert-away', $body);
    }
}
