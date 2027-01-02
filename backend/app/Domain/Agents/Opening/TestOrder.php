<?php

namespace App\Domain\Agents\Opening;

use App\Domain\Agents\Agents;
use App\Enums\UserRole;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * How a test order is known among the others: by what it says, and by who ordered. A customer may write the same words, an
 * agent's account orders nowhere else (AgentWall). Everybody asks the words first, so no other order costs a query.
 */
final class TestOrder
{
    /** The staff read it on the order */
    public const NOTE = 'SINOV BUYURTMA';

    public static function is(Order $order): bool
    {
        return $order->notes === self::NOTE && Agents::rows(fn () => User::query()->whereKey($order->user_id)->where('role', UserRole::AGENT->value)->exists());
    }

    /**
     * The orders without the test ones: nobody in the control centre is called because one waits. As it was while the agents
     * are switched off.
     *
     * @param  Builder<Order>  $orders
     */
    public static function leaveOut(Builder $orders): void
    {
        if (Agents::enabled()) {
            $orders->where(fn (Builder $query) => $query->whereNull('orders.notes')->orWhere('orders.notes', '!=', self::NOTE)
                ->orWhereNotIn('orders.user_id', User::query()->select('id')->where('role', UserRole::AGENT->value)));
        }
    }
}
