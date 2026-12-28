<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Partner\Enums\OrderAlertChannel;
use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Models\OrderAlert;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\OrderAlertSubscription;
use App\Enums\DeviceType;
use App\Enums\OrderStatus;
use App\Enums\UserRole;
use App\Models\Device;
use App\Models\StoreRating;
use App\Models\User;
use App\Services\Auth\SmsSessionProof;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Partner\PartnerFixtures;
use Tests\TestCase;

/**
 * Phase 8 meets Phase 9: what leaving a store, and then deleting the account, does with the partner app's rows. A person
 * may be a store's manager and somebody's customer with the same account: they leave the store first (409 staff_account
 * before that). Their alarm settings go with the job; what their phones were rung with, and the hashes of the number their
 * sessions were opened with, go with the account. That an alarm was answered stays with the order.
 */
class AccountErasurePartnerTest extends TestCase
{
    use DeletionFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    private const PHONE = '+998901112233';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
        $this->setUpDeletion();
    }

    /** The person's phone with the partner app, signed in by a code, the alarm heard on it. */
    private function provenPhone(User $user): Device
    {
        $phone = $this->phone($user);
        app(TokenService::class)->issuePair($user, $phone);
        app(SmsSessionProof::class)->record($user, $phone, (string) $user->phone);
        $phone->forceFill(['alert_ready_at' => now(), 'alert_blocked_at' => now()])->save();

        return $phone->refresh();
    }

    /** One alert $user answered after a ring, a mute, a reminder in Telegram and an SMS. */
    private function answeredBy(User $user, Device $phone): OrderAlert
    {
        $alert = $this->alert($this->acked(['acked_by' => $user->id]));
        $this->ring($alert, $phone, ['received_at' => now(), 'received_clock' => 'corrected', 'shown' => true, 'priority_delivered' => 'high', 'dnd' => true]);
        $this->ring($alert, $phone, ['seq' => OrderAlertDelivery::MUTE_SEQ, 'sent_at' => null, 'muted_at' => now()]);
        foreach ([OrderAlertChannel::TELEGRAM, OrderAlertChannel::SMS] as $channel) {
            $this->ring($alert, $phone, ['device_id' => null, 'seq' => null, 'channel' => $channel, 'tier' => 3]);
        }

        return $alert;
    }

    private function leaves(User $user): void
    {
        $this->app['auth']->forgetGuards();
        $this->withoutToken()->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/employees/{$user->id}")->assertOk();
        $this->app['auth']->forgetGuards();
    }

    private function erase(User $user): void
    {
        $request = $this->askDeletion($user->refresh());
        $this->travelTo($request->execute_after->copy()->addHour());
        $this->runDailyJob();
        $this->assertSame(AccountDeletionRequest::DONE, $request->refresh()->state);
    }

    public function test_a_former_manager_who_is_a_customer_too_goes_from_the_alarm_and_the_answer_stays_with_the_order(): void
    {
        $former = $this->manager;
        $former->forceFill(['name' => 'Menejer Botir', 'phone' => self::PHONE, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
        $colleague = $this->makeStaff(UserRole::MANAGER, $this->branch);
        $colleague->forceFill(['phone' => '+998901112244', 'phone_verified_at' => now()])->save();
        $phones = [$this->provenPhone($former), $this->provenPhone($colleague)];
        foreach ([$former, $colleague] as $person) {
            OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $person->id, 'mode' => OrderAlertMode::ESCALATION, 'away_until' => now()->addHour()]);
            OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $person->id, 'branch_id' => $this->branch->id, 'mode' => OrderAlertMode::RING]);
        }
        $alerts = [$this->answeredBy($former, $phones[0]), $this->answeredBy($colleague, $phones[1])];
        // As a customer of the same store: their order, whose alarm somebody else answered
        $ordered = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $former->id]);
        $own = $this->alert($this->acked(['acked_by' => $colleague->id]), $ordered);
        // A journal names the phone, so its row can only be emptied (AccountEraser::eraseDevices)
        DB::table('audit_logs')->insert(['store_id' => $this->store->id, 'user_id' => $former->id, 'device_id' => $phones[0]->id, 'action' => 'staff.signed_in', 'created_at' => now()]);
        $theirs = fn () => [
            OrderAlertDelivery::query()->where('user_id', $colleague->id)->orderBy('id')->get()->map->getAttributes()->all(),
            OrderAlertSubscription::query()->where('user_id', $colleague->id)->orderBy('id')->get()->map->getAttributes()->all(),
            DB::table('devices')->where('id', $phones[1]->id)->value('sms_proof'),
            $colleague->fresh()->phone_sms_proof,
        ];
        $before = $theirs();
        $this->assertSame([4, 2], [count($before[0]), count($before[1])]);

        // While they work at the store the account cannot be deleted
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($former->refresh()), ['code' => $this->liveCode($former)])
            ->assertStatus(409)->assertJsonPath('data.reason', 'staff_account');

        $this->leaves($former);
        $this->assertSame([UserRole::CUSTOMER, null], [$former->refresh()->role, $former->store_id]);
        $this->assertSame(0, OrderAlertSubscription::query()->where('user_id', $former->id)->count(), 'the settings of the job go with it');
        $this->assertSame(4, OrderAlertDelivery::query()->where('user_id', $former->id)->count(), "the store's record of whom it rang stays its 30 days");

        $this->erase($former);

        $this->assertSame(0, OrderAlertDelivery::query()->where('user_id', $former->id)->orWhere('device_id', $phones[0]->id)->count());
        $device = (array) DB::table('devices')->where('id', $phones[0]->id)->first();
        $this->assertSame([null, 'erased', null, null, null, null, null], [$device['user_id'], $device['name'], $device['push_token'], $device['sms_proof'], $device['sms_proof_at'], $device['alert_ready_at'], $device['alert_blocked_at']]);
        $account = (array) DB::table('users')->where('id', $former->id)->first();
        // Having answered an alarm is neither money nor duty: it keeps no name
        $this->assertSame([StoreRating::DELETED_AUTHOR, null, null], [$account['name'], $account['phone'], $account['phone_sms_proof']]);

        // The orders' own records, and the colleague's rows
        $this->assertSame([$former->id, 'acked'], [$alerts[0]->refresh()->acked_by, $alerts[0]->state->value]);
        $this->assertSame([$ordered->id, $colleague->id], [$own->refresh()->order_id, $own->acked_by]);
        $this->assertEquals($before, $theirs());
    }

    /** Rows of a store the person left long ago, and a phone nothing else names: the whole row goes. */
    public function test_what_was_left_at_an_earlier_store_goes_too_and_a_phone_nobody_names_is_deleted(): void
    {
        $person = $this->smsCustomer(0, ['name' => 'Sobiq menejer']);
        $phone = $this->provenPhone($person);
        $other = $this->makeStore('Eski ovqatxona');
        $elsewhere = $this->makeOrder(OrderStatus::NEW, ['store_id' => $other->id, 'branch_id' => $this->makeBranch($other, 'Bitta')->id]);
        foreach ([null, $elsewhere] as $order) {
            $alert = $this->alert([], $order);
            $this->ring($alert, $phone);
        }
        $rows = collect([$this->store->id, $other->id])->map(fn (int $storeId) => ['store_id' => $storeId, 'user_id' => $person->id, 'mode' => 'off', 'created_at' => now(), 'updated_at' => now()]);
        // Left from the time before leaving a store took them (the trigger refuses to write such rows now)
        $person->forceFill(['role' => UserRole::MANAGER, 'store_id' => $this->store->id])->save();
        OrderAlertSubscription::query()->insert($rows[0]);
        $person->forceFill(['store_id' => $other->id])->save();
        OrderAlertSubscription::query()->insert($rows[1]);
        $person->forceFill(['role' => UserRole::CUSTOMER, 'store_id' => null])->save();

        $this->erase($person);

        $this->assertSame([0, 0, 0], [OrderAlertSubscription::query()->count(), OrderAlertDelivery::query()->count(), Device::query()->whereKey($phone->id)->count()]);
        $this->assertSame(2, OrderAlert::query()->count());
        $this->assertNull(DB::table('users')->where('id', $person->id)->value('phone_sms_proof'));
    }

    /** Settings alone are no history: an employee who did nothing else is deleted, not kept as a customer's row. */
    public function test_an_employee_whose_only_trace_is_their_alarm_settings_is_deleted(): void
    {
        $new = $this->makeStaff(UserRole::MANAGER, $this->branch);
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $new->id, 'mode' => OrderAlertMode::OFF]);
        $this->leaves($new);
        $this->assertSame([0, 0], [User::query()->whereKey($new->id)->count(), OrderAlertSubscription::query()->count()]);

        // With a trace the database keeps the row for: retired, and the settings go all the same
        $rung = $this->makeStaff(UserRole::MANAGER, $this->branch);
        OrderAlertSubscription::create(['store_id' => $this->store->id, 'user_id' => $rung->id, 'mode' => OrderAlertMode::OFF]);
        $this->ring($this->alert(), $this->phone($rung, DeviceType::PARTNER_MOBILE));
        $this->leaves($rung);
        $this->assertSame(UserRole::CUSTOMER, $rung->refresh()->role);
        $this->assertSame(0, OrderAlertSubscription::query()->count());
    }
}
