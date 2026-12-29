<?php

namespace Tests\Feature\PosQr;

use App\Enums\PaymentStatus;
use App\Models\Category;
use App\Models\OrderBill;
use App\Models\Payment;
use App\Models\PosQrPayment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two tills on one bill at the same moment, each on a connection of its own (forked processes, as
 * PosBanquetConcurrencyTest): one asks for a QR, the other takes the money. Both take the order first and then the bill,
 * so neither waits for what the other holds. Before, the QR held the bill while its row needed the order's key, which the
 * payment held while it waited for the bill: PostgreSQL ended one of the two (40P01), and it could be the payment.
 * Fixtures are committed and removed in tearDown.
 */
class PosQrPaymentConcurrencyTest extends TestCase
{
    use \Tests\Feature\AuditLogCleanup;
    use \Tests\Support\PurgesStores;
    use PosQrFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpQr();
        $this->openShift();
        $this->dir = sys_get_temp_dir() . '/rizqim-qr-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $storeIds = array_filter([$this->store->id, isset($this->foreignStore) ? $this->foreignStore->id : null]);
            $userIds = User::whereIn('store_id', $storeIds)->pluck('id')->all();
            if (isset($this->customer)) {
                $userIds[] = $this->customer->id;
            }
            $categoryId = isset($this->product) ? $this->product->category_id : null;
            \App\Models\IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            $this->purgeStores($storeIds, $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_a_qr_asked_for_and_a_payment_taken_at_once_never_end_each_other(): void
    {
        [$order, $bill] = $this->billed();

        // The bill is held until both wait: the QR came first, the payment a moment later
        [$qr, $paid] = $this->race($bill, [
            fn () => $this->qr($bill),
            fn () => $this->pay($bill, [['tender' => 'cash', 'amount' => '143000', 'tendered_amount' => '143000']]),
        ]);

        $this->assertSame(['201', '200'], [$qr, $paid]);
        $this->assertSame('143000.00', (string) Payment::where('order_id', $order->id)->where('status', PaymentStatus::PAID->value)->sole()->amount);
        $this->assertSame('paid', OrderBill::where('uuid', $bill)->sole()->status->value);
        // The QR nobody needs any more is not left to be paid a second time
        $this->assertSame(['cancelled', 'bill_changed'], [PosQrPayment::where('order_id', $order->id)->sole()->status->value, PosQrPayment::where('order_id', $order->id)->sole()->cancel_reason]);
    }

    public function test_the_payment_first_and_the_qr_a_moment_later(): void
    {
        [$order, $bill] = $this->billed();

        [$paid, $qr] = $this->race($bill, [
            fn () => $this->pay($bill, [['tender' => 'cash', 'amount' => '143000', 'tendered_amount' => '143000']]),
            fn () => $this->qr($bill),
        ]);

        $this->assertSame(['200', '409'], [$paid, substr($qr, 0, 3)], $qr);
        $this->assertSame(1, Payment::where('order_id', $order->id)->where('status', PaymentStatus::PAID->value)->count());
        $this->assertSame(0, PosQrPayment::where('order_id', $order->id)->count());
    }

    /**
     * Runs each work in a child on a connection of its own, one a moment after the other, while the parent holds the
     * bill's row; then lets go. Returns each one's HTTP status (with the body's reason when it was refused).
     *
     * @param  list<callable(): \Illuminate\Testing\TestResponse>  $works
     * @return list<string>
     */
    private function race(string $billUuid, array $works): array
    {
        $pids = [];
        DB::beginTransaction();
        OrderBill::where('uuid', $billUuid)->lockForUpdate()->firstOrFail();

        foreach ($works as $i => $work) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');

            if ($pid === 0) {
                static $inherited = [];
                try {
                    // The parent's connection stays open here: closing it would end the parent's session too
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    $response = $work();
                    $result = $response->getStatusCode() . ($response->isSuccessful() ? '' : ' ' . ($response->json('data.reason') ?? mb_substr((string) $response->json('message'), 0, 300)));
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage();
                }
                file_put_contents("{$this->dir}/result-{$i}", $result);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }

            $pids[] = $pid;
            $this->awaitWaiting($i + 1);
        }
        DB::commit();

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), array_keys($works));
    }

    /** Until that many of this database's connections wait for a row (at most 10 s; the assertions say what came of it). */
    private function awaitWaiting(int $count): void
    {
        for ($i = 0; $i < 200; $i++) {
            // Not from inside a snapshot kept for the transaction: pg_stat_clear_snapshot reads the activity anew
            DB::select('SELECT pg_stat_clear_snapshot()');
            $waiting = DB::scalar("SELECT count(*) FROM pg_stat_activity WHERE datname = current_database() AND wait_event_type = 'Lock'");
            if ((int) $waiting >= $count) {
                return;
            }
            usleep(50_000);
        }
    }
}
