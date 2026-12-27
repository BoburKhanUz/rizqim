<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The Russian name of a region or district, so that a place the geocoder names in Russian is still recognised
     * (App\Domain\AreaDemand\PlaceNames and the Mini App). Nullable without a default: no table rewrite.
     */
    public function up(): void
    {
        foreach (['regions', 'districts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('name_ru')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['regions', 'districts'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('name_ru');
            });
        }
    }
};
