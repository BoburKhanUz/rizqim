<?php

namespace Tests\Feature\RedisAway;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use RuntimeException;

class NotedJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable;

    /** @var list<string> */
    public static array $ran = [];

    public function __construct(public string $name, public bool $fails = false) {}

    public function handle(): void
    {
        self::$ran[] = $this->name . '@' . $this->job?->getQueue() . '#' . $this->attempts();
        if ($this->fails) {
            throw new RuntimeException('no');
        }
    }
}
