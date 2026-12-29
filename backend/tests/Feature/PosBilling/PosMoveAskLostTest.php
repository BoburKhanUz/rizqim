<?php

namespace Tests\Feature\PosBilling;

use App\Enums\OrderStatus;
use App\Models\OrderItem;
use App\Models\PosApproval;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * L review F5, with the real approvals (PosMoveItemTest has the money): the bill was printed, so a manager enters the
 * PIN, then the till names the discount that would be lost, then the dish goes. The PIN is asked once.
 */
class PosMoveAskLostTest extends TestCase
{
    use PosBillingFixtures;
    use RefreshDatabase;

    public function test_one_approval_serves_the_question_and_the_move(): void
    {
        $this->setUpPosBilling();
        $from = $this->posOrder([['Osh', '1', '100000']], ['discount_kind' => 'percent', 'discount_value' => '20', 'discount_reason' => 'Doimiy mijoz', 'bill_locked_at' => now()]);
        $to = $this->posOrder([['Non', '1', '4000']]);
        $osh = OrderItem::where('order_id', $from->id)->firstOrFail();
        $url = "/orders/{$from->uuid}/items/{$osh->id}/move";
        $body = ['version' => (int) $from->refresh()->version, 'to_order_uuid' => $to->uuid];

        $this->pos('POST', $url, $body + ['ask_lost' => true])->assertStatus(403)->assertJsonPath('data.reason', 'approval_required');
        $body['approval_token'] = $this->approval('orders.void_item');
        $this->pos('POST', $url, $body + ['ask_lost' => true])->assertStatus(409)
            ->assertJsonPath('data.reason', 'move_loses')->assertJsonPath('data.lost.discount', '20000.00');
        $this->assertNull(PosApproval::sole()->used_at);
        $this->assertSame((int) $from->id, (int) $osh->refresh()->order_id);

        $this->pos('POST', $url, $body)->assertOk()->assertJsonPath('data.source_closed', true)->assertJsonPath('data.lost_discount', '20000.00');
        $this->assertNotNull(PosApproval::sole()->used_at);
        $this->assertSame([OrderStatus::CANCELED, (int) $to->id], [$from->refresh()->status, (int) $osh->refresh()->order_id]);
    }
}
