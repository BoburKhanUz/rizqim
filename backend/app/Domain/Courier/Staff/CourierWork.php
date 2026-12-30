<?php

namespace App\Domain\Courier\Staff;

use App\Domain\Courier\Contracts\CourierCashBook;
use App\Domain\Courier\Models\Delivery;
use App\Domain\Courier\Shifts\CourierShifts;
use App\Features\Features;
use App\Models\User;
use App\Support\Money;

/**
 * What of a courier's work stands in the way of another role, and what the new role ends. One rule for the owner's change
 * (StaffAccessController::updateRole) and for an invite of the same store that brings one (User::mergeInviteInto).
 */
final class CourierWork
{
    /** Something they have not delivered, or the food of a cancelled order they have not brought back. Asked under the lock of their users row. */
    public static function foodInHand(User $staff): bool
    {
        if (Delivery::unfinishedWith($staff)) {
            return true;
        }
        $cash = $staff->store_id !== null && Features::enabledInRequest(Features::COURIER_APP, (int) $staff->store_id)
            ? app(CourierCashBook::class)->outstanding((int) $staff->id, (int) $staff->store_id) : null;

        return $cash !== null && !Money::of($cash['held'])->isZero();
    }

    /**
     * What the owner is told when that refuses, and `data` beside it. Given to somebody else already, the food is not to be given
     * again: `cause` `handover_pending`, and `courier`, who has yet to say that they have it. The food of a cancelled order
     * goes to nobody: `food_not_returned`.
     *
     * @return array{message: string, data: array{reason: string, cause?: string, courier?: string}}
     */
    public static function refusal(User $staff): array
    {
        $reason = ['reason' => 'courier_has_deliveries'];
        if (Delivery::unfinishedWith($staff)) {
            $own = Delivery::query()->where('store_id', $staff->store_id)->where('courier_id', $staff->id)->active()->exists();
            $given = $own ? null : Delivery::query()->where('store_id', $staff->store_id)->where('cash_held_by', $staff->id)->where('handover_pending', true)->whereNotNull('courier_id')
                ->active()->orderBy('id')->with('courier:id,name')->first();
            if ($given !== null) {
                $name = $given->courier->name ?? 'boshqa kuryer';

                return ['message' => "Ovqat hali shu kuryerda: buyurtma {$name}ga berilgan, lekin u ovqatni olganini hali tasdiqlamagan. Ovqatni olib, ilovada «Ovqatni oldim»ni bossin, keyin qayta urinib ko'ring.",
                    'data' => $reason + ['cause' => 'handover_pending', 'courier' => $name]];
            }

            return ['message' => 'Kuryerda yakunlanmagan yetkazish bor. Avval uni boshqa kuryerga bering yoki yakunlang.', 'data' => $reason];
        }

        return ['message' => "Kuryerda bekor qilingan buyurtma ovqati qolgan. Avval «Kuryerlar» sahifasida u nima bo'lganini belgilang (restoranga qaytdi yoki yo'qoldi).",
            'data' => $reason + ['cause' => 'food_not_returned']];
    }

    /** They have another role now: offers to somebody who is no courier any more would go nowhere. After the change is committed. */
    public static function roleChanged(User $staff, User $by): void
    {
        app(CourierShifts::class)->endByStaff((int) $staff->id, (int) $staff->store_id, $by);
    }
}
