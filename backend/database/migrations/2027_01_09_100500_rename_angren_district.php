<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const OLD = 'Angiren shahri';

    private const NEW = 'Angren shahri';

    /**
     * The town was seeded as "Angiren shahri". Only a row that still has that spelling is renamed (branches and
     * addresses keep pointing at it), and not when its region already has the right one. Area demand requests keep a
     * district by name, so theirs follow. Running it again changes nothing.
     */
    public function up(): void
    {
        foreach (DB::table('districts')->where('name_uz', self::OLD)->get(['id', 'region_id']) as $row) {
            if (DB::table('districts')->where('region_id', $row->region_id)->where('name_uz', self::NEW)->exists()) {
                continue;
            }

            DB::table('districts')->where('id', $row->id)->update(['name_uz' => self::NEW]);
            DB::table('districts')->where('id', $row->id)->whereNull('name_ru')->update(['name_ru' => 'Ангрен']);
            DB::table('area_demand_requests')->where('district', self::OLD)->update(['district' => self::NEW]);
        }
    }

    public function down(): void {}
};
