<?php

namespace App\Jobs;

use App\Domain\Courier\Models\TelegramOrderMessage;
use App\Domain\Courier\Notify\CourierCards;
use App\Services\Telegram\TelegramBotApi;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\Jobs\SyncJob;
use Illuminate\Support\Facades\Log;

/**
 * Phase 7, K1-S2: rewrites one remembered courier card without the customer's details (CourierCards). The row goes once
 * the message is rewritten, or can never be; it stays after any other failure, for the hourly sweep.
 */
class EditCourierCard implements ShouldQueueAfterCommit
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public int $timeout = 60;

    public function __construct(public int $messageRowId) {}

    public function handle(TelegramBotApi $telegram, CourierCards $cards): void
    {
        $row = TelegramOrderMessage::query()->with('order')->find($this->messageRowId);
        // Read when the job runs: the order may be back with the same courier
        $text = $row !== null ? $cards->textFor($row) : null;
        if ($row === null || $text === null || !$telegram->isConfigured()) {
            return;
        }

        try {
            $response = $telegram->call('editMessageText', [
                'chat_id' => $row->chat_id,
                'message_id' => $row->message_id,
                'text' => $text,
                'parse_mode' => 'Markdown',
                'reply_markup' => json_encode(['inline_keyboard' => []]),
            ]);
        } catch (ConnectionException $e) {
            $this->again($telegram->redact($e->getMessage()));

            return;
        }

        // 400: rewritten already (the courier pressed "delivered" in the chat), deleted, too old to edit; 403: the courier
        // blocked the bot or left Telegram. The same call gets the same answer for ever: nothing more can be done
        $final = in_array($response->status(), [400, 403], true);
        if ($final && preg_match("/not modified|not found|can't be edited|blocked|deactivated/i", (string) $response->json('description')) !== 1) {
            Log::warning('A courier card can never be rewritten', ['order_id' => $row->order_id, 'error' => $response->body()]);
        }
        if ($response->successful() || $final) {
            $row->delete();
        } elseif ($telegram->isRetryable($response)) {
            $this->again($response->body(), $telegram->retryAfter($response));
        } else {
            // 401, 404: the bot's own token (being changed, or wrong): the sweep tries again
            Log::warning('A courier card could not be rewritten', ['order_id' => $row->order_id, 'error' => $response->body()]);
        }
    }

    private function again(string $error, ?int $after = null): void
    {
        if ($this->job && !$this->job instanceof SyncJob && $this->attempts() < $this->tries) {
            $this->release($after ?? 30 * $this->attempts());

            return;
        }
        Log::warning('A courier card could not be rewritten yet', ['row' => $this->messageRowId, 'error' => $error]);
    }
}
