<?php

namespace Tests\Feature\PosBrands;

use App\Models\Ingredient;
use App\Models\Product;
use App\Models\StopListEntry;
use App\Models\StopListPeriod;
use App\Services\Catalog\StopListService;
use App\Services\Store\BranchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * The stop-list's history (App\Services\Catalog\StopListHistory): every way an entry comes, changes and goes leaves the time
 * the dish was off sale, and nothing about it can stop a stop.
 */
class StopListHistoryTest extends TestCase
{
    use RefreshDatabase;
    use DarkKitchenFixtures;

    private Product $dish;

    private Ingredient $chicken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpDarkKitchen();
        $this->dish = $this->brandDish(null, "Lag'mon", '35000')[0];
        $this->chicken = $this->makeIngredient('Tovuq');
        $this->chicken->products()->attach($this->dish->id, ['is_critical' => true]);
        $this->travelTo(now()->setTime(9, 0));
    }

    private function stop(array $body): int
    {
        return (int) $this->actingAs($this->manager, 'sanctum')->postJson('/api/v1/owner/stop-list', $body)->assertCreated()->json('data.id');
    }

    /** @return list<array{0: string, 1: string|null, 2: string|null}> started, until, ended (HH:MM) */
    private function periods(): array
    {
        $time = fn ($at) => $at?->format('H:i');

        return StopListPeriod::query()->orderBy('id')->get()->map(fn (StopListPeriod $row) => [$time($row->started_at), $time($row->until), $time($row->ended_at)])->all();
    }

    public function test_a_stop_and_its_end_are_kept_and_a_new_reason_is_no_new_time(): void
    {
        $id = $this->stop(['type' => 'product', 'id' => $this->dish->id]);
        $this->travel(1)->hours();
        $this->assertSame($id, $this->stop(['type' => 'product', 'id' => $this->dish->id, 'reason' => 'tugadi']));
        $this->assertSame([['09:00', null, null]], $this->periods());

        $this->travel(2)->hours();
        $this->deleteJson("/api/v1/owner/stop-list/{$id}")->assertOk();
        $this->stop(['type' => 'product', 'id' => $this->dish->id]);
        $this->assertSame([['09:00', null, '12:00'], ['12:00', null, null]], $this->periods());
        $row = StopListPeriod::query()->firstOrFail();
        $this->assertSame([(int) $this->store->id, (int) $this->branch->id, 'product', (int) $this->dish->id, null],
            [$row->store_id, $row->branch_id, $row->subject_type->value, $row->subject_id, $row->product_ids]);
    }

    public function test_a_stop_until_a_time_ends_at_that_time_however_late_it_is_swept(): void
    {
        $this->stop(['type' => 'product', 'id' => $this->dish->id, 'until' => now()->addHour()->toIso8601String()]);
        $this->stop(['type' => 'product', 'id' => $this->dish->id, 'until' => now()->addHours(2)->toIso8601String()]);
        $this->assertSame([['09:00', '11:00', null]], $this->periods());

        $this->travelTo(now()->setTime(11, 30));
        $this->assertSame(1, app(StopListService::class)->expire());
        $this->assertSame([['09:00', '11:00', '11:00']], $this->periods());
    }

    public function test_an_entry_stopped_again_after_its_time_passed_is_a_new_time(): void
    {
        $this->stop(['type' => 'product', 'id' => $this->dish->id, 'until' => now()->addHour()->toIso8601String()]);
        $this->travelTo(now()->setTime(10, 30));
        $this->stop(['type' => 'product', 'id' => $this->dish->id]);

        $this->assertSame([['09:00', '10:00', '10:00'], ['10:30', null, null]], $this->periods());
    }

    public function test_it_is_kept_whether_the_dish_ran_out(): void
    {
        $ranOut = fn () => StopListPeriod::query()->orderByDesc('id')->firstOrFail()->ran_out;
        // The button says "Tugadi": without a reason it ran out
        $id = $this->stop(['type' => 'product', 'id' => $this->dish->id]);
        $this->assertTrue($ranOut());
        // The reason of an entry can be changed while it stands
        $this->stop(['type' => 'product', 'id' => $this->dish->id, 'reason' => 'Oshpaz kelmadi']);
        $this->assertFalse($ranOut());
        $this->stop(['type' => 'product', 'id' => $this->dish->id, 'reason' => 'Guruch tugadi']);
        $this->assertTrue($ranOut());
        $this->assertSame(1, StopListPeriod::query()->count());
        $this->deleteJson("/api/v1/owner/stop-list/{$id}")->assertOk();

        foreach ([
            'Tugadi' => true, "Go'sht qolmadi" => true, 'Закончилось мясо' => true, 'Нет в наличии' => true, 'sold out' => true,
            'Pech buzildi' => false, "Sifati yomon" => false, 'Muddati tugagan' => false, 'Сломалась печь' => false, 'Срок годности закончился' => false,
        ] as $reason => $expected) {
            $id = $this->stop(['type' => 'ingredient', 'id' => $this->chicken->id, 'reason' => $reason]);
            $this->assertSame($expected, $ranOut(), $reason);
            $this->deleteJson("/api/v1/owner/stop-list/{$id}")->assertOk();
        }
    }

    public function test_a_time_whose_entry_is_gone_is_ended_by_the_next_sweep(): void
    {
        $id = $this->stop(['type' => 'product', 'id' => $this->dish->id]);
        $this->stop(['type' => 'ingredient', 'id' => $this->chicken->id]);
        // Gone without a word: a cascade of the database, or an end that could not be written
        DB::table('stop_list_entries')->where('id', $id)->delete();
        $this->assertSame([['09:00', null, null], ['09:00', null, null]], $this->periods());

        $this->travel(1)->hours();
        $this->assertSame(0, app(StopListService::class)->expire());
        $this->assertSame([['09:00', null, '10:00'], ['09:00', null, null]], $this->periods());
    }

    public function test_a_stopped_ingredient_keeps_the_dishes_it_closed_also_when_it_is_deleted(): void
    {
        $this->stop(['type' => 'ingredient', 'id' => $this->chicken->id]);
        $this->assertSame([(int) $this->dish->id], StopListPeriod::query()->firstOrFail()->product_ids);

        $soup = $this->brandDish(null, "Sho'rva", '25000')[0];
        $this->actingAs($this->owner, 'sanctum')->putJson("/api/v1/owner/ingredients/{$this->chicken->id}/products", ['links' => [
            ['product_id' => $this->dish->id, 'is_critical' => true], ['product_id' => $soup->id, 'is_critical' => true],
        ]])->assertOk();
        $both = [(int) $this->dish->id, (int) $soup->id];
        $this->assertEqualsCanonicalizing($both, StopListPeriod::query()->firstOrFail()->product_ids);

        $this->travelTo(now()->setTime(14, 0));
        $this->actingAs($this->owner, 'sanctum')->deleteJson("/api/v1/owner/ingredients/{$this->chicken->id}")->assertOk();
        $this->assertSame(0, StopListEntry::query()->count());
        $this->assertSame([['09:00', null, '14:00']], $this->periods());
        $this->assertEqualsCanonicalizing($both, StopListPeriod::query()->firstOrFail()->product_ids);
    }

    // M4: drops a table: as the schema owner when the roles are split
    #[\Tests\Concerns\AsSchemaOwner]
    public function test_a_history_that_cannot_be_written_stops_nothing(): void
    {
        Schema::drop('stop_list_history');

        $id = $this->stop(['type' => 'product', 'id' => $this->dish->id, 'until' => now()->addHour()->toIso8601String()]);
        $this->stop(['type' => 'product', 'id' => $this->dish->id]);
        $this->deleteJson("/api/v1/owner/stop-list/{$id}")->assertOk();
        $this->stop(['type' => 'ingredient', 'id' => $this->chicken->id, 'until' => now()->addHour()->toIso8601String()]);
        $this->travel(2)->hours();
        $this->assertSame(1, app(StopListService::class)->expire());
        $this->assertSame(0, StopListEntry::query()->count());
    }

    public function test_a_branch_without_orders_is_deleted_with_its_history(): void
    {
        $doomed = \App\Models\Branch::create(['store_id' => $this->store->id, 'name' => 'Yopiladigan', 'status' => 'active', 'is_active' => true]);
        app(StopListService::class)->add($doomed, \App\Enums\StopListSubject::PRODUCT, $this->dish, null, null, $this->owner);
        $this->assertSame(1, StopListPeriod::query()->count());

        $this->assertNull(app(BranchService::class)->delete($doomed));
        $this->assertSame(0, StopListPeriod::query()->count());
    }

    public function test_old_times_are_pruned_and_what_is_still_stopped_stays(): void
    {
        $id = $this->stop(['type' => 'product', 'id' => $this->dish->id]);
        $this->deleteJson("/api/v1/owner/stop-list/{$id}")->assertOk();
        $this->stop(['type' => 'ingredient', 'id' => $this->chicken->id]);

        $this->travel(399)->days();
        $this->artisan('model:prune', ['--model' => [StopListPeriod::class]])->assertSuccessful();
        $this->assertSame(2, StopListPeriod::query()->count());
        $this->travel(2)->days();
        $this->artisan('model:prune', ['--model' => [StopListPeriod::class]])->assertSuccessful();
        $this->assertSame(['ingredient'], StopListPeriod::query()->pluck('subject_type')->map->value->all());
    }

    public function test_the_migration_copies_what_is_stopped_now_with_its_time(): void
    {
        $this->stop(['type' => 'product', 'id' => $this->dish->id]);
        $this->travel(1)->hours();
        $this->stop(['type' => 'ingredient', 'id' => $this->chicken->id, 'until' => now()->addHour()->toIso8601String()]);
        $this->stop(['type' => 'variant', 'id' => $this->dish->variants()->firstOrFail()->id, 'reason' => 'Oshpaz kelmadi']);
        StopListPeriod::query()->delete();

        // Twice: run again, it copies nothing a second time
        $migration = require database_path('migrations/2027_01_22_100100_create_stop_list_history_table.php');
        $migration->up();
        $migration->up();

        $this->assertSame([['09:00', null, null], ['10:00', '11:00', null], ['10:00', null, null]], $this->periods());
        $this->assertSame([[null, true], [[(int) $this->dish->id], true], [null, false]], StopListPeriod::query()->orderBy('id')->get()->map(fn (StopListPeriod $row) => [$row->product_ids, $row->ran_out])->all());
        $this->travelTo(now()->setTime(12, 0));
        app(StopListService::class)->expire();
        $this->assertSame([['09:00', null, null], ['10:00', '11:00', '11:00'], ['10:00', null, null]], $this->periods(), 'a copied time ends like any other');
    }

    /** A write that goes round the model would leave no history: the model's events are the only writer. */
    public function test_nothing_writes_the_stop_list_past_its_model(): void
    {
        $past = [];
        foreach (File::allFiles(app_path()) as $file) {
            $code = $file->getContents();
            if (preg_match("/table\\('stop_list_entries'|(update|insert into|delete from) stop_list_entries/i", $code) === 1
                || (preg_match('/StopListEntry::[^;]*->(delete|update|insert|upsert)\\(/', $code) === 1 && $file->getFilename() !== 'StopListService.php')) {
                $past[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $past);
    }
}
