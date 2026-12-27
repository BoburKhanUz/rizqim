<?php

use App\Domain\AreaDemand\PlaceNames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Review of wave X7 (privacy): area_demand_requests.region / district kept the text the Mini App sent, which for an
     * address typed by hand could be a street and a house. From now on only names of the regions / districts reference
     * data are stored (App\Domain\AreaDemand\PlaceNames). The rows stored before are brought to the same rule here:
     * a name that means a reference row becomes that row's name, anything else becomes NULL. Open and closed rows
     * alike (a closed one is deleted after 90 days anyway); nothing else of a row changes.
     *
     * One statement per distinct pair of names, a few hundred at most.
     */
    public function up(): void
    {
        if (!Schema::hasTable('area_demand_requests')) {
            return;
        }

        $pairs = DB::table('area_demand_requests')
            ->where(fn ($query) => $query->whereNotNull('region')->orWhereNotNull('district'))
            ->distinct()
            ->get(['region', 'district']);

        foreach ($pairs as $pair) {
            $kept = PlaceNames::canonical($pair->region, $pair->district);
            if ($kept['region'] === $pair->region && $kept['district'] === $pair->district) {
                continue;
            }

            DB::table('area_demand_requests')
                ->where(fn ($query) => $pair->region === null ? $query->whereNull('region') : $query->where('region', $pair->region))
                ->where(fn ($query) => $pair->district === null ? $query->whereNull('district') : $query->where('district', $pair->district))
                ->update(['region' => $kept['region'], 'district' => $kept['district']]);
        }
    }

    /**
     * The dropped text is gone on purpose: there is nothing to bring back.
     */
    public function down(): void {}
};
