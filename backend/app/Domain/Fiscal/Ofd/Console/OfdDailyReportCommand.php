<?php

namespace App\Domain\Fiscal\Ofd\Console;

use App\Domain\Fiscal\Ofd\OfdDailyReportSender;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Wave F: sends the OFD daily report (DReportInfo) of every VFM of the configured environment. Scheduled hourly at
 * minute 20, Tashkent time: the 00:20 run sends the day that just ended, the later runs send again what was not
 * accepted (and a day whose figures changed since). Days without receipts send nothing; an accepted day is not sent
 * twice.
 *
 * Does nothing while OFD_MARKETPLACE_ENABLED or OFD_MARKETPLACE_DAILY_REPORT is off, unless --force (which also
 * sends a day that used up its automatic attempts).
 */
class OfdDailyReportCommand extends Command
{
    protected $signature = 'ofd:daily-report
        {--date= : one day, YYYY-MM-DD in Tashkent time (default: the last days that have ended)}
        {--force : send although the switch is off or the automatic attempts are used up}';

    protected $description = 'OFD marketplace: send the daily report (DReportInfo) of each VFM';

    public function handle(OfdDailyReportSender $reports): int
    {
        $force = (bool) $this->option('force');
        if (!$force && !OfdDailyReportSender::enabled()) {
            $this->line("OFD kunlik hisoboti o'chiq (OFD_MARKETPLACE_ENABLED / OFD_MARKETPLACE_DAILY_REPORT): hech narsa yuborilmadi.");

            return self::SUCCESS;
        }

        try {
            $date = trim((string) $this->option('date'));
            $results = $date !== '' ? $reports->sendDay($date, $force) : $reports->run($force);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if ($results === []) {
            $this->line("Yuboriladigan hisobot yo'q (cheklar bo'lmagan).");

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($results as $result) {
            $line = "{$result['date']} VFM {$result['terminal_id']}: {$result['outcome']}" . ($result['detail'] !== null ? " — {$result['detail']}" : '');
            if (in_array($result['outcome'], ['accepted', 'unchanged', 'empty'], true)) {
                $this->info($line);
            } else {
                $failed = true;
                $this->warn($line);
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
