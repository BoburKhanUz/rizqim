<?php

namespace App\Domain\Fiscal\Ofd;

use App\Models\FiscalReceipt;
use App\Models\Order;
use App\Models\Store;
use Illuminate\Support\Facades\DB;

/**
 * The buyer's phone for `ExtraInfo.PhoneNumber`: what ties a receipt to the buyer in the tax committee's Soliq app.
 * A receipt of an order (subject `order`) takes the phone of the order's customer; the order is read through the
 * receipt's own store only. Anything else, or a customer without a valid number, has none (ExtraInfo is left out).
 */
class OfdBuyerContact
{
    public function phoneFor(FiscalReceipt $receipt, Store $store): ?string
    {
        if ($receipt->subject_type !== 'order' || $receipt->subject_id === null || (int) $receipt->store_id !== (int) $store->id) {
            return null;
        }

        $userId = Order::where('store_id', $store->id)->whereKey($receipt->subject_id)->value('user_id');
        if ($userId === null) {
            return null;
        }

        $phone = DB::table('users')->where('id', $userId)->value('phone');

        return OfdReceiptMapper::phone(is_string($phone) ? $phone : null);
    }
}
