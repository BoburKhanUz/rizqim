<?php

namespace Tests\Feature\Partner;

use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;
use Tests\Support\PartnerContract;
use Tests\TestCase;

/**
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8): who gets the SMS of a branch's unanswered alarm. Above all: the code opens
 * nothing but this, nobody can make us send SMS without end, and a whole number is nowhere but in the request, the SMS
 * and the settings' row.
 */
class AlertSmsSettingsTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    private const NUMBER = '+998930000009';

    private const SECOND = '+998930000010';

    /** @var list<array{0: string, 1: string, 2: int|null}> */
    private array $sms = [];

    private bool $gateway = true;

    /** @var list<string> */
    private array $logged = [];

    private ?User $second = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-01-15T08:00:00Z');
        $this->setUpLifecycleStore();
        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $text, ?int $ttl = null) {
            $this->sms[] = [$phone, $text, $ttl];

            return $this->gateway;
        });
        $this->partnerApp(true);
        // Ten tries a minute a person: ContractRoutesTest. Here the code's own limits are looked at
        RateLimiter::for('otp-verify', fn () => Limit::none());
        Event::listen(MessageLogged::class, function (MessageLogged $event) {
            $this->logged[] = $event->message . ' ' . json_encode(array_map(fn ($value) => $value instanceof \Throwable ? (string) $value : $value, $event->context));
        });
    }

    // --- On and off

    public function test_a_branch_nobody_changed_has_sms_on_and_no_numbers(): void
    {
        $this->assertSame($this->fixture('alert_settings.show.default'), $this->show()->assertOk()->json());
        $this->assertSame(0, PartnerAlertSettings::query()->count(), 'reading writes nothing');
    }

    public function test_sms_are_switched_off_and_on_and_the_numbers_stay(): void
    {
        $this->travelTo('2027-01-10T09:12:00Z');
        $this->smsPhones($this->branch, '+998901234567');
        $this->travelTo('2027-01-15T08:00:00Z');
        $this->assertSame($this->fixture('alert_settings.show'), $this->show()->assertOk()->json());

        $this->assertSame($this->fixture('alert_settings.update'), $this->switchSms(false)->assertOk()->json());
        $this->switchSms(false)->assertOk();
        $this->assertSame([false, true], [$this->show()->json('data.sms_enabled'), $this->show($this->owner, $this->otherBranch)->json('data.sms_enabled')], 'one branch only');
        $line = AuditLog::query()->where('action', 'branch.alert_sms_changed')->sole();
        $this->assertSame([['sms_enabled' => true], ['sms_enabled' => false], $this->branch->id, $this->owner->id], [$line->before, $line->after, $line->branch_id, $line->user_id]);

        $this->assertSame($this->fixture('alert_settings.show'), $this->switchSms(true)->assertOk()->json());
    }

    // --- A number, by the code its owner reads out

    public function test_a_number_is_added_by_its_code_and_only_then(): void
    {
        $answer = $this->send()->assertOk();
        $this->assertSame(PartnerContract::response('sms_phones.send'), $answer->json());
        $code = $this->code();
        $this->assertSame([[self::NUMBER, "RIZQIM: raqamingizga buyurtma haqida SMS kelishi uchun kod: {$code}. O'zingiz so'ramagan bo'lsangiz, hech kimga aytmang.", 300]], $this->sms);
        $this->assertSame([], $this->show()->json('data.sms_phones'), 'nothing is saved yet');

        $wrong = $code === '123456' ? '654321' : '123456';
        $this->assertSame(PartnerContract::response('sms_phones.confirm.422.code_invalid'), $this->confirmCode($wrong)->assertUnprocessable()->json());
        $this->travelTo('2027-01-15T08:01:00Z');
        $saved = $this->confirmCode($code)->assertOk()->json();
        $this->assertSame([['n' => 1, 'phone' => '+99893*****09', 'verified_at' => '2027-01-15T08:01:00.000Z']], $saved['data']['sms_phones']);
        PartnerContract::assertMatches('sms_phones.confirm', $saved);
        $this->assertSame([['n' => 1, 'phone' => self::NUMBER, 'verified_at' => '2027-01-15T08:01:00Z']], PartnerAlertSettings::query()->sole()->sms_extra_phones);

        // The first answer was lost: the same, whatever the code; and nothing is written twice
        $this->assertSame($saved, $this->confirmCode('000000')->assertOk()->json());
        $this->assertSame(1, AuditLog::query()->where('action', 'branch.alert_phone_added')->count());
        $this->assertSame(PartnerContract::response('sms_phones.send.409.phone_exists'), $this->send(wait: true)->assertConflict()->json());
        $this->assertCount(1, $this->sms, 'no code for a number that is there');
    }

    public function test_two_numbers_at_most_and_a_place_keeps_its_number(): void
    {
        $this->smsPhones($this->branch, '+998901234567');
        $this->send()->assertOk();
        $code = $this->code();
        // A colleague was faster
        PartnerAlertSettings::query()->sole()->update(['sms_extra_phones' => [
            ['n' => 1, 'phone' => '+998901234567', 'verified_at' => now()->toIso8601String()], ['n' => 2, 'phone' => self::SECOND, 'verified_at' => now()->toIso8601String()],
        ]]);
        $limit = PartnerContract::response('sms_phones.confirm.409.phone_limit');
        foreach (range(1, 6) as $try) {
            $this->assertSame($limit, $this->confirmCode($code)->assertConflict()->json());
        }
        $this->assertSame($limit, $this->send(wait: true)->assertConflict()->json());
        // One of the two themselves: it is there, nothing has to go for it
        $this->assertSame(PartnerContract::response('sms_phones.send.409.phone_exists'), $this->send(phone: self::SECOND, wait: true)->assertConflict()->json());
        $this->assertCount(1, $this->sms);

        // Place 1 becomes free; the code was not spent, and takes that place
        $left = $this->remove(1)->assertOk()->json();
        PartnerContract::assertMatches('sms_phones.remove', $left);
        $this->assertSame([2], array_column($left['data']['sms_phones'], 'n'));
        $this->assertSame($left, $this->remove(1)->assertOk()->json(), 'gone already');
        $this->assertSame([[1, '+99893*****09'], [2, '+99893*****10']], array_map(fn (array $row) => [$row['n'], $row['phone']], $this->confirmCode($code)->assertOk()->json('data.sms_phones')));
        $this->assertSame(1, AuditLog::query()->where('action', 'branch.alert_phone_removed')->count());
    }

    public function test_a_code_is_over_after_five_minutes_five_tries_or_when_nobody_asked(): void
    {
        $expired = PartnerContract::response('sms_phones.confirm.422.code_expired');
        $this->assertSame($expired, $this->confirmCode('123456')->assertUnprocessable()->json(), 'nobody asked');

        $this->send()->assertOk();
        $code = $this->code();
        $this->travel(301)->seconds();
        $this->assertSame($expired, $this->confirmCode($code)->assertUnprocessable()->json());

        $this->send()->assertOk();
        $code = $this->code();
        $wrong = $code === '111111' ? '222222' : '111111';
        foreach (range(1, 4) as $try) {
            $this->assertSame('code_invalid', $this->confirmCode($wrong)->assertUnprocessable()->json('data.reason'));
        }
        $this->assertSame('code_expired', $this->confirmCode($wrong)->assertUnprocessable()->json('data.reason'), 'the fifth was the last');
        $this->assertSame($expired, $this->confirmCode($code)->assertUnprocessable()->json());

        // Another code does; the one before it works too while it lives
        $this->send(wait: true)->assertOk();
        $first = $this->code();
        $this->send(wait: true)->assertOk();
        $this->confirmCode($first)->assertOk();
    }

    // --- The code opens nothing else

    public function test_this_code_signs_nobody_in_and_proves_no_ones_phone(): void
    {
        config(['auth.phone_login.sms_to_unknown_phones' => true]);
        $victim = $this->customer;
        $victim->forceFill(['phone' => self::NUMBER, 'phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
        $this->send()->assertOk();
        $code = $this->code();

        $this->app['auth']->forgetGuards();
        foreach (['staff', 'customer'] as $account) {
            $this->postJson('/api/v1/auth/phone/verify', ['phone' => self::NUMBER, 'code' => $code, 'account' => $account])->assertUnprocessable()->assertJsonMissingPath('data.token');
        }
        $stranger = $this->person();
        $this->signedIn($stranger)->postJson('/api/v1/phone/verify-code', ['phone' => self::NUMBER, 'code' => $code])->assertUnprocessable();
        $this->assertNotSame(self::NUMBER, $stranger->refresh()->phone);

        // All those tries took nothing from it
        $this->confirmCode($code)->assertOk();
    }

    public function test_a_sign_in_code_adds_no_number_and_is_not_spent_or_cleared_away(): void
    {
        config(['auth.phone_login.sms_to_unknown_phones' => true]);
        $holder = $this->person();
        $this->signedIn($holder)->postJson('/api/v1/phone/send-code', ['phone' => self::NUMBER])->assertOk();
        $signIn = $this->code();
        $this->assertStringContainsString('RIZQIM tasdiqlash kodi: ', $this->sms[0][1]);

        $this->assertSame('code_expired', $this->confirmCode($signIn)->assertUnprocessable()->json('data.reason'));
        $this->assertSame(0, (int) PhoneVerification::query()->sole()->attempts);

        // Codes of this kind neither push the sign-in code out nor use up its guesses
        foreach (range(1, 3) as $time) {
            $this->travel(61)->seconds();
            $this->send()->assertOk();
            foreach (range(1, 5) as $try) {
                $this->confirmCode($signIn);
            }
        }
        $this->signedIn($holder)->postJson('/api/v1/phone/verify-code', ['phone' => self::NUMBER, 'code' => $signIn])->assertOk();
        $this->assertSame(self::NUMBER, $holder->refresh()->phone);

        // And spending the sign-in code left this kind's alone
        $last = $this->code();
        $this->travel(61)->seconds();
        $this->send()->assertOk();
        $this->confirmCode($this->code())->assertOk();
        $this->assertNotSame($signIn, $last);
    }

    public function test_guesses_here_do_not_lock_the_holder_out_of_signing_in(): void
    {
        config(['auth.phone_verification.max_attempts_per_day' => 5]);
        $this->send()->assertOk();
        foreach (range(1, 5) as $try) {
            $this->confirmCode('000000');
        }
        $this->send(wait: true)->assertOk();
        // The day's guesses at this number are used up: when to come back, not "wrong"
        $this->assertGreaterThan(3600, (int) $this->confirmCode($this->code())->assertTooManyRequests()->headers->get('Retry-After'));

        $holder = $this->person();
        $this->travel(61)->seconds();
        $this->signedIn($holder)->postJson('/api/v1/phone/send-code', ['phone' => self::NUMBER])->assertOk();
        $this->signedIn($holder)->postJson('/api/v1/phone/verify-code', ['phone' => self::NUMBER, 'code' => $this->code()])->assertOk();
    }

    // --- Not without end

    public function test_one_code_a_minute_and_five_an_hour_a_person_and_a_number(): void
    {
        $this->send()->assertOk();
        $answer = $this->send()->assertTooManyRequests();
        $this->assertGreaterThan(0, (int) $answer->headers->get('Retry-After'));
        // The same number from a colleague, another number from the same person
        $this->send($this->owner2())->assertTooManyRequests();
        $this->send(phone: self::SECOND)->assertTooManyRequests();
        foreach (range(1, 4) as $time) {
            $this->send(wait: true)->assertOk();
        }
        $this->send(wait: true)->assertTooManyRequests();
        $this->assertCount(5, $this->sms);
    }

    public function test_ten_codes_a_day_a_store_whoever_asks_and_for_whatever_number(): void
    {
        config(['partner.sms_phones.codes_per_store_daily' => 3]);
        $other = $this->makeStore('Other Burger');
        $this->partnerApp(true, $other);
        $theirs = $this->makeBranch($other, 'Other Branch');
        $stranger = $this->makeStaff(UserRole::OWNER, null, $other);

        // What sends nothing counts for nothing: no permission, no such branch, a number that is there, nonsense
        $this->smsPhones($this->branch, '+998901234567');
        $this->travel(61)->seconds();
        $this->send($this->cashier())->assertForbidden();
        $this->send(branch: $theirs, wait: true)->assertNotFound();
        $this->send(phone: '+998901234567', wait: true)->assertConflict();
        $this->send(phone: '12345', wait: true)->assertUnprocessable();
        $this->assertSame([], $this->sms);

        foreach ([[$this->owner, $this->branch], [$this->owner2(), $this->otherBranch], [$this->owner, $this->otherBranch]] as $i => [$who, $branch]) {
            $this->send($who, "+99893000010{$i}", $branch, wait: true)->assertOk();
        }
        $answer = $this->send($this->owner2(), '+998930000200', wait: true)->assertTooManyRequests();
        PartnerContract::assertMatches('error.429.too_many_requests', $answer->json());
        $this->assertGreaterThan(80_000, (int) $answer->headers->get('Retry-After'), 'a day from the first one');
        $this->assertCount(3, $this->sms);

        $this->send($stranger, '+998930000201', $theirs)->assertOk();
        $this->travel(1)->days();
        $this->send(wait: true)->assertOk();
    }

    public function test_the_platforms_budget_and_a_gateway_that_fails(): void
    {
        $this->gateway = false;
        $this->assertSame(PartnerContract::response('sms_phones.send.503.sms_failed'), $this->send()->assertStatus(503)->json());
        $this->send()->assertTooManyRequests();
        $this->gateway = true;

        config(['auth.phone_verification.global_per_day' => 1]);
        $this->assertGreaterThan(0, (int) $this->send(wait: true)->assertTooManyRequests()->headers->get('Retry-After'));
        $this->assertCount(1, $this->sms, 'the platform has sent its one');
        // Nothing reached the gateway: not out of the store's day
        $this->assertSame(1, RateLimiter::attempts('partner-sms-codes:' . $this->store->id));
    }

    // --- Whose settings

    public function test_a_branch_bound_manager_and_another_store_reach_nothing_foreign(): void
    {
        $other = $this->makeStore('Other Burger');
        $this->partnerApp(true, $other);
        $theirs = $this->makeBranch($other, 'Other Branch');
        $stranger = $this->makeStaff(UserRole::OWNER, null, $other);
        foreach ([$this->branch, $this->otherBranch, $theirs] as $i => $branch) {
            $this->smsPhones($branch, "+99890123450{$i}");
        }
        $before = DB::table('partner_alert_settings')->orderBy('id')->get()->all();

        $gone = PartnerContract::response('pause.start.404.not_found');
        foreach ([[$this->owner, $theirs], [$stranger, $this->branch]] as [$who, $branch]) {
            $this->assertSame($gone, $this->show($who, $branch)->assertNotFound()->json());
            $this->assertSame($gone, $this->switchSms(false, $who, $branch)->assertNotFound()->json());
            $this->assertSame($gone, $this->send($who, branch: $branch, wait: true)->assertNotFound()->json());
            $this->assertSame($gone, $this->confirmCode('123456', $who, branch: $branch)->assertNotFound()->json());
            $this->assertSame($gone, $this->remove(1, $who, $branch)->assertNotFound()->json());
        }
        $this->show($this->manager)->assertOk()->assertJsonPath('data.sms_phones.0.phone', '+99890*****00');
        $this->assertSame($gone, $this->show($this->manager, $this->otherBranch)->assertNotFound()->json());
        // The settings are the owner's
        $this->switchSms(false, $this->manager)->assertForbidden();
        $this->send($this->manager, wait: true)->assertForbidden();
        $this->confirmCode('123456', $this->manager)->assertForbidden();
        $this->remove(1, $this->manager)->assertForbidden();

        $this->assertEquals($before, DB::table('partner_alert_settings')->orderBy('id')->get()->all());
        $this->assertSame([], $this->sms);
    }

    // --- No whole number

    public function test_no_whole_number_and_no_code_in_answers_logs_or_the_audit(): void
    {
        $answers = [$this->send(), $this->confirmCode('000000'), $this->confirmCode($this->code()), $this->show(), $this->send(wait: true)];
        $this->gateway = false;
        $answers[] = $this->send(phone: self::SECOND, wait: true);
        $this->gateway = true;
        $answers[] = $this->send(phone: self::SECOND, wait: true);
        $code = $this->code();

        // The database refuses the write: its message has the whole row in it
        PartnerAlertSettings::saving(function () use (&$fail) {
            if ($fail) {
                throw new QueryException('pgsql', 'update partner_alert_settings set sms_extra_phones = ?', [self::SECOND], new \PDOException('Failing row contains (' . self::SECOND . ')'));
            }
        });
        $fail = true;
        $answers[] = $this->confirmCode($code, phone: self::SECOND)->assertStatus(500);
        $this->assertNotSame([], $this->logged);
        $fail = false;
        $answers[] = $this->confirmCode($code, phone: self::SECOND)->assertOk();
        $answers[] = $this->remove(1);

        $said = implode("\n", [...array_map(fn (TestResponse $answer) => $answer->getContent(), $answers), ...$this->logged, AuditLog::query()->get()->toJson()]);
        foreach ([self::NUMBER, self::SECOND, substr(self::NUMBER, 4), substr(self::SECOND, 4), $code] as $secret) {
            $this->assertStringNotContainsString($secret, $said);
        }
        $added = AuditLog::query()->where('action', 'branch.alert_phone_added')->orderBy('id')->get();
        $this->assertSame([['n' => 1, 'phone' => '+99893*****09'], ['n' => 2, 'phone' => '+99893*****10']], $added->map(fn (AuditLog $line) => $line->after)->all());
        $this->assertSame([['n' => 1, 'phone' => '+99893*****09']], AuditLog::query()->where('action', 'branch.alert_phone_removed')->get()->map(fn (AuditLog $line) => $line->before)->all());
    }

    // ---

    /** A fixture's answer for this test's branch. */
    private function fixture(string $name): array
    {
        $answer = PartnerContract::response($name);
        $answer['data']['branch_id'] = $this->branch->id;

        return $answer;
    }

    private function show(?User $who = null, ?Branch $branch = null): TestResponse
    {
        return $this->signedIn($who ?? $this->owner)->getJson('/api/v1/partner/alert-settings?branch_id=' . ($branch ?? $this->branch)->id);
    }

    private function switchSms(bool $on, ?User $who = null, ?Branch $branch = null): TestResponse
    {
        return $this->signedIn($who ?? $this->owner)->putJson('/api/v1/partner/alert-settings', ['branch_id' => ($branch ?? $this->branch)->id, 'sms_enabled' => $on]);
    }

    /** $wait: a minute first, for the limit of one a minute. */
    private function send(?User $who = null, string $phone = self::NUMBER, ?Branch $branch = null, bool $wait = false): TestResponse
    {
        if ($wait) {
            $this->travel(61)->seconds();
        }

        return $this->signedIn($who ?? $this->owner)->postJson('/api/v1/partner/alert-settings/sms-phones', ['branch_id' => ($branch ?? $this->branch)->id, 'phone' => $phone]);
    }

    private function confirmCode(string $code, ?User $who = null, string $phone = self::NUMBER, ?Branch $branch = null): TestResponse
    {
        return $this->signedIn($who ?? $this->owner)
            ->postJson('/api/v1/partner/alert-settings/sms-phones/confirm', ['branch_id' => ($branch ?? $this->branch)->id, 'phone' => $phone, 'code' => $code]);
    }

    private function remove(int $n, ?User $who = null, ?Branch $branch = null): TestResponse
    {
        return $this->signedIn($who ?? $this->owner)->deleteJson("/api/v1/partner/alert-settings/sms-phones/{$n}?branch_id=" . ($branch ?? $this->branch)->id);
    }

    /** The code of the last SMS. */
    private function code(): string
    {
        preg_match('/\b\d{6}\b/', $this->sms[count($this->sms) - 1][1], $code);

        return $code[0];
    }

    private function owner2(): User
    {
        return $this->second ??= $this->makeStaff(UserRole::OWNER, null, $this->store);
    }

    private function person(): User
    {
        return $this->makeStaff(UserRole::CUSTOMER, null, null, ['store_id' => null, 'phone' => null]);
    }

    private function cashier(): User
    {
        return $this->makeStaff(UserRole::CASHIER, $this->branch, $this->store);
    }

    private function signedIn(User $who): static
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($who, 'sanctum');
    }
}
