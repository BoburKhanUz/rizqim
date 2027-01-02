<?php

namespace Tests\Feature\Agents;

use App\Domain\Agents\Models\AgentPlace;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AgentContract;
use Tests\TestCase;

/** Plan 6, nos. 1 and 4: nobody's phone is flooded, whichever agents ask, and no agent sends without end. */
class ConsentLimitsTest extends TestCase
{
    use OwnerConsentFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeSecond();
        config(['agents.limits.consent' => ['phone' => ['minute' => 1, 'hour' => 3, 'day' => 4, 'month' => 25], 'agent' => ['hour' => 50, 'day' => 60], 'place' => 70, 'tries' => ['agent' => 90, 'place' => 80], 'resend_seconds' => 20, 'denied_days' => 8]]);
        $this->setUpConsent();
    }

    public function test_two_agents_share_the_limits_of_one_phone(): void
    {
        $theirs = $this->draft($this->makeAgent());
        $this->ask()->assertOk();
        $this->travel(5)->seconds();
        $refused = $this->ask($theirs);
        AgentContract::assertAnswers('agents.consent_send.429.too_many_codes', $refused);
        $this->assertSame(15, $refused->json('data.retry_in'));
        // An SMS may follow sooner than a second try of the same way
        $this->travel(16)->seconds();
        $this->ask($theirs)->assertStatus(429)->assertJsonPath('data.retry_in', 39);
        $this->ask($theirs, 'sms')->assertOk();
        $this->travel(61)->seconds();
        $this->ask()->assertOk();
        $this->travel(61)->seconds();
        // The hour, whoever asks and whichever way
        $this->ask($theirs)->assertStatus(429);
        $this->ask(channel: 'sms')->assertStatus(429);
        $this->travel(1)->hours();
        $this->ask()->assertOk();
        $this->travel(2)->hours();
        $this->ask($theirs)->assertStatus(429);
        $this->assertCount(4, $this->texts->sent);
        $this->travel(1)->days();
        $this->ask($theirs)->assertOk();
    }

    /** Agents in turn, each day within the day's limit, are still one phone ringing */
    public function test_a_phone_has_a_month_too(): void
    {
        config(['agents.limits.consent.phone.month' => 3]);
        foreach (range(1, 3) as $i) {
            $this->ask($this->draft($this->makeAgent()))->assertOk();
            $this->travel(2)->days();
        }
        $theirs = $this->draft($this->makeAgent());
        $this->ask($theirs)->assertStatus(429)->assertJsonPath('data.retry_in', 24 * 86400);
        $this->travel(25)->days();
        $this->ask($theirs)->assertOk();
    }

    public function test_an_agent_and_a_place_have_their_own(): void
    {
        config(['agents.limits.consent.agent.hour' => 2, 'agents.limits.consent.place' => 3, 'agents.limits.consent.phone.hour' => 50, 'agents.limits.consent.phone.day' => 50]);
        $to = fn (string $phone) => $this->draft($this->agent, ['owner_phone' => $phone]);
        $this->ask($to('+998935550021'))->assertOk();
        $this->ask($to('+998935550022'))->assertOk();
        $this->ask($last = $to('+998935550023'))->assertStatus(429);
        // A refusal takes nothing from the phone
        $theirs = $this->draft($this->makeAgent(), ['owner_phone' => '+998935550023']);
        $this->ask($theirs)->assertOk();
        foreach (range(1, 2) as $i) {
            $this->travel(61)->minutes();
            $this->ask($theirs)->assertOk();
        }
        $this->travel(61)->minutes();
        $this->ask($theirs)->assertStatus(429);
        $this->ask($last)->assertOk();
    }

    /** What is said of a phone (a restaurant's, an agent's, somebody's who said no) is an answer about its holder: an agent has few of them */
    public function test_numbers_are_not_tried_out_without_end(): void
    {
        config(['agents.limits.consent.tries' => ['agent' => 5, 'place' => 3]]);
        User::factory()->create(['role' => UserRole::OWNER, 'phone' => '+998935550066']);
        $try = function (AgentPlace $place, string $phone) {
            $place->update(['owner_phone' => $phone]);

            return $this->ask($place);
        };
        $second = $this->draft($this->agent);
        $try($this->place, '+998935550066')->assertJsonPath('data.reason', 'phone_connected');
        $try($this->place, $this->agent->phone)->assertJsonPath('data.reason', 'own_phone');
        $try($this->place, '+998935550066')->assertJsonPath('data.reason', 'phone_connected');
        // The place has had its tries, then the agent theirs: the same answer whoever's number it is, a free one's too
        $tired = $try($this->place, '+998935550066');
        AgentContract::assertAnswers('agents.consent_send.429.too_many_codes', $tired);
        $this->assertSame($tired->json(), $try($this->place, self::OWNER)->json());
        $try($second, '+998935550066')->assertJsonPath('data.reason', 'phone_connected');
        $try($second, '+998935550066')->assertJsonPath('data.reason', 'phone_connected');
        foreach (['+998935550066', $this->agent->phone, self::OWNER] as $phone) {
            $this->assertSame($tired->json(), $try($second, $phone)->assertStatus(429)->json());
        }
        $this->assertSame([], $this->texts->sent);
        // Nobody else's tries, and a day later there are new ones
        $this->ask($this->draft($this->makeAgent()))->assertOk();
        $this->travel(25)->hours();
        $try($this->place, '+998935550066')->assertJsonPath('data.reason', 'phone_connected');
    }

    /** Nor by the other way: a code that nobody has asked for */
    public function test_a_code_nobody_asked_for_says_nothing_of_the_phone(): void
    {
        User::factory()->create(['role' => UserRole::OWNER, 'phone' => '+998935550066']);
        foreach (['+998935550066', $this->agent->phone, self::OWNER] as $phone) {
            $this->place->update(['owner_phone' => $phone]);
            AgentContract::assertAnswers('agents.consent.422.code_expired', $this->tell('123456'));
        }
    }

    public function test_guesses_have_an_end(): void
    {
        $this->ask()->assertOk();
        $wrong = $this->texted() === '111111' ? '222222' : '111111';
        $last = null;
        foreach (range(1, 12) as $i) {
            $last = $this->tell($wrong)->json('data.reason');
        }
        $this->assertNotSame('code_invalid', $last);
        $this->assertNotSame(200, $this->tell($this->texted())->status());
        $this->assertNull($this->place->refresh()->consent_at);
    }

    /** Plan 6, no. 5: who said no is left alone, by every agent */
    public function test_consent_denied(): void
    {
        $this->customer(self::OWNER, self::CHAT);
        $this->pressNotMe($this->draft($this->makeAgent()), self::CHAT)->assertOk();
        $this->travel(7)->days();
        // As where the codes of a day are used up
        $this->assertSame(86400, $this->ask()->assertStatus(429)->assertJsonPath('data.reason', 'too_many_codes')->json('data.retry_in'));
        $this->assertSame([], $this->texts->sent);
        $this->travel(2)->days();
        $this->ask()->assertOk();
    }
}
