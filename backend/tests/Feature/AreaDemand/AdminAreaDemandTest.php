<?php

namespace Tests\Feature\AreaDemand;

use App\Enums\AdminPermission;
use App\Enums\PlatformRole;
use App\Models\AreaDemandRequest;
use App\Models\User;
use App\Services\Admin\AdminPermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminFixtures;
use Tests\TestCase;

/**
 * Wave X7: the control centre's demand list (Ovqatxonalar → Talab): open requests counted by region and district, the
 * biggest first, with the total and the last 30 days. Counts only: no customer and no point is in the answer.
 */
class AdminAreaDemandTest extends TestCase
{
    use RefreshDatabase;
    use AdminFixtures;

    private int $sequence = 0;

    private function ask(?string $region, ?string $district, string $status = 'open', int $daysAgo = 0): void
    {
        $this->sequence++;
        $user = User::create(['name' => 'Mijoz', 'phone' => '+9989011200'.sprintf('%02d', $this->sequence), 'password' => bcrypt('x')]);
        $row = AreaDemandRequest::create([
            'user_id' => $user->id, 'lat' => 40.8, 'lng' => 72.3, 'region' => $region, 'district' => $district,
            'status' => $status, 'closed_at' => $status === 'open' ? null : now(),
        ]);
        $row->forceFill(['created_at' => now()->subDays($daysAgo)])->save();
    }

    public function test_open_requests_are_counted_by_region_and_district_biggest_first(): void
    {
        $this->ask('Andijon viloyati', 'Andijon tumani');
        $this->ask('Andijon viloyati', 'Andijon tumani', daysAgo: 10);
        $this->ask('Andijon viloyati', 'Andijon tumani', daysAgo: 45);
        $this->ask('Andijon viloyati', 'Asaka tumani');
        $this->ask(null, null, daysAgo: 60);
        $this->ask(null, null);
        // Closed requests are not demand any more
        $this->ask('Andijon viloyati', 'Asaka tumani', 'fulfilled');
        $this->ask('Andijon viloyati', 'Asaka tumani', 'cancelled');

        $token = $this->signIn($this->makeMember(PlatformRole::SALES));
        $response = $this->adminJson('GET', '/store-demand', $token)->assertOk();

        $response->assertJsonPath('data.total', 6)->assertJsonPath('data.last_30_days', 4);
        $this->assertSame([
            ['region' => 'Andijon viloyati', 'district' => 'Andijon tumani', 'open' => 3, 'last_30_days' => 2],
            ['region' => null, 'district' => null, 'open' => 2, 'last_30_days' => 1],
            ['region' => 'Andijon viloyati', 'district' => 'Asaka tumani', 'open' => 1, 'last_30_days' => 1],
        ], $response->json('data.rows'));
        // Counts only
        $this->assertStringNotContainsString('40.8', $response->getContent());
        $this->assertStringNotContainsString('user_id', $response->getContent());
    }

    public function test_it_needs_the_stores_permission_and_an_admin_session(): void
    {
        // A role the superadmin took admin.stores.view from
        app(AdminPermissionService::class)->setOverride(PlatformRole::VIEWER, AdminPermission::STORES_VIEW, false);
        $token = $this->signIn($this->makeMember(PlatformRole::VIEWER));
        $this->adminJson('GET', '/store-demand', $token)->assertForbidden();

        $this->adminJson('GET', '/store-demand')->assertUnauthorized();

        $customer = User::create(['name' => 'Mijoz', 'phone' => '+998901120099', 'password' => bcrypt('x')]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/admin/store-demand')->assertUnauthorized();
    }
}
