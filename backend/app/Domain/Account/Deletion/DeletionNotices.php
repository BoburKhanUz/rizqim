<?php

namespace App\Domain\Account\Deletion;

use App\Models\User;
use App\Services\Telegram\TelegramMessenger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 9, C0-S3 (review M5, owner decision): the person is told in Telegram that their account is to be deleted.
 *
 * - requested(): at the request, at once: the day, and how to take it back.
 * - reminder(): two days before the day (the daily job).
 * - rescheduled(): when a held erasure (an open order, owed money, a refund request, a complaint) gets its real day,
 *   two days ahead: the day told before is gone, and nobody must be erased on a date they were never told.
 * The last two are made by a job that runs at night: they are handed to SendDeletionNotice, which waits for the
 * morning and, when it is sent, reads the request again (deliver()) — a request taken back or moved in the night is
 * not announced with a stale date.
 *
 * Telegram only. An account without Telegram confirmed the request with an SMS code sent to its own phone, and no
 * SMS notice is sent (owner decision). A security notice is not a marketing or order message: it does not ask the
 * notification preferences (the person cannot switch it off) and leaves no notification_logs row. The text names the
 * day and how to cancel, and nothing of the person: no name, no number, no balance.
 *
 * Every method answers whether the message was handed over (to the queue); a failure never fails the request or the
 * daily job, and the job tries a reminder again the next day.
 */
class DeletionNotices
{
    /** Days before the erasure at which the reminder goes out, and the notice a rescheduled erasure gives */
    public const NOTICE_DAYS = 2;

    /** Local hours (Asia/Tashkent) between which a notice may arrive; one made at night waits for the morning */
    private const DAY_STARTS = 9;

    private const DAY_ENDS = 21;

    public function __construct(private readonly TelegramMessenger $telegram) {}

    /** At the request: the day, and how to take it back */
    public function requested(User $user, AccountDeletionRequest $request): bool
    {
        return $this->send($user, self::text(SendDeletionNotice::REQUESTED, self::day($request)));
    }

    /** Two days before: the last word */
    public function reminder(User $user, AccountDeletionRequest $request): bool
    {
        return $this->later($user, $request, SendDeletionNotice::REMINDER);
    }

    /** The real day of an erasure that was held back, announced when it is fixed */
    public function rescheduled(User $user, AccountDeletionRequest $request): bool
    {
        return $this->later($user, $request, SendDeletionNotice::RESCHEDULED);
    }

    /**
     * SendDeletionNotice, when its time has come: the message goes out only if the request still stands as it was
     * announced — pending, due on the very moment the notice names — and the account still has Telegram and is not
     * blocked.
     */
    public function deliver(int $requestId, string $kind, string $executeAfterIso): bool
    {
        $request = AccountDeletionRequest::query()->whereKey($requestId)->first();
        if ($request === null || !$request->isPending() || $request->executeAfterIso() !== $executeAfterIso) {
            return false;
        }
        $user = User::query()->whereKey($request->user_id)->first();
        if ($user === null || $user->isBlocked() || $user->getAttribute('erased_at') !== null) {
            return false;
        }

        return $this->send($user, self::text($kind, self::day($request)));
    }

    /** The day of the erasure as the person reads it (Tashkent time) */
    public static function day(AccountDeletionRequest $request): string
    {
        return $request->execute_after->copy()->timezone('Asia/Tashkent')->format('d.m.Y');
    }

    /** Seconds from now to the next moment inside the daytime hours (0 when it is daytime) */
    public static function untilDaytime(): int
    {
        $now = Carbon::now('Asia/Tashkent');
        if ($now->hour >= self::DAY_STARTS && $now->hour < self::DAY_ENDS) {
            return 0;
        }
        $morning = $now->copy()->setTime(self::DAY_STARTS, 0);
        if ($now->hour >= self::DAY_ENDS) {
            $morning->addDay();
        }

        return (int) $now->diffInSeconds($morning);
    }

    private static function text(string $kind, string $day): string
    {
        $cancel = "ilovani oching va \"Bekor qilish\" ni bosing";
        $forGood = "O'chirilgandan keyin hisobni tiklab bo'lmaydi.";

        return match ($kind) {
            SendDeletionNotice::REMINDER => "Eslatma: RIZQIM hisobingiz {$day} kuni o'chiriladi.\n\nBekor qilish uchun {$cancel}. {$forGood}",
            SendDeletionNotice::RESCHEDULED => "RIZQIM hisobingizni o'chirish kechiktirilgan edi (ochiq buyurtma, to'lov yoki murojaat bor edi). Endi hisob {$day} kuni o'chiriladi.\n\n"
                . "Bekor qilish uchun {$cancel}. {$forGood}",
            default => "RIZQIM hisobingizni o'chirish so'raldi. Hisob {$day} kuni o'chiriladi.\n\n"
                . "Bu siz bo'lmasangiz yoki fikringizdan qaytsangiz: {$cancel}. Shu kungacha bekor qilsangiz, hammasi joyida qoladi. {$forGood}",
        };
    }

    /** Handed to the queue for the morning (now, when it is daytime); sent after the caller's transaction commits */
    private function later(User $user, AccountDeletionRequest $request, string $kind): bool
    {
        if (!$user->hasTelegram() || !$this->telegram->isConfigured()) {
            return false;
        }

        try {
            $job = (new SendDeletionNotice((int) $request->getKey(), $kind, $request->executeAfterIso()))->afterCommit();
            $delay = self::untilDaytime();
            dispatch($delay > 0 ? $job->delay($delay) : $job);

            return true;
        } catch (Throwable $e) {
            Log::error('Account deletion: the Telegram notice could not be queued.', ['request_id' => $request->getKey(), 'exception' => $e::class]);

            return false;
        }
    }

    private function send(User $user, string $text): bool
    {
        if (!$user->hasTelegram() || !$this->telegram->isConfigured()) {
            return false;
        }

        try {
            // Plain text, with the button that opens the Mini App (where "Bekor qilish" is)
            $button = $this->telegram->webAppButton('RIZQIM ni ochish');
            $this->telegram->sendMessage((string) $user->telegram_id, $text, $button !== null ? ['reply_markup' => ['inline_keyboard' => [[$button]]]] : []);

            return true;
        } catch (Throwable $e) {
            // The id of the row only: a notice must never fail what it reports
            Log::error('Account deletion: the Telegram notice could not be queued.', ['user_id' => $user->getKey(), 'exception' => $e::class]);

            return false;
        }
    }
}
