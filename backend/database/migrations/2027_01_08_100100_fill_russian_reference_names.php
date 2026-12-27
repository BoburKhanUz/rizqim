<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Gives the rows of a live database their Russian names (database/data/reference_names_ru.php). Only a row that
     * still has the seeded name and no Russian one is written: what an admin renamed or filled in stays as it is.
     */
    public function up(): void
    {
        foreach (require database_path('data/reference_names_ru.php') as $regionName => $region) {
            DB::table('regions')->where('name_uz', $regionName)->whereNull('name_ru')->update(['name_ru' => $region['name_ru']]);

            $regionIds = DB::table('regions')->where('name_uz', $regionName)->pluck('id')->all();
            foreach (array_filter($region['districts']) as $districtName => $russian) {
                DB::table('districts')->whereIn('region_id', $regionIds)->where('name_uz', $districtName)->whereNull('name_ru')->update(['name_ru' => $russian]);
            }
        }
    }

    public function down(): void {}
};
