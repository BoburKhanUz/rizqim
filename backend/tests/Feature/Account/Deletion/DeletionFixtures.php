<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountDeletionServiceProvider;
use App\Domain\Account\Deletion\ErasePendingAccounts;
use App\Models\PhoneVerification;
use App\Models\User;
use App\Services\Sms\SmsServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Feature\AccessFixtures;

/**
 * Phase 9, C0-S3 (account deletion): the provider and the routes are registered here until the integrator wires them
 * (bootstrap/providers.php, routes/api_customer.php); once they are, both registrations below find them in place.
 */
trait DeletionFixtures
{
    use AccessFixtures;

    public const CODE = '481516';

    /** @var list<array{phone: string, text: string}> */
    protected array $sentSms = [];

    protected function setUpDeletion(): void
    {
        $this->app->register(AccountDeletionServiceProvider::class);
        // Not a secret: any non-empty string keys the markers' HMAC in a test
        // (C0-I1: asking for a deletion is behind ACCOUNT_DELETION_ENABLED, off by default)
        config(['account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2), 'account_deletion.enabled' => true]);

        $registered = collect(Route::getRoutes()->getRoutes())->contains(fn ($route) => $route->uri() === 'api/v1/me/deletion');
        if (!$registered) {
            Route::prefix('api/v1')->middleware('api')->group(app_path('Domain/Account/Deletion/Http/routes.php'));
        }

        $this->mock(SmsServiceInterface::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $text) {
            $this->sentSms[] = ['phone' => $phone, 'text' => $text];

            return true;
        });
    }

    /** A customer whose phone was proved with an SMS code (how every mobile app account starts) */
    protected function smsCustomer(float $balance = 0, array $attributes = []): User
    {
        $user = $this->makeCustomer(0, $attributes);
        $user->forceFill(['phone_verified_at' => now(), 'phone_verified_via' => User::PHONE_VIA_SMS])->save();
        if ($balance != 0) {
            DB::table('users')->where('id', $user->id)->update(['balance' => $balance]);
        }

        return $user->refresh();
    }

    /** A Mini App customer: a Telegram account, no proved phone */
    protected function telegramCustomer(array $attributes = []): User
    {
        static $sequence = 0;
        $sequence++;

        return User::create(array_merge(['name' => "Telegram mijoz {$sequence}", 'telegram_id' => (string) (880000000 + $sequence), 'telegram_username' => "tg_{$sequence}"], $attributes))->refresh();
    }

    /** A live SMS code for the phone, as POST /me/deletion/code leaves one */
    protected function liveCode(User $user, string $code = self::CODE): string
    {
        PhoneVerification::create(['phone' => $user->phone, 'code_hash' => Hash::make($code), 'expires_at' => now()->addMinutes(5), 'attempts' => 0]);

        return $code;
    }

    protected function tokenOf(User $user, string $name = 'mobile-api'): string
    {
        return $user->createToken($name)->plainTextToken;
    }

    /** Asks for the deletion through the API with a fresh code; the request row comes back */
    protected function askDeletion(User $user, array $body = []): AccountDeletionRequest
    {
        $body += $user->phone_verified_at !== null ? ['code' => $this->liveCode($user)] : [];
        $this->bearerJson('POST', '/api/v1/me/deletion', $this->tokenOf($user), $body)->assertOk()->assertJsonPath('data.state', 'pending');

        return AccountDeletionRequest::query()->where('user_id', $user->id)->where('state', AccountDeletionRequest::PENDING)->sole();
    }

    /** The daily job, as the scheduler runs it */
    protected function runDailyJob(): ErasePendingAccounts
    {
        $job = new ErasePendingAccounts();
        app()->call([$job, 'handle']);

        return $job;
    }

    protected function waitDays(): int
    {
        return app(AccountDeletion::class)->waitDays();
    }
}
