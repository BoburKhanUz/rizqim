<?php

namespace Tests\Feature\RedisAway;

use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosRefund;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\PosSync\PosSyncFixtures;
use Tests\TestCase;

/** Redis is away and the till asks again: the database's own unique keys book a payment, a refund and a batch once */
class MoneyOnceTest extends TestCase
{
    use PosSyncFixtures;
    use RefreshDatabase;
    use WithoutRedis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosSync();
        $this->takeRedisAway();
    }

    /** @param array<string, mixed> $data */
    private function asked(string $uri, array $data, string $key, ?string $token = null): TestResponse
    {
        $this->newProcess();
        $this->flushHeaders();

        return $this->withBearer($token ?? $this->cashierToken)->withHeader('Idempotency-Key', $key)->postJson('/api/v1' . $uri, $data);
    }

    public function test_a_repeated_payment_and_a_repeated_refund_are_booked_once(): void
    {
        $order = $this->asked('/pos/orders', ['branch_id' => $this->branch->id, 'channel' => 'pos_takeaway'], (string) Str::uuid())->assertCreated()->json('data');
        $order = $this->asked("/pos/orders/{$order['uuid']}/rounds", ['version' => $order['version'], 'items' => [['variant_id' => $this->shashlik->uuid, 'quantity' => 2]]], (string) Str::uuid())->assertOk()->json('data');
        $bill = $this->asked("/pos/orders/{$order['uuid']}/bills", ['version' => $order['version'], 'mode' => 'single'], (string) Str::uuid())->assertCreated()->json('data.bills.0');

        $key = (string) Str::uuid();
        $body = ['tenders' => [['tender' => 'cash', 'amount' => $bill['total']]]];
        $first = $this->asked("/pos/bills/{$bill['uuid']}/payments", $body, $key)->assertOk();
        $second = $this->asked("/pos/bills/{$bill['uuid']}/payments", $body, $key)->assertOk();
        $this->assertSame($first->json('data'), $second->json('data'));
        // And under another key the bill's own state answers
        $this->assertGreaterThanOrEqual(400, $this->asked("/pos/bills/{$bill['uuid']}/payments", $body, (string) Str::uuid())->getStatusCode());
        $id = OrderBill::where('uuid', $bill['uuid'])->value('id');
        $this->assertSame(1, Payment::where('bill_id', $id)->count());

        $approval = $this->asked('/pos/approvals', ['permission' => 'pos.refund', 'user_id' => $this->manager->id, 'pin' => self::MANAGER_PIN], (string) Str::uuid())->json('data.token');
        $key = (string) Str::uuid();
        $body = ['payment_uuid' => Payment::where('bill_id', $id)->value('uuid'), 'amount' => '1000', 'reason' => 'Sovuq', 'approval_token' => $approval];
        $this->asked('/pos/refunds', $body, $key)->assertCreated();
        $this->asked('/pos/refunds', $body, $key)->assertCreated();
        $this->assertSame(1, PosRefund::count());
    }

    public function test_a_repeated_batch_of_an_offline_till_is_booked_once(): void
    {
        $sale = $this->walkInSale();
        foreach (range(1, 3) as $_) {
            $this->newProcess();
            $results = $this->sync($sale['ops'])->assertOk()->json('data.results');
            $this->assertSame(array_fill(0, count($sale['ops']), 'applied'), array_map(fn (array $result) => $result['status'] === 'duplicate' ? 'applied' : $result['status'], $results));
        }
        $this->assertSame(1, Payment::count());
    }
}
