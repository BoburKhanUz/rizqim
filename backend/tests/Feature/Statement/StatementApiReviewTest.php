<?php

namespace Tests\Feature\Statement;

use App\Enums\Permission;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\AlertRule;
use App\Models\AuditLog;
use App\Models\Store;
use App\Services\Admin\Monitoring\AlertKind;
use App\Services\Admin\Monitoring\AlertState;
use App\Services\Admin\Monitoring\Checks\StatementUnbalancedCheck;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Services\Finance\Reports\Statement\StatementAccount;
use App\Services\Finance\Reports\Statement\StatementFormat;
use App\Services\Finance\Reports\Statement\StatementQuery;
use App\Services\Finance\Reports\Statement\StatementResult;
use App\Services\Finance\Reports\Statement\StatementUnbalanced;
use App\Services\Finance\Reports\Statement\StatementUnbalancedReporter;
use App\Services\Finance\Reports\Statement\StoreStatementExport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\ManagementFixtures;
use Tests\TestCase;

/**
 * T2 review fixes (API side): input that is not a string, the caps and the temp file of an export, rows read in
 * chunks, an alert that outlives its window while the ledger is still broken, the order of the refusals, a period
 * that has not begun, the audit entry of an admin export, the route name and the limiter.
 */
class StatementApiReviewTest extends TestCase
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
        $this->moveTo('2026-09-12 12:00');
        $this->cashOrder($this->store, '100000.00', '10000.00');
        $this->moveTo('2026-10-10 12:00');
    }

    private function adminUri(string $suffix, ?Store $store = null): string
    {
        return '/finance/stores/' . ($store ?? $this->store)->id . "/statement{$suffix}";
    }

    /**
     * @return list<string>
     */
    private function tempFiles(): array
    {
        return array_values((array) glob(sys_get_temp_dir() . '/rizqim-statement-*'));
    }

    // --- A1, A9 ---

    public function test_a_period_or_format_that_is_not_a_string_is_a_validation_error(): void
    {
        $this->as($this->owner, 'GET', self::URI . '?from[]=2026-09-01&to=2026-09-30')->assertStatus(422)->assertJsonValidationErrors(['from']);
        $this->as($this->owner, 'GET', self::URI . '?from=2026-09-01&to[]=2026-09-30')->assertStatus(422)->assertJsonValidationErrors(['to']);
        $this->as($this->owner, 'GET', self::URI . '?from[a]=1&to[b]=2')->assertStatus(422);
        $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format[]=csv')->assertStatus(422)->assertJsonValidationErrors(['format']);

        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));
        $this->financeJson('GET', $this->adminUri('?from[]=2026-09-01&to=2026-09-30'), $token)->assertStatus(422);
        $this->financeJson('GET', $this->adminUri('/export' . self::PERIOD . '&format[]=csv'), $token)->assertStatus(422);
    }

    public function test_the_format_is_only_read_when_a_file_is_asked_for(): void
    {
        $this->as($this->owner, 'GET', self::URI . self::PERIOD . '&format=pdf')->assertOk();
        $this->as($this->owner, 'GET', self::URI . self::PERIOD . '&format[]=x')->assertOk();
        $this->financeJson('GET', $this->adminUri(self::PERIOD . '&format=pdf'), $this->confirmedSession($this->makeMember(PlatformRole::FINANCE)))->assertOk();
    }

    // --- A10 ---

    public function test_a_period_that_begins_after_today_in_the_stores_timezone_is_refused(): void
    {
        // 20:00 UTC on 10 October is already 01:00 on the 11th in Tashkent
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-10 20:00:00', 'UTC'));
        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));

        $this->as($this->owner, 'GET', self::URI . '?from=2026-10-11&to=2026-10-20')->assertOk()->assertJsonPath('data.period.is_open', true);
        $this->as($this->owner, 'GET', self::URI . '?from=2026-10-12&to=2026-10-20')->assertStatus(422)->assertJsonValidationErrors(['from']);
        $this->as($this->owner, 'GET', self::URI . '/export?from=2026-10-12&to=2026-10-20&format=csv')->assertStatus(422)->assertJsonValidationErrors(['from']);
        $this->financeJson('GET', $this->adminUri('?from=2026-10-11&to=2026-10-20'), $token)->assertOk();
        $this->financeJson('GET', $this->adminUri('?from=2026-10-12&to=2026-10-20'), $token)->assertStatus(422);
        $this->financeJson('GET', $this->adminUri('/export?from=2026-10-12&to=2026-10-20&format=csv'), $token)->assertStatus(422);
    }

    // --- A11 ---

    public function test_a_branch_bound_caller_is_refused_before_the_period_is_read(): void
    {
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::FINANCE_VIEW, true);

        foreach ([self::URI, self::URI . '?from=x&to=y', self::URI . '/export', self::URI . '/export' . self::PERIOD . '&format=pdf'] as $uri) {
            $this->as($this->manager, 'GET', $uri)->assertForbidden()->assertJsonPath('data.reason', 'store_wide_report');
        }
    }

    // --- A2 ---

    public function test_a_workbook_is_capped_lower_than_a_csv(): void
    {
        $this->assertSame([200000, 100000], [StoreStatementExport::maxRows(StatementFormat::CSV), StoreStatementExport::maxRows(StatementFormat::XLSX)]);

        $this->app->bind(StoreStatementExport::class, fn () => new class(app(StatementQuery::class)) extends StoreStatementExport
        {
            public function rowsTotal(StatementResult $result, bool $admin): int
            {
                return StoreStatementExport::MAX_ROWS_XLSX + 1;
            }
        });
        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));

        $refused = $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=xlsx')->assertStatus(422)->assertJsonPath('data.reason', 'too_many_rows');
        $this->assertStringContainsString('100000', (string) $refused->json('message'));
        $this->financeJson('GET', $this->adminUri('/export' . self::PERIOD . '&format=xlsx'), $token)->assertStatus(422)->assertJsonPath('code', 'too_many_rows');
        $this->assertSame(0, AuditLog::where('action', 'like', '%statement_exported')->count());

        // The same period as a CSV is built
        $csv = $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=csv')->assertOk();
        @unlink($csv->baseResponse->getFile()->getPathname());
        $csv = $this->financeJson('GET', $this->adminUri('/export' . self::PERIOD . '&format=csv'), $token)->assertOk();
        @unlink($csv->baseResponse->getFile()->getPathname());
    }

    // --- A3 ---

    public function test_a_failed_export_leaves_no_temp_file_behind(): void
    {
        $before = $this->tempFiles();
        $token = $this->confirmedSession($this->makeMember(PlatformRole::FINANCE));

        // The writer dies half way
        $this->app->bind(StoreStatementExport::class, fn () => new class(app(StatementQuery::class)) extends StoreStatementExport
        {
            public function write(StatementResult $result, StatementFormat $format, string $path, bool $admin): void
            {
                file_put_contents($path, 'half a file');
                throw new \RuntimeException('disk full');
            }
        });
        $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=csv')->assertStatus(500);
        $this->financeJson('GET', $this->adminUri('/export' . self::PERIOD . '&format=csv'), $token)->assertStatus(500);
        $this->assertSame($before, $this->tempFiles());
        $this->app->offsetUnset(StoreStatementExport::class);

        // The file is written, the audit entry is not: no file leaves without its entry, and none stays on the disk
        $this->app->bind(AuditLogger::class, fn () => new class extends AuditLogger
        {
            public function record(string $action, ?\Illuminate\Database\Eloquent\Model $subject = null, array $before = [], array $after = [], array $meta = [], array $context = []): \App\Models\AuditLog
            {
                if (str_ends_with($action, 'statement_exported')) {
                    throw new \RuntimeException('audit down');
                }

                return parent::record($action, $subject, $before, $after, $meta, $context);
            }
        });
        $this->as($this->owner, 'GET', self::URI . '/export' . self::PERIOD . '&format=xlsx')->assertStatus(500);
        $this->financeJson('GET', $this->adminUri('/export' . self::PERIOD . '&format=xlsx'), $token)->assertStatus(500);
        $this->assertSame($before, $this->tempFiles());
    }

    // --- A4 ---

    public function test_the_files_rows_are_read_in_chunks_by_id(): void
    {
        $statement = $this->statement($this->store, '2026-09-01', '2026-09-30');
        $queries = [];
        DB::listen(function ($query) use (&$queries) {
            $queries[] = $query->sql;
        });

        foreach (StatementAccount::cases() as $account) {
            $rows = iterator_to_array(app(StoreStatementExport::class)->ledgerRows($statement, $account, true), false);
            $this->assertCount($statement->accounts[$account->value]['rows_count'], $rows);
        }
        $this->assertCount(2, $queries);
        foreach ($queries as $sql) {
            $this->assertMatchesRegularExpression('/order by "store_(wallet_)?transactions"\."id" asc limit ' . StatementQuery::ROWS_CHUNK . '$/', $sql);
        }
        $this->assertSame(5000, StatementQuery::ROWS_CHUNK);
    }

    // --- A6 ---

    public function test_the_alert_stays_open_past_its_window_while_the_ledger_is_still_broken(): void
    {
        $rule = AlertRule::ensureAll()[AlertKind::STATEMENT_UNBALANCED->value];
        $check = app(StatementUnbalancedCheck::class);
        $rowId = (int) DB::table('store_wallet_transactions')->where('store_id', $this->store->id)->orderBy('id')->value('id');
        DB::table('store_wallet_transactions')->where('id', $rowId)->update(['balance_after' => DB::raw('balance_after + 1')]);
        Cache::forget(StatementUnbalancedReporter::cacheKey((int) $this->store->id));

        $this->as($this->owner, 'GET', self::URI . self::PERIOD)->assertStatus(409);
        $findings = $check->findings($rule);
        $this->assertCount(1, $findings);
        Alert::query()->create([
            'alert_rule_id' => $rule->id, 'kind' => $rule->kind, 'subject_key' => $findings[0]->subjectKey, 'severity' => 'critical', 'state' => AlertState::OPEN->value,
            'title' => $findings[0]->title, 'details' => $findings[0]->details, 'store_id' => $findings[0]->storeId, 'first_seen_at' => now(), 'last_seen_at' => now(), 'count' => 1,
        ]);

        // A day later nobody opened the statement again: the window is empty, the ledger is as broken as it was
        $this->travel(25)->hours();
        $kept = $check->findings($rule);
        $this->assertCount(1, $kept);
        $this->assertSame((string) $this->store->id, $kept[0]->subjectKey);
        $this->assertSame((int) $this->store->id, $kept[0]->storeId);
        $this->assertSame(0, $kept[0]->details['refusals']);
        $this->assertTrue($kept[0]->details['still_broken']);
        $this->assertContains(StatementUnbalanced::CHAIN, array_column($kept[0]->details['violations'], 'invariant'));
        $this->assertDoesNotMatchRegularExpression('/\d+\.\d{2}/', (string) json_encode($kept[0]->details));
        // Checking wrote nothing
        $this->assertSame(1, AuditLog::where('action', StatementUnbalancedReporter::AUDIT_ACTION)->count());

        // The ledger is repaired: the subject is let go
        DB::table('store_wallet_transactions')->where('id', $rowId)->update(['balance_after' => DB::raw('balance_after - 1')]);
        $this->assertSame([], $check->findings($rule));

        // An alert somebody already resolved is not looked at again
        DB::table('store_wallet_transactions')->where('id', $rowId)->update(['balance_after' => DB::raw('balance_after + 1')]);
        Alert::query()->update(['state' => AlertState::RESOLVED->value, 'resolved_at' => now()]);
        $this->assertSame([], $check->findings($rule));
    }

    // --- A7 ---

    public function test_a_refusal_whose_audit_entry_failed_is_reported_again_next_time(): void
    {
        $key = StatementUnbalancedReporter::cacheKey((int) $this->store->id);
        Cache::forget($key);
        $problem = new StatementUnbalanced((int) $this->store->id, [['invariant' => 'chain', 'account' => 'wallet', 'row_id' => 1, 'detail' => 'x']]);

        $failing = new class extends AuditLogger
        {
            public function record(string $action, ?\Illuminate\Database\Eloquent\Model $subject = null, array $before = [], array $after = [], array $meta = [], array $context = []): \App\Models\AuditLog
            {
                throw new \RuntimeException('audit down');
            }
        };
        (new StatementUnbalancedReporter($failing))->report($this->store, $problem, '2026-09-01', '2026-09-30');
        $this->assertFalse(Cache::has($key), 'the quiet hour must not start without an entry');

        app(StatementUnbalancedReporter::class)->report($this->store, $problem, '2026-09-01', '2026-09-30');
        $this->assertTrue(Cache::has($key));
        $this->assertSame(1, AuditLog::where('action', StatementUnbalancedReporter::AUDIT_ACTION)->count());
    }

    // --- A12, A13 ---

    public function test_an_admin_export_is_found_by_the_stores_audit_filter(): void
    {
        $member = $this->makeMember(PlatformRole::FINANCE);
        $response = $this->financeJson('GET', $this->adminUri('/export' . self::PERIOD . '&format=csv'), $this->confirmedSession($member))->assertOk();
        @unlink($response->baseResponse->getFile()->getPathname());

        $entry = AuditLog::where('action', 'admin.finance.statement_exported')->sole();
        $this->assertSame([(int) $this->store->id, (new Store())->getMorphClass(), (int) $this->store->id, (int) $member->id], [(int) $entry->store_id, $entry->model_type, (int) $entry->model_id, (int) $entry->user_id]);
        $this->assertSame((int) $this->store->id, $entry->payload_json['store_id']);
        $this->assertNull($entry->branch_id);

        $names = array_map(fn ($route) => $route->getName(), iterator_to_array(Route::getRoutes()));
        $this->assertContains('admin.finance.stores.statement', $names);
        $this->assertContains('admin.finance.stores.statement_export', $names);
        $this->assertNotContains('admin.finance.stores.statement_exported', $names);
    }

    // --- A14 ---

    public function test_the_statement_has_its_own_limiter(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->as($this->owner, 'GET', self::URI . self::PERIOD)->assertOk();
        }
        $this->as($this->owner, 'GET', self::URI . self::PERIOD)->assertStatus(429);
        // Per user: the other store's owner is not held back
        $this->as($this->foreignOwner, 'GET', self::URI . self::PERIOD)->assertOk();
    }
}
