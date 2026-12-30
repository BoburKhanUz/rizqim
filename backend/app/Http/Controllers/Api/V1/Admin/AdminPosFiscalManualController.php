<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Courier\Http\NotImplemented;
use App\Http\Requests\Fiscal\ManualMarkRules;
use App\Models\FiscalReceipt;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Chek boshqa kassada chiqarilgan", by the RIZQIM team for any store (config('fiscal.refused_ways_out')):
 * admin.stores.manage, a step-up and a `reason`.
 */
#[Group('Admin')]
class AdminPosFiscalManualController extends AdminController
{
    /**
     * Mark a receipt as made on another device
     *
     * As the store's own POST /owner/fiscal/receipts/{uuid}/manual, with the same fields and refusals (`code` beside
     * `data.reason`). The answer is the receipt's card. Not built yet: 501 `not_implemented`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array<string, mixed>}')]
    #[ApiDocResponse(404, 'No such receipt (not_found)', type: 'array{success: false, message: string, code: string, data: array{reason: string}}')]
    public function store(Request $request, string $uuid): JsonResponse
    {
        $request->validate(ManualMarkRules::rules(), ManualMarkRules::messages(), ManualMarkRules::attributes());
        if (!FiscalReceipt::where('uuid', strtolower($uuid))->exists()) {
            return $this->refuse('Chek topilmadi.', 'not_found', 404);
        }

        return NotImplemented::response();
    }
}
