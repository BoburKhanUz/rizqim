<?php

namespace Tests\Feature\Reviews;

use App\Enums\OrderStatus;
use App\Models\Store;
use App\Models\StoreRating;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\AsSchemaOwner;
use Tests\Feature\OrderLifecycleFixtures;
use Tests\TestCase;

/**
 * Wave Q1 (e-commerce law O'RQ-1173 art. 13: reviews are kept and not altered): a review outlives its author's account
 * (the author becomes "O'chirilgan foydalanuvchi") and its store's removal (a store is only ever soft-deleted; the
 * database refuses to delete a store row that still has reviews).
 */
class ReviewRetentionTest extends TestCase
{
    use RefreshDatabase;
    use OrderLifecycleFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    private function review(User $author, int $stars = 5, string $comment = 'Juda mazali'): StoreRating
    {
        $order = $this->makeOrder(OrderStatus::DELIVERED, ['user_id' => $author->id]);
        $this->actingAs($author, 'sanctum')
            ->postJson("/api/v1/stores/{$this->store->id}/rate", ['rating' => $stars, 'comment' => $comment, 'order_id' => $order->id])
            ->assertOk();

        return StoreRating::where('order_id', $order->id)->sole();
    }

    /**
     * The user row deleted for good. Wave T5: an order does not go with its customer any more (orders.user_id is ON
     * DELETE NO ACTION, as every key of a table under the tenant policy), so a customer who ordered can only be
     * deleted once those orders are gone; the review stays through both deletes (it loses the two links).
     */
    private function removeAccount(User $user): void
    {
        try {
            DB::transaction(fn () => DB::table('users')->where('id', $user->id)->delete());
            $this->fail('A customer was deleted with their orders');
        } catch (QueryException $e) {
            $this->assertSame('23503', $e->getCode());
            $this->assertStringContainsString('orders_user_id_foreign', $e->getMessage());
        }
        DB::table('orders')->where('user_id', $user->id)->delete();
        DB::table('users')->where('id', $user->id)->delete();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function publicReviews(): array
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->customer, 'sanctum')
            ->getJson('/api/v1/catalog?store_id=' . $this->store->uuid)
            ->assertOk()
            ->json('data.store.ratings');
    }

    public function test_a_review_outlives_its_author_and_is_shown_anonymised(): void
    {
        $author = $this->makeCustomer(0, ['name' => 'Aziza Karimova']);
        $review = $this->review($author, 4, 'Tez yetkazishdi');
        $this->assertSame('Aziza Karimova', $this->publicReviews()[0]['user']['name']);

        // The account goes away for good (whatever the path: the database keeps the review)
        $this->removeAccount($author);

        $kept = StoreRating::findOrFail($review->id);
        $this->assertNull($kept->user_id);
        $this->assertSame(4, (int) $kept->rating);
        $this->assertSame('Tez yetkazishdi', $kept->comment);

        // Anything that moves the store's revision rebuilds the cached store document
        $this->store->refresh()->update(['description' => 'Yangi tavsif']);
        $shown = $this->publicReviews();
        $this->assertCount(1, $shown);
        $this->assertNull($shown[0]['user_id']);
        $this->assertSame(['id' => null, 'name' => "O'chirilgan foydalanuvchi"], $shown[0]['user']);
        $this->assertSame('Tez yetkazishdi', $shown[0]['comment']);

        $store = $this->store->fresh();
        $this->assertSame(1, (int) $store->review_count);
        $this->assertEquals(4.0, (float) $store->rating);
    }

    public function test_the_database_fallback_of_the_store_page_anonymises_too(): void
    {
        config(['marketplace.read_model' => false]);
        $author = $this->makeCustomer(0, ['name' => 'Bobur']);
        $this->review($author);
        $this->removeAccount($author);

        $this->assertSame(['id' => null, 'name' => "O'chirilgan foydalanuvchi"], $this->publicReviews()[0]['user']);
    }

    public function test_removing_a_store_keeps_its_reviews(): void
    {
        $review = $this->review($this->customer, 2, 'Sovuq keldi');

        // The only removal the application has: a soft delete
        $this->store->delete();
        $this->assertSoftDeleted('stores', ['id' => $this->store->id]);
        $this->assertSame('Sovuq keldi', StoreRating::findOrFail($review->id)->comment);

        // A hard delete of a store row that has reviews is refused by the database: ON DELETE RESTRICT on the review's
        // own foreign key (23001 from PostgreSQL 18, 23503 before), even with the store's orders gone
        DB::table('orders')->where('store_id', $this->store->id)->delete();
        try {
            DB::transaction(fn () => DB::table('stores')->where('id', $this->store->id)->delete());
            $this->fail('The store row was deleted with its reviews');
        } catch (QueryException $e) {
            $this->assertContains((string) $e->getCode(), ['23001', '23503']);
            $this->assertStringContainsString('store_ratings_store_id_foreign', $e->getMessage());
        }
        $this->assertSame(1, StoreRating::whereKey($review->id)->count());
    }

    public function test_deleting_the_order_keeps_the_review(): void
    {
        $review = $this->review($this->customer);
        DB::table('orders')->where('id', $review->order_id)->delete();

        $kept = StoreRating::findOrFail($review->id);
        $this->assertNull($kept->order_id);
        $this->assertSame($this->customer->id, (int) $kept->user_id);
    }

    #[AsSchemaOwner]
    public function test_the_migration_rolls_back_and_forward(): void
    {
        $author = $this->makeCustomer();
        $review = $this->review($author);
        // A review whose author is gone, and one hidden on legal grounds
        $gone = $this->makeCustomer();
        $orphan = $this->review($gone, 3, 'Muallifi yo\'q');
        $this->removeAccount($gone);
        $hidden = $this->review($this->customer, 1, 'Yashirilgan');
        DB::table('store_ratings')->where('id', $hidden->id)->update(['hidden_at' => now(), 'hidden_by' => $this->owner->id, 'hidden_reason' => 'Sud qarori']);

        $migration = require database_path('migrations/2026_12_19_100000_keep_store_ratings.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('store_ratings', 'hidden_at'));
        $this->assertSame(['c', 'c'], $this->deleteRules());
        // No review is deleted to roll back: all three are there, the orphan still without an author (so user_id
        // stays nullable); which one was hidden is lost (the audit journal still says)
        $this->assertSame(3, DB::table('store_ratings')->count());
        $this->assertNull(DB::table('store_ratings')->where('id', $orphan->id)->value('user_id'));
        $this->assertTrue((bool) collect(Schema::getColumns('store_ratings'))->firstWhere('name', 'user_id')['nullable']);

        $migration->up();
        $this->assertTrue(Schema::hasColumns('store_ratings', ['hidden_at', 'hidden_by', 'hidden_reason']));
        // n: SET NULL (the author), r: RESTRICT (the store)
        $this->assertSame(['n', 'r'], $this->deleteRules());
        $this->assertSame(3, StoreRating::count());
        $this->assertSame(3, StoreRating::visible()->count());
        $this->assertSame('Yashirilgan', StoreRating::findOrFail($hidden->id)->comment);
        $this->assertSame(1, StoreRating::whereKey($review->id)->count());
    }

    public function test_the_indexes_of_the_store_page_and_the_delete_rules_exist(): void
    {
        $indexes = DB::table('pg_indexes')->where('tablename', 'store_ratings')->pluck('indexdef', 'indexname');

        $this->assertStringContainsString('(store_id, created_at)', (string) $indexes->get('store_ratings_store_id_created_at_index'));
        $this->assertStringContainsString('(user_id)', (string) $indexes->get('store_ratings_user_id_index'));
        $this->assertStringContainsString('WHERE (hidden_by IS NOT NULL)', (string) $indexes->get('store_ratings_hidden_by_index'));
    }

    /**
     * pg_constraint.confdeltype of the user and store foreign keys of store_ratings.
     *
     * @return list<string>
     */
    private function deleteRules(): array
    {
        $rules = [];
        foreach (['store_ratings_user_id_foreign', 'store_ratings_store_id_foreign'] as $name) {
            $rules[] = (string) DB::selectOne("SELECT confdeltype FROM pg_constraint WHERE conname = ? AND conrelid = 'store_ratings'::regclass", [$name])?->confdeltype;
        }

        return $rules;
    }
}
