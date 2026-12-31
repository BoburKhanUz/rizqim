<?php

namespace Tests\Feature\StockPhoto;

use App\Domain\Ai\PhotoLine;
use App\Domain\MenuPhoto\MenuPhoto;
use App\Domain\PhotoImport\ImportedPhoto;
use App\Features\Features;
use App\Jobs\ReadMenuPhoto;
use App\Jobs\ReadStockPhoto;
use App\Models\MenuImportPhoto;
use App\Models\StockImportPhoto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionClassConstant;
use Tests\TestCase;

/** Papers of suppliers and menus wait in one line to be read (App\Domain\Ai\PhotoLine): while either is read, neither is given up. */
class PhotoLineTest extends TestCase
{
    use RefreshDatabase;
    use StockPhotoFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpStockPhoto();
        config(['menu.photo.enabled' => true, 'menu.photo.reader' => MenuPhoto::READER_FAKE]);
        Feature::for($this->store)->activate(Features::MENU_PHOTO);
        Bus::fake([ReadMenuPhoto::class, ReadStockPhoto::class]);
    }

    /** @return array<string, array{bool}> */
    public static function whoWaits(): array
    {
        return ['a menu behind a long run of papers' => [true], 'a paper behind a long run of menus' => [false]];
    }

    #[DataProvider('whoWaits')]
    public function test_a_long_run_of_one_kind_never_makes_the_other_fail(bool $menuWaits): void
    {
        $menu = "/api/v1/owner/menu-imports/{$this->menu()}";
        $stock = "/api/v1/owner/stock/imports/{$this->import()}";
        [$waiting, $waits, $job] = $menuWaits ? [$menu, MenuImportPhoto::sole(), ReadMenuPhoto::class] : [$stock, StockImportPhoto::sole(), ReadStockPhoto::class];
        [$others, $read] = $menuWaits ? [StockImportPhoto::sole(), ReadStockPhoto::class] : [MenuImportPhoto::sole(), ReadMenuPhoto::class];
        $state = fn () => $this->actingAs($this->owner, 'sanctum')->getJson($waiting)->assertOk()->json('data.photos.0.status');

        // A worker takes one of the others every nine minutes, for most of an hour
        foreach (range(1, 6) as $_) {
            $this->travel(9)->minutes();
            $others->newQuery()->whereKey($others->id)->update(['status' => 'reading', 'started_at' => null, 'created_at' => now()]);
            (new $read($others->id, $this->store->id))->handle();
            $this->assertSame('done', $others->refresh()->status->value);
            $this->assertSame('reading', $state());
        }
        $this->travel(4)->minutes();
        (new $job($waits->id, $this->store->id))->handle();
        $this->assertSame('done', $state(), 'its turn came after 58 minutes');
    }

    #[DataProvider('whoWaits')]
    public function test_when_neither_is_begun_both_are_given_up(bool $menuWaits): void
    {
        $this->menu();
        $this->import();
        // The last one begun was of this kind, the one that waits is of the other
        ($menuWaits ? StockImportPhoto::query() : MenuImportPhoto::query())->update(['status' => 'done', 'started_at' => now(), 'finished_at' => now()]);
        $state = fn () => ($menuWaits ? MenuImportPhoto::sole() : StockImportPhoto::sole())->state()->value;
        $this->travel(9)->minutes();
        $this->assertSame('reading', $state());
        $this->travel(2)->minutes();
        $this->assertSame('failed', $state());
    }

    /** A feature left out of the line would have the others given up while its photos are read. */
    public function test_every_kind_of_photo_is_in_the_line_and_waits_by_the_same_clock(): void
    {
        $tables = [];
        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\' . basename($file, '.php');
            if (is_subclass_of($class, ImportedPhoto::class) && !(new ReflectionClass($class))->isAbstract()) {
                $tables[] = (new $class)->getTable();
            }
        }
        $this->assertContains('stock_import_photos', $tables);
        $this->assertEqualsCanonicalizing($tables, (new ReflectionClassConstant(PhotoLine::class, 'TABLES'))->getValue());

        foreach (['stuck_minutes', 'still_minutes', 'queued_minutes'] as $clock) {
            $this->assertSame(config("menu.photo.{$clock}"), config("stock.photo.{$clock}"), $clock);
        }
    }

    /** The planner goes to the newest start alone, however many photos there are. */
    public function test_the_last_start_of_a_paper_is_one_step_in_an_index(): void
    {
        DB::statement('SET LOCAL enable_seqscan = off');
        $plan = implode("\n", array_column(DB::select('EXPLAIN SELECT max(started_at) FROM stock_import_photos'), 'QUERY PLAN'));
        $this->assertMatchesRegularExpression('/Limit.*Index Only Scan Backward using stock_import_photos_started/s', $plan);
    }

    private function menu(): int
    {
        return (int) $this->actingAs($this->owner, 'sanctum')->post('/api/v1/owner/menu-imports', ['photos' => [$this->picture(360, 480)]], ['Accept' => 'application/json'])
            ->assertCreated()->json('data.id');
    }
}
