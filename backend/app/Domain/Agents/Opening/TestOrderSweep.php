<?php

namespace App\Domain\Agents\Opening;

use App\Domain\Agents\Agents;
use App\Domain\Agents\Models\AgentPlace;
use App\Models\Order;

/** The test orders nobody has taken back: their job was lost with the queue. For `agents:sweep`. */
class TestOrderSweep
{
    public function __construct(private readonly OpeningTest $test) {}

    /** How many were looked at; one that still waits is left alone. */
    public function run(): int
    {
        if (!Agents::enabled()) {
            return 0;
        }
        $places = Agents::rows(fn () => AgentPlace::query()->whereNotNull('test_order_id')
            ->whereIn('test_order_id', Order::query()->select('id')->where('notes', TestOrder::NOTE))->orderBy('id')->pluck('id'));
        foreach ($places as $id) {
            rescue(fn () => $this->test->settle((int) $id));
        }

        return $places->count();
    }
}
