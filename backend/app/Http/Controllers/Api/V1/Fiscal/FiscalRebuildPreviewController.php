<?php

namespace App\Http\Controllers\Api\V1\Fiscal;

use App\Domain\Courier\Http\NotImplemented;
use App\Enums\Permission;
use App\Http\Controllers\Api\V1\Management\ManagementController;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What "Tuzatib qayta yuborish" would send for a refused receipt (config('fiscal.refused_ways_out')).
 */
#[Group('Owner: fiscal')]
class FiscalRebuildPreviewController extends ManagementController
{
    use FindsFiscalReceipt;

    /** A line of today's data: `product_id` opens the product to put its MXIK right (null: a service charge, a fee) */
    public const NEW_LINE = 'array{product_id: int|null, name: string, mxik_code: string, package_code: string|null, unit: string, quantity: string, unit_price: string, amount: string, vat_rate: string, vat_amount: string, no_vat: bool, commissioner_tin: string|null, marking_code: string|null}';

    public const PREVIEW = 'array{receipt: ' . FiscalReceiptController::RECEIPT . ', can_rebuild: bool, blocked_reason: string|null, blocked_message: string|null, tax_regime: array{stored: string|null, current: string|null}, total: string, vat_total: array{old: string, new: string|null}, old_lines: list<' . FiscalReceiptController::LINE . '>, new_lines: list<' . self::NEW_LINE . '>|null}';

    /**
     * A refused receipt with its fiscal data put right (preview)
     *
     * settings.manage. The receipt's lines as stored and as today's menu gives them; nothing is sent or changed.
     * `can_rebuild` false: `blocked_reason` says why (`already_issued`, `receipt_withdrawn`, `platform_receipt`,
     * `receipt_busy`, `may_be_registered`, `sale_changed`, `mxik_missing`, `invalid_document`), and a retry sends the
     * same lines. `tax_regime` with two different values: the retry asks for `accept_regime_change`. Another store's
     * receipt: 404. Not built yet: 501 `not_implemented`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . self::PREVIEW . '}')]
    public function show(Request $request, string $uuid): JsonResponse
    {
        $this->receipt($request, $uuid, Permission::SETTINGS_MANAGE);

        return NotImplemented::response();
    }
}
