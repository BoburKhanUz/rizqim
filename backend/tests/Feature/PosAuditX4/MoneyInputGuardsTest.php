<?php

namespace Tests\Feature\PosAuditX4;

use App\Enums\UserRole;
use App\Models\PayoutRequest;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\PosQr\PosQrFixtures;
use Tests\TestCase;

/**
 * Audit au1 LOWs: an absurd top-up or payout amount is a 422, never a server error (the amount columns hold 12
 * digits); a Click callback for a till QR whose amount has a fraction of a tiyin is refused (-2), as the order-side
 * Click webhook refuses it.
 */
class MoneyInputGuardsTest extends TestCase
{
    use PosQrFixtures;
    use RefreshDatabase;

    private User $financeOwner;

    protected function setUp(): void
    {
        parent::setUp();
        $store = Store::forceCreate(['name' => 'Limit Cafe', 'slug' => 'limit-cafe', 'status' => 'active', 'wallet_balance' => 300000, 'min_payout_reserve' => 100000]);
        $this->financeOwner = User::create(['name' => 'Owner', 'phone' => '+998904440099', 'role' => UserRole::OWNER->value, 'store_id' => $store->id, 'password' => bcrypt('password')]);
    }

    public function test_an_absurd_payout_amount_is_a_validation_error(): void
    {
        foreach (['99999999999999999999', '1e30', '10000000000'] as $amount) {
            $this->actingAs($this->financeOwner)->withHeader('Idempotency-Key', 'payout-' . md5($amount))
                ->postJson('/api/v1/owner/payouts', ['amount' => $amount, 'card_number' => '8600123456789012'])
                ->assertStatus(422)->assertJsonValidationErrors('amount');
        }
        // A fraction of a tiyin is no amount of money
        $this->actingAs($this->financeOwner)->withHeader('Idempotency-Key', 'payout-frac')
            ->postJson('/api/v1/owner/payouts', ['amount' => '150000.005', 'card_number' => '8600123456789012'])
            ->assertStatus(422)->assertJsonValidationErrors('amount');
        $this->assertSame(0, PayoutRequest::count());
    }

    public function test_an_absurd_top_up_amount_is_a_validation_error(): void
    {
        foreach (['99999999999999999999', '1e30', '10000000000', '150000.005'] as $amount) {
            $this->actingAs($this->financeOwner)->postJson('/api/v1/owner/finance/top-up', ['amount' => $amount, 'provider' => 'click'])
                ->assertStatus(422)->assertJsonValidationErrors('amount');
        }
    }

    public function test_a_click_callback_with_a_fraction_of_a_tiyin_is_refused_for_a_till_qr(): void
    {
        $this->setUpQr();
        $this->openShift();
        [, $bill] = $this->billed();
        $qr = $this->qrModel($this->qr($bill, 'click')->json('data.qr.uuid'));

        // 143 000.004 rounds to the bill's 143 000.00: it is not the amount all the same
        $this->click(0, $qr, '143000.004')->assertJsonPath('error', -2);
        $this->click(0, $qr, '143000.0000')->assertJsonPath('error', 0);
        $this->click(1, $qr, '143000.009')->assertJsonPath('error', -2);
        $this->assertSame('pending', $qr->refresh()->status->value);
        $this->click(1, $qr)->assertJsonPath('error', 0);
        $this->assertSame('paid', $qr->refresh()->status->value);
    }
}
