<?php

namespace Tests\Feature\Auth\CustomerApp;

use App\Domain\Account\Deletion\AccountDeletionRequest;
use App\Domain\Account\Deletion\AccountEraser;
use App\Domain\Account\Deletion\ErasedAccountMarkers;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 9, the third review, m1, with two real connections (a forked child, as in ReferralConcurrencyTest): the
 * night's job erases an account while its holder signs in to it. The sign-in found the account a moment before; it
 * waits for the eraser's lock, reads the row again and writes nothing to a row that names nobody any more: no
 * phone, no device, no session, and the marker the erasure left is not bound to it. Fixtures are committed (the child
 * must see them) and removed in tearDown.
 */
class ErasedMeanwhileConcurrencyTest extends TestCase
{
    use \Tests\Support\PurgesStores;
    use CustomerAppFlow;

    private string $dir;

    private User $holder;

    private AccountDeletionRequest $request;

    private string $phone;

    protected function setUp(): void
    {
        parent::setUp();

        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }

        $this->artisan('migrate', ['--force' => true]);
        $this->setUpCustomerApp();
        // Not a secret: any non-empty string keys the markers' HMAC in a test
        config(['account_deletion.marker_key' => str_repeat('marker-key-of-a-test-', 2)]);
        $this->phone = '+99894' . random_int(1000000, 9999999);
        $this->dir = sys_get_temp_dir() . '/rizqim-erased-' . uniqid();
        mkdir($this->dir);
        $this->holder = $this->customer($this->phone);
    }

    protected function tearDown(): void
    {
        if (isset($this->holder)) {
            $ids = User::where('phone', $this->phone)->pluck('id')->push($this->holder->id)->unique()->map(fn ($id) => (int) $id)->all();
            DB::table('erased_account_markers')->whereIn('debt_user_id', $ids)->orWhereIn('applied_user_id', $ids)->delete();
            DB::table('keshbek_transfers')->whereIn('from_user_id', $ids)->orWhereIn('to_user_id', $ids)->delete();
            DB::table('account_deletion_requests')->whereIn('user_id', $ids)->delete();
            DB::table('personal_access_tokens')->whereIn('tokenable_id', $ids)->delete();
            DB::table('phone_verifications')->where('phone', $this->phone)->delete();
            DB::table('device_account_links')->whereIn('user_id', $ids)->delete();
            DB::table('sign_in_notices')->whereIn('user_id', $ids)->delete();
            DB::table('refresh_tokens')->whereIn('user_id', $ids)->delete();
            DB::table('devices')->whereIn('user_id', $ids)->delete();
            // The eraser's line names no actor: purgeStores() removes only the lines of the users themselves
            $this->purgeAsOwner('ALTER TABLE audit_logs DISABLE TRIGGER audit_logs_append_only');
            try {
                DB::table('audit_logs')->where('model_type', User::class)->whereIn('model_id', $ids)->delete();
            } finally {
                $this->purgeAsOwner('ALTER TABLE audit_logs ENABLE TRIGGER audit_logs_append_only');
            }
            $this->purgeStores([], $ids);
        }
        if (isset($this->dir) && is_dir($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }

        parent::tearDown();
    }

    /** The account owes keshbek, asked for its deletion, and its day has come */
    private function due(): void
    {
        DB::table('users')->where('id', $this->holder->id)->update(['balance' => '-30000.00', 'deletion_requested_at' => now()->subDays(15)]);
        $this->request = AccountDeletionRequest::create(['user_id' => $this->holder->id, 'via' => AccountDeletionRequest::VIA_APP, 'state' => AccountDeletionRequest::PENDING, 'requested_at' => now()->subDays(15), 'execute_after' => now()->subMinute()]);
    }

    /**
     * The parent holds the account's lock; the child's request gets as far as that lock; the parent erases and commits.
     *
     * @return array{int, array<string, mixed>}
     */
    private function whileItIsErased(callable $request): array
    {
        DB::beginTransaction();
        User::whereKey($this->holder->id)->lockForUpdate()->first();

        $pid = pcntl_fork();
        $this->assertNotSame(-1, $pid, 'fork failed');
        if ($pid === 0) {
            $this->runChild($request);
        }

        usleep(1_200_000);
        $waiting = (int) DB::selectOne("select count(*) as n from pg_stat_activity where datname = current_database() and wait_event_type = 'Lock'")->n;
        $outcome = app(AccountEraser::class)->erase($this->request);
        DB::commit();
        pcntl_waitpid($pid, $status);

        $this->assertGreaterThan(0, $waiting, 'the child did not wait for the lock');
        $this->assertSame(AccountEraser::ERASED, $outcome);

        return [(int) @file_get_contents("{$this->dir}/status"), (array) json_decode((string) @file_get_contents("{$this->dir}/body"), true)];
    }

    private function assertNothingWrittenToTheErasedRow(): void
    {
        $row = DB::table('users')->where('id', $this->holder->id)->first();
        $this->assertNotNull($row->erased_at);
        $this->assertSame([null, null], [$row->phone, $row->phone_verified_at]);
        foreach (['devices', 'refresh_tokens', 'device_account_links', 'sign_in_notices'] as $table) {
            $this->assertSame(0, DB::table($table)->where('user_id', $this->holder->id)->count(), $table);
        }
        $this->assertSame(0, DB::table('personal_access_tokens')->where('tokenable_id', $this->holder->id)->count());
        $this->assertSame(0, DB::table('erased_account_markers')->where('applied_user_id', $this->holder->id)->count(), 'the marker is bound to nobody');
    }

    public function test_mine_answered_while_the_account_is_erased_is_refused_and_writes_nothing(): void
    {
        $claim = $this->verify($this->phone)->assertStatus(202)->json('data.claim_token');
        $this->due();

        [$status, $body] = $this->whileItIsErased(fn () => $this->anonymous('/auth/phone/claim', ['claim_token' => $claim, 'answer' => 'mine']));

        $this->assertSame([410, 'claim_expired'], [$status, $body['data']['reason'] ?? null], json_encode($body));
        $this->assertNothingWrittenToTheErasedRow();
        $marker = DB::table('erased_account_markers')->where('phone_hmac', app(ErasedAccountMarkers::class)->hmac($this->phone))->sole();
        $this->assertSame(['30000.00', $this->holder->id], [(string) $marker->debt, (int) $marker->debt_user_id]);
    }

    public function test_a_known_install_signing_in_while_the_account_is_erased_opens_a_new_account(): void
    {
        $this->signInAsMine($this->phone);
        $code = $this->codeFor($this->phone);
        $this->due();

        [$status, $body] = $this->whileItIsErased(fn () => $this->verify($this->phone, null, $code));

        $this->assertSame([200, true], [$status, $body['data']['is_new_user'] ?? null], json_encode($body));
        $this->assertNotSame($this->holder->id, $body['data']['user']['id']);
        $this->assertNothingWrittenToTheErasedRow();
        // As if the code had come after the erasure: the debt the erased account left is the person's again
        $this->assertSame('-30000.00', (string) DB::table('users')->where('id', $body['data']['user']['id'])->value('balance'));
    }

    public function test_a_marker_is_not_bound_to_an_account_that_is_erased_meanwhile(): void
    {
        $this->due();
        $stale = $this->holder->refresh();
        // Something under the phone to bind: what an account erased earlier left
        DB::table('erased_account_markers')->insert(['phone_hmac' => app(ErasedAccountMarkers::class)->hmac($this->phone), 'cash_ban_until' => now()->addDays(9), 'debt' => '0.00', 'expires_at' => now()->addDays(9), 'created_at' => now(), 'updated_at' => now()]);

        [$status] = $this->whileItIsErased(function () use ($stale) {
            app(ErasedAccountMarkers::class)->applyTo($stale, $this->phone);

            return response()->json([]);
        });

        $this->assertSame(200, $status);
        $this->assertNothingWrittenToTheErasedRow();
        $this->assertSame('-30000.00', (string) DB::table('users')->where('id', $this->holder->id)->value('balance'));
    }

    /** In the child: a connection of its own, the request, its answer in files, and an exit that skips PHPUnit's shutdown */
    private function runChild(callable $request): never
    {
        static $inherited = [];

        try {
            $inherited[] = DB::connection()->getPdo();
            DB::purge();
            $this->app['auth']->forgetGuards();

            $response = $request();
            file_put_contents("{$this->dir}/body", (string) $response->getContent());
            file_put_contents("{$this->dir}/status", (string) $response->getStatusCode());
        } catch (\Throwable $e) {
            file_put_contents("{$this->dir}/body", json_encode(['error' => (string) $e]));
            file_put_contents("{$this->dir}/status", '0');
        }

        DB::disconnect();
        posix_kill(getmypid(), SIGKILL);
        exit(0);
    }
}
