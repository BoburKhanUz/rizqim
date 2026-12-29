<?php

namespace App\Domain\Pos\Orders;

use App\Models\Order;
use App\Support\Money;

/**
 * Wave L (finding 5): what merging an order into another one (PosOrderService::merge) takes away and what the guests pay
 * then, for the till's question before the merge. The merged-in order's discount is not carried over (the owner's
 * decision) and its waived charges are charged again with its dishes; the target keeps its own discount (a percent
 * then covers the added dishes too) and its own waivers. Only reads; merge() itself says what cannot be merged.
 */
final class MergePreview
{
    /**
     * `total_before`: both orders as they stand. `lost`: the source's discount and the waived charges that come back,
     * each on the source's dishes without that discount (so the lost sums explain the new total). `discount`: the target's own, before and after.
     */
    public const SHAPE = 'array{total_before: string, total_after: string, lost: array{discount: string, discount_reason: string|null, waived: list<array{charge: string, label: string, amount: string}>}, discount: array{before: string, after: string}}';

    public function __construct(
        private readonly PosChargesCalculator $charges,
    ) {}

    /**
     * @return array{total_before: string, total_after: string, lost: array{discount: string, discount_reason: string|null, waived: list<array{charge: string, label: string, amount: string}>}, discount: array{before: string, after: string}}
     */
    public function of(Order $target, Order $source): array
    {
        $before = $this->charges->compute($target);
        $alone = $this->charges->compute($source);
        $full = $this->charges->compute($source, full: true);

        // As merge() leaves the target: the lines and the guests of both, and the booking of either
        $merged = clone $target;
        $merged->forceFill([
            'guests_count' => (int) ($target->guests_count ?? 0) + (int) ($source->guests_count ?? 0),
            'booking_id' => $target->getAttribute('booking_id') ?? $source->getAttribute('booking_id'),
        ]);
        $after = $this->charges->compute($merged, $source);

        // The room and the minimum spend are the source table's: they go with it, waived or not
        $waived = [];
        foreach ([PosCharge::SERVICE_CHARGE, PosCharge::PLACE_FEE] as $charge) {
            if (in_array($charge, $alone->waived, true) && !in_array($charge, $before->waived, true) && $full->amountOf($charge)->isPositive()) {
                $waived[] = ['charge' => $charge->value, 'label' => $charge->label(), 'amount' => $full->amountOf($charge)->toString()];
            }
        }
        $reason = $source->getAttribute('discount_reason');

        return [
            'total_before' => $before->total->plus($alone->total)->toString(),
            'total_after' => $after->total->toString(),
            'lost' => [
                'discount' => $alone->discount->toString(),
                'discount_reason' => $alone->discount->isPositive() && filled($reason) ? (string) $reason : null,
                'waived' => $waived,
            ],
            'discount' => ['before' => $before->discount->toString(), 'after' => $after->discount->toString()],
        ];
    }
}
