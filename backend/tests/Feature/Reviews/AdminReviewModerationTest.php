<?php

namespace Tests\Feature\Reviews;

use App\Enums\AdminPermission;
use App\Enums\OrderStatus;
use App\Enums\PlatformRole;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreRating;
use App\Models\User;
use App\Services\Admin\PlatformRolePermissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Feature\AdminStores\AdminStoresFixtures;
use Tests\TestCase;

/**
 * Wave Q1 (e-commerce law O'RQ-1173 art. 13): a review is never edited or deleted. A team member with
 * admin.reviews.moderate may hide one on legal grounds (a step-up and a reason, audited) and show it again; a hidden
 * review leaves the public list and the store's average and count. The store's owner can do neither.
 */
class AdminReviewModerationTest extends TestCase
{
    use RefreshDatabase;
    use AdminStoresFixtures;

    private Store $store;

    private User $author;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = $this->makeStore();
        $this->author = User::create(['name' => 'Aziza Karimova', 'phone' => '+998901234567', 'password' => bcrypt('password')]);
    }

    private function review(int $stars, string $comment, ?Store $store = null): StoreRating
    {
        $store ??= $this->store;
        $order = Order::create([
            'store_id' => $store->id,
            'branch_id' => $store->branches()->value('id'),
            'user_id' => $this->author->id,
            'status' => OrderStatus::DELIVERED,
            'order_type' => 'pickup',
            'payment_method' => 'cash',
            'total_price' => 50000,
            'commission_amount' => 5000,
        ]);
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->author, 'sanctum')
            ->postJson("/api/v1/stores/{$store->id}/rate", ['rating' => $stars, 'comment' => $comment, 'order_id' => $order->id])
            ->assertOk();
        $this->app['auth']->forgetGuards();

        return StoreRating::where('order_id', $order->id)->sole();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function publicReviews(): array
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $reviews = $this->actingAs($this->author, 'sanctum')
            ->getJson('/api/v1/catalog?store_id=' . $this->store->uuid)
            ->assertOk()
            ->json('data.store.ratings');
        $this->app['auth']->forgetGuards();

        return $reviews;
    }

    public function test_hiding_needs_the_permission_a_step_up_and_a_reason_and_is_audited(): void
    {
        $bad = $this->review(1, 'Haqoratli matn');
        $good = $this->review(5, 'Zo\'r');
        $this->assertEquals(3.0, (float) $this->store->fresh()->rating);
        $this->assertCount(2, $this->publicReviews());

        // Not a default of any role but the superadmin's
        foreach ([PlatformRole::OPERATOR, PlatformRole::SUPPORT, PlatformRole::FINANCE, PlatformRole::SALES, PlatformRole::VIEWER] as $role) {
            $this->assertNotContains(AdminPermission::REVIEWS_MODERATE, PlatformRolePermissions::for($role), $role->value);
        }
        $sales = $this->makeMember(PlatformRole::SALES);
        $salesToken = $this->confirmedSession($sales);
        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $salesToken, ['reason' => 'Sud qarori 12-son'])->assertForbidden();

        $admin = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->signIn($admin);
        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $token, ['reason' => 'Sud qarori 12-son'])
            ->assertForbidden()->assertJsonPath('code', 'reauth_required');
        $this->stepUp($admin, $token);
        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $token, [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $token, ['reason' => 'x'])->assertStatus(422);
        $this->assertNull($bad->fresh()->hidden_at);

        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $token, ['reason' => 'Sud qarori 12-son'])
            ->assertOk()
            ->assertJsonPath('data.review.hidden', true)
            ->assertJsonPath('data.review.hidden_reason', 'Sud qarori 12-son')
            ->assertJsonPath('data.review.hidden_by.id', $admin->id)
            ->assertJsonPath('data.store.review_count', 1);

        $hidden = $bad->fresh();
        $this->assertNotNull($hidden->hidden_at);
        $this->assertSame($admin->id, (int) $hidden->hidden_by);
        // Never edited, never deleted
        $this->assertSame('Haqoratli matn', $hidden->comment);
        $this->assertSame(1, (int) $hidden->rating);

        $store = $this->store->fresh();
        $this->assertSame(1, (int) $store->review_count);
        $this->assertEquals(5.0, (float) $store->rating);
        $public = $this->publicReviews();
        $this->assertSame([$good->id], array_column($public, 'id'));
        $this->assertArrayNotHasKey('hidden_reason', $public[0]);

        $audit = AuditLog::where('action', 'admin.stores.review_hidden')->sole();
        $this->assertSame($admin->id, (int) $audit->user_id);
        $this->assertSame($this->store->id, (int) $audit->store_id);
        $this->assertSame('Sud qarori 12-son', $audit->payload_json['reason']);
        $this->assertSame($bad->id, (int) $audit->payload_json['review_id']);

        // Hiding it again changes nothing
        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $token, ['reason' => 'Yana bir bor'])
            ->assertStatus(409)->assertJsonPath('code', 'already_hidden');
        $this->assertSame('Sud qarori 12-son', $bad->fresh()->hidden_reason);

        // Shown again: back in the list and in the average
        $this->adminJson('POST', "/store-reviews/{$bad->id}/unhide", $token, [])->assertStatus(422)->assertJsonValidationErrors('reason');
        $this->adminJson('POST', "/store-reviews/{$bad->id}/unhide", $token, ['reason' => 'Qaror bekor qilindi'])
            ->assertOk()
            ->assertJsonPath('data.review.hidden', false)
            ->assertJsonPath('data.store.review_count', 2);
        $shown = $bad->fresh();
        $this->assertNull($shown->hidden_at);
        $this->assertNull($shown->hidden_by);
        $this->assertNull($shown->hidden_reason);
        $this->assertEquals(3.0, (float) $this->store->fresh()->rating);
        $this->assertCount(2, $this->publicReviews());

        $unhidden = AuditLog::where('action', 'admin.stores.review_unhidden')->sole();
        $this->assertSame('Qaror bekor qilindi', $unhidden->payload_json['reason']);
        $this->assertSame('Sud qarori 12-son', $unhidden->before['hidden_reason']);
        $this->adminJson('POST', "/store-reviews/{$bad->id}/unhide", $token, ['reason' => 'Yana'])
            ->assertStatus(409)->assertJsonPath('code', 'not_hidden');

        $this->adminJson('POST', '/store-reviews/999999/hide', $token, ['reason' => 'Sud qarori'])->assertNotFound();
    }

    public function test_a_new_review_does_not_count_the_hidden_ones(): void
    {
        $bad = $this->review(1, 'Yolg\'on');
        $admin = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($admin);
        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $token, ['reason' => 'Sud qarori 12-son'])->assertOk();

        $this->review(4, 'Yaxshi');

        $store = $this->store->fresh();
        $this->assertSame(1, (int) $store->review_count);
        $this->assertEquals(4.0, (float) $store->rating);
    }

    public function test_the_admin_list_shows_hidden_reviews_and_masks_the_phone(): void
    {
        $bad = $this->review(1, 'Haqoratli matn');
        $good = $this->review(5, 'Zo\'r');
        $other = $this->review(3, 'Boshqa do\'kon', $this->makeStore());

        $admin = $this->makeMember(PlatformRole::SUPERADMIN);
        $token = $this->confirmedSession($admin);
        $this->adminJson('POST', "/store-reviews/{$bad->id}/hide", $token, ['reason' => 'Sud qarori 12-son'])->assertOk();

        // stores.view reads the list; the phone is masked without pii.view
        $viewer = $this->makeMember(PlatformRole::VIEWER);
        $list = $this->adminJson('GET', "/stores/{$this->store->id}/reviews", $this->signIn($viewer))->assertOk();
        $this->assertSame([$good->id, $bad->id], array_column($list->json('data.data'), 'id'));
        $this->assertSame(2, $list->json('data.total'));
        $this->assertSame(['total' => 2, 'hidden' => 1], $list->json('data.counts'));
        $row = $list->json('data.data.1');
        $this->assertTrue($row['hidden']);
        $this->assertSame('Sud qarori 12-son', $row['hidden_reason']);
        $this->assertSame(['id' => $admin->id, 'name' => $admin->name], $row['hidden_by']);
        $this->assertSame('Haqoratli matn', $row['comment']);
        $this->assertSame('Aziza Karimova', $row['author']['name']);
        $this->assertSame('+998 90 *** ** 67', $row['author']['phone']);
        $this->assertNotContains($other->id, array_column($list->json('data.data'), 'id'));

        // With pii.view the full phone, and the reveal is audited
        $full = $this->adminJson('GET', "/stores/{$this->store->id}/reviews?hidden=1", $token)->assertOk();
        $this->assertSame([$bad->id], array_column($full->json('data.data'), 'id'));
        $this->assertSame('+998 90 123 45 67', $full->json('data.data.0.author.phone'));
        $this->assertTrue(AuditLog::where('action', 'admin.pii.revealed')->exists());
        $this->assertSame([$good->id], array_column($this->adminJson('GET', "/stores/{$this->store->id}/reviews?hidden=0", $token)->json('data.data'), 'id'));

        // A review whose author is gone
        // (their orders first: an order does not go with its customer, wave T5)
        \Illuminate\Support\Facades\DB::table('orders')->where('user_id', $this->author->id)->delete();
        \Illuminate\Support\Facades\DB::table('users')->where('id', $this->author->id)->delete();
        $this->assertNull($this->adminJson('GET', "/stores/{$this->store->id}/reviews", $token)->assertOk()->json('data.data.0.author'));

        $this->adminJson('GET', '/stores/999999/reviews', $token)->assertNotFound();

        // Without admin.stores.view there is no list (finance loses it here)
        $this->adminJson('PUT', '/roles', $token, ['role' => 'finance', 'permission' => 'admin.stores.view', 'allowed' => false])->assertOk();
        $finance = $this->makeMember(PlatformRole::FINANCE);
        $this->adminJson('GET', "/stores/{$this->store->id}/reviews", $this->signIn($finance))
            ->assertForbidden()->assertJsonPath('code', 'forbidden');
    }

    public function test_the_store_owner_cannot_hide_or_edit_a_review(): void
    {
        $review = $this->review(1, 'Yomon');
        $owner = $this->makeOwner($this->store, '+998935550011', '7001');
        $manager = new User();
        $manager->forceFill(['name' => 'Menejer', 'role' => UserRole::MANAGER->value, 'store_id' => $this->store->id])->save();

        foreach ([$owner, $manager] as $staff) {
            $this->app['auth']->forgetGuards();
            $this->flushHeaders();
            // The admin API never takes a store account (its own guard)
            $this->actingAs($staff, 'sanctum')->postJson("/api/v1/admin/store-reviews/{$review->id}/hide", ['reason' => 'Yoqmadi'])->assertUnauthorized();
            $this->actingAs($staff, 'sanctum')->getJson("/api/v1/admin/stores/{$this->store->id}/reviews")->assertUnauthorized();
        }

        // And no store-side route changes or removes a review at all
        $routes = collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn ($route) => preg_match('#(^|/)(rate|ratings?|reviews?|store-reviews)(/|$)#', $route->uri()) === 1)
            ->map(fn ($route) => implode('|', array_diff($route->methods(), ['HEAD'])) . ' ' . $route->uri())
            ->sort()->values()->all();
        $this->assertSame([
            'GET api/v1/admin/stores/{id}/reviews',
            // A stock count's review page, not a customer review
            'GET api/v1/owner/stock/counts/{uuid}/review',
            'POST api/v1/admin/store-reviews/{id}/hide',
            'POST api/v1/admin/store-reviews/{id}/unhide',
            'POST api/v1/stores/{id}/rate',
        ], $routes);

        $kept = $review->fresh();
        $this->assertNull($kept->hidden_at);
        $this->assertSame('Yomon', $kept->comment);
    }
}
