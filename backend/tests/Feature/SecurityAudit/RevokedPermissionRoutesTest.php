<?php

namespace Tests\Feature\SecurityAudit;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\BranchProductVariant;
use App\Models\Complaint;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Tenancy\TenancySuite;
use Tests\TestCase;

/**
 * Audit S4 / S5 / S7: routes that looked at the role only now honour a permission the owner took away; a store-wide
 * manager (no branch) can run the stop-list of a branch they name; the owner's complaint reply never pulls an
 * escalated or closed complaint back; and a non-numeric id on /addresses/{id} and /complaints/{id} is a 404, not a 500.
 */
class RevokedPermissionRoutesTest extends TestCase
{
    use RefreshDatabase;
    use TenancySuite;

    /** @var array<string, mixed> */
    private array $a;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        Http::fake();
        $this->buildTenancyWorld();
        $this->a = $this->world['A'];
    }

    private function revoke(Permission ...$permissions): void
    {
        foreach ($permissions as $permission) {
            app(PermissionService::class)->setOverride($this->a['store'], UserRole::MANAGER, $permission, false, $this->a['owner']);
        }
    }

    private function as(string $token): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token);
    }

    private function variantBody(?int $branchId = null): array
    {
        return [
            'branch_id' => $branchId ?? $this->a['branch']->id,
            'product_id' => $this->a['product']->id,
            'product_variant_id' => $this->a['variant']->id,
            'is_active' => false,
        ];
    }

    public function test_the_report_export_needs_reports_view(): void
    {
        $this->as($this->a['manager_token'])->postJson('/api/v1/reports/export', ['timeframe' => 'today'])->assertOk();

        $this->revoke(Permission::REPORTS_VIEW);

        $this->as($this->a['manager_token'])->postJson('/api/v1/reports/export', ['timeframe' => 'today'])->assertForbidden();
        $this->as($this->a['owner_token'])->postJson('/api/v1/reports/export', ['timeframe' => 'today'])->assertOk();
    }

    public function test_the_branch_stop_list_needs_stoplist_manage_or_menu_manage(): void
    {
        $this->as($this->a['manager_token'])->postJson('/api/v1/owner/branch-variants', $this->variantBody())->assertOk();

        $this->revoke(Permission::STOPLIST_MANAGE);
        $this->as($this->a['manager_token'])->postJson('/api/v1/owner/branch-variants', ['is_active' => true] + $this->variantBody())->assertForbidden();
        $this->assertFalse((bool) BranchProductVariant::where('branch_id', $this->a['branch']->id)->where('variant_id', $this->a['variant']->id)->value('is_active'));

        // Reading the list is menu.view (or either of the two)
        $this->as($this->a['manager_token'])->getJson('/api/v1/owner/branch-variants')->assertOk();
        $this->revoke(Permission::MENU_VIEW);
        $this->as($this->a['manager_token'])->getJson('/api/v1/owner/branch-variants')->assertForbidden();

        // menu.manage alone is enough to write
        app(PermissionService::class)->setOverride($this->a['store'], UserRole::MANAGER, Permission::MENU_MANAGE, true, $this->a['owner']);
        $this->as($this->a['manager_token'])->postJson('/api/v1/owner/branch-variants', ['is_active' => true] + $this->variantBody())->assertOk();
        $this->as($this->a['manager_token'])->getJson('/api/v1/owner/branch-variants')->assertOk();
    }

    /**
     * The list came in whatever order the database read the rows, so a dish moved after any edit (CI saw another
     * product first).
     */
    public function test_the_stop_list_keeps_its_order_after_a_dish_is_edited(): void
    {
        $list = fn (): array => $this->as($this->a['owner_token'])->getJson('/api/v1/owner/branch-variants?branch_id=' . $this->a['branch']->id)->assertOk()->json('data');
        $before = $list();
        $this->assertGreaterThan(1, count($before));

        // Written again, a row moves behind the others in the table
        \App\Models\Product::whereKey($before[0]['product_id'])->update(['description' => str_repeat('Tavsif ', 200)]);
        \App\Models\ProductVariant::create(['product_id' => $before[0]['product_id'], 'name' => 'Ikkinchi', 'price' => 1000]);
        \App\Models\ProductVariant::whereKey($before[0]['variants'][0]['variant_id'])->update(['name' => str_repeat('A', 100)]);

        $after = $list();
        $this->assertSame(array_column($before, 'product_id'), array_column($after, 'product_id'));
        $this->assertSame($before[0]['variants'][0]['variant_id'], $after[0]['variants'][0]['variant_id']);
    }

    public function test_a_store_wide_manager_runs_the_stop_list_of_the_branch_they_name(): void
    {
        $second = $this->makeBranch($this->a['store'], 'X5 ikkinchi filial');
        User::whereKey($this->a['manager']->id)->update(['branch_id' => null]);

        $this->as($this->a['manager_token'])->postJson('/api/v1/owner/branch-variants', $this->variantBody($second->id))->assertOk();
        $this->assertFalse((bool) BranchProductVariant::where('branch_id', $second->id)->where('variant_id', $this->a['variant']->id)->value('is_active'));

        $this->as($this->a['manager_token'])->getJson('/api/v1/owner/branch-variants?branch_id=' . $second->id)->assertOk()->assertJsonPath('data.0.variants.0.is_active', false);
        $this->as($this->a['manager_token'])->getJson('/api/v1/owner/branch-variants')->assertStatus(422);

        // Never another store's branch
        $foreign = $this->world['B']['branch']->id;
        $this->as($this->a['manager_token'])->postJson('/api/v1/owner/branch-variants', $this->variantBody($foreign))->assertNotFound();
        $this->as($this->a['manager_token'])->getJson('/api/v1/owner/branch-variants?branch_id=' . $foreign)->assertNotFound();
        $this->assertSame(0, BranchProductVariant::where('branch_id', $foreign)->where('variant_id', $this->a['variant']->id)->count());
    }

    public function test_a_branch_manager_stays_on_their_own_branch(): void
    {
        $second = $this->makeBranch($this->a['store'], 'X5 boshqa filial');

        // The branch in the body is not theirs: their own branch is written, as before
        $this->as($this->a['manager_token'])->postJson('/api/v1/owner/branch-variants', $this->variantBody($second->id))->assertOk()
            ->assertJsonPath('data.branch_id', $this->a['branch']->id);
        $this->assertSame(0, BranchProductVariant::where('branch_id', $second->id)->count());
    }

    public function test_the_stores_complaints_need_orders_view_and_a_reply_orders_manage(): void
    {
        $complaint = $this->a['complaint'];
        $this->as($this->a['manager_token'])->getJson('/api/v1/complaints')->assertOk()->assertJsonPath('data.0.id', $complaint->id);

        $this->revoke(Permission::ORDERS_MANAGE);
        $this->as($this->a['manager_token'])->postJson("/api/v1/complaints/{$complaint->id}/reply", ['reply' => 'Uzr'])->assertForbidden();
        $this->assertNull($complaint->fresh()->reply);
        $this->as($this->a['manager_token'])->getJson('/api/v1/complaints')->assertOk();

        $this->revoke(Permission::ORDERS_VIEW);
        $this->as($this->a['manager_token'])->getJson('/api/v1/complaints')->assertForbidden();

        // The owner, and the customer's own list, are as before
        $this->as($this->a['owner_token'])->getJson('/api/v1/complaints')->assertOk()->assertJsonPath('data.0.id', $complaint->id);
        $this->as($this->a['owner_token'])->postJson("/api/v1/complaints/{$complaint->id}/reply", ['reply' => 'Uzr'])->assertOk();
        $customer = User::findOrFail($complaint->user_id);
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer, 'sanctum')->getJson('/api/v1/complaints')->assertOk()->assertJsonPath('data.0.id', $complaint->id);
    }

    public function test_the_owners_reply_never_pulls_an_escalated_or_closed_complaint_back(): void
    {
        $complaint = $this->a['complaint'];
        $reply = fn (string $text) => $this->as($this->a['owner_token'])->postJson("/api/v1/complaints/{$complaint->id}/reply", ['reply' => $text]);

        // pending: the first answer; owner_replied: the owner may still correct it
        $reply('first answer')->assertOk()->assertJsonPath('data.status', 'owner_replied');
        $reply('corrected answer')->assertOk()->assertJsonPath('data.status', 'owner_replied');
        $this->assertSame('corrected answer', $complaint->fresh()->reply);

        // The customer sent it on to RIZQIM: the answer they escalated is not rewritten, the status stays
        Complaint::whereKey($complaint->id)->update(['status' => 'in_review']);
        $refused = $reply('rewritten')->assertStatus(409)->assertJsonPath('data.reason', 'complaint_not_open');
        $this->assertStringContainsString('RIZQIM', (string) $refused->json('message'));
        $this->assertSame(['in_review', 'corrected answer'], [$complaint->fresh()->status, $complaint->fresh()->reply]);

        // Support closed it
        Complaint::whereKey($complaint->id)->update(['status' => 'closed', 'resolution_comment' => 'refund ordered by RIZQIM']);
        $reply('again')->assertStatus(409);
        $this->assertSame(['closed', 'corrected answer'], [$complaint->fresh()->status, $complaint->fresh()->reply]);
    }

    public function test_a_non_numeric_id_is_not_found_not_a_server_error(): void
    {
        $customer = User::findOrFail($this->a['complaint']->user_id);
        $queries = 0;
        DB::listen(function ($query) use (&$queries) {
            $queries += str_contains($query->sql, '"complaints"') || str_contains($query->sql, '"addresses"') || str_contains($query->sql, '"user_addresses"') ? 1 : 0;
        });

        $this->as($this->a['owner_token'])->postJson('/api/v1/complaints/abc/reply', ['reply' => 'x'])->assertNotFound();
        $this->as($this->a['owner_token'])->postJson('/api/v1/complaints/99999999999999999999/reply', ['reply' => 'x'])->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->actingAs($customer, 'sanctum')->postJson('/api/v1/complaints/abc/escalate')->assertNotFound();
        $this->actingAs($customer, 'sanctum')->putJson('/api/v1/addresses/abc', ['name' => 'Uy'])->assertNotFound();
        $this->actingAs($customer, 'sanctum')->deleteJson('/api/v1/addresses/abc')->assertNotFound();
        $this->actingAs($customer, 'sanctum')->deleteJson('/api/v1/addresses/99999999999999999999')->assertNotFound();

        $this->assertSame(0, $queries, 'the id never reached a query');
    }
}
