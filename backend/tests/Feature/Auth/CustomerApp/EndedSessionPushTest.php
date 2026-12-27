<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Models\Device;
use App\Models\RefreshToken;
use App\Models\User;
use App\Services\Auth\TokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 9, C0-S2: a session that ends on the phone's side of things (a refused refresh, a sign-out with a refresh
 * token that was spent already) leaves no push token behind: the next person who holds the phone reads no order of the
 * account before. What is ended by hand (sign-out, sign-out everywhere, "this was not me") cleared it already.
 */
class EndedSessionPushTest extends TestCase
{
    use CustomerAppFlow;
    use RefreshDatabase;

    private const PUSH = 'push-of-the-install';

    /** @var array<string, mixed> */
    private array $session;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCustomerApp();
        $this->customer();
        $this->session = $this->signInAsMine();
        $this->installed()->forceFill(['push_token' => self::PUSH])->save();
    }

    private function installed(): Device
    {
        return Device::where('uuid', $this->session['device']['uuid'])->sole();
    }

    private function refresh(string $token): \Illuminate\Testing\TestResponse
    {
        return $this->anonymous('/auth/refresh', ['refresh_token' => $token, 'device_uuid' => $this->session['device']['uuid']]);
    }

    /** The session's pair was renewed and the new one used: the first refresh token is spent for good */
    private function spend(): array
    {
        $next = $this->refresh($this->session['refresh_token'])->assertOk()->json('data');
        $this->as($next['token'], 'GET', '/user')->assertOk();
        $this->travel(2)->days();
        $last = $this->refresh($next['refresh_token'])->assertOk()->json('data');
        $this->as($last['token'], 'GET', '/user')->assertOk();
        $this->travel(1)->days();
        $this->assertSame(self::PUSH, $this->installed()->push_token, 'a session that goes on keeps its pushes');

        return $last;
    }

    public function test_a_reused_refresh_token_ends_the_session_and_its_pushes(): void
    {
        $this->spend();

        $this->refresh($this->session['refresh_token'])->assertStatus(401);

        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
        $this->assertNull($this->installed()->push_token);
    }

    public function test_a_session_that_ran_out_gets_no_more_pushes(): void
    {
        RefreshToken::query()->update(['expires_at' => now()->addDay()]);
        $this->travel(2)->days();

        $this->refresh($this->session['refresh_token'])->assertStatus(401);

        $this->assertNull($this->installed()->push_token);
    }

    public function test_a_sign_out_with_a_spent_refresh_token_ends_the_pushes(): void
    {
        $this->spend();

        $this->anonymous('/auth/logout', ['refresh_token' => $this->session['refresh_token']])->assertOk();

        $this->assertSame(0, RefreshToken::whereNull('revoked_at')->count());
        $this->assertNull($this->installed()->push_token);
    }

    public function test_an_ended_session_of_before_never_takes_the_pushes_of_the_one_after_it(): void
    {
        $old = $this->session;
        $this->as($old['token'], 'POST', '/auth/logout')->assertOk();
        $this->assertNull($this->installed()->push_token, 'a sign-out clears it, as it did');

        // The same install, signed in again
        $this->session = $this->signInAsMine();
        $this->installed()->forceFill(['push_token' => 'push-of-now'])->save();

        $this->refresh($old['refresh_token'])->assertStatus(401);
        $this->anonymous('/auth/logout', ['refresh_token' => $old['refresh_token']])->assertOk();

        $this->assertSame('push-of-now', $this->installed()->push_token);
        $this->refresh($this->session['refresh_token'])->assertOk();
    }

    public function test_a_token_of_before_leaves_the_pushes_of_a_session_on_the_same_device_row(): void
    {
        // Signed in again without a sign-out: the same known install, the same devices row, the older token revoked
        $new = $this->verify()->assertOk()->json('data');
        $this->assertSame($this->session['device']['uuid'], $new['device']['uuid']);
        $this->installed()->forceFill(['push_token' => self::PUSH])->save();

        $this->refresh($this->session['refresh_token'])->assertStatus(401);
        $this->anonymous('/auth/logout', ['refresh_token' => $this->session['refresh_token']])->assertOk();

        $this->assertSame(self::PUSH, $this->installed()->push_token);
        $this->refresh($new['refresh_token'])->assertOk();
    }

    public function test_an_unknown_token_or_one_of_another_phone_clears_nothing_here(): void
    {
        $this->refresh('no-such-token')->assertStatus(401);
        $this->anonymous('/auth/logout', ['refresh_token' => 'no-such-token'])->assertOk();
        $this->assertSame(self::PUSH, $this->installed()->push_token);

        // A stranger's own spent token names the stranger's device, not this one
        $stranger = User::factory()->create(['role' => 'customer']);
        $issued = app(TokenService::class)->issuePair($stranger, Device::create(['user_id' => $stranger->id, 'type' => 'customer_mobile', 'name' => 'S', 'push_token' => 'push-of-a-stranger']));
        RefreshToken::where('user_id', $stranger->id)->update(['used_at' => now()->subDays(3), 'revoked_at' => now()->subDay()]);
        $this->anonymous('/auth/refresh', ['refresh_token' => $issued->refreshToken, 'device_uuid' => $this->session['device']['uuid']])->assertStatus(401);

        $this->assertSame(self::PUSH, $this->installed()->push_token);
        $this->refresh($this->session['refresh_token'])->assertOk();
    }
}
