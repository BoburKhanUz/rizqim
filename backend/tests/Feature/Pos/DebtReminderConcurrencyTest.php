<?php

namespace Tests\Feature\Pos;

use App\Domain\Pos\Accounts\DebtReminderService;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\CustomerAccount;
use App\Models\IdempotencyKey;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Wave U-1 under real concurrency (forked processes, each with its own connection, as PosBookingConcurrencyTest):
 * several managers pressing "Eslatma yuborish" for one debtor at the same moment send one message, and a store one
 * short of the day's cap sends exactly one more. Fixtures are committed and removed in tearDown.
 */
class DebtReminderConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use DebtReminderFixtures;
    use \Tests\Feature\AuditLogCleanup;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpReminders();
        $this->dir = sys_get_temp_dir() . '/rizqim-reminders-' . uniqid();
        mkdir($this->dir);
        $this->bot->file = $this->dir . '/sent';
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        if (isset($this->store)) {
            $storeIds = [$this->store->id, $this->foreignStore->id];
            $userIds = User::whereIn('store_id', $storeIds)->pluck('id')->push($this->customer->id)->all();

            IdempotencyKey::where('actor_type', 'user')->whereIn('actor_id', $userIds)->delete();
            $categoryId = $this->product->category_id;
            $this->purgeStores($storeIds, $userIds);
            Category::whereKey($categoryId)->forceDelete();
        }

        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    public function test_presses_racing_for_one_debtor_send_one_message(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer('5551');
        $accountId = (int) CustomerAccount::where('uuid', $uuid)->value('id');

        // Each press is its own (a key of its own): only the cooldown claim stands between them
        $results = $this->race(4, fn (int $i) => $this->remind($uuid, $i % 2 === 0 ? $this->manager : $this->owner, "race-{$i}"),
            fn () => CustomerAccount::whereKey($accountId)->lockForUpdate()->first());

        sort($results);
        $this->assertSame(['200', '422 reminder_cooldown', '422 reminder_cooldown', '422 reminder_cooldown'], $results);
        $this->assertSame(["5551\n"], file($this->bot->file));
        $this->assertSame(1, AuditLog::where('store_id', $this->store->id)->where('action', DebtReminderService::AUDIT_ACTION)->count());
        $this->assertNotNull(CustomerAccount::whereKey($accountId)->value('last_reminded_at'));
    }

    public function test_the_same_key_sent_twice_at_once_sends_one_message_and_both_get_the_answer(): void
    {
        $this->switchOn();
        $uuid = $this->debtor();
        $this->botCustomer('5551');
        $accountId = (int) CustomerAccount::where('uuid', $uuid)->value('id');

        $results = $this->race(2, fn (int $i) => $this->remind($uuid, $this->manager, 'same-key'),
            fn () => CustomerAccount::whereKey($accountId)->lockForUpdate()->first());

        $this->assertSame(['200', '200'], $results);
        $this->assertSame(["5551\n"], file($this->bot->file));
        $this->assertSame(1, AuditLog::where('store_id', $this->store->id)->where('action', DebtReminderService::AUDIT_ACTION)->count());
    }

    public function test_different_debtors_racing_for_the_last_place_of_the_day_send_one(): void
    {
        $this->switchOn();
        collect(range(1, DebtReminderService::DAILY_LIMIT - 1))->each(fn () => AuditLog::forceCreate([
            'store_id' => $this->store->id, 'action' => DebtReminderService::AUDIT_ACTION, 'created_at' => now(),
        ]));
        $uuids = [];
        foreach (range(0, 2) as $i) {
            $uuids[$i] = $this->debtor('20000', ['phone' => "+99890111220{$i}"]);
            $this->botCustomer("560{$i}", "+99890111220{$i}");
        }

        $at = microtime(true) + 0.4;
        $results = $this->race(3, function (int $i) use ($uuids, $at) {
            time_sleep_until(max($at, microtime(true) + 0.001));

            return $this->remind($uuids[$i], $this->manager, "cap-{$i}");
        }, fn () => null);

        sort($results);
        $this->assertSame(['200', '422 reminder_daily_limit', '422 reminder_daily_limit'], $results);
        $this->assertCount(1, file($this->bot->file));
        $this->assertSame(DebtReminderService::DAILY_LIMIT, AuditLog::where('store_id', $this->store->id)->where('action', DebtReminderService::AUDIT_ACTION)->count());
        $this->assertSame(1, CustomerAccount::where('store_id', $this->store->id)->whereNotNull('last_reminded_at')->count());
    }

    /**
     * Forks `$count` children that each make the request `$work` returns on a connection of their own once the parent
     * lets go of the row `$hold` locked; returns each one's status (with the refusal's reason).
     *
     * @param  callable(int): \Illuminate\Testing\TestResponse  $work
     * @param  callable(): mixed  $hold
     * @return list<string>
     */
    private function race(int $count, callable $work, callable $hold): array
    {
        $pids = [];
        DB::beginTransaction();
        $hold();

        for ($i = 0; $i < $count; $i++) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');

            if ($pid === 0) {
                static $inherited = [];
                try {
                    $inherited[] = DB::connection()->getPdo();
                    DB::purge();
                    $this->app['auth']->forgetGuards();
                    $response = $work($i);
                    $result = trim($response->getStatusCode() . ' ' . ($response->getStatusCode() === 200 ? '' : (string) $response->json('data.reason')));
                } catch (\Throwable $e) {
                    $result = 'error: ' . $e->getMessage();
                }
                file_put_contents("{$this->dir}/result-{$i}", $result);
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

        $results = array_map(fn (int $i) => (string) @file_get_contents("{$this->dir}/result-{$i}"), range(0, $count - 1));
        array_map('unlink', glob("{$this->dir}/result-*") ?: []);

        return $results;
    }
}
