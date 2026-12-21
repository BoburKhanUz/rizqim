<?php

namespace Tests\Feature\PosOwnerReports;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Plan step 9: GET /owner/reports/hourly/export, the hourly table (HourlySales, the till's payments by the hour) as CSV or
 * Excel. Same rules as the report: reports.view, never from a staff PIN session on a terminal.
 */
class HourlyExportTest extends TestCase
{
    use OwnerReportFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->setUpPosBilling();
    }

    public function test_the_csv_is_the_hourly_table_and_its_total(): void
    {
        $shift = $this->shiftOn('2026-12-14');
        $this->sale($shift, [['Osh', '1', '100000']], '2026-12-14 08:10:00', 'cash'); // 13:10 local
        $this->sale($shift, [['Somsa', '3', '45000']], '2026-12-14 14:00:00', 'qr'); // 19:00 local

        $response = $this->ask($this->owner, '/owner/reports/hourly/export?from=2026-12-14&to=2026-12-14')->assertOk();
        $body = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $body);
        $this->assertStringContainsString('rizqim_hours_20261214_20261214.csv', (string) $response->headers->get('Content-Disposition'));

        $rows = array_map('str_getcsv', array_filter(explode("\n", substr($body, 3)), fn (string $line) => trim($line) !== ''));
        $this->assertSame("Soatlar bo'yicha savdo (kassa to'lovlari)", $rows[0][0]);
        $byHour = [];
        foreach (array_slice($rows, 2, 24) as $row) {
            $byHour[$row[0]] = $row;
        }
        $this->assertSame('100000.00', $byHour['13:00'][3]);
        $this->assertSame('45000.00', $byHour['19:00'][3]);
        $total = array_slice($rows, -2);
        $this->assertSame('Jami', $total[0][0]);
        $this->assertSame('145000.00', $total[0][3]);
        $this->assertSame('Qaytarilgan', $total[1][0]); // totals.refunded
        $this->assertSame('0.00', $total[1][3]);
    }

    public function test_xlsx_and_the_rules_of_the_report(): void
    {
        $this->shiftOn('2026-12-14');

        $this->ask($this->owner, '/owner/reports/hourly/export?from=2026-12-14&to=2026-12-14&format=xlsx')->assertOk()
            ->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $this->ask($this->owner, '/owner/reports/hourly/export?from=2026-12-14&to=2026-12-14&format=pdf')->assertStatus(422);
        $this->ask($this->owner, '/owner/reports/hourly/export?from=2026-09-01&to=2026-12-14')->assertStatus(422); // more than 93 days
        $this->ask($this->manager, '/owner/reports/hourly/export?from=2026-12-14&to=2026-12-14&branch_id=' . $this->otherBranch->id)->assertForbidden();
        $this->ask($this->cashier, '/owner/reports/hourly/export?from=2026-12-14&to=2026-12-14')->assertForbidden();

        $this->app['auth']->forgetGuards();
        $this->withBearer($this->cashierToken)->getJson('/api/v1/owner/reports/hourly/export?from=2026-12-14&to=2026-12-14')->assertForbidden();
    }
}
