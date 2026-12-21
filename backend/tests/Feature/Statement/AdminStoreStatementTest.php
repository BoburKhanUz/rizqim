<?php

namespace Tests\Feature\Statement;

use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\Store;
use App\Services\Finance\Reports\Statement\StatementUnbalanced;
use App\Services\Finance\Reports\Statement\StatementUnbalancedReporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * T2: a store's statement in the admin app (Moliya): finance.view reads it, the file needs export as well, the
 * figures are the store's own figures plus the platform's block, a refused statement says what is broken, and
 * finance:statement-check proves every store without writing anything.
 */
class AdminStoreStatementTest extends TestCase
{
    use RefreshDatabase;
    use StatementFixtures;

    private Store $store;

    private const PERIOD = '?from=2026-09-01&to=2026-09-30';

    protected function setUp(): void
    {
        parent::setUp();

        $this->moveTo('2026-09-01 09:00');
        $this->store = $this->v2Store('Akt Cafe');
        $this->moveTo('2026-09-05 12:00');
        $this->onlineOrder($this->store, 'click', '300000.00', '30000.00');
        $this->onlineOrder($this->store, 'payme', '100000.00', '10000.00', $this->referredCustomer());
        $this->moveTo('2026-09-12 12:00');
        $this->cashOrder($this->store, '100000.00', '10000.00');
        $this->moveTo('2026-09-20 12:00');
        $this->completedPayout($this->store, '80000.00');
        $this->moveTo('2026-10-10 12:00');
    }

    private function uri(string $suffix = ''): string
    {
        return "/finance/stores/{$this->store->id}/statement{$suffix}";
    }

    private function breakTheLedger(): int
    {
        $id = (int) DB::table('store_wallet_transactions')->where('store_id', $this->store->id)->orderBy('id')->value('id');
        DB::table('store_wallet_transactions')->where('id', $id)->update(['balance_after' => DB::raw('balance_after + 1')]);
        Cache::forget(StatementUnbalancedReporter::cacheKey((int) $this->store->id));

        return $id;
    }

    public function test_finance_and_viewer_read_the_stores_own_figures_plus_the_platforms_block(): void
    {
        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        $data = $this->financeJson('GET', $this->uri(self::PERIOD), $token)->assertOk()->json('data');

        $result = $this->statement($this->store, '2026-09-01', '2026-09-30');
        $owner = $result->toArray();
        $admin = $result->toArray(true);
        unset($data['period']['generated_at'], $owner['period']['generated_at'], $admin['period']['generated_at']);
        $this->assertSame($admin, $data);

        // The store's figures, not a second computation: only the row count (the platform's bonus row) and the extras differ
        $this->assertSame('active', $data['store']['status'] ?? null);
        $this->assertSame(1, $data['platform']['referral_bonus']['count']);
        $this->assertMatchesRegularExpression('/^\d+\.\d{2}$/', $data['platform']['referral_bonus']['amount']);
        $this->assertNotSame('0.00', $data['platform']['referral_bonus']['amount']);
        $this->assertSame($owner['accounts']['debt']['rows_count'] + 1, $data['accounts']['debt']['rows_count']);
        foreach (['wallet', 'debt'] as $account) {
            foreach (['opening', 'closing', 'movement', 'lines'] as $key) {
                $this->assertSame($owner['accounts'][$account][$key], $data['accounts'][$account][$key]);
            }
        }
        $this->assertSame($owner['summary'], $data['summary']);
        $this->assertSame($owner['net'], $data['net']);
        $this->assertSame($owner['info'], $data['info']);

        $this->financeJson('GET', $this->uri(self::PERIOD), $this->confirmedSession($this->makeMember(PlatformRole::VIEWER)))->assertOk();
        $this->financeJson('GET', $this->uri(self::PERIOD), $this->confirmedSession($this->makeMember(PlatformRole::SUPPORT)))->assertForbidden();
        $this->financeJson('GET', '/finance/stores/999999/statement' . self::PERIOD, $token)->assertNotFound()->assertJsonPath('code', 'not_found');
        $this->financeJson('GET', $this->uri(), $token)->assertStatus(422);
        $this->financeJson('GET', $this->uri('?from=2026-01-01&to=2027-01-02'), $token)->assertStatus(422);
    }

    public function test_a_deleted_stores_statement_is_still_read(): void
    {
        $this->store->delete();
        $data = $this->financeJson('GET', $this->uri(self::PERIOD), $this->confirmedSession($this->makeMember(PlatformRole::FINANCE)))->assertOk()->json('data');
        $this->assertSame((int) $this->store->id, $data['store']['id']);
        $this->assertNotSame('0.00', $data['accounts']['wallet']['movement']);
    }

    public function test_the_file_needs_export_lists_the_performer_and_is_audited(): void
    {
        $viewer = $this->confirmedSession($this->makeMember(PlatformRole::VIEWER));
        $this->financeJson('GET', $this->uri('/export' . self::PERIOD . '&format=csv'), $viewer)->assertForbidden();
        $this->assertSame(0, AuditLog::where('action', 'admin.finance.statement_exported')->count());

        $finance = $this->makeMember(PlatformRole::FINANCE);
        $token = $this->confirmedSession($finance);
        $this->financeJson('GET', $this->uri('/export' . self::PERIOD), $token)->assertStatus(422);

        $response = $this->financeJson('GET', $this->uri('/export' . self::PERIOD . '&format=csv'), $token)->assertOk();
        $this->assertStringContainsString("rizqim_akt_{$this->store->id}_20260901_20260930.csv", (string) $response->headers->get('Content-Disposition'));
        $path = $response->baseResponse->getFile()->getPathname();
        $content = (string) file_get_contents($path);
        @unlink($path);

        $this->assertStringContainsString('Kim bajardi', $content);
        // The platform's bonus is shown to the team, in its own block and in the rows
        $this->assertStringContainsString("do'st taklifi bonuslari", $content);
        $rows = array_values(array_filter(
            array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(substr($content, 3)))),
            fn (array $row) => count($row) === 12 && ctype_digit((string) $row[0]),
        ));
        $this->assertCount(
            DB::table('store_wallet_transactions')->where('store_id', $this->store->id)->count() + DB::table('store_transactions')->where('store_id', $this->store->id)->count(),
            $rows,
        );
        $this->assertContains('referral_bonus', array_column($rows, 3));
        $this->assertDoesNotMatchRegularExpression('/\d{13,19}/', $content);

        $entry = AuditLog::where('action', 'admin.finance.statement_exported')->sole();
        $this->assertSame((int) $finance->id, (int) $entry->user_id);
        $this->assertSame(['store_id' => (int) $this->store->id, 'from' => '2026-09-01', 'to' => '2026-09-30', 'format' => 'csv', 'rows' => count($rows)], $entry->payload_json);

        $xlsx = $this->financeJson('GET', $this->uri('/export' . self::PERIOD . '&format=xlsx'), $token)->assertOk();
        @unlink($xlsx->baseResponse->getFile()->getPathname());
        $this->assertSame(2, AuditLog::where('action', 'admin.finance.statement_exported')->count());
    }

    public function test_a_refused_statement_names_what_is_broken_to_the_team(): void
    {
        $rowId = $this->breakTheLedger();
        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));

        foreach ([$this->uri(self::PERIOD), $this->uri('/export' . self::PERIOD . '&format=xlsx')] as $uri) {
            $refused = $this->financeJson('GET', $uri, $token)->assertStatus(409)->assertJsonPath('code', StatementUnbalanced::CODE)->assertJsonPath('data.reason', StatementUnbalanced::CODE);
            $diagnostics = $refused->json('data.diagnostics');
            $this->assertNotEmpty($diagnostics);
            $this->assertSame(['invariant', 'account', 'row_id', 'detail'], array_keys($diagnostics[0]));
            $this->assertContains($rowId, array_column($diagnostics, 'row_id'));
            $this->assertContains(StatementUnbalanced::CHAIN, array_column($diagnostics, 'invariant'));
            $this->assertArrayNotHasKey('accounts', $refused->json('data'));
        }

        $this->assertSame(1, AuditLog::where('action', StatementUnbalancedReporter::AUDIT_ACTION)->where('store_id', $this->store->id)->count());
        $this->assertSame(0, AuditLog::where('action', 'admin.finance.statement_exported')->count());
    }

    public function test_the_check_command_proves_every_store_and_writes_nothing(): void
    {
        $other = $this->v2Store('Toza Cafe');
        $deleted = $this->v2Store("O'chirilgan");
        $deleted->delete();

        $counts = fn () => [
            DB::table('store_transactions')->count(), DB::table('store_wallet_transactions')->count(), DB::table('audit_logs')->count(),
            DB::table('alerts')->count(), (string) DB::table('stores')->where('id', $this->store->id)->value('updated_at'),
        ];
        $before = $counts();

        $this->assertSame(0, Artisan::call('finance:statement-check'));
        $this->assertStringContainsString('Hammasi joyida', Artisan::output());
        $this->assertSame(0, Artisan::call('finance:statement-check', ['--json' => true]));
        $this->assertSame(['ok' => true, 'checked' => 3, 'months' => true, 'failed' => []], json_decode(Artisan::output(), true));

        $rowId = $this->breakTheLedger();

        $this->assertSame(1, Artisan::call('finance:statement-check'));
        $output = Artisan::output();
        $this->assertStringContainsString("#{$this->store->id} Akt Cafe", $output);
        $this->assertStringContainsString("yozuv #{$rowId}", $output);
        $this->assertStringNotContainsString('Toza Cafe', $output);

        $this->assertSame(1, Artisan::call('finance:statement-check', ['--json' => true]));
        $report = json_decode(Artisan::output(), true);
        $this->assertFalse($report['ok']);
        $this->assertSame([(int) $this->store->id], array_column($report['failed'], 'store_id'));

        $this->assertSame(1, Artisan::call('finance:statement-check', ['--store' => (string) $this->store->id]));
        $this->assertSame(0, Artisan::call('finance:statement-check', ['--store' => (string) $other->id]));
        $this->assertSame(0, Artisan::call('finance:statement-check', ['--store' => (string) $deleted->id]));
        $this->assertSame(2, Artisan::call('finance:statement-check', ['--store' => '999999']));
        $this->assertSame(2, Artisan::call('finance:statement-check', ['--store' => 'abc']));

        // Read only: no row, no audit entry, no alert
        $this->assertSame($before, $counts());
    }
}
