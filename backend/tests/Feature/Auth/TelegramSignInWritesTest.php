<?php

namespace Tests\Feature\Auth;

use App\Actions\Auth\AuthenticateTelegramUserAction;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 9, C0-I1 (second pass): what a Telegram sign-in writes on the users row. The row is written with a condition
 * (never on an erased row), but, as before that condition, only when Telegram says something new: the Mini App signs
 * in on every opening, and a write of the users row tells every open screen of the person's store to read again.
 */
class TelegramSignInWritesTest extends TestCase
{
    use RefreshDatabase;

    private const PROFILE = ['id' => 7711001, 'first_name' => 'Aziz', 'last_name' => 'Karimov', 'username' => 'aziz_k', 'photo_url' => 'https://t.me/i/a.jpg'];

    public function test_a_sign_in_that_says_nothing_new_does_not_write_the_users_row(): void
    {
        $user = $this->signIn(self::PROFILE);
        $before = (array) DB::table('users')->where('id', $user->id)->first();
        $this->travel(10)->minutes();

        $writes = [];
        DB::listen(function ($query) use (&$writes) {
            if (preg_match('/^\s*update\s+"users"/i', $query->sql) === 1) {
                $writes[] = $query->sql;
            }
        });
        $again = $this->signIn(self::PROFILE);

        $this->assertSame([], $writes);
        $this->assertSame($user->id, $again->id);
        $this->assertSame($before, (array) DB::table('users')->where('id', $user->id)->first());
    }

    public function test_a_changed_name_username_or_photo_is_written_and_returned(): void
    {
        $user = $this->signIn(self::PROFILE);
        $this->travel(10)->minutes();

        $again = $this->signIn(['id' => 7711001, 'first_name' => 'Aziza']);

        $this->assertSame($user->id, $again->id);
        $this->assertSame(['Aziza', null, null], [$again->name, $again->telegram_username, $again->telegram_photo_url]);
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame(['Aziza', null, null], [$row->name, $row->telegram_username, $row->telegram_photo_url]);
        $this->assertTrue($again->updated_at->greaterThan($user->updated_at));
        $this->assertFalse($again->isDirty());
        // The answer carries the whole row, as a sign-in always did
        $this->assertSame(UserRole::CUSTOMER, $again->role);
        $this->assertArrayHasKey('balance', $again->toArray());
    }

    /** The row was read before its erasure committed: the name must not come back onto it */
    public function test_a_row_erased_between_the_read_and_the_write_keeps_no_name(): void
    {
        $user = $this->signIn(self::PROFILE);
        $erased = false;
        DB::listen(function ($query) use (&$erased, $user) {
            if (!$erased && str_contains($query->sql, 'order by CASE')) {
                $erased = true;
                DB::table('users')->where('id', $user->id)->update(['name' => 'O\'chirilgan mijoz', 'telegram_id' => null, 'telegram_username' => null, 'telegram_photo_url' => null, 'erased_at' => now()]);
            }
        });

        $this->signIn(['first_name' => 'Aziza'] + self::PROFILE);

        $this->assertTrue($erased, 'the read of the sign-in was not seen');
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame(['O\'chirilgan mijoz', null, null], [$row->name, $row->telegram_username, $row->telegram_photo_url]);
    }

    /** @param array<string, mixed> $profile */
    private function signIn(array $profile): User
    {
        $user = app(AuthenticateTelegramUserAction::class)->execute($profile, null);
        $this->assertInstanceOf(User::class, $user);

        return $user;
    }
}
