<?php

namespace Tests\Feature\Analytics;

use App\Enums\CampaignChannel;
use App\Models\Campaign;
use App\Models\Store;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * T3 step 4: what the attribution tests share — a sign-in whose initData Telegram "signed" (with or without a
 * start_param inside the signature), campaigns and stores.
 */
trait AttributionFixtures
{
    private string $botToken = '123456:TEST-bot-token';

    private string $botUsername = 'rizqim_test_bot';

    protected function setUpTelegramBot(): void
    {
        config([
            'services.telegram.bot_token' => $this->botToken,
            'services.telegram.bot_username' => $this->botUsername,
        ]);
    }

    /**
     * initData as Telegram builds it: $signedStartParam is INSIDE the signature (a launch by a t.me/...?startapp= link).
     *
     * @param  array<string, mixed>  $user
     */
    protected function signedInitData(array $user, ?string $signedStartParam = null, ?string $botToken = null): string
    {
        $fields = [
            'auth_date' => (string) time(),
            'query_id' => 'AAHdF6IQAAAAAN0XohDhrOrc',
            'user' => json_encode($user),
        ];
        if ($signedStartParam !== null) {
            $fields['start_param'] = $signedStartParam;
        }

        ksort($fields);
        $dataCheckString = collect($fields)->map(fn ($value, $key) => "{$key}={$value}")->implode("\n");
        $secretKey = hash_hmac('sha256', $botToken ?? $this->botToken, 'WebAppData', true);
        $fields['hash'] = hash_hmac('sha256', $dataCheckString, $secretKey);

        return http_build_query($fields);
    }

    /**
     * POST /auth/telegram. $signed: the start_param Telegram signed; $body: the one the client put in the request body.
     */
    protected function telegramLogin(int $telegramId, ?string $signed = null, ?string $body = null, ?string $botUsername = null, ?string $botToken = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->postJson('/api/v1/auth/telegram', [
            'initData' => $this->signedInitData(['id' => $telegramId, 'first_name' => 'Ali'], $signed, $botToken),
            'bot_username' => $botUsername ?? $this->botUsername,
            'start_param' => $body,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function makeCampaign(string $code, array $attributes = []): Campaign
    {
        return Campaign::create(array_merge([
            'code' => $code,
            'name' => 'Kampaniya ' . $code,
            'channel' => CampaignChannel::TELEGRAM_ADS,
            'starts_at' => now()->subDay(),
            'is_active' => true,
        ], $attributes));
    }

    protected function makeLinkStore(string $name = 'Havola Oshxona', bool $active = true): Store
    {
        return Store::create([
            'name' => $name,
            'slug' => Str::slug($name) . '-' . Str::random(5),
            'commission_rate' => 10,
            'status' => 'active',
            'is_active' => $active,
        ]);
    }

    protected function attributionOf(int $telegramId): ?object
    {
        return DB::table('user_attributions')
            ->join('users', 'users.id', '=', 'user_attributions.user_id')
            ->where('users.telegram_id', (string) $telegramId)
            ->first(['user_attributions.*']);
    }
}
