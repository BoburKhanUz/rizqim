<?php

namespace App\Domain\Fleet;

use App\Domain\Courier\Http\CourierRefusal;

/** The refusals only a RIZQIM courier meets, or that only their work causes; the rest are CourierRefusal's own. */
final class FleetRefusal
{
    /** Signed up, not looked at yet. */
    public static function notApproved(): CourierRefusal
    {
        return new CourierRefusal("Arizangiz ko'rib chiqilmoqda. Tasdiqlangach xabar beramiz.", 403, 'fleet_not_approved');
    }

    /** One person, two accounts: their shift at a store is open. */
    public static function storeShiftOpen(): CourierRefusal
    {
        return new CourierRefusal("Restorandagi smenangiz ochiq. Avval uni tugating.", 409, 'store_shift_open');
    }

    /** The other way round, told to a store's courier. */
    public static function fleetShiftOpen(): CourierRefusal
    {
        return new CourierRefusal("RIZQIM kuryeri smenangiz ochiq. Avval uni tugating.", 409, 'fleet_shift_open');
    }
}
