<?php

namespace Tests\Feature\AdminFinance;

use App\Enums\PlatformRole;
use App\Enums\StoreTransactionType;
use App\Jobs\RefundPaylovPayment;
use App\Jobs\SendTelegramRequest;
use App\Jobs\SnapshotKeshbekJob;
use App\Models\KeshbekTransfer;
use App\Models\StoreTransaction;
use App\Models\User;
use App\Services\Finance\LedgerService;
use App\Services\Finance\Reports\KeshbekDailySeries;
use App\Services\Finance\Reports\KeshbekLiabilityReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\AdminOrders\AdminOrdersFixtures;
use Tests\Feature\Referral\ReferralOrders;
use Tests\TestCase;

/**
 * Phase 9, C0-S3: keshbek that left the ledger with an erased account — a balance forfeited at the erasure
 * (keshbek_transfers.reason `forfeit`, positive) and a debt written off (`debt_written_off`, negative) — is a movement
 * of the keshbek report (`erased`): the month's reconciliation, the daily series (keshbek_daily_snapshots.erased) and
 * the Excel export count it, so the difference and the day check stay 0.00.
 *
 * The records are written here by hand: the report reads keshbek_transfers by its `reason` and needs neither the
 * account deletion provider nor its tables (it holds while deletion is not wired).
 */
class KeshbekErasedAccountsReportTest extends TestCase
{
    use AdminOrdersFixtures;
    use RefreshDatabase;
    use ReferralOrders;

    protected function setUp(): void
    {
        parent::setUp();

        Queue::fake([SendTelegramRequest::class, RefundPaylovPayment::class]);
        $this->setUpLifecycleStore();
        DB::table('users')->update(['created_at' => $this->tashkent('2026-01-01 00:00')]);
    }

    private function tashkent(string $at): Carbon
    {
        return Carbon::parse($at, 'Asia/Tashkent')->setTimezone((string) config('app.timezone'));
    }

    private function token(): string
    {
        return $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
    }

    /** A recorded +5000 on the customer's balance (a legacy store-paid referral bonus) */
    private function bonus(User $customer, string $at, int $referred): void
    {
        StoreTransaction::forceCreate([
            'store_id' => $this->store->id, 'type' => StoreTransactionType::COMMISSION->value, 'amount' => '5000.00',
            'balance_before' => '0.00', 'balance_after' => '5000.00', 'notes' => LedgerService::referralNote($referred),
            'created_at' => $this->tashkent($at), 'updated_at' => $this->tashkent($at),
        ]);
        DB::table('users')->where('id', $customer->id)->increment('balance', 5000);
    }

    /** A balance change of $from with its record, as the account eraser and the markers write them */
    private function record(User $from, ?User $to, string $amount, ?string $reason, string $at): void
    {
        DB::table('users')->where('id', $from->id)->decrement('balance', (float) $amount);
        if ($to !== null) {
            DB::table('users')->where('id', $to->id)->increment('balance', (float) $amount);
        }
        KeshbekTransfer::create(['from_user_id' => $from->id, 'to_user_id' => $to?->id, 'amount' => $amount, 'reason' => $reason ?? KeshbekTransfer::REASON_INVITE_MERGE, 'created_at' => $this->tashkent($at)]);
    }

    public function test_a_forfeit_and_a_written_off_debt_are_movements_of_the_month_the_days_and_the_export(): void
    {
        [$gone, $debtor, $other] = [$this->makeCustomer(), $this->makeCustomer(), $this->makeCustomer()];
        $this->bonus($gone, '2026-10-05 12:00', 7);
        $this->bonus($debtor, '2026-10-05 13:00', 8);
        // An ordinary transfer (net 0) leaves the debtor at −2000 and the other at +7000
        $this->record($debtor, $other, '7000.00', null, '2026-10-06 10:00');
        // The 8th: the first account is erased, its 5000 is forfeited. The 9th: the debt is written off
        $this->record($gone, null, '5000.00', 'forfeit', '2026-10-08 04:10');
        $this->record($debtor, null, '-2000.00', 'debt_written_off', '2026-10-09 04:10');
        $this->assertSame('7000.00', (string) DB::table('users')->sum('balance'));

        $this->travelTo($this->tashkent('2026-11-02 12:00'));
        $report = app(KeshbekLiabilityReport::class)->build('2026-10');
        $this->assertSame([2, '3000.00'], [$report['erased']['count'], $report['erased']['amount']->toString()]);
        $this->assertSame([1, '7000.00'], [$report['transferred']['count'], $report['transferred']['amount']->toString()], 'an ordinary transfer only');
        $this->assertSame(['7000.00', '7000.00', '0.00'], [$report['reconciliation']['closing']->toString(), $report['reconciliation']['live']->toString(), $report['reconciliation']['difference']->toString()]);

        // The API's reconciliation follows, and (C0-I1) the answer names the movement, so its lines add up on the page:
        // issued − clawed_back + legacy_store_paid − spent + returned − erased = movement
        $data = $this->adminJson('GET', '/finance/reports/keshbek?period=2026-10', $this->token())->assertOk()->json('data');
        $this->assertSame('0.00', $data['reconciliation']['difference']);
        $this->assertSame(['count' => 2, 'amount' => '3000.00'], $data['erased']);
        $sum = fn (string ...$keys) => array_sum(array_map(fn (string $key) => (float) $data[$key]['amount'], $keys));
        $this->assertSame((float) $data['reconciliation']['movement'], $sum('issued', 'legacy_store_paid', 'returned') - $sum('clawed_back', 'spent', 'erased'));

        // The days: measured on the 7th, 8th and 9th by the nightly job, every day explained
        foreach (['2026-10-07', '2026-10-08'] as $day) {
            $this->travelTo($this->tashkent("{$day} 00:07"));
            (new SnapshotKeshbekJob())->handle();
        }
        $this->travelTo($this->tashkent('2026-11-02 12:00'));
        $this->artisan('analytics:keshbek-backfill', ['--from' => '2026-10-05'])->assertSuccessful();
        $stored = DB::table('keshbek_daily_snapshots')->orderBy('date')->get()->keyBy(fn ($row) => (string) $row->date);
        $this->assertSame(['5000.00', '-2000.00', '0.00'], [(string) $stored['2026-10-08']->erased, (string) $stored['2026-10-09']->erased, (string) $stored['2026-10-10']->erased]);
        $this->assertSame(['10000.00', '5000.00', '7000.00', '7000.00'], [(string) $stored['2026-10-07']->liability, (string) $stored['2026-10-08']->liability, (string) $stored['2026-10-09']->liability, (string) $stored['2026-10-31']->liability]);

        $series = app(KeshbekDailySeries::class)->read('2026-10-05', '2026-10-31');
        $days = array_column($series['days'], null, 'date');
        $this->assertSame('5000.00', $days['2026-10-08']['erased']->toString());
        foreach ($series['days'] as $day) {
            $this->assertTrue($day['unexplained'] === null || $day['unexplained']->isZero(), "{$day['date']} is not explained");
        }
        $daily = array_column($this->adminJson('GET', '/finance/reports/keshbek/daily?from=2026-10-05&to=2026-10-31', $this->token())->assertOk()->json('data.days'), null, 'date');
        $this->assertSame(['5000.00', '-2000.00', '0.00'], [$daily['2026-10-08']['erased'], $daily['2026-10-09']['erased'], $daily['2026-10-10']['erased']]);
        $this->assertSame('0.00', $daily['2026-10-08']['unexplained']);

        // The export: its own line on the first sheet, its own column (the last) on the second
        $response = $this->adminJson('GET', '/finance/reports/keshbek/export?period=2026-10', $this->token())->assertOk();
        $reader = new Reader();
        $reader->open($response->baseResponse->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        $lines = array_column(array_filter($sheets['Keshbek'], fn (array $row) => count($row) >= 2), null, 0);
        $this->assertSame([3000, 2], [(int) $lines["Hisob o'chirilganda kuygan (qarzlar hisobdan chiqarilgani ayirilgan)"][1], (int) $lines["Hisob o'chirilganda kuygan (qarzlar hisobdan chiqarilgani ayirilgan)"][2]]);
        $this->assertSame("Hisob o'chirilganda kuygan", $sheets['Kunlik'][0][10]);
        $rows = array_column(array_slice($sheets['Kunlik'], 1), null, 0);
        $this->assertSame([5000, -2000], [(int) $rows['2026-10-08'][10], (int) $rows['2026-10-09'][10]]);
    }

    public function test_a_transfer_whose_receiver_row_was_deleted_later_is_still_a_transfer(): void
    {
        [$from, $to] = [$this->makeCustomer(), $this->makeCustomer()];
        $this->bonus($from, '2026-10-05 12:00', 7);
        $this->record($from, $to, '5000.00', null, '2026-10-06 10:00');
        // keshbek_transfers.to_user_id is ON DELETE SET NULL: "no receiver" does not mean "left the ledger"
        DB::table('keshbek_transfers')->update(['to_user_id' => null]);

        $this->travelTo($this->tashkent('2026-11-02 12:00'));
        $report = app(KeshbekLiabilityReport::class)->build('2026-10');
        $this->assertSame([0, 1, '0.00'], [$report['erased']['count'], $report['transferred']['count'], $report['reconciliation']['difference']->toString()]);
    }
}
