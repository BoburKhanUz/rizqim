<?php

namespace Tests\Feature\StockPhoto;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\Ingredient;
use App\Models\StockImport;
use App\Models\StockReceipt;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\AuditLogCleanup;
use Tests\Support\PurgesStores;
use Tests\TestCase;

/**
 * Two people press "Omborga kirim qilish" at the same moment: forked processes with connections of their own. The fixtures
 * are committed (the children must see them) and removed again in tearDown.
 */
class StockImportConcurrencyTest extends TestCase
{
    use AuditLogCleanup;
    use PurgesStores;
    use StockPhotoFixtures;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        if (!function_exists('pcntl_fork') || DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Needs pcntl and PostgreSQL.');
        }
        $this->artisan('migrate', ['--force' => true]);
        $this->setUpStockPhoto();
        $this->dir = sys_get_temp_dir() . '/rizqim-stock-photo-' . uniqid();
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $category = $this->product->category_id;
            DB::table('features')->where('scope', 'like', '%|' . $this->store->id)->delete();
            $this->purgeStores([$this->store->id], [$this->customer->id]);
            \App\Models\Category::whereKey($category)->forceDelete();
        }
        if (isset($this->dir)) {
            array_map('unlink', glob($this->dir . '/*') ?: []);
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    public function test_two_people_apply_one_import(): void
    {
        // Without the right to see costs the owner's paper is not there for them at all
        $this->grant(UserRole::MANAGER, Permission::COSTS_VIEW);
        $id = $this->import();
        $body = $this->asShown($id);
        $answers = $this->race([$this->owner, $this->manager], fn (User $by) => $this->apply($id, $body, $by), fn () => StockImport::lockForUpdate()->findOrFail($id));

        $this->assertSame([200, 200], array_column($answers, 'status'), json_encode($answers, JSON_THROW_ON_ERROR));
        $already = array_map(fn (array $answer) => $answer['body']['data']['already'], $answers);
        sort($already);
        $this->assertSame([false, true], $already);
        $this->assertSame($answers[0]['body']['data']['receipt_uuid'], $answers[1]['body']['data']['receipt_uuid']);
        $this->assertSame([1, 7], [StockReceipt::where('store_id', $this->store->id)->count(), Ingredient::where('store_id', $this->store->id)->count()]);
        $this->assertSame('15.000000', $this->held($this->goods['meat'])[0]);
    }

    public function test_two_people_apply_one_paper(): void
    {
        $ids = [$this->import(), $this->import($this->invoice(510), $this->manager)];
        $by = [$this->owner, $this->manager];
        $bodies = [$this->asShown($ids[0]), $this->asShown($ids[1], $this->manager)];
        $bodies[1]['lines'] = $bodies[0]['lines'];
        foreach ($bodies[1]['lines'] as $i => &$line) {
            $line['key'] = $this->key($ids[1], $i + 1);
        }
        unset($line);
        $answers = $this->race([0, 1], fn (int $i) => $this->apply($ids[$i], $bodies[$i], $by[$i]), fn () => StockImport::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get());

        $statuses = array_column($answers, 'status');
        sort($statuses);
        $this->assertSame([200, 409], $statuses, json_encode($answers, JSON_THROW_ON_ERROR));
        $late = $answers[0]['status'] === 409 ? 0 : 1;
        $this->assertSame(['same_paper', $answers[1 - $late]['body']['data']['receipt_uuid']], [$answers[$late]['body']['data']['reason'], $answers[$late]['body']['data']['same_as']['uuid']]);
        $this->assertSame(1, StockReceipt::where('store_id', $this->store->id)->count());
    }

    public function test_two_branches_bring_one_new_ingredient(): void
    {
        $ids = [$this->import(), $this->import($this->invoice(510), null, ['branch_id' => $this->otherBranch->id])];
        $bodies = array_map($this->asShown(...), $ids);
        $bodies[1]['paper']['number'] = '419';
        $answers = $this->race([0, 1], fn (int $i) => $this->apply($ids[$i], $bodies[$i]), fn () => StockImport::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get());

        $this->assertSame([200, 200], array_column($answers, 'status'), json_encode($answers, JSON_THROW_ON_ERROR));
        $this->assertSame(1, array_sum(array_map(fn (array $answer) => $answer['body']['data']['created'], $answers)));
        $paste = Ingredient::where('store_id', $this->store->id)->where('name', 'Tomat pastasi')->sole();
        $this->assertSame(['4.800000', '4.800000'], [$this->held($paste)[0], $this->held($paste, $this->otherBranch)[0]]);
    }

    /**
     * @template T
     *
     * @param  list<T>  $actors
     * @param  callable(T): TestResponse  $request
     * @return list<array{status: int, body: array<string, mixed>}>
     */
    private function race(array $actors, callable $request, callable $hold): array
    {
        DB::beginTransaction();
        $hold();
        $pids = [];
        foreach ($actors as $i => $actor) {
            $pid = pcntl_fork();
            $this->assertNotSame(-1, $pid, 'fork failed');
            if ($pid === 0) {
                $this->child($i, fn () => $request($actor));
            }
            $pids[] = $pid;
        }
        // Both reach the locked row, then they are let go
        usleep(1_200_000);
        DB::commit();
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }

        return array_map(fn (int $i) => json_decode((string) @file_get_contents("{$this->dir}/{$i}"), true) ?? ['status' => 0, 'body' => []], array_keys($actors));
    }

    /** The parent's connection is kept alive here but never used or closed; the exit skips PHPUnit's shutdown. */
    private function child(int $i, callable $request): never
    {
        static $inherited = [];
        try {
            $inherited[] = DB::connection()->getPdo();
            DB::purge();
            $response = $request();
            $said = ['status' => $response->getStatusCode(), 'body' => $response->json()];
        } catch (\Throwable $e) {
            $said = ['status' => 0, 'body' => ['error' => (string) $e]];
        }
        file_put_contents("{$this->dir}/{$i}", json_encode($said));
        posix_kill((int) getmypid(), SIGKILL);
        exit(0);
    }
}
