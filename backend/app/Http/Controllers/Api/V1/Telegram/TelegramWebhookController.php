<?php

namespace App\Http\Controllers\Api\V1\Telegram;

use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use App\Services\Telegram\TelegramCallbackHandler;
use App\Services\Telegram\TelegramMessageHandler;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

#[Group('Webhooks')]
class TelegramWebhookController extends Controller
{
    public function __construct(
        protected TelegramMessageHandler $messages,
        protected TelegramCallbackHandler $callbacks
    ) {}

    /**
     * Telegram bot updates
     *
     * Telegram Bot API webhook: messages (/start, shared contacts) and inline-button callbacks. Requires the
     * `X-Telegram-Bot-Api-Secret-Token` header set when the webhook was registered.
     */
    public function handle(Request $request)
    {
        $update = $request->all();

        // Review U-S2: which update came, never what a person typed or shared (names, usernames, message text,
        // contact phones stay out of the log)
        Log::info('Telegram Webhook Update Received', self::summary($update));

        // Handle incoming text messages (e.g. /start) and shared contacts
        if (isset($update['message'])) {
            return response()->json(['status' => $this->messages->handle((array) $update['message'])]);
        }

        // We only care about callback queries
        if (!isset($update['callback_query'])) {
            return response()->json(['status' => 'ignored']);
        }

        return response()->json($this->callbacks->handle((array) $update['callback_query']));
    }

    /**
     * What the log keeps of an update: its id, its kind (`message`, `callback_query`, ...), the Telegram id of who
     * sent it and, for a button press, the button's callback data (Telegram allows 64 bytes). A value of another
     * type than Telegram sends is left out, not echoed.
     *
     * @param  array<array-key, mixed>  $update
     * @return array{update_id: int|null, kind: string|null, from_id: int|null, callback_data: string|null}
     */
    private static function summary(array $update): array
    {
        $kind = null;
        foreach ($update as $key => $value) {
            if ($key !== 'update_id' && is_string($key) && is_array($value)) {
                $kind = mb_substr($key, 0, 40);
                break;
            }
        }
        $body = $kind !== null ? $update[$kind] : [];
        $fromId = $body['from']['id'] ?? null;
        $data = $kind === 'callback_query' ? ($body['data'] ?? null) : null;

        return [
            'update_id' => is_int($update['update_id'] ?? null) ? $update['update_id'] : null,
            'kind' => $kind,
            'from_id' => is_int($fromId) ? $fromId : null,
            'callback_data' => is_string($data) ? mb_substr($data, 0, 64) : null,
        ];
    }
}
