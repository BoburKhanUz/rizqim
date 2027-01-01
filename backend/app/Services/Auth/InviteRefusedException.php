<?php

namespace App\Services\Auth;

use App\Domain\Courier\Staff\OpenCash;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\Money;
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
 * - `invite_courier_has_deliveries`: the person is a courier of the inviting store and the invite gives another role, while
 *   a delivery of theirs is not over or food is still with them: as when the owner changes the role (CourierWork). They
 *   go on as a courier, and open the invite again when it is delivered or brought back.
 *
 * K2 (I-13): a blocked courier's seat that is live only because the cash is not settled there is refused with the same
 * reason (the Mini App signs the person in without the invite on a reason `invite_…` only), its own message, and
 * `data.cause` = `courier_has_cash` with the two sums.
 *
 * The Mini App answer is 409 with `data.reason`; the bot sends the message to the chat.
 */
class InviteRefusedException extends \RuntimeException
{
    public const ANOTHER_STORE = 'invite_account_in_another_store';
    public const OWNER_ACCOUNT = 'invite_owner_account';
    public const COURIER_HAS_DELIVERIES = 'invite_courier_has_deliveries';

    /**
     * @param  array{balance: string, held: string}|null  $cash  what is open between the person and the other store, when only that refuses
     */
    public function __construct(public readonly string $reason, public readonly ?array $cash = null)
    {
        parent::__construct(match (true) {
            $reason === self::OWNER_ACCOUNT => "Siz bu restoranning egasisiz: taklif havolasi lavozimingizni o'zgartirmaydi.",
            $reason === self::COURIER_HAS_DELIVERIES => "Qo'lingizda yakunlanmagan yetkazish bor, shuning uchun bu taklif qabul qilinmadi. Avval uni topshiring yoki ovqatni restoranga qaytaring, keyin havolani qayta oching.",
            $cash !== null => "Siz kuryer bo'lib ishlagan restoran bilan hisob-kitob yopilmagan (" . OpenCash::words($cash) . "), shuning uchun bu taklif qabul qilinmadi. "
                . (Money::of($cash['held'])->isZero() ? "Avval o'sha restoran bilan hisobni yoping" : "Avval o'sha restoran qo'lingizdagi buyurtma nima bo'lganini belgilasin va siz bilan hisobni yopsin") . ', keyin havolani qayta oching.',
            default => "Siz boshqa restoranda xodim yoki biznes egasi sifatida ro'yxatdan o'tgansiz, shuning uchun bu taklif qabul qilinmadi. Avval o'sha restoran egasi sizni xodimlar ro'yxatidan chiqarsin, keyin havolani qayta oching.",
        });
    }

    /**
     * @return array{reason: string, cause?: string, balance?: string, held?: string}
     */
    public function data(): array
    {
        return ['reason' => $this->reason] + ($this->cash !== null ? ['cause' => 'courier_has_cash', 'balance' => $this->cash['balance'], 'held' => $this->cash['held']] : []);
    }

    /**
     * The refusal for $telegramId accepting $invite, or null when the invite may be applied.
     */
    public static function for(User $invite, string $telegramId): ?self
    {
        if ($refusal = InviteSeats::refusal($invite, $telegramId)) {
            return $refusal;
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
            'data' => $this->data(),
        ], 409);
    }
}
