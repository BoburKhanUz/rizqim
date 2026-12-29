<?php

namespace App\Console\Commands;

use App\Support\RedisAway\Recovery;
use Illuminate\Console\Command;

/** After an outage of Redis: forgotten keys, counters and jobs kept in the database go where they belong (App\Support\RedisAway) */
class RedisCatchUpCommand extends Command
{
    protected $signature = 'redis:catch-up {--seconds=45 : How long jobs may be moved}';

    protected $description = "Redis qaytgach, uzilish paytida bazada qolgan ishlarni (o'chirilishi kerak kalitlar, hisoblagichlar, navbat) Redis'ga o'tkazadi";

    public function handle(): int
    {
        $done = Recovery::catchUp(max(1, (int) $this->option('seconds')));
        $this->line($done['away'] ? "Redis hali yo'q; bazada kutayotgan ishlar: " . Recovery::parked() : "Redis ishlayapti; navbatga o'tkazildi: {$done['jobs']}");

        return self::SUCCESS;
    }
}
