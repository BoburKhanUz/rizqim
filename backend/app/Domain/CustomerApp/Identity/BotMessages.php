<?php

namespace App\Domain\CustomerApp\Identity;

use App\Domain\CustomerApp\CustomerAppServiceProvider;
use App\Services\Audit\AuditRedactor;
use App\Services\Telegram\TelegramBotApi;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Phase 9, C0-S1 (plan 6.1, "Matnlar"): the bot messages of the customer app's sign-in. A message whose id is needed
 * later (it is edited once answered or superseded) is sent to Telegram once the response has gone out, by the
 * request's own process: the answer then neither waits for Telegram nor tells by its timing whether a message was
 * sent. Everything else is queued as usual (TelegramMessenger).
 */
class BotMessages
{
    public const APPROVED = '✅ Tasdiqlandi.';
    public const DENIED = 'Rad etildi. Hisobingiz xavfsiz.';
    public const SUPERSEDED = "Bu so'rov eskirdi.";
    // The callback answer of a button that no longer (or never) counted
    public const STALE = "Bu so'rov eskirgan";
    public const NOT_ME = 'Bu men emas';
    public const SIGNED_OUT_EVERYWHERE = "Hamma qurilmalar hisobdan chiqarildi. Qayta kirish uchun SMS kod kerak bo'ladi.";

    public function __construct(
        protected TelegramBotApi $api,
        protected TelegramMessenger $messenger,
    ) {}

    public static function signInRequest(DeviceInfo $device, Carbon $at): string
    {
        return "RIZQIM ilovasiga kirish so'rovi.\nQurilma: {$device->label()}\nVaqt: " . self::time($at)
            . "\n\nIlova ekranidagi sonni tanlang. So'rovni siz yubormagan bo'lsangiz — «Bu men emas».";
    }

    /**
     * The code of the sign-in (BotCode). Who asks for it, and from which device, is not known yet: anybody can type a
     * phone. So it says what to do with a code one did not ask for.
     */
    public static function signInCode(string $code): string
    {
        return "RIZQIM kirish kodi: {$code}\n\nHech kimga aytmang, RIZQIM xodimiga ham. Kod 5 daqiqa amal qiladi."
            . "\n\nSo'ramagan bo'lsangiz, e'tibor bermang.";
    }

    /**
     * The digits of signInCode() alone, as a `code` entity: a touch copies them. (No parse_mode: nothing to escape.)
     *
     * @return list<array{type: string, offset: int, length: int}>
     */
    public static function signInCodeEntities(string $code): array
    {
        // In UTF-16 units, as Telegram counts; what stands before the code is ASCII
        return [['type' => 'code', 'offset' => (int) strpos(self::signInCode($code), $code), 'length' => strlen($code)]];
    }

    /**
     * Under signInCode(): the way to the app with the code; no button without a link host.
     *
     * @return array<int, array<int, array<string, mixed>>> inline keyboard rows
     */
    public static function signInCodeButtons(string $code): array
    {
        $link = CustomerAppServiceProvider::codeLink($code);

        return $link === null ? [] : [[['text' => 'Ilovaga qaytish', 'url' => $link]]];
    }

    public static function phoneChangeRequest(string $newPhone): string
    {
        return 'Hisobingiz raqamini ' . self::phoneTail($newPhone) . " ga o'zgartirish so'rovi.\nIlova ekranidagi sonni tanlang. So'rovni siz yubormagan bo'lsangiz — «Bu men emas».";
    }

    public static function newDevice(DeviceInfo $device, Carbon $at): string
    {
        return "Hisobingizga yangi qurilmadan kirildi: {$device->label()}, " . self::time($at)
            . ". Bu siz bo'lmasangiz, «Bu men emas» ni bosing — hamma qurilmalar hisobdan chiqariladi.";
    }

    public static function proofMoved(string $phone): string
    {
        return 'Raqamingiz (' . self::phoneTail($phone) . ") ilovada boshqa hisobga ulandi. Raqam sizniki bo'lsa, 30 kun ichida Mini App profilida SMS bilan qayta tasdiqlang.";
    }

    public static function phoneChanged(string $phone): string
    {
        return 'Hisobingiz raqami ' . self::phoneTail($phone) . " ga o'zgartirildi.";
    }

    /**
     * "…12 34": the last four digits, which is all a bot message ever shows of a phone.
     */
    public static function phoneTail(string $phone): string
    {
        $digits = preg_replace('/\D/', '', $phone) ?? '';

        return strlen($digits) < 4 ? (string) AuditRedactor::maskPhone($phone) : '…' . substr($digits, -4, 2) . ' ' . substr($digits, -2);
    }

    private static function time(Carbon $at): string
    {
        return $at->copy()->setTimezone('Asia/Tashkent')->format('H:i');
    }

    /**
     * Sends after the response; $sent gets the Telegram message id when Telegram took the message. A failure (the
     * bot is blocked, Telegram is down) is not retried and not told to anybody: the caller's answer is the same.
     *
     * @param  array<int, array<int, array<string, mixed>>>  $buttons inline keyboard rows
     * @param  (callable(int): void)|null  $sent
     */
    public function sendAfterResponse(int|string $chatId, string $text, array $buttons = [], ?callable $sent = null): void
    {
        if (!$this->api->isConfigured()) {
            return;
        }

        \Illuminate\Support\defer(function () use ($chatId, $text, $buttons, $sent): void {
            try {
                $response = $this->api->call('sendMessage', array_filter([
                    'chat_id' => $chatId,
                    'text' => $text,
                    'reply_markup' => $buttons !== [] ? json_encode(['inline_keyboard' => $buttons]) : null,
                ], fn ($value) => $value !== null), null, 5.0);

                $messageId = $response->json('result.message_id');
                if ($response->successful() && is_numeric($messageId) && $sent !== null) {
                    $sent((int) $messageId);
                }
            } catch (\Throwable $e) {
                // No chat, text or token in the log
                Log::warning('A customer app sign-in message could not be handed to Telegram: ' . $e::class);
            }
        })->always();
    }

    public function edit(int|string $chatId, int|string $messageId, string $text): void
    {
        // Without reply_markup the inline keyboard goes
        $this->messenger->editMessageText($chatId, $messageId, $text);
    }

    public function send(int|string $chatId, string $text): void
    {
        $this->messenger->sendMessage($chatId, $text);
    }

    public function answerCallback(string $callbackId, string $text): void
    {
        $this->messenger->answerCallbackQuery($callbackId, $text);
    }
}
