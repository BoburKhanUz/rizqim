<?php

namespace Tests\Feature\Costing\Reports;

use App\Domain\Pos\Reports\AccountingExport;
use App\Enums\Permission;
use App\Enums\RecipeTarget;
use App\Enums\UserRole;
use App\Models\Recipe;
use App\Models\RecipeLine;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\Feature\Costing\Sweep\SoldLineFixtures;
use Tests\TestCase;

/**
 * A1 (F3, design 3.3): the accountant's workbook gets Tannarx / Foyda / Food cost % on "Sotuv" only for a requester
 * who may see costs. Everyone else — a manager with reports.view, or a store that keeps no recipes — downloads the
 * workbook exactly as before, with no trace of a cost.
 */
class AccountingExportCostsTest extends TestCase
{
    use RefreshDatabase;
    use SoldLineFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpCostedMenu();
        $this->at('2026-12-10 07:00:00');
        $soup = $this->makeVariant($this->makeProduct('Mastava'), '30000');
        $this->recipe(RecipeTarget::VARIANT, $soup->id, [[$this->meat, 100, 'g'], [$this->ingredient('Guruch', 'kg'), 50, 'g']]);
        $this->at('2026-12-14 12:00:00');

        $shift = $this->shiftOn('2026-12-14');
        // Burgers: 2 costed now (34 000) + 1 sold after the sweeper's run; tea without a recipe; soup with a price missing
        $this->sold($shift, [['Cheeseburger', '2', '100000', $this->variant->id], ['Choy', '3', '15000'], ['Mastava', '1', '30000', $soup->id]], '2026-12-14 08:00:00');
        $this->sweep();
        $this->sold($shift, [['Cheeseburger', '1', '50000', $this->variant->id]], '2026-12-14 11:50:00');
    }

    /** @return array<string, list<list<mixed>>> */
    private function workbook($user): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $response = $this->actingAs($user, 'sanctum')->get('/api/v1/owner/reports/accounting-export?from=2026-12-14&to=2026-12-14')->assertOk();

        $reader = new Reader();
        $reader->open($response->baseResponse->getFile()->getPathname());
        $sheets = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            foreach ($sheet->getRowIterator() as $row) {
                $sheets[$sheet->getName()][] = $row->toArray();
            }
        }
        $reader->close();

        return $sheets;
    }

    /** @return array<string, list<mixed>> the dish rows of "Sotuv" by dish name */
    private function dishes(array $sheets): array
    {
        $rows = [];
        foreach ($sheets['Sotuv'] as $row) {
            if (in_array($row[1] ?? null, ['Cheeseburger', 'Choy', 'Mastava'], true)) {
                $rows[$row[1]] = $row;
            }
        }

        return $rows;
    }

    public function test_the_owner_gets_the_three_cost_columns(): void
    {
        $sheets = $this->workbook($this->owner);

        $this->assertSame(['Filial', 'Taom', 'Turi', 'MXIK kodi', 'Qadoq kodi', 'Birlik', 'Miqdor', 'Summa', 'QQS stavkasi', 'Tannarx', 'Foyda', 'Tannarx ulushi (%)'], $sheets['Sotuv'][0]);
        $rows = $this->dishes($sheets);
        // 3 burgers for 150 000; the two costed ones: cost 34 000 on 100 000 -> profit 66 000, food cost 34 %
        $this->assertSame([3, 150000, 34000, 66000, 34], [$rows['Cheeseburger'][6], $rows['Cheeseburger'][7], $rows['Cheeseburger'][9], $rows['Cheeseburger'][10], $rows['Cheeseburger'][11]]);
        // No costed line (no recipe; a price missing): the three cells stay empty, never a zero
        foreach (['Choy', 'Mastava'] as $name) {
            $this->assertSame(['', '', ''], array_map(fn ($cell) => (string) $cell, array_slice(array_pad($rows[$name], 12, ''), 9, 3)), $name);
        }
        // The block under the lines is the workbook's own: untouched
        $total = array_values(array_filter($sheets['Sotuv'], fn (array $row) => $row[0] === 'Taomlar jami'))[0];
        $this->assertSame(195000, $total[7]);
        $this->assertContains(AccountingExport::COST_LIMIT, array_merge(...array_map(fn (array $row) => array_map('strval', $row), $sheets["Ma'lumot"])));
    }

    public function test_a_manager_without_the_permission_gets_the_workbook_as_before(): void
    {
        $sheets = $this->workbook($this->manager);

        $this->assertSame(AccountingExport::SALES_HEADERS, $sheets['Sotuv'][0]);
        foreach ($sheets as $name => $rows) {
            foreach ($rows as $row) {
                $text = implode(' | ', array_map('strval', $row));
                $this->assertDoesNotMatchRegularExpression('/tannarx|foyda|food cost/i', $text, "{$name}: {$text}");
                $this->assertLessThanOrEqual($name === 'Sotuv' ? 9 : 99, count($row));
            }
        }
        $rows = $this->dishes($sheets);
        $this->assertSame([3, 150000], [$rows['Cheeseburger'][6], $rows['Cheeseburger'][7]]);

        // Granted costs.view by the owner, the same manager gets the columns
        app(PermissionService::class)->setOverride($this->store, UserRole::MANAGER, Permission::COSTS_VIEW, true, $this->owner);
        $granted = $this->workbook($this->manager->refresh());
        $this->assertSame([...AccountingExport::SALES_HEADERS, ...AccountingExport::COST_HEADERS], $granted['Sotuv'][0]);
        $this->assertSame(34000, $this->dishes($granted)['Cheeseburger'][9]);
    }

    public function test_a_store_without_recipes_gets_the_workbook_as_before_even_for_the_owner(): void
    {
        RecipeLine::query()->delete();
        Recipe::query()->delete();

        $sheets = $this->workbook($this->owner);

        $this->assertSame(AccountingExport::SALES_HEADERS, $sheets['Sotuv'][0]);
        $this->assertNotContains(AccountingExport::COST_LIMIT, array_merge(...array_map(fn (array $row) => array_map('strval', $row), $sheets["Ma'lumot"])));
    }
}
