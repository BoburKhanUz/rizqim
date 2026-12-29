<?php

namespace Tests\Feature\Partner;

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
 * Phase 8, H2-S3 (docs/PHASE8_PLAN.md 6.8, "Mijoz"): a store whose only working branch is paused is closed on its card, in
 * its menu and in the feed, from the next request on and until the pause ends; with a branch that works it stays open.
 * With the read model and without it alike.
 */
class PausedStoreCardTest extends TestCase
{
    use MarketplaceFixtures;
    use PartnerFixtures;
    use RefreshDatabase;

    private const POINT = 'lat=41.3110&lng=69.2400';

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
        $this->assertShown(true);
        foreach ([BranchStatus::TEMPORARILY_CLOSED, BranchStatus::INACTIVE] as $status) {
            $this->otherBranch->update(['status' => $status]);
            $this->assertShown(false);
        }
        $this->otherBranch->update(['status' => BranchStatus::ACTIVE]);
        $this->assertShown(true);
    }

    #[DataProvider('readModel')]
    public function test_a_store_without_a_pause_answers_as_ever_whatever_its_branches_say(bool $on): void
    {
        $this->withReadModel($on);
        $this->branch->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
        BranchPause::query()->delete();
        $this->assertShown(true); // 6.8: only a pause closes the card
        $answers = [$this->read('/stores?' . self::POINT), $this->read("/catalog?store_id={$this->store->uuid}"), $this->read('/catalog?' . self::POINT)];
        foreach ($answers as $answer) {
            $this->assertStringNotContainsString('paused', (string) $answer->getContent());
        }
        $this->pauseOf($this->branch);
        foreach (['/stores?' . self::POINT, "/catalog?store_id={$this->store->uuid}"] as $uri) {
            $content = (string) $this->read($uri)->getContent();
            $this->assertStringNotContainsString('paus', $content, 'neither why nor until when');
            $this->assertStringNotContainsString('until', $content);
        }
    }

    public function test_a_pause_costs_the_lists_no_question_more(): void
    {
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

    public function test_the_checkout_refuses_a_paused_branch_as_one_closed_by_hand(): void
    {
        $order = function (string $type) {
            $this->app['auth']->forgetGuards();

            return $this->actingAs($this->customer, 'sanctum')->postJson('/api/v1/orders', [
                'items' => [['variant_id' => $this->variant->uuid, 'quantity' => 1]], 'payment_method' => 'cash', 'order_type' => $type, 'branch_id' => $this->branch->id,
                'shipping_address' => ['address' => 'Amir Temur 1', 'latitude' => 41.311081, 'longitude' => 69.240562],
            ]);
        };
        foreach (['pickup', 'delivery'] as $type) {
            $this->branch->refresh()->update(['status' => BranchStatus::TEMPORARILY_CLOSED]);
            $byHand = $order($type);
            $this->branch->update(['status' => BranchStatus::ACTIVE]);
            $this->pause('POST', ['minutes' => 15]);
            $paused = $order($type);
            $this->assertGreaterThanOrEqual(400, $paused->status());
            $this->assertSame([$byHand->status(), $byHand->json()], [$paused->status(), $paused->json()]);
            $this->pause('DELETE');
        }
        $this->assertSame(0, Order::query()->count());
    }

    private function assertShown(bool $open): void
    {
        foreach (['/stores?' . self::POINT, '/stores', '/stores?for=checkout&' . self::POINT] as $uri) {
            $card = collect($this->read($uri)->assertOk()->json('data'))->firstWhere('id', $this->store->id);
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
