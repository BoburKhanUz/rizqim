<?php

namespace Tests\Feature\Partner;

use App\Enums\OrderStatus;
use App\Jobs\RefundPaylovPayment;
use App\Models\Order;
use App\Models\OrderRefundRequest;
use App\Models\Payment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * docs/OPERATIONS.md section 50: the one-off check for money of a finished order that never went back. The query is
 * read from the document itself and run on rows of every kind it names, and of every kind it must stay silent about.
 */
class RefundCheckSqlTest extends TestCase
{
    use CancelMatrix;
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    private static function block(): string
    {
        $text = (string) file_get_contents(base_path('../docs/OPERATIONS.md'));
        $section = substr($text, (int) strpos($text, "\n## 50. "));
        $section = substr($section, 0, (int) strpos($section, "\n## ", 1)); // section 50.1 has its own query
        self::assertSame(1, preg_match_all('/```sql\n(.*?)```/s', $section, $found), 'one query, one run');

        return $found[1][0];
    }

    /**
     * @param  list<array{0: string, 1: int, 2?: string, 3?: array<string, mixed>}>  $payments  provider, amount, status, payload
     * @param  array<string, mixed>  $order
     * @return array{Order, list<Payment>}
     */
    private function order(string $status, string $method, array $payments, array $order = []): array
    {
        $order = $this->makeOrder(OrderStatus::from($status), $order + ['payment_method' => $method, 'payment_status' => 'paid', 'total_price' => 50000]);
        $rows = [];
        foreach ($payments as $payment) {
            $rows[] = Payment::forceCreate([
                'uuid' => (string) Str::uuid(), 'order_id' => $order->id, 'provider' => $payment[0], 'amount' => $payment[1],
                'provider_transaction_id' => (string) Str::uuid(), 'status' => $payment[2] ?? 'paid', 'payload' => $payment[3] ?? null,
            ]);
        }

        return [$order, $rows];
    }

    /**
     * @param  array<string, mixed>|null  $execution
     */
    private function approved(Order $order, int $amount, ?array $execution): void
    {
        OrderRefundRequest::forceCreate([
            'uuid' => (string) Str::uuid(), 'order_id' => $order->id, 'store_id' => $order->store_id, 'amount' => $amount,
            'reason' => 'sinov', 'status' => 'approved', 'execution' => $execution,
        ]);
    }

    /**
     * @return array<string, array{string, string}> by order uuid: the reasons and what is left
     */
    private function found(): array
    {
        // The test is inside a transaction already: the settings of the block are checked on their own
        $query = (string) preg_replace('/^(BEGIN READ ONLY|SET LOCAL [^;]+|COMMIT);$/m', '', self::block());
        $found = [];
        foreach (DB::select($query) as $row) {
            $found[$row->uuid] = [$row->sabab, $row->qaytmagan_jami];
        }

        return $found;
    }

    public function test_the_block_only_reads_has_a_time_limit_and_fails_where_rows_would_be_hidden(): void
    {
        $this->assertMatchesRegularExpression("/^BEGIN READ ONLY;\nSET LOCAL statement_timeout = '60s';\nSET LOCAL row_security = off;\nWITH .*;\nCOMMIT;\n$/s", self::block());
        $this->assertSame(5, substr_count(self::block(), ';'), 'one query');
    }

    public function test_it_names_every_kind_of_money_that_stayed(): void
    {
        $refund = fn (string $status) => ['paylov' => ['refund' => ['status' => $status, 'requested_at' => now()->subDays(9)->toIso8601String()]]];
        $expected = [];
        $expect = function (array $made, string $reasons, string $left) use (&$expected): array {
            $expected[$made[0]->uuid] = [$reasons, $left];

            return $made;
        };

        $expect($this->order('canceled', 'click', [['click', 50000]]), 'belgisiz', '50000.00');
        $expect($this->order('rejected', 'keshbek', [['keshbek', 50000]]), 'belgisiz', '50000.00');
        $expect($this->order('canceled', 'keshbek', [['keshbek', 50000, 'refunded'], ['click', 7000]]), 'boshqa_usul', '7000.00');
        $expect($this->order('canceled', 'click', [['keshbek', 5000], ['click', 45000]]), 'belgisiz, boshqa_usul', '50000.00');
        // An opened payment that was never paid does not hide an order with no record of its money
        $expect($this->order('canceled', 'click', []), 'yozuvsiz', '50000.00');
        $expect($this->order('canceled', 'click', [['click', 50000, 'pending'], ['click', 50000, 'failed']]), 'yozuvsiz', '50000.00');
        $expect($this->order('canceled', 'paylov', [['paylov', 50000, 'paid', $refund('requested')]]), "so'ralgan", '50000.00');
        $expect($this->order('new', 'paylov', [['paylov', 49000, 'paid', $refund('retrying')]]), "so'ralgan", '49000.00');
        $expect($this->order('refunded', 'payme', [['payme', 50000, 'paid', ['store_refund_review' => ['status' => 'pending', 'reported_at' => now()->toIso8601String()]]]]), "ko'rikda", '50000.00');
        $expect($this->order('delivered', 'click', [['click', 50000], ['payme', 50000]]), 'ortiqcha', '50000.00');

        // Approved parts: spread over the payments, or (an old request) not written down
        [$order, $rows] = $expect($this->order('refunded', 'click', [['click', 50000]]), 'belgisiz', '30000.00');
        $this->approved($order, 20000, ['allocations' => [['payment_id' => $rows[0]->id, 'amount' => '20000.00']]]);
        [$order] = $expect($this->order('refunded', 'click', [['click', 50000]]), 'belgisiz', '35000.00');
        $this->approved($order, 15000, null);
        [$order, $rows] = $expect($this->order('refunded', 'click', [['click', 50000]]), 'belgisiz', '44000.00');
        $this->approved($order, 6000, ['allocations' => [['payment_id' => $rows[0]->id]]]);

        $found = $this->found();
        ksort($expected);
        ksort($found);
        $this->assertSame($expected, $found);
    }

    public function test_it_is_silent_about_money_that_went_back_was_told_or_is_rightly_kept(): void
    {
        $this->order('canceled', 'click', [['click', 50000, 'refunded']], ['payment_status' => 'refunded']);
        $this->order('canceled', 'click', [['click', 50000, 'paid', ['manual_refund_required' => true]]]);
        $this->order('refunded', 'click', [['click', 50000, 'paid', ['refunded_manually_by' => 1]]]);
        $this->order('canceled', 'paylov', [['paylov', 50000, 'paid', ['manual_refund_required' => true, 'paylov' => ['refund' => ['status' => 'failed']]]]]);
        $this->order('canceled', 'cash', [], ['payment_status' => 'pending']);
        $this->order('delivered', 'click', [['click', 50000]]);
        $this->order('new', 'keshbek', [['keshbek', 50000]]);
        // Old code took a part from the balance: paid in two ways, not more than the order costs
        $this->order('delivered', 'click', [['keshbek', 5000], ['click', 45000]]);
        // A refused webhook refund the money was never paid for leaves the payment refunded only: a record all the same
        $this->order('refunded', 'payme', [['payme', 50000, 'refunded', ['store_refund_review' => ['status' => 'pending']]]]);

        foreach ([null, [], ['allocations' => []]] as $execution) {
            [$order] = $this->order('refunded', 'click', [['click', 50000]]);
            $this->approved($order, 50000, $execution);
        }
        [$order, $rows] = $this->order('refunded', 'click', [['click', 50000]]);
        $this->approved($order, 50000, ['allocations' => [['payment_id' => $rows[0]->id, 'amount' => '50000.00']]]);
        // What was approved without a record of the payment covers an order without one as well
        [$order] = $this->order('refunded', 'click', []);
        $this->approved($order, 50000, null);

        $this->assertSame([], $this->found());
    }

    /** Whatever the money was: after a cancellation by today's code nothing is left that nobody was told about. */
    public function test_a_cancellation_of_today_leaves_only_what_paylov_was_asked_for_or_the_critical_log_names(): void
    {
        Bus::fake([RefundPaylovPayment::class]);
        $names = [];
        foreach ($this->moneyStates() as $name => $money) {
            foreach (['STORE', 'PLATFORM'] as $owner) {
                $order = $this->orderWithMoney(OrderStatus::NEW, $money, $this->fulfilments()['pickup'], $owner);
                $this->assertTrue($this->cancelled($order, OrderStatus::CANCELED, $this->manager)['changed'], $name);
                $names[$order->uuid] = "{$name}, {$owner}";
            }
        }
        $left = [];
        foreach ($this->found() as $uuid => [$reasons]) {
            $left[$reasons][] = $names[$uuid];
        }
        $both = fn (string ...$names) => array_merge(...array_map(fn (string $name) => ["{$name}, STORE", "{$name}, PLATFORM"], $names));
        array_walk($left, fn (array &$names) => sort($names));
        $asked = $both('paylov, paid', 'paylov, refund asked already', 'paylov, twice', 'paylov and click', 'paylov and keshbek');
        $critical = $both('keshbek, with a card payment');
        sort($asked);
        sort($critical);
        $this->assertEquals(["so'ralgan" => $asked, 'boshqa_usul' => $critical], $left);
    }
}
