<?php

namespace Tests\Feature\Partner;

use App\Domain\Marketplace\MarketplaceEtag;
use App\Domain\Partner\Models\BranchPause;
use App\Enums\BranchStatus;
use App\Models\Branch;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Marketplace\MarketplaceFixtures;
use Tests\TestCase;

/**
 * Phase 8, H2-S3 and H2-F (docs/PHASE8_PLAN.md 6.8, "Mijoz"): a store without one branch that works (its only one paused,
 * closed by hand or made inactive) is closed on its card, in its menu and in the feed and has no place on the pickup
 * list, from the next request on and until a branch works again: checkout refuses its orders all the while. With the
 * read model and without it alike.
 */
class PausedStoreCardTest extends TestCase
{
    use MarketplaceFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    private const POINT = 'lat=41.3110&lng=69.2400';

    private const PICKUP = '/stores?fulfilment=pickup&' . self::POINT;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
        $this->partnerApp(true);
        $this->otherBranch->update(['is_active' => false]);
        $this->marketProduct($this->marketStore('Qo\'shni osh', 41.3110, 69.2400), 'Osh', '30000');
    }

    /** @return array<string, array{bool}> */
    public static function readModel(): array
    {
        return ['read model' => [true], 'tables' => [false]];
    }

    #[DataProvider('readModel')]
    public function test_the_card_the_menu_and_the_feed_close_with_the_pause_and_open_with_its_end(bool $on): void
    {
        $this->withReadModel($on);
        $this->assertShown(true);
        $this->pause('POST', ['minutes' => 30]);
        $this->assertShown(false);
        $this->pause('POST', ['minutes' => 15]); // replaced
        $this->assertShown(false);
        $this->pause('DELETE');
        $this->assertShown(true);

        // The clock's end, the same
        $this->pause('POST', ['minutes' => 15]);
        $this->assertShown(false);
        $this->travel(16)->minutes();
        $this->app['auth']->forgetGuards();
        $this->artisan('branches:end-pauses')->assertSuccessful();
        $this->assertShown(true);
    }

    #[DataProvider('readModel')]
    public function test_a_store_with_a_branch_that_works_stays_open(bool $on): void
    {
        $this->withReadModel($on);
        $this->pause('POST', ['minutes' => 30]);
        $this->assertShown(false);
        // The other branch begins to work: from the next request on
        $this->otherBranch->refresh()->update(['is_active' => true]);
        $this->assertShown(true, $this->otherBranch);
        foreach ([BranchStatus::TEMPORARILY_CLOSED, BranchStatus::INACTIVE] as $status) {
            $this->otherBranch->update(['status' => $status]);
            $this->assertShown(false);
        }
        $this->otherBranch->update(['status' => BranchStatus::ACTIVE]);
        $this->assertShown(true, $this->otherBranch);
    }

    /** @return array<string, array{bool, array<string, mixed>}> */
    public static function closings(): array
    {
        $all = [];
        foreach (['read model' => true, 'tables' => false] as $name => $on) {
            $all["inactive, {$name}"] = [$on, ['status' => BranchStatus::INACTIVE]];
            $all["closed by hand, {$name}"] = [$on, ['status' => BranchStatus::TEMPORARILY_CLOSED]];
            $all["switched off, {$name}"] = [$on, ['is_active' => false]];
        }

        return $all;
    }

    /** @param array<string, mixed> $closed */
    #[DataProvider('closings')]
    public function test_without_a_pause_a_store_whose_last_branch_does_not_work_is_closed_until_one_does(bool $on, array $closed): void
    {
        $this->withReadModel($on);
        $this->assertShown(true);
        $this->branch->update($closed);
        // Out of business for good, it is on no list, as the checkout delivers from it to nobody; closed by hand, it is
        $listed = $closed === ['status' => BranchStatus::TEMPORARILY_CLOSED];
        $this->assertShown(false, listed: $listed);
        $this->assertSame(0, BranchPause::query()->count());

        // Another branch works: open; and the pickup list has that one only
        $this->otherBranch->refresh()->update(['is_active' => true]);
        $this->assertShown(true, $this->otherBranch);
        $this->otherBranch->update(['status' => BranchStatus::INACTIVE]);
        $this->assertShown(false, listed: $listed);

        // The branch is back
        $this->branch->update(['status' => BranchStatus::ACTIVE, 'is_active' => true]);
        $this->assertShown(true);
    }

    #[DataProvider('readModel')]
    public function test_the_answers_never_say_why_nor_until_when(bool $on): void
    {
        $this->withReadModel($on);
        $uris = ['/stores?' . self::POINT, self::PICKUP, "/catalog?store_id={$this->store->uuid}", '/catalog?' . self::POINT];
        $silent = function () use ($uris) {
            foreach ($uris as $uri) {
                $content = (string) $this->read($uri)->assertOk()->getContent();
                foreach (['paus', 'until', 'temporarily_closed'] as $word) {
                    $this->assertStringNotContainsString($word, $content, $uri);
                }
            }
        };
        $silent();
        $this->branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
        $silent();
        $this->branch->update(['status' => BranchStatus::ACTIVE]);
        $this->pauseOf($this->branch);
        $silent();
    }

    public function test_a_store_switched_off_or_out_of_its_hours_stays_closed_with_every_branch_at_work(): void
    {
        $this->store->update(['is_open' => false]);
        foreach ([true, false] as $on) {
            $this->withReadModel($on);
            $this->assertFalse($this->read("/catalog?store_id={$this->store->uuid}")->assertOk()->json('data.store.is_open'));
        }
    }

    public function test_the_till_and_the_panel_do_not_ask_about_the_branches(): void
    {
        $this->branch->update(['status' => BranchStatus::INACTIVE]);
        $this->assertTrue(\App\Models\Store::query()->findOrFail($this->store->id)->is_open, 'the store itself says what its owner set');
    }

    public function test_a_pause_costs_the_lists_no_question_more(): void
    {
        $this->freezeSecond(); // the menu's stop-lists are read again at every 15 seconds of the clock (StoreMenu::availabilityKey)
        $count = function (string $uri) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->read($uri)->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        foreach ([true, false] as $on) {
            $this->withReadModel($on);
            foreach (['/stores?' . self::POINT, '/stores', "/catalog?store_id={$this->store->uuid}", '/catalog?' . self::POINT . '&view=cards'] as $uri) {
                BranchPause::query()->delete();
                $this->branch->refresh()->update(['status' => BranchStatus::ACTIVE]);
                $cold = $count($uri);
                $warm = $count($uri);
                $this->pauseOf($this->branch);
                $this->assertLessThanOrEqual($cold, $count($uri), $uri);
                $this->assertLessThanOrEqual($warm, $count($uri), $uri);
                BranchPause::query()->delete();
                $this->branch->refresh()->update(['status' => BranchStatus::INACTIVE]);
                $this->assertLessThanOrEqual($cold, $count($uri), $uri);
                $this->assertLessThanOrEqual($warm, $count($uri), $uri);
            }
        }
    }

    public function test_an_etag_of_before_the_pause_is_not_good_after_it(): void
    {
        foreach (['/stores?' . self::POINT, "/catalog?store_id={$this->store->uuid}"] as $uri) {
            $open = (string) $this->read($uri)->assertOk()->headers->get('ETag');
            $this->assertNotSame('', $open);
            $this->read($uri, $open)->assertStatus(304);
            $this->pause('POST', ['minutes' => 15]);
            $closed = (string) $this->read($uri, $open)->assertOk()->headers->get('ETag');
            $this->pause('DELETE');
            $this->read($uri, $closed)->assertOk();
        }
    }

    public function test_an_etag_of_before_a_branch_was_closed_is_not_good_after_it(): void
    {
        foreach (['/stores?' . self::POINT, "/catalog?store_id={$this->store->uuid}"] as $uri) {
            foreach ([['status' => BranchStatus::INACTIVE], ['is_active' => false]] as $closed) {
                $open = (string) $this->read($uri)->assertOk()->headers->get('ETag');
                $this->read($uri, $open)->assertStatus(304);
                $this->branch->update($closed);
                $shut = (string) $this->read($uri, $open)->assertOk()->headers->get('ETag');
                $this->branch->update(['status' => BranchStatus::ACTIVE, 'is_active' => true]);
                if (str_starts_with($uri, '/stores')) {
                    // The store had left the list: it is a new one there, and a list's ETag knows of those within its age
                    $this->travel(MarketplaceEtag::AREA_MAX_AGE + 1)->seconds();
                }
                $this->read($uri, $shut)->assertOk();
            }
        }
    }

    public function test_the_checkout_refuses_a_paused_branch_as_one_closed_by_hand(): void
    {
        $this->otherBranch->refresh()->update(['status' => BranchStatus::INACTIVE]);
        $order = function (string $type) {
            $this->app['auth']->forgetGuards();

            return $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', [
                'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]], 'payment_method' => 'cash', 'store_id' => $this->store->id, 'type' => $type, 'branch_id' => $this->branch->id,
                'address' => 'Amir Temur 1', 'latitude' => 41.311081, 'longitude' => 69.240562,
            ]);
        };
        foreach (['pickup', 'delivery'] as $i => $type) {
            $this->branch->refresh()->update(['status' => BranchStatus::ACTIVE]);
            $order($type)->assertCreated(); // the request is a good one: what follows is the branch's doing
            $this->branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
            $byHand = $order($type)->assertStatus(400);
            $this->branch->update(['status' => BranchStatus::ACTIVE]);
            $this->pause('POST', ['minutes' => 15]);
            $paused = $order($type);
            $this->assertSame([$byHand->status(), $byHand->json()], [$paused->status(), $paused->json()]);
            $this->pause('DELETE');
            $this->assertSame($i + 1, Order::query()->count());
        }
    }

    /** @param Branch|null $pickup where the open store's orders are collected; null: at its own branch */
    private function assertShown(bool $open, ?Branch $pickup = null, bool $listed = true): void
    {
        $pickups = collect($this->read(self::PICKUP)->assertOk()->json('data'))->pluck('pickup_branch_id', 'id');
        $this->assertSame($open ? ($pickup ?? $this->branch)->id : null, $pickups->get($this->store->id), 'the pickup list');
        $this->assertCount($open ? 2 : 1, $pickups);
        foreach (['/stores?' . self::POINT, '/stores', '/stores?for=checkout&' . self::POINT] as $uri) {
            $card = collect($this->read($uri)->assertOk()->json('data'))->firstWhere('id', $this->store->id);
            $this->assertSame($listed, $card !== null, $uri);
            if ($card === null) {
                continue;
            }
            $this->assertSame($open, $card['is_open'], $uri);
            $this->assertSame($open, $card['accepting_orders'] ?? $open, $uri);
        }
        $this->assertSame($open, $this->read("/catalog?store_id={$this->store->uuid}")->assertOk()->json('data.store.is_open'));
        $feed = array_column($this->read('/catalog?' . self::POINT)->assertOk()->json('data.products'), 'store_id');
        $this->assertSame($open, in_array($this->store->id, $feed, true), 'the feed');
        $this->assertCount($open ? 2 : 1, $feed, 'the neighbour is there either way');
    }

    private function read(string $uri, ?string $etag = null): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($this->customer, 'sanctum')->getJson("/api/v1{$uri}", $etag !== null ? ['If-None-Match' => $etag] : []);
    }

    private function pause(string $method, array $body = []): void
    {
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->owner, 'sanctum')->json($method, "/api/v1/owner/branches/{$this->branch->id}/pause", $body)->assertOk();
    }
}
