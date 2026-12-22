<?php

namespace Tests\Feature\Pos;

use App\Domain\Pos\Contracts\CustomerAccountLedger;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\User;
use App\Services\Telegram\TelegramMessenger;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosBooking\PosBookingFixtures;

/**
 * Wave U-1 test helpers: the booking fixtures' store (two branches, a foreign store), a recording Telegram, a debtor
 * with a phone, the branch switch and the clock (reminders leave only 09:00-21:00 in Tashkent).
 */
trait DebtReminderFixtures
{
    use PosBookingFixtures;

    protected RecordingTelegramMessenger $bot;

    protected const DEBTOR_PHONE = '+998901112233';

    protected function setUpReminders(): void
    {
        // Tuesday 22.12.2026, 12:00 in Tashkent
        Carbon::setTestNow(Carbon::parse('2026-12-22 07:00:00', 'UTC'));
        $this->setUpBookings();
        $this->bot = new RecordingTelegramMessenger();
        $this->app->instance(TelegramMessenger::class, $this->bot);
        DB::table('branches')->where('id', $this->branch->id)->update(['phone' => '+998712000000']);
    }

    /**
     * Sets the clock to this time of day in Tashkent (UTC+5), on 22.12.2026 unless a date is given.
     */
    protected function tashkent(string $time, string $date = '2026-12-22'): void
    {
        Carbon::setTestNow(Carbon::parse("{$date} {$time}", 'Asia/Tashkent')->utc());
    }

    /**
     * @param  array<string, mixed>  $settings  pos_settings.debt_reminders of the branch
     */
    protected function switchOn(?Branch $branch = null, array $settings = ['enabled' => true]): void
    {
        $branch ??= $this->branch;
        $this->api($this->owner, 'PUT', "/api/v1/owner/branches/{$branch->id}/pos-settings", ['pos_settings' => ['debt_reminders' => $settings]])->assertOk();
    }

    /**
     * A nasiya account opened through the API (by the branch manager: an account of their branch), owing `$debt`.
     *
     * @param  array<string, mixed>  $data
     */
    protected function debtor(string $debt = '12500', array $data = [], ?User $as = null): string
    {
        $uuid = (string) $this->api($as ?? $this->manager, 'POST', '/api/v1/pos/customer-accounts', $data + [
            'name' => 'Akmal Karimov',
            'phone' => self::DEBTOR_PHONE,
            'credit_limit' => '5000000',
        ], ['Idempotency-Key' => 'open-' . Str::random(8)])->assertCreated()->json('data.uuid');

        if (Money::of($debt)->isPositive()) {
            app(CustomerAccountLedger::class)->charge($uuid, Money::of($debt), (string) Str::uuid(), (int) $this->owner->id);
        }

        return $uuid;
    }

    /**
     * A customer who started the bot and shared this number.
     */
    protected function botCustomer(string $telegramId = '5551', ?string $phone = null, int|false|null $storeId = null): User
    {
        return $this->makeCustomer(0, [
            'role' => UserRole::CUSTOMER->value,
            'phone' => $phone ?? self::DEBTOR_PHONE,
            'telegram_id' => $telegramId,
            'store_id' => $storeId === false ? null : ($storeId ?? $this->store->id),
        ]);
    }

    protected function preview(string $uuid, ?User $as = null, array $query = []): TestResponse
    {
        return $this->api($as ?? $this->manager, 'GET', "/api/v1/pos/customer-accounts/{$uuid}/reminder" . ($query !== [] ? '?' . http_build_query($query) : ''));
    }

    protected function remind(string $uuid, ?User $as = null, ?string $key = null, array $data = []): TestResponse
    {
        return $this->api($as ?? $this->manager, 'POST', "/api/v1/pos/customer-accounts/{$uuid}/reminder", $data, ['Idempotency-Key' => $key ?? 'rem-' . Str::random(10)]);
    }
}
