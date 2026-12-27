<?php

namespace App\Console\Commands;

use App\Domain\Partner\Alerts\AlertAudience;
use App\Domain\Partner\Alerts\Jobs\SendAlertTest;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Phase 8, H0-T (docs/PHASE8_PLAN.md 4.8): the field test: test alarms to one phone at moments its holder cannot guess,
 * each 2 to 7 minutes after the last. Queued at once, so the command ends right away; the phone keeps its own record of
 * what arrived when (no row is written here). Run by the owner of the phone's test, never on a schedule.
 */
class AlertsFieldTestCommand extends Command
{
    private const MIN_GAP_S = 120;

    private const MAX_GAP_S = 420;

    private const MAX_COUNT = 200;

    protected $signature = 'alerts:field-test {device_uuid : The phone (devices.uuid)} {--count=20 : How many alarms}';

    protected $description = 'Send test alarms to one phone of the partner app at random moments (field test)';

    public function handle(): int
    {
        $count = (int) $this->option('count');
        $uuid = (string) $this->argument('device_uuid');
        if ($count < 1 || $count > self::MAX_COUNT) {
            $this->error('--count: 1 to ' . self::MAX_COUNT . '.');

            return self::INVALID;
        }
        $phone = Str::isUuid($uuid) ? AlertAudience::phones()->where('uuid', $uuid)->first() : null;
        if ($phone === null) {
            $this->error('No active phone of the partner app with a push token has this uuid.');

            return self::FAILURE;
        }

        $at = now();
        for ($i = 0; $i < $count; $i++) {
            $at = $at->copy()->addSeconds(random_int(self::MIN_GAP_S, self::MAX_GAP_S));
            SendAlertTest::dispatch((int) $phone->id, (int) $phone->user_id)->delay($at);
        }
        $this->info("{$count} test alarms queued; the last at {$at->toIso8601String()}.");

        return self::SUCCESS;
    }
}
