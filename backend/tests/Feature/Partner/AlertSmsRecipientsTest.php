<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Alerts\Jobs\SendAlertSms;
use App\Domain\Partner\Models\OrderAlertDelivery;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): who receives the SMS of an unanswered alarm: the owners, then the branch's
 * own numbers (a store that wrote them down chose them), then the managers; each number once, three at most; and with
 * `sms_enabled` off nobody at all.
 */
class AlertSmsRecipientsTest extends TestCase
{
    use AlertEngineFixtures;
    use RefreshDatabase;

    private const FIRST = '+998930000001';

    private const SECOND = '+998930000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpAlarm();
        foreach ([$this->owner, $this->manager] as $person) {
            $person->forceFill(['phone_verified_at' => now()])->save();
        }
    }

    public function test_the_stores_own_numbers_come_after_the_owner_and_before_the_managers(): void
    {
        $this->smsPhones($this->branch, self::FIRST);
        $order = $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone, self::FIRST, $this->manager->phone], $this->told());
        $this->assertSame(["RIZQIM: #{$order->short_code} buyurtma javob kutmoqda"], array_values(array_unique(array_column($this->sms, 1))));
        // The number itself is not written down again: only which one it was
        $this->assertSame([[$this->owner->id, null], [null, 1], [$this->manager->id, null]], OrderAlertDelivery::query()->where('channel', 'sms')->orderBy('id')->get()->map(fn ($row) => [$row->user_id, $row->extra_phone_no])->all());
    }

    public function test_three_at_most_and_the_managers_give_way(): void
    {
        $this->smsPhones($this->branch, self::FIRST, self::SECOND);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone, self::FIRST, self::SECOND], $this->told());

        // Two owners: one number of the store is left
        $this->sms = [];
        $second = $this->makeStaff(UserRole::OWNER);
        $second->forceFill(['phone_verified_at' => now()])->save();
        $this->start = now()->toMutable();
        $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone, $second->phone, self::FIRST], $this->told());
    }

    public function test_a_number_that_is_a_persons_too_gets_one_sms(): void
    {
        $this->smsPhones($this->branch, $this->owner->phone, $this->manager->phone);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone, $this->manager->phone], $this->told());
    }

    /** H3-F: the Play reviewers' account in the demo store: nobody reads an SMS at its number, whether they signed in yet or not. */
    public function test_the_store_reviewers_account_gets_no_sms(): void
    {
        config(['staff_review.store_id' => (string) $this->store->id,
            'staff_review.apps.partner' => ['enabled' => true, 'phone' => $this->manager->phone, 'code' => '580317']]);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone], $this->told());

        $this->sms = [];
        config(['staff_review.apps.partner.enabled' => false]);
        $this->manager->forceFill(['is_app_review' => true])->save();
        $this->start = now()->toMutable();
        $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone], $this->told());
    }

    public function test_without_anybody_with_a_proven_phone_the_stores_numbers_are_told(): void
    {
        User::query()->whereKey([$this->owner->id, $this->manager->id])->update(['phone_verified_at' => null]);
        $this->smsPhones($this->branch, self::FIRST);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([self::FIRST], $this->told());
    }

    public function test_switched_off_nobody_gets_an_sms_and_everything_else_goes_on(): void
    {
        $this->smsPhones($this->branch, self::FIRST)->update(['sms_enabled' => false]);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([[], 0], [$this->sms, $this->deliveries('sms')]);
        $this->assertCount(1, $this->reminders());

        // The other branch's alarm is another matter
        $this->start = now()->toMutable();
        $this->placed(['branch_id' => $this->otherBranch->id]);
        $this->runTo(300);
        $this->assertSame([$this->owner->phone], $this->told());
    }

    public function test_the_settings_are_looked_at_again_right_before_the_money_is_spent(): void
    {
        $settings = $this->smsPhones($this->branch, self::FIRST, self::SECOND);
        $alert = $this->alertOf($this->placed());

        // Removed, or all switched off, while the job waited in the queue
        $settings->update(['sms_extra_phones' => [$settings->sms_extra_phones[1]]]);
        SendAlertSms::dispatchSync($alert->id, null, 1);
        $this->assertSame([], $this->sms);
        PartnerAlertSettings::query()->update(['sms_enabled' => false]);
        SendAlertSms::dispatchSync($alert->id, null, 2);
        SendAlertSms::dispatchSync($alert->id, $this->owner->id);
        $this->assertSame([[], 0], [$this->sms, $this->deliveries('sms')]);

        PartnerAlertSettings::query()->update(['sms_enabled' => true]);
        SendAlertSms::dispatchSync($alert->id, null, 2);
        SendAlertSms::dispatchSync($alert->id, null, 2);
        $this->assertSame([self::SECOND], $this->told(), 'once');
    }

    public function test_a_number_put_in_the_place_of_another_is_told_of_the_running_alarm_too(): void
    {
        User::query()->whereKey($this->manager->id)->update(['phone_verified_at' => null]);
        $settings = $this->smsPhones($this->branch, self::FIRST);
        $this->placed();
        $this->runTo(210);
        $this->assertSame([$this->owner->phone, self::FIRST], $this->told());

        // The first one is removed and another confirmed: it takes the same place
        $put = fn (string $phone) => $settings->refresh()->update(['sms_extra_phones' => [['n' => 1, 'phone' => $phone, 'verified_at' => now()->toIso8601String()]]]);
        $put(self::SECOND);
        $this->runTo(300);
        $this->assertSame([$this->owner->phone, self::FIRST, self::SECOND], $this->told(), 'once, and the others not again');
        $rows = OrderAlertDelivery::query()->where('channel', 'sms')->whereNotNull('extra_phone_no')->orderBy('id')->pluck('extra_phone_no')->all();
        $this->assertSame([1, 3], $rows, 'a row of its own, without the number');

        // Three SMS of an alarm at most, whoever is put there
        $put('+998930000003');
        $this->runTo(390);
        $this->assertCount(3, $this->sms);
    }

    public function test_a_job_that_waited_tells_the_number_that_is_there_now_once(): void
    {
        $settings = $this->smsPhones($this->branch, self::FIRST);
        $alert = $this->alertOf($this->placed());
        SendAlertSms::dispatchSync($alert->id, null, 1);
        SendAlertSms::dispatchSync($alert->id, null, 1);
        $this->assertSame([self::FIRST], $this->told());
        $this->travel(5)->seconds();
        $settings->update(['sms_extra_phones' => [['n' => 1, 'phone' => self::SECOND, 'verified_at' => now()->toIso8601String()]]]);
        SendAlertSms::dispatchSync($alert->id, null, 1);
        SendAlertSms::dispatchSync($alert->id, null, 1);
        $this->assertSame([self::FIRST, self::SECOND], $this->told());
    }

    public function test_a_managers_number_added_to_the_branch_during_the_alarm_is_not_told_twice(): void
    {
        $this->placed();
        $this->runTo(200);
        $this->assertSame([$this->owner->phone, $this->manager->phone], $this->told());
        $this->smsPhones($this->branch, $this->manager->phone);
        $this->runTo(400);
        $this->assertSame([$this->owner->phone, $this->manager->phone], $this->told(), 'each number once');
    }

    public function test_a_managers_number_removed_from_the_branch_during_the_alarm_is_not_told_twice(): void
    {
        $settings = $this->smsPhones($this->branch, $this->manager->phone);
        $this->placed();
        $this->runTo(200);
        $settings->update(['sms_extra_phones' => []]);
        $this->runTo(400);
        $this->assertSame([$this->owner->phone, $this->manager->phone], $this->told(), 'each number once');
        $this->assertSame([$this->owner->id, $this->manager->id], OrderAlertDelivery::query()->where('channel', 'sms')->orderBy('id')->pluck('user_id')->all(), 'a number that is a person\'s is that person');
    }

    public function test_the_stores_day_counts_these_too(): void
    {
        config(['partner.alerts.sms.store_daily_limit' => 2]);
        $this->smsPhones($this->branch, self::FIRST, self::SECOND);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone, self::FIRST], $this->told());
    }

    public function test_another_stores_numbers_are_not_this_ones(): void
    {
        $other = $this->makeStore('Other Burger');
        $this->smsPhones($this->makeBranch($other, 'Other Branch'), self::FIRST);
        $this->smsPhones($this->otherBranch, self::SECOND);
        $this->placed();
        $this->runTo(300);
        $this->assertSame([$this->owner->phone, $this->manager->phone], $this->told());
    }

    public function test_a_job_carries_no_number_and_one_queued_before_the_deploy_still_runs(): void
    {
        $this->smsPhones($this->branch, self::FIRST);
        Queue::fake();
        $alert = $this->alertOf($this->placed());
        $this->runTo(300);
        $jobs = Queue::pushed(SendAlertSms::class);
        $this->assertNotEmpty($jobs);
        $this->assertStringNotContainsString(substr(self::FIRST, 4), $jobs->map(fn ($job) => serialize($job))->implode(''));

        // As the class was: no extraPhoneNo in the payload
        $old = serialize(new SendAlertSms($alert->id, $this->owner->id));
        $old = preg_replace('/s:12:"extraPhoneNo";N;/', '', $old, 1, $removed);
        $old = preg_replace_callback('/^(O:\d+:"[^"]+":)(\d+)/', fn (array $m) => $m[1] . ($m[2] - 1), $old);
        $this->assertSame(1, $removed);
        $this->app->call([unserialize($old), 'handle']);
        $this->assertSame([$this->owner->phone], $this->told());
    }

    /** @return list<string> */
    private function told(): array
    {
        return array_column($this->sms, 0);
    }
}
