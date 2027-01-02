<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * These four moments of an application were written as the clock of Tashkent shows, and read as UTC like every other: five hours late. Every
 * one of them was (App\Services\Admin\Stores\ApplicationPipeline alone wrote them), so all go back; `updated_at` stays. To be deployed
 * together with the code that writes UTC: what the old code writes after this stays five hours late.
 */
return new class extends Migration
{
    private const COLUMNS = ['stage_changed_at', 'converted_at', 'activated_at', 'rejected_at'];

    public function up(): void
    {
        $this->shift('-');
    }

    public function down(): void
    {
        $this->shift('+');
    }

    /** A column that is null stays null. In one statement, in the migration's transaction: all of them or none. */
    private function shift(string $sign): void
    {
        DB::table('store_applications')->update(array_combine(self::COLUMNS, array_map(fn (string $column) => DB::raw("{$column} {$sign} interval '5 hours'"), self::COLUMNS)));
    }
};
