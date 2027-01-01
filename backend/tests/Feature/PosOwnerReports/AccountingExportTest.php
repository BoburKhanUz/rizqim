<?php

namespace Tests\Feature\PosOwnerReports;

use App\Domain\Pos\Shifts\ShiftReport;
use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\MenuBatch;
use App\Models\PosShift;
use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\PosMenu\PosMenuModules;
use Tests\TestCase;

/**
 * H wave A4: the accountant's workbook (GET /owner/reports/accounting-export): the sheets, the sales block that ends
 * in the shifts' bills total, MXIK columns, cash taken out of the drawers, the batch sheets only for a branch with
 * batches, formula safety, the audit record, the file name and who may download it.
 */
class AccountingExportTest extends TestCase
{
    use OwnerReportFixtures;
    use PosMenuModules;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPosBilling();
        $this->product->forceFill(['mxik_code' => '10202001001000000', 'package_code' => '1500123', 'vat_rate' => '12'])->save();
    }

    /**
     * Downloads the workbook and reads every sheet back: [sheet name => list of rows].
     *
     * @return array<string, list<list<mixed>>>
     */
    private function workbook(string $query = 'from=2026-12-14&to=2026-12-14', $user = null, ?string &$path = null): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $response = $this->actingAs($user ?? $this->owner, 'sanctum')->get('/api/v1/owner/reports/accounting-export?' . $query)->assertOk();
        $this->assertSame('application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $response->headers->get('Content-Type'));
        $path = $response->baseResponse->getFile()->getPathname();

        $reader = new Reader();
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[$sheet->getName()] = [];
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    /** Both branches of the store without the batches module (the default profile has it on). */
    private function withoutBatches(): void
    {
        foreach ([$this->branch, $this->otherBranch] as $branch) {
            $this->enableMenuModules($branch, ['batches' => false, 'batch_writeoff' => false]);
        }
    }

    /**
     * Two shifts with sales (a charge, a discount, packaging), a shift of the other branch.
     *
     * @return array{0: PosShift, 1: PosShift}
     */
    private function sold(): array
    {
        $shift = $this->shiftOn('2026-12-14', null, null, null, 7);
        $other = $this->shiftOn('2026-12-14', $this->otherBranch->id, null, null, 3);
        $this->sale($shift, [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000']], '2026-12-14 08:10:00', 'cash', ['discount' => '5000', 'service_charge_amount' => '11000']);
        $this->sale($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 09:00:00', 'card', ['packaging_amount' => '2000', 'room_fee_amount' => '30000']);
        $this->sale($other, [['Lagmon', '1', '40000']], '2026-12-14 09:30:00', 'qr', ['place_fee_amount' => '1000']);

        return [$shift, $other];
    }

    public function test_the_sheets_and_the_info_sheet(): void
    {
        $this->sold();
        $this->withoutBatches();
        $this->store->forceFill(['tin' => '123456789'])->save();

        $sheets = $this->workbook();

        $this->assertSame(['Kunlar', 'Sotuv', 'Chiqimlar', "Ma'lumot"], array_keys($sheets));
        $info = array_column($sheets["Ma'lumot"], 1, 0);
        $this->assertSame($this->store->name, $info['Restoran']);
        $this->assertSame('123456789', $info['STIR']);
        $this->assertStringContainsString('2026-12-14', $info['Davr']);
        $this->assertContains('Cheklovlar', array_column($sheets["Ma'lumot"], 0));
        $this->assertStringContainsString('MXIK', implode(' ', array_column($sheets["Ma'lumot"], 0)));
    }

    public function test_the_days_sheet_is_the_day_report_per_branch_and_day(): void
    {
        [$shift, $other] = $this->sold();
        // Another day, and an online order that did not pass the till (placed 15:30 local on the 14th)
        $this->sale($this->shiftOn('2026-12-15'), [['Osh', '1', '10000']], '2026-12-15 08:00:00', 'cash');
        $order = $this->makeOrder(\App\Enums\OrderStatus::DELIVERED, ['channel' => 'telegram', 'total_price' => '70000', 'subtotal' => '70000']);
        $order->forceFill(['created_at' => '2026-12-14 10:30:00'])->save();

        $rows = $this->workbook('from=2026-12-14&to=2026-12-16')['Kunlar'];

        $this->assertSame(['Sana', 'Filial', 'Cheklar', 'Tushum', 'Naqd', 'Karta', 'QR', 'Nasiya', 'Zakladdan', 'Sertifikatdan', 'Qaytarish', 'Chegirma', 'Xizmat haqi', 'Onlayn tushum', "Kechikkan to'lov"], $rows[0]);
        $this->assertCount(4, $rows); // header; the 14th of both branches; the 15th of the first; nothing on the 16th
        $this->assertSame(['2026-12-14', $this->branch->name, 2, 203000, 121000, 82000, 0, 0, 0, 0, 0, 5000, 11000, 70000, 0], $rows[1]);
        $this->assertSame(['2026-12-14', $this->otherBranch->name, 1, 41000, 0, 0, 41000, 0, 0, 0, 0, 0, 0, 0, 0], $rows[2]);
        $this->assertSame(['2026-12-15', $this->branch->name, 1, 10000, 10000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0], $rows[3]);

        // The takings column is the Z reports' received of the same shifts
        $z = 0.0;
        foreach ([$shift, $other] as $each) {
            $z += (float) app(ShiftReport::class)->build($each->refresh())['sales']['received'];
        }
        $this->assertSame($z, (float) ($rows[1][3] + $rows[2][3]));
    }

    public function test_the_sales_block_ends_in_the_shifts_bills_total(): void
    {
        [$shift, $other] = $this->sold();

        $rows = $this->workbook()['Sotuv'];

        $this->assertSame(['Filial', 'Taom', 'Turi', 'MXIK kodi', 'Qadoq kodi', 'Birlik', 'Miqdor', 'Summa', 'QQS stavkasi'], $rows[0]);
        // Dishes with today's MXIK, quantity and amount added up over the bills
        $burger = array_values(array_filter($rows, fn (array $row) => ($row[1] ?? null) === 'Cheeseburger'));
        $this->assertCount(1, $burger);
        $this->assertSame([$this->branch->name, 'Cheeseburger', '', '10202001001000000', '1500123', 'piece', 3, 150000, '12.00'], array_slice($burger[0], 0, 9));
        $tea = array_values(array_filter($rows, fn (array $row) => ($row[1] ?? null) === 'Choy'));
        $this->assertSame('', $tea[0][3]);

        // The block under the lines: dishes, discount, charges, total
        $block = [];
        foreach ($rows as $row) {
            if (in_array($row[0], ['Taomlar jami', 'Chegirmalar', 'Xizmat haqi', 'Xona puli', 'Joy puli', 'Qadoq', 'Banket', 'Jami'], true)) {
                $block[$row[0]] = $row[7];
            }
        }
        $this->assertSame(['Taomlar jami' => 205000, 'Chegirmalar' => -5000, 'Xizmat haqi' => 11000, 'Xona puli' => 30000, 'Joy puli' => 1000, 'Qadoq' => 2000, 'Banket' => 0, 'Jami' => 244000], $block);

        // Jami is the Z reports' bills_total of the period, to the tiyin
        $z = 0.0;
        foreach ([$shift, $other] as $each) {
            $z += (float) app(ShiftReport::class)->build($each->refresh())['sales']['bills_total'];
        }
        $this->assertSame($z, (float) $block['Jami']);
    }

    public function test_cash_taken_out_of_the_drawers(): void
    {
        [$shift, $other] = $this->sold();
        $move = fn (PosShift $on, string $type, ?string $category, string $amount, ?string $note, string $at, array $extra = []) => CashMovement::create([
            'store_id' => $this->store->id, 'branch_id' => $on->branch_id, 'shift_id' => $on->id, 'type' => $type, 'category' => $category,
            'amount' => $amount, 'note' => $note, 'user_id' => $this->cashier->id, 'created_at' => $at, 'updated_at' => $at,
        ] + $extra);
        $move($shift, 'purchase', 'bazaar', '150000', 'Sabzi', '2026-12-14 09:15:00');
        $move($shift, 'purchase', 'bazaar', '50000', null, '2026-12-14 10:00:00');
        $move($shift, 'wage', 'daily_wage', '80000', 'Kunlik', '2026-12-14 11:00:00', ['employee_id' => $this->waiter->id, 'approved_by' => $this->manager->id]);
        $move($other, 'cash_out', 'collection', '300000', 'Inkassatsiya', '2026-12-14 12:00:00');
        // L review, D10: the cash given back for an online order (StoreCashRefunds)
        $move($other, 'cash_out', 'order_refund', '20000', 'Buyurtma', '2026-12-14 12:10:00');
        // Money the store did not spend
        $move($other, 'cash_out', 'owner', '250000', null, '2026-12-14 12:15:00');
        $move($other, 'cash_out', 'courier', '15000', null, '2026-12-14 12:20:00');
        // Not in the list: cash in, and a movement of a shift on another day
        $move($shift, 'cash_in', 'owner', '999000', null, '2026-12-14 12:30:00');
        $this->sale($this->shiftOn('2026-12-20'), [['Osh', '1', '1000']], '2026-12-20 08:00:00');
        $move(PosShift::where('business_date', '2026-12-20')->first(), 'purchase', 'meat', '777000', null, '2026-12-20 08:30:00');

        $rows = $this->workbook()['Chiqimlar'];

        $this->assertSame(['Sana', 'Vaqt', 'Filial', 'Z №', 'Turi', 'Kategoriya', 'Summa', 'Izoh', 'Kim kiritdi', 'Kim tasdiqladi', 'Kimga'], $rows[0]);
        // Local time is UTC+5
        $this->assertSame(['2026-12-14', '14:15', $this->branch->name, 7, 'Xarid', 'Bozorlik', 150000, 'Sabzi', $this->cashier->name, '', ''], $rows[1]);
        $this->assertSame(['2026-12-14', '16:00', $this->branch->name, 7, 'Ish haqi', 'Kunlik ish haqi', 80000, 'Kunlik', $this->cashier->name, $this->manager->name, $this->waiter->name], $rows[3]);
        $this->assertSame(['2026-12-14', '17:00', $this->otherBranch->name, 3, 'Chiqim', 'Inkassatsiya, xarajat emas', 300000, 'Inkassatsiya', $this->cashier->name, '', ''], $rows[4]);
        $this->assertCount(7, array_filter($rows, fn (array $row) => preg_match('/^\d{4}-/', (string) $row[0]) === 1));

        $totals = [];
        foreach ($rows as $row) {
            if ($row[0] === '' && ($row[4] ?? '') !== '' && ($row[4] ?? '') !== 'Turi') {
                $totals[$row[4] . '/' . $row[5]] = $row[6];
            }
        }
        // What the store did not spend stands last, in the words of the day report's page (DrawerLedger)
        $this->assertSame([
            'Chiqim/Mijozga pul qaytarildi' => 20000, 'Xarid/Bozorlik' => 200000, 'Ish haqi/Kunlik ish haqi' => 80000,
            'Chiqim/Inkassatsiya, xarajat emas' => 300000, 'Chiqim/Kuryerlarga qaytarildi (xarajat emas)' => 15000, 'Chiqim/Restoran egasiga berildi, xarajat emas' => 250000,
        ], $totals);
    }

    public function test_texts_are_never_formulas(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        $this->sale($shift, [['=HYPERLINK("http://x","Osh")', '1', '10000'], ['@SUM(A1)', '1', '5000']], '2026-12-14 08:10:00');
        CashMovement::create(['store_id' => $this->store->id, 'branch_id' => $shift->branch_id, 'shift_id' => $shift->id, 'type' => 'purchase', 'category' => 'other', 'amount' => '1000', 'note' => '=1+1', 'user_id' => $this->cashier->id]);

        $sheets = $this->workbook('from=2026-12-14&to=2026-12-14', null, $path);

        $this->assertContains('=HYPERLINK("http://x","Osh")', array_column($sheets['Sotuv'], 1));
        $this->assertContains('@SUM(A1)', array_column($sheets['Sotuv'], 1));
        $this->assertSame('=1+1', $sheets['Chiqimlar'][1][7]);

        // No cell of the workbook is a formula
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path));
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (str_starts_with($name, 'xl/worksheets/')) {
                $this->assertDoesNotMatchRegularExpression('/<f[ >]/', (string) $zip->getFromIndex($i), $name);
            }
        }
        $zip->close();
    }

    public function test_batch_sheets_only_for_a_branch_with_batches(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-14 06:00:00', 'UTC'));
        $this->withoutBatches();
        $this->assertSame(['Kunlar', 'Sotuv', 'Chiqimlar', "Ma'lumot"], array_keys($this->workbook('from=2026-11-14&to=2026-11-14')));

        $this->enableMenuModules();
        $this->enableMenuModules($this->otherBranch, ['batches' => false, 'batch_writeoff' => false]);
        $osh = $this->makeProduct('Osh', ['batch_tracked' => true]);
        $this->makeVariant($osh, '55000', ['name' => '1 porsiya']);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->postJson('/api/v1/owner/batches', ['branch_id' => $this->branch->id, 'product_id' => $osh->id, 'quantity' => '10'])->assertCreated();
        $batch = MenuBatch::latest('id')->firstOrFail();
        $this->actingAs($this->owner, 'sanctum')->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson("/api/v1/owner/batches/{$batch->id}/write-off", ['quantity' => '3', 'reason' => 'unsold'])->assertCreated();

        $sheets = $this->workbook('from=2026-11-14&to=2026-11-14');

        $this->assertSame(['Kunlar', 'Sotuv', 'Chiqimlar', 'Qozondan qancha chiqdi', 'Hisobdan chiqarish', "Ma'lumot"], array_keys($sheets));
        $this->assertSame(['Sana', 'Filial', 'Taom', 'Birlik', 'Sotildi', 'Hisobdan chiqarildi', 'Qoldi'], $sheets['Qozondan qancha chiqdi'][0]);
        $this->assertSame(['2026-11-14', $this->branch->name, 'Osh', 'piece', 0, 3, 7], $sheets['Qozondan qancha chiqdi'][1]);
        $this->assertSame(['Sana', 'Filial', 'Taom', 'Miqdor', 'Birlik', 'Sabab', 'Kim'], $sheets['Hisobdan chiqarish'][0]);
        $this->assertSame(['2026-11-14', $this->branch->name, 'Osh', 3, 'piece', 'Sotilmay qoldi', $this->owner->name], $sheets['Hisobdan chiqarish'][1]);

        // "Qoldi" is of the pots still open: a closed one is what came out of it
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->postJson("/api/v1/owner/batches/{$batch->id}/close")->assertOk();
        $closed = $this->workbook('from=2026-11-14&to=2026-11-14')['Qozondan qancha chiqdi'][1];
        $this->assertSame([0, 3], array_slice($closed, 4, 2));
        $this->assertContains($closed[6] ?? '', ['', null]);
        Carbon::setTestNow();
    }

    public function test_one_branch_and_never_another_store(): void
    {
        $this->sold();
        $store = $this->makeStore('Boshqa');
        $branch = $this->makeBranch($store, 'B');
        $foreign = PosShift::create(['store_id' => $store->id, 'branch_id' => $branch->id, 'business_date' => '2026-12-14', 'status' => 'closed', 'opened_by' => $this->cashier->id, 'opened_at' => '2026-12-14 03:00:00', 'opening_cash' => '0']);
        CashMovement::create(['store_id' => $store->id, 'branch_id' => $branch->id, 'shift_id' => $foreign->id, 'type' => 'purchase', 'category' => 'meat', 'amount' => '555000', 'user_id' => $this->cashier->id]);

        $all = $this->workbook();
        $this->assertNotContains(555000, array_column($all['Chiqimlar'], 6));
        $this->assertContains('Lagmon', array_column($all['Sotuv'], 1));

        $one = $this->workbook('from=2026-12-14&to=2026-12-14&branch_id=' . $this->branch->id);
        $this->assertNotContains('Lagmon', array_column($one['Sotuv'], 1));
        $this->assertContains('Cheeseburger', array_column($one['Sotuv'], 1));

        $this->ask($this->owner, '/owner/reports/accounting-export?from=2026-12-14&to=2026-12-14&branch_id=' . $branch->id)->assertNotFound();
    }

    public function test_the_audit_the_file_name_and_the_period(): void
    {
        $this->sold();
        $this->app['auth']->forgetGuards();
        $response = $this->actingAs($this->owner, 'sanctum')->get('/api/v1/owner/reports/accounting-export?from=2026-12-14&to=2026-12-16')->assertOk();
        $this->assertStringContainsString('rizqim_buxgalteriya_20261214_20261216.xlsx', (string) $response->headers->get('Content-Disposition'));

        $log = AuditLog::where('action', 'reports.accounting_exported')->where('store_id', $this->store->id)->get();
        $this->assertCount(1, $log);
        $this->assertSame($this->owner->id, (int) $log[0]->user_id);

        $this->ask($this->owner, '/owner/reports/accounting-export')->assertStatus(422);
        $this->ask($this->owner, '/owner/reports/accounting-export?from=2026-09-01&to=2026-12-14')->assertStatus(422); // 105 days
        $this->ask($this->owner, '/owner/reports/accounting-export?from=2026-09-13&to=2026-12-14')->assertOk();
    }

    public function test_who_may_download_it(): void
    {
        $this->ask($this->cashier, '/owner/reports/accounting-export?from=2026-12-14&to=2026-12-14')->assertForbidden();
        $this->ask($this->waiter, '/owner/reports/accounting-export?from=2026-12-14&to=2026-12-14')->assertForbidden();
        $this->ask($this->manager, '/owner/reports/accounting-export?from=2026-12-14&to=2026-12-14')->assertOk();

        $this->app['auth']->forgetGuards();
        $this->withBearer($this->cashierToken)->getJson('/api/v1/owner/reports/accounting-export?from=2026-12-14&to=2026-12-14')->assertForbidden();
        $this->assertSame(0, AuditLog::where('action', 'reports.accounting_exported')->where('user_id', $this->cashier->id)->count());
    }
}
