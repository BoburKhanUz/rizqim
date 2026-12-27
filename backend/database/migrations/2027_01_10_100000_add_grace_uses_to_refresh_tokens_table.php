<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A phone app may repeat a spent refresh token several times while the pair issued for it was never used
 * (TokenService::unclaimedSuccessor): grace_uses counts the repeats, grace_used_at (2026_10_23_300100) stays the time
 * of the last one. A constant default: no rewrite of the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->unsignedSmallInteger('grace_uses')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->dropColumn('grace_uses');
        });
    }
};
