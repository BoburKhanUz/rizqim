<?php

namespace Tests\Feature\Statement;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\AlertRule;
use App\Models\AuditLog;
use App\Models\StoreWalletTransaction;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\Checks\StatementUnbalancedCheck;
use App\Services\Auth\PermissionService;
use App\Services\Finance\Reports\Statement\StatementQuery;
use App\Services\Finance\Reports\Statement\StatementResult;
use App\Services\Finance\Reports\Statement\StatementUnbalancedReporter;
use App\Services\Finance\Reports\Statement\StoreStatementExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\ManagementFixtures;
use Tests\TestCase;

/**
 * T2: GET /owner/finance/statement and its export. Who may read it (finance.view, the whole store only, never a PIN
 * session), that the answer is the service's result and nothing else, that a file says what the screen says, and
 * that a statement which does not prove itself is refused with no figure while the RIZQIM team is told.
 */
class StatementApiTest extends TestCase
{
    use RefreshDatabase;
    use ManagementFixtures;
    use StatementFixtures;

    private const URI = '/api/v1/owner/finance/statement';

    private const PERIOD = '?from=2026-09-01&to=2026-09-30';

    protected function setUp(): void
    {
        parent::setUp();

        $this->moveTo('2026-08-20 09:00');
        $this->setUpManagement();
        $this->moveTo('2026-09-05 12:00');
        $this->onlineOrder($this->store, 'click', '300000.00', '30000.00');
        $this->onlineOrder($this->store, 'payme', '100000.00', '10000.00', $this->referredCustomer());
        $this->moveTo('2026-09-12 12:00');
        $this->cashOrder($this->store, '100000.00', '10000.00');
        $this->moveTo('2026-09-20 12:00');
        $this->completedPayout($this->store, '80000.00');
        // Somebody else's money, never to be seen
        $this->onlineOrder($this->foreignStore, 'click', '777000.00', '77700.00');
        $this->moveTo('2026-10-10 12:00');
    }

    /** Every string that looks like an amount in the answer is a decimal string with two decimals; nothing is a float. */
    private function assertMoneyStrings(mixed $value, string $path = 'data'): void
    {
        if (is_array($value)) {
            foreach ($value as $key => $item) {
                $this->assertMoneyStrings($item, "{$path}.{$key}");
            }

            return;
        }
        $this->assertNotTrue(is_float($value), "{$path} is a float");
        $last = substr($path, (int) strrpos($path, '.') + 1);
        if (in_array($last, ['opening', 'closing', 'movement', 'amount', 'net_effect', 'change', 'revenue', 'platform_collected', 'store_collected', 'discounts', 'delivery_fees', 'partially_refunded'], true)) {
            $this->assertIsString($value, $path);
            $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $value, $path);
        }
    }

    private function fileOf(TestResponse $response): string
    {
        $path = $response->baseResponse->getFile()->getPathname();
        $content = (string) file_get_contents($path);
        @unlink($path);

        return $content;
    }

    public function test_the_owner_reads_the_statement_the_service_computed(): void
    {
        $data = $this->as($this->owner, 'GET', self::URI . self::PERIOD)->assertOk()->assertJsonPath('success', true)->json('data');

        $expected = $this->statement($this->store, '2026-09-01', '2026-09-30')->toArray();
        unset($expected['period']['generated_at'], $data['period']['generated_at']);
        $this->assertSame($expected, $data);

        $this->assertSame(['store', 'period', 'accounts', 'summary', 'net', 'info', 'checks'], array_keys($data));
        $this->assertSame(['id', 'name', 'legal_name', 'tax_number'], array_keys($data['store']));
        $this->assertSame(['from' => '2026-09-01', 'to' => '2026-09-30', 'timezone' => 'Asia/Tashkent', 'is_open' => false], $data['period']);
        $this->assertSame(['balanced' => true], $data['checks']);
        $this->assertMoneyStrings($data);
        $this->assertCount(7, $data['accounts']['wallet']['lines']);
        $this->assertCount(10, $data['accounts']['debt']['lines']);

        // Something moved, and the figures are the live balances (nothing was booked after September)
        $store = $this->store->fresh();
        $this->assertSame((string) $store->getRawOriginal('wallet_balance'), $data['accounts']['wallet']['closing']);
        $this->assertSame((string) $store->getRawOriginal('debt_balance'), $data['accounts']['debt']['closing']);
        $this->assertNotSame('0.00', $data['accounts']['wallet']['movement']);
        // The platform's referral bonus row is not the store's: not counted, not named
        $this->assertSame(1, DB::table('store_transactions')->where('store_id', $this->store->id)->where('type', 'referral_bonus')->count());
        $this->assertSame(DB::table('store_transactions')->where('store_id', $this->store->id)->count() - 1, $data['accounts']['debt']['rows_count']);
        $this->assertStringNotContainsString('referral_bonus', (string) json_encode($data));
        $this->assertStringNotContainsString('777', (string) json_encode($data['accounts']));

        // Reading writes nothing: no audit entry for looking
        $this->assertSame(0, AuditLog::where('action', 'like', 'finance.statement%')->count());
    }

    public function test_an_open_period_is_marked_and_another_store_sees_only_its_own(): void
    {
        $open = $this->as($this->owner, 'GET', self::URI . '?from=2026-10-01&to=2026-10-10')->assertOk()->json('data');
        $this->assertTrue($open['period']['is_open']);
        $this->assertSame('0.00', $open['accounts']['wallet']['movement']);
        $this->assertSame($open['accounts']['wallet']['opening'], $open['accounts']['wallet']['closing']);

        $foreign = $this->as($this->foreignOwner, 'GET', self::URI . self::PERIOD)->assertOk()->json('data');
        $this->assertSame((int) $this->foreignStore->id, $foreign['store']['id']);
        $this->assertSame(1, $foreign['info']['delivered_count']);
        $this->assertSame('777000.00', $foreign['info']['revenue']);
    }

    public function test_only_finance_view_over_the_whole_store_reads_it(): void
    {
        $cashier = $this->makeStaff(UserRole::CASHIER, $this->branch);
        $wideManager = $this->makeStaff(UserRole::MANAGER, null, $this->store);

        foreach ([self::URI . self::PERIOD, self::URI . '/export' . self::PERIOD . '&format=csv'] as $uri) {
            $this->flushHeaders();
            $this->as(null, 'GET', $uri)->assertUnauthorized();
            foreach ([$this->manager, $wideManager, $cashier, $this->courier, $this->customer] as $user) {
                $this->as($user, 'GET', $uri)->assertForbidden();
            }
            $this->bearerJson('GET', $uri, $this->pinSession($this->owner))->assertForbidden()->assertJsonPath('data.reason', 'staff_session_not_allowed');
        }

        $this->flushHeaders();
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::FINANCE_VIEW, true);

        foreach ([self::URI . self::PERIOD, self::URI . '/export' . self::PERIOD . '&format=csv'] as $uri) {
            // A manager bound to one branch: the ledger has no branch, so the store's money is not theirs to read
            $refused = $this->as($this->manager, 'GET', $uri)->assertForbidden()->assertJsonPath('data.reason', 'store_wide_report');
            $this->assertSame(['reason' => 'store_wide_report'], $refused->json('data'));
        }
        $this->as($wideManager, 'GET', self::URI . self::PERIOD)->assertOk()->assertJsonPath('data.store.id', (int) $this->store->id);
        $this->assertSame(0, AuditLog::where('action', 'finance.statement_exported')->count());
    }

    public function test_the_period_is_validated(): void
    {
        $this->as($this->owner, 'GET', self::URI)->assertStatus(422)->assertJsonValidationErrors(['from', 'to']);
        $this->as($this->owner, 'GET', self::URI . '?from=2026-09-10&to=2026-09-01')->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->as($this->owner, 'GET', self::URI . '?from=2026-02-30&to=2026-03-01')->assertStatus(422)->assertJsonValidationErrors(['from']);
        $this->as($this->owner, 'GET', self::URI . '?from=01.09.2026&to=2026-09-30')->assertStatus(422);
        // 366 days at most
        $this->as($this->owner, 'GET', self::URI . '?from=2026-01-01&to=2027-01-01')->assertOk();
        $this->as($this->owner, 'GET', self::URI . '?from=2026-01-01&to=2027-01-02')->assertStatus(422)->assertJsonValidationErrors(['to']);

        $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD)->assertStatus(422)->assertJsonValidationErrors(['format']);
        $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=pdf')->assertStatus(422)->assertJsonValidationErrors(['format']);
    }

    public function test_the_csv_says_what_the_screen_says_and_the_export_is_audited(): void
    {
        $data = $this->as($this->owner, 'GET', self::URI . self::PERIOD)->assertOk()->json('data');

        $response = $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=csv')->assertOk();
        $this->assertStringContainsString('rizqim_akt_' . $this->store->id . '_20260901_20260930.csv', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        $content = $this->fileOf($response);
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);

        $rows = array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), explode("\n", trim(substr($content, 3))));
        $find = function (string $first) use ($rows): array {
            foreach ($rows as $row) {
                if (($row[0] ?? null) === $first) {
                    return $row;
                }
            }
            $this->fail("no row {$first}");
        };

        foreach (['wallet', 'debt'] as $account) {
            foreach ($data['accounts'][$account]['lines'] as $line) {
                $this->assertSame([$line['label'], $line['amount'], (string) $line['count']], $find($line['label']), $line['key']);
            }
        }
        foreach ($data['summary'] as $row) {
            $this->assertContains([$row['label'], $row['amount'], $row['net_effect']], $rows);
        }
        $this->assertSame(['Davr oxirida', $data['net']['closing']], $find('Davr oxirida'));
        $this->assertSame(['Buyurtmalar summasi', $data['info']['revenue']], $find('Buyurtmalar summasi'));
        $this->assertContains([StoreStatementExport::FOOTER], $rows);
        $this->assertStringNotContainsString('yopilmagan', $content);

        // The row lists: every ledger row of the store but the platform's referral bonus, the card masked
        $ids = fn (string $table) => DB::table($table)->where('store_id', $this->store->id)->where('type', '!=', 'referral_bonus')->orderBy('id')->pluck('id')->map(fn ($id) => (string) $id)->all();
        $listed = array_values(array_filter($rows, fn (array $row) => count($row) === 11 && ctype_digit((string) $row[0])));
        $this->assertCount($data['accounts']['wallet']['rows_count'] + $data['accounts']['debt']['rows_count'], $listed);
        $this->assertSame([...$ids('store_wallet_transactions'), ...$ids('store_transactions')], array_column($listed, 0));
        foreach ($listed as $row) {
            $this->assertMatchesRegularExpression('/^2026-09-\d{2} 12:00:00$/', $row[1]);
            foreach ([4, 5, 6] as $money) {
                $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $row[$money]);
            }
        }
        $this->assertTrue(StoreWalletTransaction::where('store_id', $this->store->id)->where('notes', 'like', '%8600123456789012%')->exists(), 'a note holds the card in full');
        $this->assertDoesNotMatchRegularExpression('/\d{13,19}/', $content);
        $this->assertStringNotContainsString('referral_bonus', $content);
        $this->assertStringNotContainsString('Kim bajardi', $content);

        $entry = AuditLog::where('action', 'finance.statement_exported')->sole();
        $this->assertSame((int) $this->store->id, (int) $entry->store_id);
        $this->assertSame((int) $this->owner->id, (int) $entry->user_id);
        $this->assertSame(['from' => '2026-09-01', 'to' => '2026-09-30', 'format' => 'csv', 'rows' => count($listed)], $entry->payload_json);
    }

    public function test_the_workbook_has_the_statement_and_both_row_sheets_as_text(): void
    {
        $data = $this->as($this->owner, 'GET', self::URI . self::PERIOD)->assertOk()->json('data');
        $response = $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=xlsx')->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('Content-Disposition'));

        $path = $response->baseResponse->getFile()->getPathname();
        $reader = new Reader();
        $reader->open($path);
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($path);

        $this->assertSame(['Akt', 'Hamyon yozuvlari', 'Qarz yozuvlari'], array_keys($sheets));
        foreach (['wallet', 'debt'] as $account) {
            foreach ($data['accounts'][$account]['lines'] as $line) {
                // Strings, exactly as on the screen: never a number a spreadsheet rounded
                $this->assertContains([$line['label'], $line['amount'], (string) $line['count']], $sheets['Akt'], $line['key']);
            }
        }
        $this->assertContains(['Davr oxirida', $data['net']['closing']], $sheets['Akt']);
        $this->assertCount($data['accounts']['wallet']['rows_count'] + 1, $sheets['Hamyon yozuvlari']);
        $this->assertCount($data['accounts']['debt']['rows_count'] + 1, $sheets['Qarz yozuvlari']);
        $this->assertSame('ID', $sheets['Qarz yozuvlari'][0][0]);
        foreach (array_slice($sheets['Hamyon yozuvlari'], 1) as $row) {
            $this->assertIsString($row[4]);
            $this->assertMatchesRegularExpression('/^-?\d+\.\d{2}$/', $row[4]);
        }
        $this->assertSame(1, AuditLog::where('action', 'finance.statement_exported')->where('payload_json->format', 'xlsx')->count());
    }

    public function test_a_text_that_looks_like_a_formula_is_never_one(): void
    {
        $this->assertSame("'=HYPERLINK(\"x\")", StoreStatementExport::csvCell('=HYPERLINK("x")'));
        $this->assertSame("'+998 90", StoreStatementExport::csvCell('+998 90'));
        $this->assertSame("'-x", StoreStatementExport::csvCell('-x'));
        $this->assertSame("'@a", StoreStatementExport::csvCell('@a'));
        // An amount stays an amount
        $this->assertSame('-1500.00', StoreStatementExport::csvCell('-1500.00'));
        $this->assertSame('Izoh', StoreStatementExport::csvCell('Izoh'));

        DB::table('store_wallet_transactions')->where('store_id', $this->store->id)->orderBy('id')->limit(1)->update(['notes' => '=cmd|x']);
        $content = $this->fileOf($this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=csv')->assertOk());
        $this->assertStringContainsString("'=cmd|x", $content);
    }

    public function test_too_many_rows_are_refused_before_a_file_is_built(): void
    {
        $this->app->bind(StoreStatementExport::class, fn () => new class(app(StatementQuery::class)) extends StoreStatementExport
        {
            public function rowsTotal(StatementResult $result, bool $admin): int
            {
                return self::MAX_ROWS + 1;
            }
        });

        $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=xlsx')
            ->assertStatus(422)->assertJsonPath('data.reason', 'too_many_rows');
        $this->assertSame(0, AuditLog::where('action', 'finance.statement_exported')->count());
    }

    public function test_an_unbalanced_statement_is_refused_without_a_figure_and_the_team_is_told(): void
    {
        $row = StoreWalletTransaction::where('store_id', $this->store->id)->orderBy('id')->firstOrFail();
        DB::table('store_wallet_transactions')->where('id', $row->id)->update(['balance_after' => DB::raw('balance_after + 1')]);
        Cache::forget(StatementUnbalancedReporter::cacheKey((int) $this->store->id));

        $rule = new AlertRule(['kind' => AlertKind::STATEMENT_UNBALANCED->value, 'threshold' => 1, 'window_minutes' => 1440]);
        $this->assertSame([], app(StatementUnbalancedCheck::class)->findings($rule));

        foreach ([self::URI . self::PERIOD, self::URI . '/export' . self::PERIOD . '&format=csv', self::URI . self::PERIOD] as $uri) {
            $refused = $this->as($this->owner, 'GET', $uri)->assertStatus(409)->assertJsonPath('success', false);
            $this->assertSame(['reason' => 'statement_unbalanced'], $refused->json('data'));
            $this->assertDoesNotMatchRegularExpression('/\d+\.\d{2}/', (string) $refused->getContent());
        }
        $this->assertSame(0, AuditLog::where('action', 'finance.statement_exported')->count());

        // One entry an hour however often the page is opened; ids only
        $entry = AuditLog::where('action', StatementUnbalancedReporter::AUDIT_ACTION)->sole();
        $this->assertSame((int) $this->store->id, (int) $entry->store_id);
        $this->assertSame('2026-09-01', $entry->payload_json['from']);
        $this->assertNotEmpty($entry->payload_json['violations']);
        foreach ($entry->payload_json['violations'] as $violation) {
            $this->assertSame(['invariant', 'account', 'row_id'], array_keys($violation));
        }
        $this->assertContains((int) $row->id, array_column($entry->payload_json['violations'], 'row_id'));

        $findings = app(StatementUnbalancedCheck::class)->findings($rule);
        $this->assertCount(1, $findings);
        $this->assertSame((string) $this->store->id, $findings[0]->subjectKey);
        $this->assertSame((int) $this->store->id, $findings[0]->storeId);
        $this->assertSame(1, $findings[0]->details['refusals']);
        $this->assertDoesNotMatchRegularExpression('/\d+\.\d{2}/', (string) json_encode($findings[0]->details));
        $this->assertSame('critical', AlertKind::STATEMENT_UNBALANCED->severity());

        // A higher threshold is not reached by one entry; outside the window the alert resolves by itself
        $this->assertSame([], app(StatementUnbalancedCheck::class)->findings(new AlertRule(['threshold' => 2, 'window_minutes' => 1440])));
        $this->travel(25)->hours();
        $this->assertSame([], app(StatementUnbalancedCheck::class)->findings($rule));

        // The other store is untouched by this store's trouble
        $this->as($this->foreignOwner, 'GET', self::URI . self::PERIOD)->assertOk();
    }
}
