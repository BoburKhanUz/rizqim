<?php

namespace Tests\Feature\ClientErrors;

use App\Domain\ClientErrors\ClientErrorCounters;
use App\Enums\PlatformRole;
use App\Models\AuditLog;
use App\Models\ClientErrorGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Feature\AccessFixtures;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.6, A.8): Monitoring → Ilova xatolari in the admin API. Reading needs
 * admin.monitoring.view (superadmin, operator, viewer), acting admin.monitoring.manage (superadmin, operator); every
 * change of a group's status is audited; old groups are pruned.
 */
class AdminMonitoringClientErrorsTest extends TestCase
{
    use AccessFixtures;
    use AdminFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function group(array $attributes = []): ClientErrorGroup
    {
        static $n = 0;
        $n++;

        return ClientErrorGroup::query()->forceCreate($attributes + [
            'fingerprint' => sha1("group-{$n}"),
            'app' => 'partner_web',
            'type' => 'TypeError',
            'message' => "x is undefined ({$n})",
            'first_seen_at' => now()->subDays(2),
            'last_seen_at' => now()->subMinutes($n),
            'last_release' => '1.4.2',
            'total' => 5,
            'status' => 'open',
            'confirmed_at' => now()->subDays(2),
        ]);
    }

    private function sample(ClientErrorGroup $group, array $attributes = []): int
    {
        return (int) DB::table('client_error_reports')->insertGetId($attributes + [
            'received_at' => now()->format('Y-m-d H:i:s'),
            'group_id' => $group->id,
            'release' => '1.4.2',
            'platform' => 'web',
            'path' => '/orders/:id',
            'stack' => 'TypeError: x is undefined',
        ]);
    }

    public function test_only_roles_with_monitoring_view_read_and_only_monitoring_manage_acts(): void
    {
        $group = $this->group();
        $read = [['GET', '/monitoring/client-errors'], ['GET', "/monitoring/client-errors/{$group->id}"]];
        $write = ["/monitoring/client-errors/{$group->id}/resolve", "/monitoring/client-errors/{$group->id}/mute", "/monitoring/client-errors/{$group->id}/reopen"];

        foreach ([...$read, ...array_map(fn (string $uri) => ['POST', $uri], $write)] as [$method, $uri]) {
            $this->adminJson($method, $uri)->assertUnauthorized();
        }
        foreach ([PlatformRole::SUPPORT, PlatformRole::FINANCE, PlatformRole::SALES] as $role) {
            $token = $this->confirmedSession($this->makeMember($role));
            foreach ([...$read, ...array_map(fn (string $uri) => ['POST', $uri], $write)] as [$method, $uri]) {
                $this->adminJson($method, $uri, $token)->assertForbidden()->assertJsonPath('code', 'forbidden');
            }
        }

        $viewer = $this->confirmedSession($this->makeMember(PlatformRole::VIEWER));
        foreach ($read as [$method, $uri]) {
            $this->adminJson($method, $uri, $viewer)->assertOk();
        }
        foreach ($write as $uri) {
            $this->adminJson('POST', $uri, $viewer)->assertForbidden();
        }
        $this->assertSame('open', $group->refresh()->status);

        // A store owner's token is no admin session
        $this->setUpLifecycleStore();
        $this->adminJson('GET', '/monitoring/client-errors', $this->owner->createToken('partner-web')->plainTextToken)->assertUnauthorized();

        foreach ([PlatformRole::OPERATOR, PlatformRole::SUPERADMIN] as $role) {
            $token = $this->signIn($this->makeMember($role));
            $this->adminJson('POST', $write[1], $token)->assertOk();
            $this->adminJson('POST', $write[2], $token)->assertOk();
        }
    }

    public function test_the_list_is_newest_first_filtered_by_status_app_and_text_with_counts_and_the_24_hour_figure(): void
    {
        $resolver = $this->makeMember(PlatformRole::OPERATOR, true, ['name' => 'Operator Bek']);
        $first = $this->group(['last_seen_at' => now()->subMinutes(1), 'total' => 40]);
        $second = $this->group(['last_seen_at' => now()->subMinutes(5), 'app' => 'pos_cashier', 'type' => 'DioException', 'message' => 'Connection refused']);
        $resolved = $this->group(['status' => 'resolved', 'resolved_by' => $resolver->id, 'resolved_at' => now()->subHour()]);
        $muted = $this->group(['status' => 'muted', 'message' => '100%_done']);
        app(ClientErrorCounters::class)->recordGroup((int) $first->id, 7);
        $this->travel(3)->hours();
        app(ClientErrorCounters::class)->recordGroup((int) $first->id, 2);

        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $data = $this->adminJson('GET', '/monitoring/client-errors', $token)->assertOk()->json('data');

        $this->assertSame([(int) $first->id, (int) $second->id], array_column($data['data'], 'id'), 'open only by default, newest report first');
        $this->assertSame(['open' => 2, 'resolved' => 1, 'muted' => 1], $data['counts']);
        $this->assertSame([null, null, 25], [$data['next_cursor'], $data['prev_cursor'], $data['per_page']]);
        $row = $data['data'][0];
        $this->assertSame(
            ['id', 'app', 'app_label', 'type', 'message', 'first_seen_at', 'last_seen_at', 'last_release', 'total', 'last_24h', 'status', 'anonymous_only', 'resolved'],
            array_keys($row),
        );
        $this->assertSame(['partner_web', 'Hamkor paneli', 'TypeError', '1.4.2', 40, 9, 'open', null], [$row['app'], $row['app_label'], $row['type'], $row['last_release'], $row['total'], $row['last_24h'], $row['status'], $row['resolved']]);
        $this->assertSame(['pos_cashier', 'Kassa', 0], [$data['data'][1]['app'], $data['data'][1]['app_label'], $data['data'][1]['last_24h']]);

        $ids = fn (string $query) => array_column($this->adminJson('GET', "/monitoring/client-errors?{$query}", $token)->assertOk()->json('data.data'), 'id');
        $this->assertSame([(int) $resolved->id], $ids('status=resolved'));
        $this->assertSame([(int) $muted->id], $ids('status=muted'));
        $this->assertCount(4, $ids('status=all'));
        $this->assertSame([(int) $second->id], $ids('app=pos_cashier'));
        $this->assertSame([(int) $second->id], $ids('q=connection'));
        $this->assertSame([(int) $second->id], $ids('q=dioexc'));
        $this->assertSame([(int) $muted->id], $ids('status=muted&q=' . urlencode('100%_')), 'the search text is not a LIKE pattern');
        $this->assertSame([], $ids('q=nothing-like-this'));

        $resolvedRow = $this->adminJson('GET', '/monitoring/client-errors?status=resolved', $token)->json('data.data.0');
        $this->assertSame(['id' => (int) $resolver->id, 'name' => 'Operator Bek'], $resolvedRow['resolved']['by']);
        $this->assertNotNull($resolvedRow['resolved']['at']);

        // Paged by cursor
        $page = $this->adminJson('GET', '/monitoring/client-errors?status=all&per_page=3', $token)->assertOk()->json('data');
        $this->assertCount(3, $page['data']);
        $this->assertNotNull($page['next_cursor']);
        $next = $this->adminJson('GET', '/monitoring/client-errors?status=all&per_page=3&cursor=' . urlencode($page['next_cursor']), $token)->assertOk()->json('data');
        $this->assertCount(1, $next['data']);
        $this->assertSame([], array_intersect(array_column($page['data'], 'id'), array_column($next['data'], 'id')));

        // (fix B, N2) a text search runs within one status
        foreach (['status=closed', 'app=sentry', 'per_page=500', 'q=x', 'status=all&q=connection'] as $bad) {
            $this->adminJson('GET', "/monitoring/client-errors?{$bad}", $token)->assertStatus(422);
        }
    }

    public function test_one_group_shows_its_newest_samples_with_ids_and_the_store_name_only(): void
    {
        $this->setUpLifecycleStore();
        $group = $this->group();
        $other = $this->group();
        $old = $this->sample($group, ['received_at' => now()->subDays(3)->format('Y-m-d H:i:s'), 'stack' => null, 'path' => null, 'release' => null, 'platform' => null]);
        $new = $this->sample($group, ['user_id' => $this->owner->id, 'store_id' => $this->store->id, 'device_id' => 7, 'context' => json_encode(['screen' => 'orders', 'online' => false])]);
        $this->sample($other);

        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $data = $this->adminJson('GET', "/monitoring/client-errors/{$group->id}", $token)->assertOk()->json('data');

        $this->assertSame([(int) $group->id, 'open', 5], [$data['id'], $data['status'], $data['total']]);
        $this->assertSame([$new, $old], array_column($data['samples'], 'id'));
        $sample = $data['samples'][0];
        $this->assertSame(['id', 'received_at', 'release', 'platform', 'path', 'stack', 'context', 'user_id', 'device_id', 'store'], array_keys($sample));
        $this->assertSame(['1.4.2', 'web', '/orders/:id', 'TypeError: x is undefined'], [$sample['release'], $sample['platform'], $sample['path'], $sample['stack']]);
        $this->assertEquals(['screen' => 'orders', 'online' => false], $sample['context']);
        $this->assertSame([(int) $this->owner->id, 7, ['id' => (int) $this->store->id, 'name' => $this->store->name]], [$sample['user_id'], $sample['device_id'], $sample['store']]);
        $this->assertSame([null, null, null, null, null, null, null, null], [$data['samples'][1]['release'], $data['samples'][1]['platform'], $data['samples'][1]['path'], $data['samples'][1]['stack'], $data['samples'][1]['context'], $data['samples'][1]['user_id'], $data['samples'][1]['device_id'], $data['samples'][1]['store']]);

        // The person behind a sample is an id: no name, phone or Telegram id of theirs anywhere in the answer
        $json = json_encode($data, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString((string) $this->owner->phone, $json);
        $this->assertStringNotContainsString(ltrim((string) $this->owner->phone, '+'), $json);
        $this->assertStringNotContainsString((string) $this->owner->name, $json);
        $this->assertDoesNotMatchRegularExpression('/"(phone|telegram_id|address|email)"/', $json);

        // At most samples_shown
        config(['client_errors.samples_shown' => 2]);
        $this->sample($group);
        $this->assertCount(2, $this->adminJson('GET', "/monitoring/client-errors/{$group->id}", $token)->json('data.samples'));

        $this->adminJson('GET', '/monitoring/client-errors/999999', $token)->assertStatus(404)->assertJsonPath('code', 'not_found');
    }

    public function test_resolve_mute_and_reopen_change_the_status_once_and_are_audited_without_the_errors_text(): void
    {
        $group = $this->group(['message' => 'secret wording of the error']);
        $operator = $this->makeMember(PlatformRole::OPERATOR);
        $token = $this->signIn($operator);
        $this->travelTo(now()->addMinute()->startOfSecond());

        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/resolve", $token)
            ->assertOk()->assertExactJson(['success' => true, 'message' => 'Xato hal qilindi deb belgilandi.', 'data' => ['id' => (int) $group->id, 'status' => 'resolved']]);
        $this->assertSame(['resolved', (int) $operator->id, now()->format('Y-m-d H:i:s')], [$group->refresh()->status, (int) $group->resolved_by, $group->resolved_at->format('Y-m-d H:i:s')]);
        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/resolve", $token)->assertStatus(409)->assertJsonPath('code', 'client_error_resolved');

        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/mute", $token)->assertOk()->assertJsonPath('data.status', 'muted');
        $this->assertSame(['muted', null, null], [$group->refresh()->status, $group->resolved_by, $group->resolved_at]);
        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/mute", $token)->assertStatus(409)->assertJsonPath('code', 'client_error_muted');

        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/reopen", $token)->assertOk()->assertJsonPath('data.status', 'open');
        $this->assertSame('open', $group->refresh()->status);
        $this->adminJson('POST', "/monitoring/client-errors/{$group->id}/reopen", $token)->assertStatus(409)->assertJsonPath('code', 'client_error_open');

        $this->adminJson('POST', '/monitoring/client-errors/999999/resolve', $token)->assertStatus(404);

        $entries = AuditLog::query()->where('action', 'like', 'admin.monitoring.client_error_%')->orderBy('id')->get();
        $this->assertSame(['admin.monitoring.client_error_resolved', 'admin.monitoring.client_error_muted', 'admin.monitoring.client_error_reopened'], $entries->pluck('action')->all(), 'one entry per change; a refused call writes none');
        $this->assertSame([(int) $operator->id], $entries->pluck('user_id')->unique()->map(fn ($id) => (int) $id)->values()->all());
        $this->assertStringNotContainsString('secret wording', json_encode($entries->toArray()));
        $payload = json_encode($entries[0]->toArray());
        $this->assertStringContainsString('resolved', $payload);
        $this->assertStringContainsString('partner_web', $payload);
    }

    public function test_old_resolved_and_long_unseen_open_groups_are_pruned_muted_ones_stay(): void
    {
        $keptResolved = $this->group(['status' => 'resolved', 'resolved_at' => now()->subDays(89)]);
        $goneResolved = $this->group(['status' => 'resolved', 'resolved_at' => now()->subDays(91)]);
        $keptOpen = $this->group(['last_seen_at' => now()->subDays(89)]);
        $goneOpen = $this->group(['last_seen_at' => now()->subDays(91)]);
        $muted = $this->group(['status' => 'muted', 'last_seen_at' => now()->subDays(400)]);

        $this->artisan('model:prune', ['--model' => [ClientErrorGroup::class]])->assertSuccessful();

        $this->assertEqualsCanonicalizing([(int) $keptResolved->id, (int) $keptOpen->id, (int) $muted->id], ClientErrorGroup::query()->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertFalse(ClientErrorGroup::query()->whereKey([$goneResolved->id, $goneOpen->id])->exists());
        // The daily model:prune of routes/console.php finds the model by itself
        $this->assertTrue(Schema::hasTable('client_error_groups'));
        $this->assertContains(\Illuminate\Database\Eloquent\MassPrunable::class, class_uses_recursive(ClientErrorGroup::class));
    }
}
