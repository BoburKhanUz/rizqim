<?php

namespace App\Domain\CustomerApp\Identity;

/**
 * Phase 9, C0-S1: the bot buttons of the customer app's sign-in, for TelegramCallbackHandler:
 *
 *   apv:<id>:<nn|n>   a number, or "Bu men emas", under a sign-in or phone change request (SignInApproval)
 *   nme:<id>          "Bu men emas" under the notice of a sign-in on a new device (SignInNotices)
 *
 * A press counts only from the Telegram account of the request's own account (`from.id`), and once. Every other
 * press (another account, a forwarded message's button, a request that is answered, replaced or expired) is
 * answered with the same short "stale" popup and changes nothing.
 */
class BotButtons
{
    public function __construct(
        private readonly SignInApproval $approvals,
        private readonly SignInNotices $notices,
        private readonly BotMessages $bot,
    ) {}

    /**
     * @param  array<string, mixed>  $callbackQuery
     * @return array{status: string}|null null: not one of these buttons
     */
    public function handle(array $callbackQuery): ?array
    {
        $data = is_string($callbackQuery['data'] ?? null) ? $callbackQuery['data'] : '';
        $parts = explode(':', $data);
        if (!in_array($parts[0], ['apv', 'nme'], true)) {
            return null;
        }

        $fromId = $callbackQuery['from']['id'] ?? null;
        $fromId = is_int($fromId) || is_string($fromId) ? $fromId : null;
        $id = $parts[1] ?? '';

        $text = null;
        if (preg_match('/\A[A-Za-z0-9_-]{22}\z/', $id) === 1) {
            if ($parts[0] === 'apv' && count($parts) === 3 && preg_match('/\A(\d{2}|n)\z/', $parts[2]) === 1) {
                $text = match ($this->approvals->press($id, $fromId, $parts[2])) {
                    SignInApproval::APPROVED => BotMessages::APPROVED,
                    SignInApproval::DENIED => BotMessages::DENIED,
                    default => null,
                };
            } elseif ($parts[0] === 'nme' && count($parts) === 2 && $this->notices->pressNotMe($id, $fromId)) {
                $text = BotMessages::SIGNED_OUT_EVERYWHERE;
            }
        }

        $callbackId = is_string($callbackQuery['id'] ?? null) ? $callbackQuery['id'] : null;
        if ($text === null) {
            if ($callbackId !== null) {
                $this->bot->answerCallback($callbackId, BotMessages::STALE);
            }

            return ['status' => 'ignored'];
        }

        // The pressed message loses its buttons and says what happened; only the holder's own press gets here
        $chatId = $callbackQuery['message']['chat']['id'] ?? null;
        $messageId = $callbackQuery['message']['message_id'] ?? null;
        if ((is_int($chatId) || is_string($chatId)) && (is_int($messageId) || is_string($messageId))) {
            $this->bot->edit($chatId, $messageId, $text);
        }
        if ($callbackId !== null) {
            $this->bot->answerCallback($callbackId, $text);
        }

        return ['status' => 'success'];
    }
}
