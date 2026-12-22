<?php

namespace Tests\Feature\Pos;

use Tests\Feature\PosBooking\FakeTelegramMessenger;

/**
 * Wave U-1 tests: records what the debt reminder hands to Telegram (message options, callback answers, keyboard
 * swaps) instead of queuing Bot API requests. With `$file` set, each message is also appended there (one line per
 * message), so a test that forks can count what its children sent.
 */
class RecordingTelegramMessenger extends FakeTelegramMessenger
{
    /** @var list<array{chat: string, text: string, options: array<string, mixed>}> */
    public array $messages = [];

    /** @var list<array{id: string, text: string, alert: bool}> */
    public array $answers = [];

    /** @var list<array{chat: string, message: string, markup: array<string, mixed>}> */
    public array $markups = [];

    public ?string $file = null;

    /** @var list<int> the unix times the messages sent with a deadline may not be delivered after */
    public array $deadlines = [];

    public function sendMessage(int|string $chatId, string $text, array $options = [], ?array $notification = null): void
    {
        parent::sendMessage($chatId, $text, $options, $notification);
        $this->messages[] = ['chat' => (string) $chatId, 'text' => $text, 'options' => $options];
        if ($this->file !== null) {
            file_put_contents($this->file, $chatId . "\n", FILE_APPEND | LOCK_EX);
        }
    }

    public function sendMessageBefore(int $notAfter, int|string $chatId, string $text, array $options = [], ?array $notification = null): void
    {
        $this->deadlines[] = $notAfter;
        $this->sendMessage($chatId, $text, $options, $notification);
    }

    /**
     * The debt reminders alone (they carry the inline keyboard): the owner alerts of a charge or a repayment
     * (PosOwnerAlerts) go through the same messenger.
     *
     * @return list<array{chat: string, text: string, options: array<string, mixed>}>
     */
    public function reminders(): array
    {
        return array_values(array_filter($this->messages, fn (array $message) => isset($message['options']['reply_markup'])));
    }

    public function answerCallbackQuery(string $callbackQueryId, string $text, bool $showAlert = false): void
    {
        $this->answers[] = ['id' => $callbackQueryId, 'text' => $text, 'alert' => $showAlert];
    }

    public function editMessageReplyMarkup(int|string $chatId, int|string $messageId, array $replyMarkup): void
    {
        $this->markups[] = ['chat' => (string) $chatId, 'message' => (string) $messageId, 'markup' => $replyMarkup];
    }
}
