<?php

namespace App\Domain\Courier\Http\Requests;

use App\Domain\Courier\Enums\DeliveryState;
use Illuminate\Validation\Rule;

/**
 * The query of GET /dispatch/deliveries (7.3).
 */
class DispatchDeliveriesRequest extends CourierRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** One state; left out: every delivery that is not final. */
            'state' => ['nullable', Rule::enum(DeliveryState::class)],
            /** A branch of the store (a branch-bound caller: their own only). */
            'branch_id' => 'nullable|integer|min:1',
            /** 1: only the deliveries whose goods a courier still holds (5.4). */
            'held' => 'nullable|boolean',
            /** The delivery of one order, final or not: at most one row. */
            'order_uuid' => 'nullable|uuid',
            /** next_cursor of the previous page. */
            'cursor' => 'nullable|string|max:255',
        ];
    }
}
