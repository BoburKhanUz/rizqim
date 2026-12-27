<?php

namespace App\Services\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Audit S1: a staff invite (Mini App `start_param`, bot `/start invite_…`) that is not applied because of the account
 * the Telegram user already holds. Nothing is changed and the invite stays as it is.
 *
 * - `invite_account_in_another_store`: the Telegram id is the owner, a manager or other staff of ANOTHER store. An
 *   invite used to take the id away from that account on its own ("moving seats"); one tap on a link somebody sent
 *   then locked an owner out of their store. Now the other store's owner removes the person from the staff list first
 *   (the account becomes a customer account or goes), then the invite works. No confirm step replaces this: a confirm
 *   a phished owner taps is the same lockout. Only a LIVE seat refuses (InviteSeats: the store is switched on and
 *   the person is not blocked there, or the seat is an owner's); a seat in a deleted or switched-off store, or one
 *   the person is blocked on (and has no unfinished delivery on), is released when the invite is applied
 *   (InviteSeats::release).
 * - `invite_owner_account`: the Telegram id is the owner of the inviting store itself. An invite never changes an
 *   owner's role (ownership moves with POST /owner/employees/transfer).
 *
 * The Mini App answer is 409 with `data.reason`; the bot sends the message to the chat.
 */
class InviteRefusedException extends \RuntimeException
{
    public const ANOTHER_STORE = 'invite_account_in_another_store';
    public const OWNER_ACCOUNT = 'invite_owner_account';

    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason === self::OWNER_ACCOUNT
            ? "Siz bu do'konning egasisiz: taklif havolasi ega rolini o'zgartira olmaydi."
            : "Siz boshqa do'konda xodim yoki ega sifatida ro'yxatdan o'tgansiz, shuning uchun bu taklif qabul qilinmadi. Avval o'sha do'kon egasi sizni xodimlar ro'yxatidan chiqarsin, keyin havolani qayta oching.");
    }

    /**
     * The refusal for $telegramId accepting $invite, or null when the invite may be applied.
     */
    public static function for(User $invite, string $telegramId): ?self
    {
        if (InviteSeats::holdsLiveSeat($invite, $telegramId)) {
            return new self(self::ANOTHER_STORE);
        }

        $ownsThisStore = User::where('telegram_id', $telegramId)
            ->where('id', '!=', $invite->id)
            ->where('store_id', $invite->store_id)
            ->where('role', UserRole::OWNER->value)
            ->exists();
        if ($ownsThisStore) {
            return new self(self::OWNER_ACCOUNT);
        }

        return null;
    }

    /**
     * A refusal, not a server error: nothing is reported.
     */
    public function report(): void {}

    public function render(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => $this->getMessage(),
            'data' => ['reason' => $this->reason],
        ], 409);
    }
}
