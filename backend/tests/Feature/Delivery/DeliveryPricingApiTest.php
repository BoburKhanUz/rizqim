<?php

namespace Tests\Feature\Delivery;

use App\Domain\Delivery\DeliveryPricingMode;
use App\Domain\Delivery\DistanceFee;
use App\Models\AuditLog;
use App\Models\BranchDeliveryTariff;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Feature\ManagementFixtures;
use Tests\TestCase;

/** The owner's page of delivery prices by the kilometre. */
class DeliveryPricingApiTest extends TestCase
{
    use DistancePricingFixtures;
    use ManagementFixtures;
    use RefreshDatabase;

    private const URL = '/api/v1/owner/delivery-pricing';

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpManagement();
    }

    /** @return array<string, mixed> */
    private function numbers(array $more = []): array
    {
        return $more + ['branch_id' => $this->branch->id, 'base_fee' => 8000, 'included_km' => 2, 'per_km_fee' => 1500, 'max_fee' => 30000];
    }

    public function test_without_the_flag_there_is_no_such_page(): void
    {
        foreach ([['GET', self::URL], ['PUT', self::URL], ['GET', self::URL . '/table']] as [$method, $url]) {
            $this->as($this->owner, $method, $url, ['mode' => 'single'])->assertForbidden()->assertJsonPath('data.reason', 'delivery_by_distance_off');
        }
        $this->assertNull($this->store->refresh()->delivery_pricing_mode);
        $this->distanceFlag();
        $this->as($this->manager, 'GET', self::URL)->assertForbidden();
        $this->as($this->manager, 'PUT', self::URL, ['mode' => 'single'])->assertForbidden();
    }

    public function test_the_owner_sees_and_saves_the_way_and_the_numbers(): void
    {
        $this->distanceFlag();
        $this->store->forceFill(['min_order_amount' => 40000])->save();
        $this->as($this->owner, 'GET', self::URL)->assertOk()
            ->assertJsonPath('data.mode', 'single')->assertJsonPath('data.chosen', null)->assertJsonPath('data.min_order_amount', '40000.00')
            ->assertJsonCount(2, 'data.branches')->assertJsonPath('data.branches.0.tariff', null)->assertJsonPath('data.branches.0.table', null);

        $this->as($this->owner, 'PUT', self::URL, ['mode' => 'distance'])->assertStatus(422)->assertJsonPath('data.reason', 'tariff_required');
        $this->assertNull($this->store->refresh()->delivery_pricing_mode);

        $saved = $this->as($this->owner, 'PUT', self::URL, ['mode' => 'distance', 'branches' => [$this->numbers()]])->assertOk()
            ->assertJsonPath('data.mode', 'distance')->assertJsonPath('data.chosen', 'distance')->json('data.branches');
        $this->assertSame(['id' => $this->branch->id, 'name' => 'Main Branch', 'works' => true, 'has_point' => true, 'radius_km' => 5], array_slice($saved[0], 0, 5));
        unset($saved[0]['tariff']['saved_at']);
        $this->assertSame(['base_fee' => '8000.00', 'included_km' => '2.0', 'per_km_fee' => '1500.00', 'max_fee' => '30000.00', 'free_delivery_from' => null, 'version' => 1, 'own' => true, 'branch_id' => $this->branch->id], $saved[0]['tariff']);
        // 5 km in a straight line is 6.5 by road
        $this->assertSame([[1, '8000.00', true], [3, '9500.00', true], [5, '12500.00', true], [10, '20000.00', false]], array_map('array_values', $saved[0]['table']));
        $this->assertSame([false, $this->branch->id, '8000.00'], [$saved[1]['tariff']['own'], $saved[1]['tariff']['branch_id'], $saved[1]['tariff']['base_fee']]);
        $this->as($this->owner, 'GET', self::URL)->assertOk()->assertJsonPath('data.mode', 'distance');

        $this->assertSame([['mode' => null], ['mode' => 'distance']], [($log = AuditLog::where('action', 'store.delivery_pricing_changed')->sole())->before, $log->after]);
        $log = AuditLog::where('action', 'delivery_tariff.saved')->sole();
        $this->assertSame([$this->store->id, $this->branch->id, $this->owner->id, '8000.00', 1], [$log->store_id, $log->branch_id, $log->user_id, $log->after['base_fee'], $log->payload_json['version']]);
    }

    public function test_a_save_is_a_new_version_and_the_old_one_stays(): void
    {
        $this->distanceFlag();
        $put = fn (array $more = []) => $this->as($this->owner, 'PUT', self::URL, ['branches' => [$this->numbers($more)]])->assertOk();
        $put(['free_delivery_from' => 150000]);
        $put();
        $put(['base_fee' => '8000.00', 'included_km' => '2.0']);
        $this->assertSame(1, BranchDeliveryTariff::query()->count(), 'the same numbers are no new version, and a threshold not sent stays');
        $put(['base_fee' => 8500])->assertJsonPath('data.branches.0.tariff.version', 2)->assertJsonPath('data.branches.0.tariff.free_delivery_from', '150000.00')
            ->assertJsonPath('data.mode', 'single');
        $put(['base_fee' => 8500, 'free_delivery_from' => null])->assertJsonPath('data.branches.0.tariff.free_delivery_from', null);
        $this->assertSame([[1, '8000.00'], [2, '8500.00'], [3, '8500.00']], BranchDeliveryTariff::query()->where('branch_id', $this->branch->id)->orderBy('version')->get()->map(fn ($t) => [$t->version, $t->base_fee])->all());
        $log = AuditLog::where('action', 'delivery_tariff.saved')->orderBy('id')->get()[1];
        $this->assertSame([['base_fee' => '8000.00'], ['base_fee' => '8500.00']], [$log->before, $log->after]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('never changed');
        DB::transaction(fn () => BranchDeliveryTariff::query()->first()->update(['base_fee' => 1000]));
    }

    public function test_a_branch_on_anothers_numbers_keeps_its_threshold_when_it_gets_its_own(): void
    {
        $this->byDistance(['free_delivery_from' => 100000]);
        $this->as($this->owner, 'PUT', self::URL, ['branches' => [$this->numbers(['branch_id' => $this->otherBranch->id, 'base_fee' => 9000])]])->assertOk()
            ->assertJsonPath('data.branches.1.tariff.own', true)->assertJsonPath('data.branches.1.tariff.free_delivery_from', '100000.00');

        // Both at once: each from what was in force before the save, whatever the order
        $third = $this->makeBranch($this->store, 'Third');
        $this->as($this->owner, 'PUT', self::URL, ['branches' => [
            $this->numbers(['base_fee' => 7000, 'free_delivery_from' => null]), $this->numbers(['branch_id' => $third->id, 'base_fee' => 6000]),
        ]])->assertOk()->assertJsonPath('data.branches.0.tariff.free_delivery_from', null)->assertJsonPath('data.branches.2.tariff.free_delivery_from', '100000.00');
    }

    public function test_a_branch_follows_the_one_it_goes_by_and_is_never_moved_to_another(): void
    {
        $this->distanceFlag();
        $third = $this->makeBranch($this->store, 'Third');
        $fourth = $this->makeBranch($this->store, 'Fourth');
        $prices = fn () => array_map(fn (array $branch) => $branch['tariff']['base_fee'] ?? null, array_column($this->as($this->owner, 'GET', self::URL)->assertOk()->json('data.branches'), null, 'id'));
        $put = fn (int $branch, int $base) => $this->as($this->owner, 'PUT', self::URL, ['branches' => [$this->numbers(['branch_id' => $branch, 'base_fee' => $base])]])->assertOk();

        $put($this->otherBranch->id, 9000);
        $this->assertSame(['9000.00'], array_values(array_unique($prices())), 'the first numbers of the store are everybody\'s');
        $this->assertSame(1, BranchDeliveryTariff::query()->count());
        // The lowest id gets numbers of its own: the others went by the second branch's
        $put($this->branch->id, 5000);
        $expected = [$this->branch->id => '5000.00', $this->otherBranch->id => '9000.00', $third->id => '9000.00', $fourth->id => '9000.00'];
        $this->assertSame($expected, $prices());

        $this->assertSame([[1, $this->owner->id, '9000.00'], [1, $this->owner->id, '9000.00']], BranchDeliveryTariff::query()->whereIn('branch_id', [$third->id, $fourth->id])->orderBy('branch_id')->get()
            ->map(fn (BranchDeliveryTariff $own) => [$own->version, $own->created_by, $own->base_fee])->all());
        $logs = AuditLog::query()->where('action', 'delivery_tariff.saved')->whereIn('branch_id', [$third->id, $fourth->id])->orderBy('branch_id')->get();
        $this->assertSame([[$this->store->id, $third->id, $this->owner->id, '9000.00', 1], [$this->store->id, $fourth->id, $this->owner->id, '9000.00', 1]],
            $logs->map(fn (AuditLog $log) => [$log->store_id, $log->branch_id, $log->user_id, $log->after['base_fee'], $log->payload_json['version']])->all());
        $this->assertSame(BranchDeliveryTariff::query()->whereIn('branch_id', [$third->id, $fourth->id])->orderBy('branch_id')->pluck('id')->all(), $logs->pluck('model_id')->map(fn ($id) => (int) $id)->all());
        $this->assertNotNull($logs[0]->created_at);

        // The branch they go by is changed itself: one price for all is edited once
        BranchDeliveryTariff::query()->whereIn('branch_id', [$third->id, $fourth->id, $this->otherBranch->id])->delete();
        $before = BranchDeliveryTariff::query()->count();
        $put($this->branch->id, 6000)->assertJsonPath('data.branches.1.tariff.own', false)->assertJsonPath('data.branches.1.tariff.version', 2);
        $this->assertSame(['6000.00'], array_values(array_unique($prices())));
        $this->assertSame($before + 1, BranchDeliveryTariff::query()->count(), 'one row for one branch');
    }

    public function test_followers_that_keep_their_numbers_are_written_at_once(): void
    {
        $this->distanceFlag();
        $this->tariff($this->otherBranch, ['base_fee' => 9000]);
        $count = function (int $followers): int {
            foreach (range(1, $followers) as $i) {
                $this->makeBranch($this->store, "Yana {$followers} {$i}");
            }
            BranchDeliveryTariff::query()->where('branch_id', '!=', $this->otherBranch->id)->delete();
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->as($this->owner, 'PUT', self::URL, ['branches' => [$this->numbers(['base_fee' => 5000])]])->assertOk();
            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };
        $count(1);
        $few = $count(1);
        $this->assertSame($few, $count(20));
        $this->assertSame(24, BranchDeliveryTariff::query()->count());
    }

    public function test_the_table_of_typed_numbers_is_what_the_calculator_says_and_saves_nothing(): void
    {
        $this->distanceFlag();
        $typed = $this->numbers(['base_fee' => 5000, 'included_km' => '1.5', 'per_km_fee' => 1730, 'max_fee' => 18000]);
        $table = $this->as($this->owner, 'GET', self::URL . '/table?' . http_build_query($typed))->assertOk()->json('data');
        $this->assertSame([1, 3, 5, 10], array_column($table, 'km'));
        foreach ($table as $row) {
            $this->assertSame(DistanceFee::forKm(new BranchDeliveryTariff($typed), $row['km'])->fee->toString(), $row['fee']);
        }
        unset($typed['branch_id']);
        $this->as($this->owner, 'GET', self::URL . '/table?' . http_build_query($typed))->assertOk()->assertJsonPath('data.3.reachable', null)->assertJsonPath('data.3.fee', '18000.00');
        $this->assertSame(0, BranchDeliveryTariff::query()->count());
    }

    public function test_wrong_numbers_are_refused_by_their_field_and_nothing_is_saved(): void
    {
        $this->distanceFlag();
        foreach ([
            'base_fee' => [8250, -500, '8000.5', 'x', null, 100000000], 'max_fee' => [30100, 7500], 'per_km_fee' => ['1500.5', -1], 'included_km' => ['2.05', -1, 101],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->as($this->owner, 'PUT', self::URL, ['mode' => 'distance', 'branches' => [$this->numbers([$field => $value])]])
                    ->assertStatus(422)->assertJsonValidationErrors("branches.0.{$field}");
                $this->as($this->owner, 'GET', self::URL . '/table?' . http_build_query($this->numbers([$field => $value])))->assertStatus(422)->assertJsonValidationErrors($field);
            }
        }
        $this->as($this->owner, 'PUT', self::URL, [])->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->as($this->owner, 'PUT', self::URL, ['mode' => 'cheap'])->assertStatus(422)->assertJsonValidationErrors('mode');
        $this->as($this->owner, 'PUT', self::URL, ['branches' => [$this->numbers(), $this->numbers()]])->assertStatus(422);
        // One branch of another store: none is saved
        $this->as($this->owner, 'PUT', self::URL, ['mode' => 'distance', 'branches' => [$this->numbers(), $this->numbers(['branch_id' => $this->foreignBranch->id])]])->assertNotFound();
        $this->as($this->owner, 'GET', self::URL . '/table?' . http_build_query($this->numbers(['branch_id' => $this->foreignBranch->id])))->assertNotFound();
        $this->assertSame([0, null], [BranchDeliveryTariff::query()->count(), $this->store->refresh()->delivery_pricing_mode]);
    }

    public function test_leaving_the_kilometres_keeps_the_numbers_and_the_zones(): void
    {
        $this->makeZone();
        $this->byDistance();
        $this->as($this->owner, 'PUT', self::URL, ['mode' => 'zones'])->assertOk()->assertJsonPath('data.mode', 'zones')->assertJsonPath('data.branches.0.tariff.version', 1);
        $this->as($this->owner, 'PUT', self::URL, ['mode' => 'distance'])->assertOk()->assertJsonPath('data.mode', 'distance');
        $this->assertSame(DeliveryPricingMode::DISTANCE->value, $this->store->refresh()->getRawOriginal('delivery_pricing_mode'));
        $this->assertSame(1, $this->store->hasMany(\App\Models\DeliveryZone::class)->count());
    }
}
