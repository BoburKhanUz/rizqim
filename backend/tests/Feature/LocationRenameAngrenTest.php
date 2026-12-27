<?php

namespace Tests\Feature;

use App\Domain\AreaDemand\PlaceNames;
use App\Models\District;
use App\Models\Region;
use App\Models\User;
use Database\Seeders\LocationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * The town was seeded as "Angiren shahri"; it is Angren.
 */
class LocationRenameAngrenTest extends TestCase
{
    use RefreshDatabase;

    private const MIGRATION = 'migrations/2027_01_09_100500_rename_angren_district.php';

    public function test_the_seeder_gives_the_right_spelling_with_its_russian_name(): void
    {
        $this->seed(LocationSeeder::class);

        $this->assertSame('Ангрен', District::where('name_uz', 'Angren shahri')->sole()->name_ru);
        $this->assertFalse(District::where('name_uz', 'Angiren shahri')->exists());
    }

    public function test_the_migration_renames_the_old_row_in_place_and_may_run_twice(): void
    {
        $region = Region::create(['name_uz' => 'Toshkent viloyati']);
        $district = District::create(['region_id' => $region->id, 'name_uz' => 'Angiren shahri', 'is_active' => true]);
        DB::table('area_demand_requests')->insert($this->demand('Angiren shahri'));

        $migration = require database_path(self::MIGRATION);
        $migration->up();
        $migration->up();

        $row = $district->fresh();
        $this->assertSame('Angren shahri', $row->name_uz);
        $this->assertSame('Ангрен', $row->name_ru);
        $this->assertTrue($row->is_active);
        $this->assertSame(1, District::count());
        $this->assertSame(['Angren shahri'], DB::table('area_demand_requests')->pluck('district')->all());
    }

    public function test_the_migration_leaves_alone_what_an_admin_already_changed(): void
    {
        $region = Region::create(['name_uz' => 'Toshkent viloyati']);
        $renamed = District::create(['region_id' => $region->id, 'name_uz' => 'Angren', 'name_ru' => 'Своё название']);

        (require database_path(self::MIGRATION))->up();

        $this->assertSame('Angren', $renamed->fresh()->name_uz);
        $this->assertSame('Своё название', $renamed->fresh()->name_ru);
        $this->assertSame(1, District::count());

        // Both spellings in the list: nothing is renamed, so the region never holds two rows of one name
        $correct = District::create(['region_id' => $region->id, 'name_uz' => 'Angren shahri']);
        $old = District::create(['region_id' => $region->id, 'name_uz' => 'Angiren shahri']);

        (require database_path(self::MIGRATION))->up();

        $this->assertSame('Angiren shahri', $old->fresh()->name_uz);
        $this->assertSame('Angren shahri', $correct->fresh()->name_uz);
    }

    public function test_the_old_spelling_still_means_the_town(): void
    {
        $this->seed(LocationSeeder::class);

        foreach (['Angiren shahri', 'Angiren', 'Angren', 'Angren shahri', 'город Ангрен'] as $spelling) {
            $this->assertSame(['region' => 'Toshkent viloyati', 'district' => 'Angren shahri'], PlaceNames::canonical(null, $spelling), $spelling);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function demand(string $district): array
    {
        $user = User::create(['name' => 'Customer', 'phone' => '+998901234567', 'password' => bcrypt('password')]);

        return [
            'user_id' => $user->id, 'lat' => '41.017', 'lng' => '70.144', 'region' => 'Toshkent viloyati', 'district' => $district,
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ];
    }
}
