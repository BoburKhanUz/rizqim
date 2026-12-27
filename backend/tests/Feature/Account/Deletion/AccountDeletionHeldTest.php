<?php

namespace Tests\Feature\Account\Deletion;

use App\Domain\Account\Deletion\AccountDeletion;
use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\ErasePendingAccounts;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\OrderRefundRequest;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 9, C0-I1 (second pass): asking again while a request already waits answers the standing request, held or not,
 * whatever holds it; what holds it is found from any connection; and the daily job fits the worker it runs on.
 */
class AccountDeletionHeldTest extends TestCase
{
    use DeletionFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->setUpDeletion();
    }

    /**
     * Contract 6.1: "a repeated request answers the same pending state". The order that holds the erasure is one the
     * request itself would be refused for (active_orders), but there is nothing left to refuse: the request stands.
     */
    public function test_asking_again_while_the_request_waits_answers_it_even_when_an_order_holds_it(): void
    {
        $customer = $this->smsCustomer();
        $request = $this->askDeletion($customer);
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        $token = $this->tokenOf($customer);

        // Not due yet, an order still on its way: the same pending answer, no SMS
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::PREPARING->value]);
        $this->assertSame(['state' => 'pending', 'execute_after' => $request->executeAfterIso()], $this->bearerJson('POST', '/api/v1/me/deletion', $token)->assertOk()->json('data'));
        $this->bearerJson('POST', '/api/v1/me/deletion/code', $token)->assertOk();
        $this->assertSame([], $this->sentSms);

        // Due and held by it, then by the money the cancelled order owes
        $this->travelTo($request->execute_after->copy()->addDay());
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);
        $this->assertSame(['state' => 'held', 'held_reason' => 'open_order'], $this->bearerJson('POST', '/api/v1/me/deletion', $token)->assertOk()->json('data'));
        DB::table('orders')->where('id', $order->id)->update(['status' => OrderStatus::CANCELED->value]);
        $this->assertSame(['state' => 'held', 'held_reason' => 'refund_due'], $this->bearerJson('POST', '/api/v1/me/deletion', $token)->assertOk()->json('data'));
        $this->bearerJson('POST', '/api/v1/me/deletion/code', $token)->assertOk();

        $this->assertSame([], $this->sentSms);
        $this->assertSame(1, AccountDeletionRequest::query()->where('user_id', $customer->id)->count());
        $this->assertNotNull($customer->refresh()->phone_verified_at);

        // Taken back, the order refuses a new request as it always did
        $this->bearerJson('POST', '/api/v1/me/deletion/cancel', $token)->assertOk();
        $this->bearerJson('POST', '/api/v1/me/deletion', $token)->assertStatus(409)->assertJsonPath('data.reason', 'active_orders');
    }

    /** A waiting account that became staff is still told it is one: its request is not an answer for a staff session */
    public function test_a_waiting_account_that_became_staff_is_refused_as_staff(): void
    {
        $customer = $this->smsCustomer();
        $this->askDeletion($customer);
        DB::table('users')->where('id', $customer->id)->update(['role' => 'cashier', 'store_id' => $this->store->id]);

        foreach (['', '/code'] as $path) {
            $this->bearerJson('POST', "/api/v1/me/deletion{$path}", $this->tokenOf($customer->refresh()))
                ->assertStatus(409)->assertJsonPath('data.reason', 'staff_account');
        }
    }

    /** The undecided refund request of ANOTHER store's order holds it, also for a caller bound to a store */
    public function test_what_holds_a_request_is_found_from_inside_a_store_too(): void
    {
        $customer = $this->smsCustomer();
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $customer->id, 'payment_method' => 'click', 'payment_status' => PaymentStatus::PAID->value]);
        OrderRefundRequest::create(['order_id' => $order->id, 'store_id' => $this->store->id, 'amount' => 10000, 'status' => OrderRefundRequest::PENDING, 'reason' => 'Sovuq keldi', 'requested_by' => $customer->id]);
        $request = $this->askDeletion($customer);
        $this->travelTo($request->execute_after->copy()->addDay());
        $this->assertSame(1, $this->runDailyJob()->result['postponed']);

        $elsewhere = $this->makeStore('Uchinchi do\'kon');
        $shown = app(TenantContext::class)->runAs($elsewhere->id, fn () => DB::transaction(fn () => AccountDeletion::shown($request->refresh())));

        $this->assertSame(['state' => 'held', 'held_reason' => 'refund_due'], $shown);
    }

    /**
     * The worker of the `reports` queue (docker-compose.yml, queue-reports) lets a job run 150 s and the queue hands a
     * job out again after 180 s, but a job's own $timeout wins over the worker's: a longer one would let a second
     * copy start beside the first. The walk's budget ends well before all three.
     */
    public function test_the_daily_job_ends_before_its_queue_would_hand_it_out_again(): void
    {
        $job = new ErasePendingAccounts();
        $retryAfter = (int) config('queue.connections.redis.retry_after');
        $compose = (string) file_get_contents(base_path('../docker-compose.yml'));
        $this->assertSame(1, preg_match('/^  queue-reports:\n(?:    .*\n)*?    command: \[.*"--timeout=(\d+)"/m', $compose, $worker));

        $this->assertGreaterThan(0, $job->timeout);
        $this->assertLessThan($retryAfter, $job->timeout);
        $this->assertLessThanOrEqual((int) $worker[1], $job->timeout);
        $this->assertLessThan($job->timeout, (int) config('account_deletion.run_seconds'));
        // The lock that keeps a second copy out outlives the longest run
        $this->assertGreaterThan($job->timeout, $job->uniqueFor);
    }
}
