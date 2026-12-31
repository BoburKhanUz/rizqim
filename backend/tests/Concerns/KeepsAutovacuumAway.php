<?php

namespace Tests\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * The migrations of payments and stores wait half a second for a table at most, and PostgreSQL's autovacuum (it comes
 * for the thousands of rows a test committed and removed) gives a table up only after a whole second. These statements
 * wait as long as it takes and send it away: until the test's transaction ends, or, without one, until it is let back.
 */
trait KeepsAutovacuumAway
{
    protected function keepAutovacuumAway(): void
    {
        $this->autovacuum('SET (autovacuum_enabled = false)');
    }

    protected function letAutovacuumBack(): void
    {
        $this->autovacuum('RESET (autovacuum_enabled)');
    }

    private function autovacuum(string $how): void
    {
        // Only the tables' owner may (the tests that run as the application role change no table)
        if (DB::getDriverName() !== 'pgsql' || !DB::selectOne("SELECT pg_has_role(relowner, 'USAGE') AS mine FROM pg_class WHERE oid = 'payments'::regclass")->mine) {
            return;
        }
        foreach (['payments', 'stores'] as $table) {
            DB::statement("ALTER TABLE {$table} {$how}");
        }
    }
}
