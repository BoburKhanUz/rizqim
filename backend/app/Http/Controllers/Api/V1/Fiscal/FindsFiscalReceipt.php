<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Enums\Permission;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use App\Models\FiscalReceipt;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;

/**
 * A fiscal receipt of the caller's store: another store's is a 404, another branch's (for branch-bound staff) a 403.
 *
 * @phpstan-require-extends ManagementController
 */
trait FindsFiscalReceipt
{
    private function receipt(Request $request, string $uuid, Permission $permission): FiscalReceipt
    {
        $receipt = preg_match('/^[0-9a-f-]{36}$/i', $uuid)
            ? FiscalReceipt::with('originalReceipt:id,uuid')->where('store_id', $this->storeId($request))->where('uuid', $uuid)->first()
            : null;
        if (!$receipt instanceof FiscalReceipt) {
            throw new HttpResponseException($this->error('Chek topilmadi.', [], 404));
        }

        $this->authorizeFor($request, $permission, $receipt);

        return $receipt;
    }
}
