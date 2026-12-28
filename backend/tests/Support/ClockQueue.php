<?php

namespace Tests\Support;

use Illuminate\Contracts\Queue\Job as JobContract;
use Illuminate\Contracts\Queue\Queue as QueueContract;
use Illuminate\Queue\Jobs\Job;
use Illuminate\Queue\Queue;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * A queue with real delays on the test's own clock: a job waits, serialized, until its time, and run() takes the due
 * ones in the order a Redis worker would, moving Carbon's clock to each. So a late, an early, a lost and a refused job
 * can be told apart, which the sync queue (everything at once, whatever its delay) cannot. One worker, in this process.
 *
 * ClockQueue::install() makes it the default connection of the test.
 */
final class ClockQueue extends Queue implements QueueContract
{
    /** @var array<int, array{at: int, payload: string, queue: string, attempts: int}> in the order they came */
    private array $jobs = [];

    private int $last = 0;

    /** The next pushes fail, as with Redis gone ($acceptThenDie: after that many more); how often it was asked meanwhile */
    public bool $down = false;

    public ?int $acceptThenDie = null;

    /** Every job runs this many seconds after its time: a worker that is always behind */
    public int $lag = 0;

    public int $refused = 0;

    /** @var list<string> class names in the order they were pushed */
    public array $pushed = [];

    /** @var list<Throwable> */
    public array $failures = [];

    /** @var (callable(string): bool)|null jobs (class name) that are lost instead of kept */
    public $lose = null;

    public static function install(): self
    {
        $queue = new self;
        config(['queue.connections.clock' => ['driver' => 'clock'], 'queue.default' => 'clock']);
        app('queue')->addConnector('clock', fn () => new class($queue)
        {
            public function __construct(private readonly ClockQueue $queue) {}

            /** @param array<string, mixed> $config */
            public function connect(array $config): ClockQueue
            {
                return $this->queue;
            }
        });

        return $queue;
    }

    /**
     * Runs what is due up to $until, each job at its own time; a job that is overdue already, now: the clock never goes
     * back. $busyUntil: the worker is stuck until then, so everything due before runs late, in its order.
     */
    public function run(Carbon $until, ?Carbon $busyUntil = null): void
    {
        if ($busyUntil !== null && $busyUntil->isAfter(now())) {
            Carbon::setTestNow($busyUntil);
        }
        while (($id = $this->next($until)) !== null) {
            $job = $this->jobs[$id];
            unset($this->jobs[$id]);
            if ($job['at'] + $this->lag > now()->getTimestamp()) {
                Carbon::setTestNow(Carbon::createFromTimestampUTC($job['at'] + $this->lag));
            }
            $this->fire($job);
        }
        if ($until->isAfter(now())) {
            Carbon::setTestNow($until);
        }
    }

    /** The worker takes the first waiting job of $class now, whatever its time (its clock may run ahead of the writer's). */
    public function runNow(string $class): void
    {
        foreach ($this->jobs as $id => $job) {
            if ($this->classOf($job['payload']) === $class) {
                unset($this->jobs[$id]);
                $this->fire($job);

                return;
            }
        }
        throw new RuntimeException("No {$class} is waiting.");
    }

    /**
     * @return list<array{0: string, 1: int}> class name and the seconds until it is due, by time
     */
    public function waiting(): array
    {
        $jobs = $this->jobs;
        uasort($jobs, fn (array $a, array $b) => $a['at'] <=> $b['at']);

        return array_values(array_map(fn (array $job) => [class_basename($this->classOf($job['payload'])), $job['at'] - now()->getTimestamp()], $jobs));
    }

    public function forget(): void
    {
        $this->jobs = [];
    }

    private function next(Carbon $until): ?int
    {
        $next = null;
        foreach ($this->jobs as $id => $job) {
            if ($job['at'] + $this->lag <= $until->getTimestamp() && ($next === null || $job['at'] < $this->jobs[$next]['at'])) {
                $next = $id;
            }
        }

        return $next;
    }

    /**
     * @param  array{at: int, payload: string, queue: string, attempts: int}  $job
     */
    private function fire(array $job): void
    {
        $taken = new class($this->container, $this, $job) extends Job implements JobContract
        {
            /** @param array{at: int, payload: string, queue: string, attempts: int} $record */
            public function __construct($container, private readonly ClockQueue $clock, private readonly array $record)
            {
                $this->container = $container;
                $this->connectionName = 'clock';
                $this->queue = $record['queue'];
            }

            public function getJobId(): string
            {
                return (string) $this->uuid();
            }

            public function getRawBody(): string
            {
                return $this->record['payload'];
            }

            public function attempts(): int
            {
                return $this->record['attempts'] + 1;
            }

            public function release($delay = 0): void
            {
                parent::release($delay);
                $this->clock->keep($this->record['payload'], $this->queue, now()->getTimestamp() + (int) $delay, $this->attempts());
            }
        };
        try {
            $taken->fire();
        } catch (Throwable $e) {
            $this->failures[] = $e;
            $taken->fail($e);
        }
    }

    private function classOf(string $payload): string
    {
        return (string) json_decode($payload, true)['data']['commandName'];
    }

    public function keep(string $payload, string $queue, int $at, int $attempts = 0): string
    {
        if ($this->acceptThenDie !== null && $this->acceptThenDie-- <= 0) {
            $this->down = true;
            $this->acceptThenDie = null;
        }
        if ($this->down) {
            $this->refused++;
            throw new RuntimeException('Connection refused');
        }
        $this->pushed[] = $this->classOf($payload);
        if ($this->lose === null || !($this->lose)($this->classOf($payload))) {
            $this->jobs[++$this->last] = ['at' => $at, 'payload' => $payload, 'queue' => $queue, 'attempts' => $attempts];
        }

        return (string) $this->last;
    }

    public function push($job, $data = '', $queue = null)
    {
        return $this->later(0, $job, $data, $queue);
    }

    public function later($delay, $job, $data = '', $queue = null)
    {
        $queue ??= 'default';

        return $this->enqueueUsing($job, $this->createPayload($job, $queue, $data), $queue, $delay,
            fn ($payload, $queue, $delay) => $this->keep($payload, $queue, $this->availableAt($delay)));
    }

    public function pushRaw($payload, $queue = null, array $options = [])
    {
        return $this->keep($payload, $queue ?? 'default', now()->getTimestamp());
    }

    public function size($queue = null): int
    {
        return count($this->jobs);
    }

    public function pendingSize($queue = null): int
    {
        return $this->size($queue);
    }

    public function delayedSize($queue = null): int
    {
        return count(array_filter($this->jobs, fn (array $job) => $job['at'] > now()->getTimestamp()));
    }

    public function reservedSize($queue = null): int
    {
        return 0;
    }

    public function creationTimeOfOldestPendingJob($queue = null): ?int
    {
        return null;
    }

    public function pop($queue = null)
    {
        throw new RuntimeException('run() takes the jobs.');
    }
}
