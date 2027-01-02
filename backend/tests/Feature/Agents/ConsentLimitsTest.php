<?php

namespace Tests\Feature\Agents;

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
        config(['agents.limits.consent' => ['phone' => ['minute' => 1, 'hour' => 3, 'day' => 4], 'agent' => ['hour' => 50, 'day' => 60], 'place' => 70, 'resend_seconds' => 20, 'denied_days' => 8]]);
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
        $this->makePlace($this->makeAgent(), ['owner_phone' => self::OWNER, 'consent_denied_at' => now()->subDays(7), 'released_at' => now()->subDays(7), 'release_reason' => 'denied']);
        $this->ask()->assertStatus(429)->assertJsonPath('data.reason', 'too_many_codes');
        $this->assertSame([], $this->texts->sent);
        $this->travel(2)->days();
        $this->ask()->assertOk();
    }
}
