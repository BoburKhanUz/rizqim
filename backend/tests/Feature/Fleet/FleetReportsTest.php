<?php

namespace Tests\Feature\Fleet;

use App\Enums\CancelReason;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Models\Order;
use App\Models\Store;
use App\Services\Finance\Reports\KeshbekLiabilityReport;
use App\Services\Finance\Reports\MonthlyRevenueReport;
use App\Services\Finance\Reports\Statement\StatementAccount;
use App\Services\Finance\Reports\Statement\StatementLine;
use App\Services\Finance\Reports\Statement\StoreStatementExport;
use App\Services\Order\OrderStatusService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Pennant\Feature;
use Tests\Feature\Statement\StatementFixtures;
use Tests\TestCase;

/** "RIZQIM yetkazish xizmati" in the store's statement, its lists and files, and RIZQIM's part in its own monthly report. */
class FleetReportsTest extends TestCase
{
    use FleetLedgerFixtures;
    use RefreshDatabase;
    use StatementFixtures;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        config(['fleet.enabled' => true]);
        $this->travelTo(\Carbon\CarbonImmutable::parse('2027-01-20 12:00:00', 'Asia/Tashkent')->utc());
        $this->store = $this->v2Store('Haq');
    }

    public function test_the_statement_says_what_was_taken_and_proves_itself(): void
    {
        // A store that delivers itself: the lines it always had, no zero of a word it does not know
        $this->brought($this->store, 'own');
        $before = $this->statement($this->store, '2027-01-01', '2027-01-20')->toArray();
        $this->assertStringNotContainsString('delivery_service', (string) json_encode($before));
        $this->assertStringNotContainsString('RIZQIM yetkaz', (string) json_encode(app(StoreStatementExport::class)->summaryTable($this->statement($this->store, '2027-01-01', '2027-01-20'), true)));

        $this->brought($this->store);
        $refunded = $this->brought($this->store);
        $this->giveBack($refunded, '112000');
        $statement = $this->statement($this->store, '2027-01-01', '2027-01-20');
        $this->assertStatementProvesItself($statement, $this->store->fresh());
        $this->assertSame(['-24000.00', 2], [$statement->line(StatementLine::WALLET_DELIVERY_SERVICE), $statement->lineCount(StatementLine::WALLET_DELIVERY_SERVICE)]);
        $data = $statement->toArray();
        $this->assertContains(['key' => 'wallet_delivery_service', 'label' => 'RIZQIM yetkazish xizmati (hamyondan)', 'amount' => '-24000.00', 'count' => 2], $data['accounts']['wallet']['lines']);
        $this->assertNotContains('debt_delivery_service', array_column($data['accounts']['debt']['lines'], 'key'));
        $row = collect($data['summary'])->firstWhere('key', 'delivery_service');
        $this->assertSame(['RIZQIM yetkazish xizmati', '-24000.00'], [$row['label'], $row['net_effect']]);
        $table = app(StoreStatementExport::class)->summaryTable($statement, false);
        $labels = array_map(fn (array $line) => $line[0][0] ?? '', $table);
        $this->assertContains('RIZQIM yetkazish xizmati (hamyondan)', $labels);
        $this->assertContains('Yetkazib berish haqi (RIZQIM yetkazganlari bilan birga)', $labels);

        // On its own account: the debt's lines
        $own = $this->v2Store('Oz hisobi');
        $order = $this->brought($own, attributes: ['payment_owner' => 'STORE']);
        $this->giveBack($order, '12000', 'delivery_fee');
        $statement = $this->statement($own, '2027-01-01', '2027-01-20');
        $this->assertStatementProvesItself($statement, $own->fresh());
        $this->assertSame(['12000.00', '-12000.00'], [$statement->line(StatementLine::DEBT_DELIVERY_SERVICE), $statement->line(StatementLine::DEBT_DELIVERY_SERVICE_RETURNED)]);
        $this->assertSame([], array_filter($statement->toArray()['accounts'][StatementAccount::DEBT->value]['lines'], fn (array $line) => $line['key'] === 'other'));
    }

    public function test_the_owners_and_the_teams_lists_show_the_new_row(): void
    {
        $owner = \App\Models\User::create(['name' => 'Ega', 'phone' => '+998901110055', 'password' => bcrypt('x'), 'role' => 'owner', 'store_id' => $this->store->id]);
        $get = fn (string $path) => $this->actingAs($owner->fresh(), 'sanctum')->getJson("/api/v1/owner/finance{$path}")->assertOk();
        // The filter's word for it: with RIZQIM's couriers on, or where there is such a row; else the answer it always was
        $named = fn (string $path) => $get($path)->json('data.rizqim_delivery');
        $this->assertSame([true, true], [$named('/ledger'), $named('/wallet')]);
        config(['fleet.enabled' => false]);
        $this->assertArrayNotHasKey('rizqim_delivery', $get('/ledger')->json('data'));
        config(['fleet.enabled' => true]);
        $this->brought($this->store);
        $this->brought($this->store, attributes: ['payment_owner' => 'STORE']);
        config(['fleet.enabled' => false]);
        $this->assertSame([true, true], [$named('/ledger'), $named('/wallet?type=payout')]);
        foreach (['', '/ledger', '/wallet', '/ledger?type=delivery_service', '/wallet?type=delivery_service'] as $path) {
            $this->assertStringContainsString('"delivery_service"', (string) $get($path)->getContent(), $path);
        }
        $get('/statement?from=2027-01-01&to=2027-01-20')->assertJsonFragment(['label' => 'RIZQIM yetkazish xizmati']);
        foreach (['csv', 'xlsx'] as $format) {
            $get("/statement/export?from=2027-01-01&to=2027-01-20&format={$format}");
        }
    }

    private function month(): array
    {
        return app(MonthlyRevenueReport::class)->build('2027-01');
    }

    public function test_rizqims_month_counts_its_part_of_the_deliveries(): void
    {
        $this->brought($this->store, 'own');
        config(['fleet.enabled' => false]);
        $this->assertArrayNotHasKey('delivery', $this->month());
        $this->assertArrayNotHasKey('delivery', $this->month()['totals']);
        config(['fleet.enabled' => true]);
        $orders = [$this->brought($this->store), $this->brought($this->store), $this->brought($this->store), $this->brought($this->store), $this->brought($this->store, attributes: ['payment_owner' => 'STORE'])];
        $this->giveBack($orders[1], '12000', 'delivery_fee');
        $this->giveBack($orders[2], '112000', null, true);
        $this->giveBack($orders[3], '112000');
        $this->giveBack($orders[4], '50000', 'goods', true);
        Feature::for($this->store)->activate(\App\Features\Features::COURIER_APP);
        $orders[] = $failed = $this->fleetOrder($this->store);
        app(OrderStatusService::class)->transition($failed, OrderStatus::CANCELED, null, ['cancel_reason' => CancelReason::DELIVERY_FAILED_REFUSED->value]);

        $report = $this->month();
        $plain = array_map(fn ($value) => $value instanceof Money ? $value->toString() : $value, $report['delivery']);
        // Refunds: the fee 12 000; food and fee 112 000, the commission of 10 000 kept; the fee 12 000; 50 000
        $this->assertSame(['deliveries' => 5, 'failed_trips' => 1, 'fees' => '60000.00', 'courier_pay' => '61200.00', 'platform_part' => '-1200.00', 'refunded' => '186000.00', 'commission_kept' => '10000.00', 'net' => '-177200.00'], $plain);
        $this->assertSame($report['delivery']['net']->toString(), $report['totals']['delivery']->toString());
        // The month is what each order left RIZQIM, the own delivery's commission with them
        $sum = Money::sum(...array_map(fn (Order $order) => $order->is($failed) ? Money::of('-10200') : $this->platformOf($order), $orders))->plus('10000');
        $this->assertSame($sum->toString(), $report['totals']['net']->toString());

        config(['fleet.enabled' => false]);
        $this->assertSame('-177200.00', $this->month()['delivery']['net']->toString(), 'switched off later: what was is still told');
    }

    public function test_the_report_the_api_answers_and_its_file(): void
    {
        $this->brought($this->store);
        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        $data = $this->financeJson('GET', '/finance/reports/monthly?period=2027-01', $token)->assertOk()->json('data');
        $this->assertSame(['deliveries' => 1, 'failed_trips' => 0, 'fees' => '12000.00', 'courier_pay' => '10200.00', 'platform_part' => '1800.00', 'refunded' => '0.00', 'commission_kept' => '0.00', 'net' => '1800.00'], $data['delivery']);
        $this->assertSame(['1800.00', '11800.00'], [$data['totals']['delivery'], $data['totals']['net']]);
        $file = $this->financeJson('GET', '/finance/reports/monthly/export?period=2027-01', $token)->assertOk()->baseResponse->getFile()->getPathname();
        $reader = new \OpenSpout\Reader\XLSX\Reader();
        $reader->open($file);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $rows += [(string) ($row->toArray()[0] ?? '') => $row->toArray()[1] ?? null];
            }
        }
        $reader->close();
        $this->assertSame([12000, 10200, 1800, 0, 11800], [(int) $rows["RIZQIM yetkazish xizmati: mijozlar to'lagan haq"], (int) $rows['Kuryerlar haqi'],
            (int) $rows['Haqdan RIZQIMga qolgani'], (int) $rows['Qaytarishlarda RIZQIM zimmasiga olgani'], (int) $rows['Bonuslar va yetkazishdan keyingi daromad']]);
    }

    public function test_a_keshbek_paid_delivery_leaves_the_liability_report_whole(): void
    {
        $order = $this->brought($this->store, provider: 'keshbek');
        $report = fn () => array_map(fn (array $figure) => $figure['amount']->toString() . " x{$figure['count']}", array_intersect_key(app(KeshbekLiabilityReport::class)->build('2027-01'), ['paid_to_stores' => 1, 'reversed' => 1]));
        // The food's: the fee went to the store's wallet and out again
        $this->assertSame(['paid_to_stores' => '100000.00 x1', 'reversed' => '0.00 x0'], $report());
        $this->giveBack($order, '112000');
        $this->assertSame('0.00', $this->rowsOf($order)->toString());
        $this->assertSame(['paid_to_stores' => '100000.00 x1', 'reversed' => '100000.00 x1'], $report());
    }

    public function test_the_refund_endpoint_says_whose_fault_it_was(): void
    {
        $order = $this->brought($this->store);
        [$asker, $approver] = [$this->confirmedSession($this->makeMember(PlatformRole::OPERATOR)), $this->confirmedSession($this->makeMember(PlatformRole::FINANCE))];
        $ask = fn (Order $order, array $data) => $this->financeJson('POST', "/orders/{$order->uuid}/refund-requests", $asker, $data + ['reason' => 'Kuryer tushirib yubordi']);
        $ask($order, ['amount' => '50000', 'fault' => 'store'])->assertStatus(422)->assertJsonValidationErrors('fault');
        $refund = $ask($order, ['amount' => '50000', 'fault' => 'courier'])->assertCreated()->assertJsonPath('data.fault', 'courier')->json('data');
        $this->financeJson('POST', "/refund-requests/{$refund['id']}/approve", $approver, ['reason' => 'Tasdiq'])->assertOk()
            ->assertJsonPath('data.execution.ledger_reversal.settlement', '0.00')->assertJsonPath('data.fault', 'courier');
        $this->assertSame(['90000.00', '10200.00', '-38200.00'], $this->sides($order));

        $own = $this->brought($this->store, 'own');
        $ask($own, ['amount' => '50000', 'fault' => 'courier'])->assertStatus(422)->assertJsonPath('code', 'not_by_fleet_courier');
        $ask($own, ['amount' => '50000'])->assertCreated()->assertJsonMissingPath('data.fault');
    }
}
