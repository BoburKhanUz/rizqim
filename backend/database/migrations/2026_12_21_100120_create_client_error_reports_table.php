<?php

use App\Support\Partitions\PartitionManager;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.3): the stored samples of the apps' error reports (at most
     * client_errors.limits.samples_per_group_hour per group and hour), created partitioned by month of received_at
     * from the start, with a DEFAULT partition and the months of config partitions.tables.client_error_reports made by
     * PartitionManager::ensure(); db:partitions:ensure keeps them coming and db:partitions:archive drops the months
     * past the retention (2 months, no archive copy).
     *
     * A new empty table: plain CREATE INDEX on the parent (cascades to every month, and ATTACH gives new months the
     * same indexes). No foreign keys (the M3 rule for partitioned journals; group_id, user_id, store_id and device_id
     * are plain numbers set by the server). No row-level security: store_id is nullable and no store reads this table
     * (TenantRlsInventoryTest NOT_UNDER_RLS, MIXED). Touches no cache or Redis.
     *
     * Nothing here holds an IP address or a User-Agent; path, stack and context are scrubbed before the INSERT
     * (App\Domain\ClientErrors\ClientErrorScrubber) and capped by the CHECKs below. The scrubber keeps a context
     * under 1 KB as jsonb writes it (ClientErrorScrubber::storedBytes); the CHECK is a backstop at twice that.
     */
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement(<<<'SQL'
            CREATE TABLE client_error_reports (
                id bigserial NOT NULL,
                received_at timestamp(0) without time zone NOT NULL DEFAULT CURRENT_TIMESTAMP,
                group_id bigint NOT NULL,
                release varchar(40) NULL,
                platform varchar(32) NULL,
                path varchar(200) NULL,
                stack text NULL,
                user_id bigint NULL,
                store_id bigint NULL,
                device_id bigint NULL,
                context jsonb NULL,
                CONSTRAINT client_error_reports_pkey PRIMARY KEY (id, received_at),
                CONSTRAINT client_error_reports_stack_size CHECK (stack IS NULL OR octet_length(stack) <= 8192),
                CONSTRAINT client_error_reports_context_size CHECK (context IS NULL OR octet_length(context::text) <= 2048)
            ) PARTITION BY RANGE (received_at)
            SQL);
        DB::statement('CREATE INDEX client_error_reports_received_at_brin ON client_error_reports USING brin (received_at)');
        // A privacy request (ClientErrorErasure): one person's samples. Partial: most samples have no user (terminals,
        // reports without a token). A plain CREATE INDEX: the table is new and empty, and a partitioned parent cannot
        // take CONCURRENTLY
        DB::statement('CREATE INDEX client_error_reports_user_id_index ON client_error_reports (user_id) WHERE user_id IS NOT NULL');
        // A group's newest samples (Monitoring → Ilova xatolari → one group)
        DB::statement('CREATE INDEX client_error_reports_group_id_received_at_index ON client_error_reports (group_id, received_at)');

        app(PartitionManager::class)->ensure('client_error_reports');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Samples only (the retention drops them anyway): the parent with its months, any month left detached by an
        // interrupted archive run, and the catalogue rows of the dropped months (a later up() starts clean)
        app(PartitionManager::class)->dropTable('client_error_reports');
    }
};
