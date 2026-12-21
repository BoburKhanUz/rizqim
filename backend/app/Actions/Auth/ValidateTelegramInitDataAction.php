<?php

namespace App\Actions\Auth;

use Illuminate\Support\Facades\Log;

class ValidateTelegramInitDataAction
{
    /**
     * Executes the Telegram Web App authentication validation.
     * 
     * @param string $initData The raw initData string from Telegram SDK.
     * @param string $botToken The Telegram Bot Token belonging to the Store.
     * @return array|null Returns parsed user array if valid, null otherwise.
     */
    public function execute(string $initData, string $botToken): ?array
    {
        return $this->verified($initData, $botToken)['user'] ?? null;
    }

    /**
     * The same validation, with what else of the signed data the sign-in uses: `start_param`, the launch's start
     * parameter as Telegram signed it (T3 step 4: the only start_param campaign attribution trusts; a value sent in
     * the request body is not signed by anyone). Null when the launch had none.
     *
     * @return array{user: array<string, mixed>, start_param: string|null}|null
     */
    public function verified(string $initData, string $botToken): ?array
    {
        // Developer mock bypass: needs BOTH a local environment and an explicit opt-in flag
        if (str_starts_with($initData, 'mock_') && app()->environment('local') && config('telegram.allow_mock_auth') === true) {
            Log::info('ValidateTelegramInitDataAction: Bypassing validation for local development mock data.');
            parse_str($initData, $parsedData);
            if (isset($parsedData['user'])) {
                return $this->result($parsedData);
            }
        }

        // Prevent empty bot token validation bypass
        if (empty($botToken)) {
            Log::error('ValidateTelegramInitDataAction: Empty bot token provided.');
            return null;
        }

        parse_str($initData, $parsedData);
        
        if (!isset($parsedData['hash']) || !isset($parsedData['auth_date'])) {
            Log::warning('ValidateTelegramInitDataAction: Missing hash or auth_date.');
            return null;
        }

        $hash = $parsedData['hash'];
        unset($parsedData['hash']);

        // Check expiration (10 minute tolerance to prevent replay attacks)
        $authDate = (int) $parsedData['auth_date'];
        if (time() - $authDate > 600) {
            Log::warning('ValidateTelegramInitDataAction: auth_date expired.', ['auth_date' => $authDate]);
            return null;
        }

        // Sort data alphabetically
        ksort($parsedData);
        $dataCheckString = [];
        foreach ($parsedData as $key => $value) {
            $dataCheckString[] = $key . '=' . $value;
        }
        $dataCheckString = implode("\n", $dataCheckString);

        // Calculate secret key via HMAC-SHA256
        $secretKey = hash_hmac('sha256', $botToken, 'WebAppData', true);
        
        // Calculate validation hash
        $calculatedHash = bin2hex(hash_hmac('sha256', $dataCheckString, $secretKey, true));

        // Compare securely
        if (!hash_equals($calculatedHash, $hash)) {
            Log::warning('ValidateTelegramInitDataAction: Hash mismatch.');
            return null;
        }

        // Successfully validated, return user data
        if (isset($parsedData['user'])) {
            return $this->result($parsedData);
        }

        return null;
    }

    /**
     * @param  array<array-key, mixed>  $parsedData  the fields the hash covered
     * @return array{user: array<string, mixed>, start_param: string|null}|null
     */
    private function result(array $parsedData): ?array
    {
        $user = $this->decodeUser($parsedData['user']);
        if ($user === null) {
            return null;
        }
        $startParam = $parsedData['start_param'] ?? null;

        return ['user' => $user, 'start_param' => is_string($startParam) && $startParam !== '' ? $startParam : null];
    }

    private function decodeUser(mixed $userJson): ?array
    {
        $user = is_string($userJson) ? json_decode($userJson, true) : null;

        return is_array($user) && isset($user['id']) && is_scalar($user['id']) ? $user : null;
    }
}
