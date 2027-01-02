<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Consent\ConsentButton;
use App\Domain\Agents\Consent\ConsentText;
use App\Domain\Agents\Models\AgentPlace;
use App\Enums\CommissionChannel;
use App\Enums\StoreApplicationStage;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StoreApplication;
use App\Models\StoreTask;
use App\Models\User;
use App\Services\Auth\PhoneOtpService;
use App\Services\Finance\Billing\CommissionPolicy;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** The consent of a restaurant's owner: how it is asked, what it says, what it starts. */
class OwnerConsentTest extends TestCase
{
    use OwnerConsentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        $this->setUpConsent();
    }

    public function test_an_owner_without_telegram_gets_an_sms_that_says_everything(): void
    {
        $answer = $this->ask();
        AgentContract::assertAnswers('agents.consent_send', $answer);
        $this->assertSame([self::OWNER], array_column($this->texts->sent, 'phone'));
        $text = $this->texts->sent[0]['text'];
        foreach (['RIZQIM', 'taom buyurtma', 'Sardor Agent', 'Baraka oshxonasi', '10%', 'taom summasidan', 'naqd pul bermang', 'rozilik'] as $words) {
            $this->assertStringContainsString($words, $text);
        }
        // Two SMS, in the alphabet that fits most in one
        $this->assertMatchesRegularExpression('/\A[\x20-\x7e]+\z/', $text);
        $this->assertLessThanOrEqual(306, strlen($text));

        $place = $this->place->refresh();
        $this->assertSame(['sms', null], [$place->consent_via, $place->consent_at]);
        $this->assertStringNotContainsString($this->texted(), (string) json_encode($place->consent_terms));
        $this->assertSame(['Sardor Agent', 'Baraka oshxonasi'], [$place->consent_terms['agent'], $place->consent_terms['place']]);
        $this->assertStringNotContainsString('5550011', AuditLog::query()->get()->toJson());
    }

    public function test_the_bot_comes_first_and_the_agent_is_not_told(): void
    {
        $this->customer(self::OWNER, self::CHAT);
        $bot = $this->ask()->assertOk();
        $this->assertSame([], $this->texts->sent);
        $message = $this->botMessages(self::CHAT)[0];
        $this->assertSame([[['text' => 'Bu men emasman', 'callback_data' => ConsentButton::under($this->place, self::OWNER)[0][0]['callback_data']]]], $message['reply_markup']['inline_keyboard']);
        // Telegram takes 64 bytes
        $this->assertLessThanOrEqual(64, strlen($message['reply_markup']['inline_keyboard'][0][0]['callback_data']));
        $this->assertArrayNotHasKey('parse_mode', $message);
        foreach (['RIZQIM — odamlar telefondan', 'RIZQIM agenti Sardor Agent «Baraka oshxonasi»', '10% komissiya', 'naqd pul bermang', 'rozilik bergan'] as $words) {
            $this->assertStringContainsString($words, $message['text']);
        }
        $entity = json_decode($message['entities'], true)[0];
        $this->assertSame($this->botCode(), mb_convert_encoding(substr(mb_convert_encoding($message['text'], 'UTF-16LE', 'UTF-8'), $entity['offset'] * 2, $entity['length'] * 2), 'UTF-8', 'UTF-16LE'));
        $this->assertSame('bot', $this->place->refresh()->consent_via);

        $sms = $this->ask($this->draft($this->makeAgent(), ['owner_phone' => '+998935550012']))->assertOk();
        $this->assertSame($sms->getContent(), $bot->getContent());
    }

    public function test_what_telegram_does_not_take_goes_by_sms_and_only_that_code_counts(): void
    {
        $this->customer(self::OWNER, self::CHAT);
        $this->telegramAnswer = fn () => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'Forbidden: bot was blocked by the user'], 403);
        $this->ask()->assertOk();
        $this->assertSame('sms', $this->place->refresh()->consent_via);
        if ($this->botCode() !== $this->texted()) {
            $this->tell($this->botCode())->assertStatus(422);
        }
        $this->tell($this->texted())->assertOk();
    }

    public function test_an_sms_after_the_bot_leaves_both_codes_good(): void
    {
        $this->customer(self::OWNER, self::CHAT);
        $this->ask()->assertOk();
        $this->travel(31)->seconds();
        $this->ask(channel: 'sms')->assertOk();
        $this->assertCount(1, $this->texts->sent);
        $this->tell($this->botCode())->assertOk();
    }

    public function test_the_code_starts_the_reservation_and_the_application(): void
    {
        Setting::query()->create(['key' => 'agents_reserve_days', 'value' => '3']);
        $this->travelTo('2027-03-01 08:00:00');
        $this->place->update(['district_id' => $this->district->id, 'tin' => '301234567']);
        $this->ask()->assertOk();
        AgentContract::assertAnswers('agents.consent.422.code_invalid', $this->tell($this->texted() === '111111' ? '222222' : '111111'));
        $answer = $this->tell($this->texted());
        AgentContract::assertAnswers('agents.consent', $answer);
        $answer->assertJsonPath('data.step', 'agreed')->assertJsonPath('data.contacted', true);
        // The last second of the third day, in Tashkent
        $this->assertSame('2027-03-04 18:59:59', $this->place->refresh()->reserved_until->utc()->format('Y-m-d H:i:s'));
        $application = StoreApplication::query()->sole();
        $this->assertSame([StoreApplication::SOURCE_AGENT, StoreApplicationStage::APPLICATION, 'Baraka oshxonasi', 'Karim aka', self::OWNER, '301234567', $this->region->id, '2027-03-04'],
            [$application->source, $application->stage, $application->name, $application->owner_name, $application->phone, $application->tin, $application->region_id, $application->due_on->format('Y-m-d')]);
        $this->assertSame(1, AuditLog::query()->where('action', 'agents.consent_given')->count());

        // Told again, the answer having been lost
        $this->assertSame($answer->json('data'), $this->tell('000000')->assertOk()->json('data'));
        AgentContract::assertAnswers('agents.consent_send.409.already_agreed', $this->ask());
        $this->assertSame(1, StoreApplication::query()->count());
    }

    public function test_without_days_set_nothing_ends(): void
    {
        $this->ask()->assertOk();
        $this->tell($this->texted())->assertOk()->assertJsonPath('data.reserved_until', null);
    }

    public function test_an_application_of_the_site_is_used_and_keeps_what_the_agent_has_not_written(): void
    {
        $lead = $this->makeApplication(source: 'website');
        $lead->update(['phone' => '+998935550099', 'owner_name' => 'Saytdan Odam']);
        $this->place->update(['application_id' => $lead->id, 'owner_name' => null]);
        $this->ask()->assertOk();
        $this->tell($this->texted())->assertOk()->assertJsonPath('data.step', 'agreed');
        $lead->refresh();
        $this->assertSame(['website', '+998935550099', 'Saytdan Odam', 'Sinov oshxonasi'], [$lead->source, $lead->phone, $lead->owner_name, $lead->name]);
        $this->assertSame(1, StoreApplication::query()->count());
    }

    /** Whoever wrote on the site is the office's to call, whosever phone the agent has typed since */
    public function test_the_applicant_stays_in_the_application_of_the_site(): void
    {
        $lead = $this->makeApplication(source: 'website');
        $lead->update(['phone' => '+998935550099', 'owner_name' => 'Saytdan Odam', 'tin' => '301234567']);
        $contact = fn () => $lead->refresh()->only(['name', 'phone', 'owner_name', 'tin']);
        $before = $contact();
        $this->place->update(['application_id' => $lead->id, 'owner_name' => 'Tanish', 'tin' => '309999999']);
        $this->ask()->assertOk();
        $this->tell($this->texted())->assertOk()->assertJsonPath('data.owner_phone', self::OWNER);
        $this->assertSame($before, $contact());
        // The phone changed after the consent, and the place given up
        $this->agentJson($this->agent, 'PUT', "places/{$this->place->uuid}", ['version' => 1, 'owner_phone' => '+998935550055'])->assertOk();
        $this->assertSame($before, $contact());
        $this->agentJson($this->agent, 'POST', "places/{$this->place->uuid}/give-up", ['reason' => 'Ulgurmayman'])->assertOk();
        $this->assertSame($before + ['stage' => StoreApplicationStage::APPLICATION], $contact() + $lead->only('stage'));
    }

    /** A friend's consent is no call to who wrote on the site: the office has them still to call, unless somebody has */
    public function test_a_lead_given_up_says_whether_its_applicant_was_called(): void
    {
        $ways = [
            'a friend agreed' => [fn () => null, '+998935550099', false],
            'the applicant agreed' => [fn () => null, self::OWNER, true],
            'the agent had called' => [fn (AgentPlace $place) => $this->agentJson($place->agent, 'POST', "places/{$place->uuid}/contacted")->assertOk(), '+998935550099', true],
            'the office had called' => [fn (AgentPlace $place) => $place->application->update(['checklist' => ['contacted' => ['done_at' => now()->toIso8601String(), 'by' => $this->office->id]]]), '+998935550099', true],
        ];
        foreach ($ways as $way => [$before, $applicant, $called]) {
            $lead = $this->makeApplication(source: 'website');
            $lead->update(['phone' => $applicant]);
            $place = $this->draft($this->agent, ['application_id' => $lead->id]);
            $before($place);
            $this->ask($place)->assertOk();
            $this->tell($this->texted(), $place)->assertOk();
            $this->assertArrayHasKey('contacted', $lead->refresh()->checklist, $way);
            $this->agentJson($this->agent, 'POST', "places/{$place->uuid}/give-up", ['reason' => 'Ulgurmayman'])->assertOk();
            $this->assertSame($called, isset($lead->refresh()->checklist['contacted']), $way);
            $lead->update(['stage' => StoreApplicationStage::REJECTED]);
            $this->travel(3)->days();
        }
    }

    /** Begun from "Yangi joy", for an owner who has written on the site: one application, the site's own. */
    public function test_an_open_application_the_owner_left_on_the_site_becomes_the_places(): void
    {
        $left = $this->makeApplication(source: 'website');
        $left->update(['comment' => 'Kechqurun telefon qiling', 'assignee_id' => $this->office->id]);
        // Not this owner's, closed, already a store's, or an agent's: none of them
        $this->makeApplication(source: 'website')->update(['phone' => '+998935550012']);
        foreach ([[StoreApplicationStage::REJECTED, 'website'], [StoreApplicationStage::MENU, 'website'], [StoreApplicationStage::APPLICATION, StoreApplication::SOURCE_AGENT]] as [$stage, $source]) {
            $this->makeApplication($stage, $source);
        }
        $all = StoreApplication::query()->count();
        $this->agentJson($this->agent, 'POST', "places/{$this->place->uuid}/pos-wanted")->assertOk();
        $this->ask()->assertOk();
        $this->assertNull($this->place->refresh()->application_id);
        $this->tell($this->texted())->assertOk()->assertJsonPath('data.step', 'agreed')->assertJsonPath('data.from_site', true)->assertJsonPath('data.contacted', true);
        $this->assertSame([$left->id, $all], [$this->place->refresh()->application_id, StoreApplication::query()->count()]);
        $left->refresh();
        $this->assertSame(['website', 'Sinov oshxonasi', 'Kechqurun telefon qiling', $this->office->id], [$left->source, $left->name, $left->comment, $left->assignee_id]);
        $this->assertSame($left->id, StoreTask::query()->sole()->application_id);
    }

    public function test_a_closed_application_of_the_site_is_left_and_a_new_one_made(): void
    {
        $closed = $this->makeApplication(StoreApplicationStage::REJECTED, 'website');
        $this->ask()->assertOk();
        $this->tell($this->texted())->assertOk()->assertJsonPath('data.from_site', false);
        $this->assertSame([2, StoreApplicationStage::REJECTED], [StoreApplication::query()->count(), $closed->refresh()->stage]);
    }

    public function test_an_application_of_the_site_that_another_agent_has_is_not_taken(): void
    {
        $left = $this->makeApplication(source: 'website');
        $this->ask()->assertOk();
        $code = $this->texted();
        $sent = count($this->texts->sent);
        // Given to somebody while the owner was looking for the code. Their own text of the phone does not matter
        $theirs = $this->makePlace($this->makeAgent(name: 'Boshqa Odam'), ['application_id' => $left->id, 'owner_phone' => null]);
        $answer = $this->tell($code);
        AgentContract::assertAnswers('agents.consent.409.phone_reserved', $answer);
        $this->assertStringNotContainsString('Boshqa Odam', (string) $answer->getContent());
        $this->travel(61)->seconds();
        AgentContract::assertAnswers('agents.consent_send.409.phone_reserved', $this->ask());
        $this->assertCount($sent, $this->texts->sent);
        $this->assertSame([null, null, $left->id], [$this->place->refresh()->consent_at, $this->place->application_id, $theirs->refresh()->application_id]);

        // Let go: it is free again
        $theirs->update(['released_at' => now(), 'release_reason' => 'given_up']);
        $this->ask()->assertOk();
        $this->tell($this->texted())->assertOk();
        $this->assertSame([$left->id, 1], [$this->place->refresh()->application_id, StoreApplication::query()->count()]);
    }

    public function test_a_till_wanted_before_the_consent_becomes_a_task_with_it(): void
    {
        $this->agentJson($this->agent, 'POST', "places/{$this->place->uuid}/pos-wanted")->assertOk();
        $this->assertSame(0, StoreTask::query()->count());
        $this->ask()->assertOk();
        $this->tell($this->texted())->assertOk();
        $this->assertSame(StoreApplication::query()->sole()->id, StoreTask::query()->sole()->application_id);
    }

    public function test_a_code_ends_after_its_time(): void
    {
        $this->ask()->assertOk();
        $this->travel(PhoneOtpService::CODE_TTL_SECONDS + 1)->seconds();
        AgentContract::assertAnswers('agents.consent.422.code_expired', $this->tell($this->texted()));
    }

    /** Plan 6, no. 6: a code of a sign-in is no consent, and a consent's code opens no account */
    public function test_consent_purpose(): void
    {
        $this->customer(self::OWNER);
        $this->sms = [];
        $this->anonymous('/auth/phone/send-code', ['phone' => self::OWNER, 'client' => 'customer_mobile'])->assertOk();
        preg_match('/\d{6}/', $this->texts->sent[0]['text'], $signIn);
        $this->tell($signIn[0])->assertStatus(422);
        $this->ask()->assertOk();
        $code = $this->texted();
        if ($code !== $signIn[0]) {
            $this->tell($signIn[0])->assertStatus(422);
            $this->anonymous('/auth/phone/verify', ['phone' => self::OWNER, 'code' => $code, 'device' => $this->device()])->assertStatus(422);
        }
        // Nor another place's of the same phone
        $other = $this->draft($this->makeAgent());
        $this->tell($code, $other)->assertStatus(422);
        $this->assertNull($other->refresh()->consent_at);
        $this->tell($code)->assertOk();
    }

    /** Plan 6, nos. 2 and 3 */
    public function test_no_agent_agrees_for_a_restaurant_and_no_connected_owner_is_asked(): void
    {
        $blocked = $this->makeAgent(['blocked_at' => now(), 'blocked_by' => $this->office->id, 'block_reason' => 'x']);
        foreach ([$this->agent, $this->makeAgent(), $blocked] as $one) {
            $this->place->update(['owner_phone' => $one->phone]);
            AgentContract::assertAnswers('agents.consent_send.422.own_phone', $this->ask());
        }
        // Nor by a second number of theirs: RIZQIM knows whose Telegram is behind it
        foreach ([$this->agent, $blocked] as $i => $one) {
            $this->customer($second = "+99893555007{$i}", (string) $one->telegram_id);
            $this->place->update(['owner_phone' => $second]);
            $this->ask()->assertStatus(422)->assertJsonPath('data.reason', 'own_phone');
        }
        $this->assertSame([], $this->botMessages((string) $this->agent->telegram_id));
        User::factory()->create(['role' => UserRole::OWNER, 'phone' => '+998935550066']);
        $this->place->update(['owner_phone' => '+998935550066']);
        AgentContract::assertAnswers('agents.consent_send.409.phone_connected', $this->ask());
        foreach ([null, '+998 93 5'] as $phone) {
            $this->place->update(['owner_phone' => $phone]);
            AgentContract::assertAnswers('agents.consent_send.422.phone_invalid', $this->ask());
        }
        $this->assertSame([], $this->texts->sent);
    }

    public function test_an_owner_who_agreed_with_one_agent_is_asked_by_no_other(): void
    {
        $theirs = $this->draft($this->makeAgent());
        $this->ask($theirs)->assertOk();
        $this->travel(61)->seconds();
        $this->ask()->assertOk();
        $mine = $this->texted();
        $this->tell($mine)->assertOk();
        $first = $this->texts->sent[0]['text'];
        preg_match('/ayting: (\d{6})/', $first, $code);
        AgentContract::assertAnswers('agents.consent.409.phone_reserved', $this->tell($code[1], $theirs));
        AgentContract::assertAnswers('agents.consent_send.409.phone_reserved', $this->ask($theirs));
        $this->assertSame('draft', $theirs->refresh()->step()->value);
    }

    public function test_a_reservation_that_is_over_makes_room_without_waiting_for_the_sweep(): void
    {
        $old = $this->draft($this->makeAgent(), ['consent_at' => now()->subDays(9), 'reserved_until' => now()->subMinute(), 'application_id' => $this->makeApplication()->id]);
        $this->ask()->assertOk();
        $this->assertNull($old->refresh()->released_at);
        $this->tell($this->texted())->assertOk()->assertJsonPath('data.step', 'agreed');
        $this->assertSame('expired', $old->refresh()->release_reason->value);
        $this->assertSame(StoreApplicationStage::REJECTED, $old->application->refresh()->stage);
    }

    public function test_an_application_of_the_site_passes_on_from_a_reservation_that_is_over(): void
    {
        $left = $this->makeApplication(source: 'website');
        $old = $this->draft($this->makeAgent(), ['consent_at' => now()->subDays(9), 'reserved_until' => now()->subMinute(), 'application_id' => $left->id]);
        $this->ask()->assertOk();
        $this->tell($this->texted())->assertOk();
        $this->assertSame(['expired', $left->id, 1], [$old->refresh()->release_reason->value, $this->place->refresh()->application_id, StoreApplication::query()->count()]);
    }

    public function test_another_phone_typed_after_the_code_needs_a_code_of_its_own(): void
    {
        $this->ask()->assertOk();
        $this->agentJson($this->agent, 'PUT', "places/{$this->place->uuid}", ['version' => 1, 'owner_phone' => '+998935550055'])->assertOk()->assertJsonPath('data.consent.asked_at', null);
        $this->tell($this->texted())->assertStatus(422);
        $this->assertNull($this->place->refresh()->consent_at);
    }

    public function test_an_sms_that_does_not_go_is_said(): void
    {
        $this->app->bind(SmsServiceInterface::class, fn () => new class () implements SmsServiceInterface {
            public function send(string $phone, string $message, ?int $ttlSeconds = null): bool
            {
                return false;
            }
        });
        AgentContract::assertAnswers('agents.consent_send.503.sms_unavailable', $this->ask(channel: 'sms'));
        $this->assertNull($this->place->refresh()->consent_asked_at);
    }

    /** With the SMS down only Telegram's codes go: nothing an agent can ask may show whose those are */
    #[DataProvider('smsDown')]
    public function test_with_the_sms_down_a_phone_with_telegram_answers_as_any_other(array $config): void
    {
        $this->app->bind(SmsServiceInterface::class, fn () => new class () implements SmsServiceInterface {
            public function send(string $phone, string $message, ?int $ttlSeconds = null): bool
            {
                return false;
            }
        });
        config($config);
        RateLimiter::hit('otp-global:day', 86400);
        $this->customer(self::OWNER, self::CHAT);
        $answers = function (string $phone): array {
            $place = $this->draft($this->makeAgent(), ['owner_phone' => $phone]);
            $seen = [$this->ask($place)->assertOk()->json(), $this->tell('000000', $place)->assertJsonPath('data.reason', 'code_invalid')->json()];
            $seen[] = $this->agentJson($place->agent, 'GET', "places/{$place->uuid}")->json('data.consent');
            $this->travel(31)->seconds();
            $seen[] = $this->ask($place, 'sms')->assertStatus(503)->json();
            $seen[] = $this->ask($place)->assertStatus(429)->json();
            $this->travel(-31)->seconds();

            return $seen;
        };
        $this->assertSame($answers(self::OWNER), $answers('+998935550077'));
        $this->assertCount(1, $this->botMessages(self::CHAT));
    }

    /** @return array<string, array{array<string, int>}> */
    public static function smsDown(): array
    {
        return ['the gateway refuses' => [[]], "the day's budget is used up" => [['auth.phone_verification.global_per_day' => 1]]];
    }

    public function test_names_are_a_line_of_letters_and_every_rate_is_said(): void
    {
        $commission = $this->mock(CommissionPolicy::class);
        $commission->shouldReceive('defaultRate')->andReturnUsing(fn (CommissionChannel $channel) => $channel === CommissionChannel::PICKUP ? '4.50' : '7.00');
        $text = ConsentText::of("Барака\nhttps://yomon.uz @bot <b>Қўқон</b>", 'Шерзод Ғаниев', $commission);
        $this->assertStringContainsString('«Барака b Қўқон b»', $text->bot('123456'));
        $this->assertStringContainsString("7% (restoran o'zi yetkazsa), 4.5% (mijoz o'zi olib ketsa)", $text->bot('123456'));
        $this->assertStringContainsString("Sherzod G'aniev", $text->sms('123456'));
        $this->assertMatchesRegularExpression('/\A[\x20-\x7e]+\z/', $text->sms('123456'));
    }

    /** What an agent types goes to a stranger under RIZQIM's name: it says which restaurant, never whom to call or where to go */
    public function test_a_name_carries_no_number_and_no_link(): void
    {
        $commission = app(CommissionPolicy::class);
        foreach ([
            'Plov 24 №1' => 'Plov 24 №1', 'Osh 1991' => 'Osh 1991',
            'Osh +998 (90) 123-45-67 qiling' => 'Osh qiling', 'Osh 8600123412341234' => 'Osh', 'Osh 90.123.45.67' => 'Osh', "Osh 90'123'45'67" => 'Osh', 'Osh 90’123`45 [67] bor' => 'Osh bor', 'Osh 90_123/45*67' => 'Osh',
            'Osh https://yomon.uz/yutuq' => 'Osh', 'Osh www.yomon.uz' => 'Osh', 'Osh t.me/yomon' => 'Osh', 'Osh @yomon_bot' => 'Osh', 'Osh yomon.uz' => 'Osh',
        ] as $typed => $said) {
            $text = ConsentText::of($typed, 'Sardor Agent', $commission);
            $this->assertStringContainsString("«{$said}»", $text->bot('123456'), $typed);
            $this->assertStringContainsString('"' . trim(str_replace('№', '', $said)) . '"', str_replace('No1', '1', $text->sms('123456')), $typed);
        }
    }

    public function test_switched_off_there_is_no_route(): void
    {
        config(['agents.enabled' => false]);
        $this->ask()->assertStatus(404);
        $this->tell('123456')->assertStatus(404);
        $this->assertSame([], $this->texts->sent);
    }
}
