<?php

namespace Tests\Feature\Courier;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel;

/**
 * The schedule as `php artisan schedule:run` builds it: once from routes/console.php and once from withSchedule() of
 * bootstrap/app.php. Read off the running test application it depends on the order of the tests: the entries of
 * bootstrap/app.php are added every time a console application starts, so there are none where nothing has called Artisan
 * yet, and two of each in the test RefreshDatabase migrated for (it starts one and throws it away).
 */
trait ScheduleEntries
{
    /** @return list<Event> the entries whose command or name has $needle */
    protected function scheduled(string $needle): array
    {
        $this->app->forgetInstance(Schedule::class);
        \Illuminate\Support\Facades\Schedule::clearResolvedInstance(Schedule::class);
        require base_path('routes/console.php');
        $kernel = $this->app->make(Kernel::class);
        $kernel->setArtisan(null);
        $kernel->all();

        $events = $this->app->make(Schedule::class)->events();
        $this->assertCount(1, array_filter($events, fn (Event $event) => $event->description === 'health-heartbeat'), 'both files, once');

        return array_values(array_filter($events, fn (Event $event) => str_contains($event->command . $event->description, $needle)));
    }
}
