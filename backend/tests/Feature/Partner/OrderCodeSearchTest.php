<?php

namespace Tests\Feature\Partner;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Phase 8, H1: `q` of GET /staff/orders finds an order by its number as people read it (`#ORD-AB12CD`): with the
 * prefix and the dash or without them, in any case. Whatever `q` found before it finds still.
 */
class OrderCodeSearchTest extends TestCase
{
    use PartnerFixtures;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpLifecycleStore();
    }

    private function coded(string $code, array $attributes = []): Order
    {
        return $this->makeOrder(OrderStatus::NEW, ['short_code' => $code] + $attributes);
    }

    /**
     * @return list<string> the codes found, sorted
     */
    private function found(string $q, array $filters = []): array
    {
        $codes = $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/staff/orders?' . http_build_query(['q' => $q] + $filters))->assertOk()->json('data.*.short_code');
        sort($codes);

        return $codes;
    }

    public function test_a_marketplace_order_is_found_however_its_number_is_written(): void
    {
        $this->coded('ORD-AB12CD');
        $this->coded('ORD-ZZ99ZZ');
        foreach (['ORD-AB12CD', 'ord-ab12cd', 'Ord-Ab12cD', 'ORDAB12CD', 'ordab12cd', 'AB12CD', 'ab12cd', '#ORD-AB12CD', '#ab12cd', 'ORD-AB', 'ORDAB1', 'ab1', ' ORD-AB12CD '] as $q) {
            $this->assertSame(['ORD-AB12CD'], $this->found($q), $q);
        }
        foreach (['O', 'or', 'ORD', 'ord-'] as $q) {
            $this->assertSame(['ORD-AB12CD', 'ORD-ZZ99ZZ'], $this->found($q), $q);
        }
        foreach (['B12CD', 'ORD-AB12CE', 'ORD-AB12CDE', 'AB12CDE', 'ORDER'] as $q) {
            $this->assertSame([], $this->found($q), $q);
        }
        $this->assertSame(['ORD-AB12CD'], $this->found('ab12cd', ['status' => 'new']));
        $this->assertSame([], $this->found('ab12cd', ['status' => 'delivered']), 'the other filters stay');
    }

    public function test_what_was_found_before_is_found_still(): void
    {
        foreach (['A1B2C3D', 'A1B2C3DEF', 'A1B2', 'POSAB12CD', 'POSAB12EF', 'ORDER1'] as $code) {
            $this->coded($code);
        }
        foreach (['a1' => ['A1B2', 'A1B2C3D', 'A1B2C3DEF'], 'A1B2' => ['A1B2', 'A1B2C3D', 'A1B2C3DEF'], 'A1B2C3DE' => ['A1B2C3DEF'], 'posab12' => ['POSAB12CD', 'POSAB12EF'],
            'POSAB12CD' => ['POSAB12CD'], 'POS-AB12CD' => ['POSAB12CD'], 'ORDER' => ['ORDER1'], 'ord' => ['ORDER1']] as $q => $codes) {
            $this->assertSame($codes, $this->found($q), $q);
        }
        // A number that itself begins with the letters of the prefix
        $this->coded('ORD-ORD123');
        foreach (['ORD123', 'ORDORD123', 'ORD-ORD123'] as $q) {
            $this->assertSame(['ORD-ORD123'], $this->found($q), $q);
        }
    }

    public function test_anything_but_a_number_is_refused_and_no_character_is_a_wildcard(): void
    {
        $this->coded('ORD-AB12CD');
        foreach (["A1'--", '%', '_', 'AB%', 'ORD-%', 'A--B', '-AB', '#', '##AB', 'AB 12', "AB12\n1", 'АБ12', 'ORD-AB12-CD', str_repeat('A', 21)] as $q) {
            $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/staff/orders?' . http_build_query(['q' => $q]))->assertStatus(422)->assertJsonValidationErrors(['q']);
        }
    }

    public function test_an_order_of_another_branch_or_store_is_not_found_by_its_full_number_either(): void
    {
        $this->coded('ORD-AB12CD', ['branch_id' => $this->otherBranch->id]);
        $foreign = $this->makeStore('Boshqa');
        $this->coded('ORD-CD34EF', ['store_id' => $foreign->id, 'branch_id' => $this->makeBranch($foreign, 'Yagona')->id]);
        $this->assertSame([[], []], [$this->found('ORD-AB12CD'), $this->found('CD34EF')]);
        $this->actingAs($this->owner, 'sanctum')->getJson('/api/v1/staff/orders?q=ab12cd')->assertOk()->assertJsonCount(1, 'data');
    }

    /** After ten taken draws a number gets two characters more: a whole number may be the start of a longer one. */
    public function test_a_whole_number_comes_first_and_hides_no_longer_one_that_begins_with_it(): void
    {
        foreach (['ORD-AB12CD', 'ORD-AB12CDXY', 'ORD-AB12CDZZ', 'POSAB12CD', 'POSAB12CD77', 'A1B2C3D', 'A1B2C3DEF', 'ORD-A1B2C3'] as $i => $code) {
            $this->coded($code, ['created_at' => now()->addMinutes($i)]); // each newer than the one it is the start of
        }
        $list = fn (string $q, array $more = []) => $this->actingAs($this->manager, 'sanctum')->getJson('/api/v1/staff/orders?' . http_build_query(['q' => $q] + $more))->assertOk();
        $codes = fn (string $q, array $more = []) => $list($q, $more)->json('data.*.short_code');
        foreach (['ab12cd', '#ORD-AB12CD', 'ordab12cd'] as $q) {
            $this->assertSame(['ORD-AB12CD', 'ORD-AB12CDZZ', 'ORD-AB12CDXY'], $codes($q), $q);
        }
        $this->assertSame(['POSAB12CD', 'POSAB12CD77'], $codes('pos-ab12cd'));
        $this->assertSame(['A1B2C3D', 'A1B2C3DEF'], $codes('a1b2c3d'));
        $this->assertSame(['ORD-A1B2C3', 'A1B2C3DEF', 'A1B2C3D'], $codes('a1b2c3'), 'whole as a marketplace number, the start of the others');
        $this->assertSame(['ORD-AB12CDXY'], $codes('ab12cdxy'));
        $this->assertSame([], $codes('ab12cd', ['status' => 'delivered']), 'the other filters hold for the whole number too');

        // Page by page: each once, whatever the size of a page
        foreach ([1, 2, 3] as $size) {
            [$seen, $cursor] = [[], null];
            do {
                $page = $list('ab12cd', ['per_page' => $size] + ($cursor !== null ? ['cursor' => $cursor] : []))->json();
                $this->assertLessThanOrEqual($size, count($page['data']));
                array_push($seen, ...array_column($page['data'], 'short_code'));
                $cursor = $page['meta']['next_cursor'];
            } while ($cursor !== null && count($seen) < 10);
            $this->assertSame(['ORD-AB12CD', 'ORD-AB12CDZZ', 'ORD-AB12CDXY'], $seen, "pages of {$size}");
        }
    }

    /** A whole number is asked of the unique index by itself; what begins with it is looked for as any start is. */
    public function test_a_whole_number_is_looked_up_by_the_index(): void
    {
        $this->coded('ORD-AB12CD');
        DB::enableQueryLog();
        $this->found('ab12cd');
        $lists = array_column(array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], '"orders"."short_code"')), 'query');
        DB::disableQueryLog();
        $this->assertCount(2, $lists);
        $this->assertStringNotContainsStringIgnoringCase('like', $lists[0]);
        $this->assertStringContainsString('"orders"."short_code" = ?', $lists[0]);
        $this->assertStringContainsString('"orders"."short_code" <> ?', $lists[1]);
    }
}
