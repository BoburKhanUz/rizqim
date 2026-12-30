<?php

namespace Tests\Feature\Fleet;

use App\Domain\Fleet\Models\FleetEntry;
use App\Domain\Fleet\Models\FleetPayout;
use App\Domain\Fleet\Models\FleetPayoutEntry;
use App\Domain\Fleet\Models\FleetPayoutList;
use App\Domain\Fleet\Payouts\FleetPayouts;
use App\Models\User;
use App\Services\Finance\Payouts\PayoutException;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Two people at the same moment, each on a connection of their own (forked processes): one list, one decision, one payment. */
class FleetPayoutConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;

    private const TABLES = ['fleet_payout_entries', 'fleet_payouts', 'fleet_payout_lists', 'fleet_entries'];

    private string $dir;

    /** @var list<User> */
    private array $people = [];

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        config(['fleet.enabled' => true]);
        foreach (range(1, 4) as $i) {
            $this->people[] = User::create(['name' => "Odam {$i}", 'phone' => "+99890111009{$i}", 'password' => bcrypt('x')]);
        }
        $this->dir = sys_get_temp_dir() . '/rizqim-fleet-payouts-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if ($this->people !== []) {
            foreach (self::TABLES as $table) {
                $this->purgeAsOwner("ALTER TABLE {$table} DISABLE TRIGGER USER");
                DB::table($table)->delete();
                $this->purgeAsOwner("ALTER TABLE {$table} ENABLE TRIGGER USER");
            }
            User::query()->whereIn('id', array_column($this->people, 'id'))->forceDelete();
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function earn(User $courier, int $rows): void
    {
        static $op = 0;
        for ($i = 0; $i < $rows; $i++) {
            $entry = new FleetEntry(['op_id' => 'race:' . getmypid() . ':' . ++$op, 'courier_id' => $courier->id, 'type' => FleetEntry::DELIVERY, 'amount' => '100.01']);
            $entry->created_at = Carbon::now()->subWeek();
            $entry->save();
        }
    }

    /**
     * Each in a process of its own, all let go at the same moment; $hold is locked by the parent until all have started.
     *
     * @param  list<\Closure(): mixed>  $work
     * @return list<string> sorted: `ok`, or the reason of the refusal
     */
    private function atOnce(array $work, \Closure $hold): array
    {
        $pids = [];
        DB::beginTransaction();
        $hold();
        foreach ($work as $i => $one) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    $one();
                    $said = 'ok';
                } catch (PayoutException $e) {
                    $said = $e->reason;
                } catch (\Throwable $e) {
                    $said = (string) $e;
                }
                file_put_contents("{$this->dir}/{$i}", $said);
                DB::disconnect();
                posix_kill(getmypid(), SIGKILL);
                exit(0);
            }
            $pids[] = $pid;
        }
        usleep(700_000);
        DB::commit();
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        $said = array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/{$i}"), array_keys($work));
        sort($said);

        return $said;
    }

    public function test_two_at_once(): void
    {
        [$ali, $vali, $one, $two] = $this->people;
        $service = app(FleetPayouts::class);
        $this->earn($ali, 7);
        $this->earn($vali, 3);

        // Two lists of one week
        $gate = fn () => DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['fleet_payout_list']);
        $this->assertSame(['list_exists', 'ok'], $this->atOnce([fn () => $service->make($one), fn () => $service->make($two)], $gate));
        $list = FleetPayoutList::query()->sole();
        $this->assertSame([2, 10, '1000.10'], [FleetPayout::query()->count(), FleetPayoutEntry::query()->count(), Money::sum(...FleetPayout::query()->pluck('amount'))->toString()]);

        // One approves while the other rejects: one of the two, whole
        $row = fn () => FleetPayoutList::query()->whereKey($list->id)->lockForUpdate()->first();
        $other = $list->created_by === $one->id ? $two : $one;
        $maker = $list->created_by === $one->id ? $one : $two;
        $this->assertSame(['list_decided', 'ok'], $this->atOnce([fn () => $service->approve($list->id, $other), fn () => $service->reject($list->id, $maker, 'Xato')], $row));
        if ($list->refresh()->state->value === 'rejected') {
            $this->assertSame(0, FleetPayoutEntry::query()->whereNull('released_at')->count());
            $list = $service->make($maker);
            $service->approve($list->id, $other);
        }
        $this->assertSame(10, FleetPayoutEntry::query()->whereNull('released_at')->count());

        // The same person's approval twice is one
        $this->assertSame(['ok', 'ok'], $this->atOnce([fn () => $service->approve($list->id, $other), fn () => $service->approve($list->id, $other)], fn () => FleetPayoutList::query()->whereKey($list->id)->lockForUpdate()->first()));

        // Paid twice, by two people with two transfers
        $pay = fn (User $by, string $ref) => fn () => $service->pay($list->id, $ali->id, $by, 'card', $ref);
        $this->assertSame(['already_paid', 'ok'], $this->atOnce([$pay($one, '1-1'), $pay($two, '2-2')], fn () => FleetPayoutList::query()->whereKey($list->id)->lockForUpdate()->first()));
        $payout = FleetPayout::query()->where('list_id', $list->id)->where('courier_id', $ali->id)->sole();
        $this->assertContains([$payout->paid_by, $payout->paid_ref], [[$one->id, '1-1'], [$two->id, '2-2']]);
        $this->assertSame(['300.03'], array_map(fn (Money $sum) => $sum->toString(), array_values($service->owed([$ali->id, $vali->id]))));
    }

    /** An earning booked while the list is being made is on it, or free for the next: never lost, never twice. */
    public function test_an_earning_booked_meanwhile(): void
    {
        [$ali, , $one] = $this->people;
        $this->earn($ali, 2);
        $service = app(FleetPayouts::class);
        $gate = fn () => DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['fleet_payout_list']);
        $this->assertSame(['ok', 'ok'], $this->atOnce([fn () => $service->make($one), fn () => $this->earn($ali, 3)], $gate));
        $payout = FleetPayout::query()->sole();
        $linked = FleetEntry::query()->whereIn('id', FleetPayoutEntry::query()->select('entry_id'))->pluck('amount');
        $this->assertSame(Money::sum(...$linked)->toString(), Money::of($payout->amount)->toString());
        $this->assertSame('500.05', Money::sum(...FleetEntry::query()->pluck('amount'))->toString());
    }
}
