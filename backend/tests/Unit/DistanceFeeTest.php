<?php

namespace Tests\Unit;

use App\Domain\Delivery\DistanceFee;
use App\Models\BranchDeliveryTariff;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The one calculator of a delivery by the kilometre (docs/ZONES.md "Km bo'yicha narx"). */
class DistanceFeeTest extends TestCase
{
    private function tariff(array $numbers = []): BranchDeliveryTariff
    {
        return new BranchDeliveryTariff($numbers + ['base_fee' => '8000', 'included_km' => '2', 'per_km_fee' => '1500', 'max_fee' => '30000']);
    }

    public function test_the_example_of_the_plan(): void
    {
        $fee = DistanceFee::between($this->tariff(), 3.5);

        $this->assertSame(['4.6', '3.500', '1.3', '1', '11900.00', '12000.00'], [$fee->km, $fee->straightKm, $fee->detourFactor, $fee->busyFactor, $fee->beforeRounding, $fee->fee->toString()]);
    }

    /** @return array<string, array{string, string}> */
    public static function kilometres(): array
    {
        return [
            'nothing' => ['0', '8000.00'],
            'the last km inside' => ['2', '8000.00'],
            // 8150: 150 is less than half a step
            'a hundred metres more' => ['2.1', '8000.00'],
            '8300' => ['2.2', '8500.00'],
            '9500' => ['3', '9500.00'],
            // 30050 and more is the maximum
            'over the maximum' => ['16.7', '30000.00'],
            'far over it' => ['400', '30000.00'],
        ];
    }

    #[DataProvider('kilometres')]
    public function test_a_given_distance(string $km, string $fee): void
    {
        $this->assertSame($fee, DistanceFee::forKm($this->tariff(), $km)->fee->toString());
    }

    public function test_half_a_step_goes_up_and_less_goes_down(): void
    {
        $this->assertSame('8000.00', DistanceFee::forKm($this->tariff(['per_km_fee' => '249']), 3)->fee->toString());
        $this->assertSame('8500.00', DistanceFee::forKm($this->tariff(['per_km_fee' => '250']), 3)->fee->toString());
        // Rounded once: 8249.9 is not 8250 first and 8500 then
        $this->assertSame('8000.00', DistanceFee::forKm($this->tariff(['per_km_fee' => '2499']), '2.1')->fee->toString());
    }

    public function test_the_km_is_rounded_before_it_is_priced(): void
    {
        // 1.5769 x 1.3 = 2.0499…: 2.0, all included; 1.577 x 1.3 = 2.0501: 2.1
        $dear = $this->tariff(['per_km_fee' => '5000']);
        $this->assertSame(['2.0', '8000.00'], [($fee = DistanceFee::between($dear, 1.5764))->km, $fee->fee->toString()]);
        $this->assertSame(['2.1', '8500.00'], [($fee = DistanceFee::between($dear, 1.577))->km, $fee->fee->toString()]);
        $this->assertSame(['0.0', '8000.00'], [($fee = DistanceFee::between($dear, 0.0))->km, $fee->fee->toString()]);
    }

    public function test_the_fee_never_falls_with_the_distance_and_stays_between_the_base_and_the_maximum(): void
    {
        $last = 0;
        for ($i = 0; $i <= 400; $i++) {
            $fee = DistanceFee::between($this->tariff(['per_km_fee' => '1730']), $i / 20)->fee->toTiyin();
            $this->assertGreaterThanOrEqual($last, $fee);
            $this->assertSame(0, $fee % 50000);
            $this->assertTrue($fee >= 800000 && $fee <= 3000000);
            $last = $fee;
        }
    }

    public function test_a_busy_hour_is_dearer_but_never_over_the_maximum(): void
    {
        // 11900 x 1.2 = 14280
        $this->assertSame(['14500.00', '1.2'], [($fee = DistanceFee::between($this->tariff(), 3.5, '1.20'))->fee->toString(), $fee->busyFactor]);
        $this->assertSame('30000.00', DistanceFee::forKm($this->tariff(), 15, '1.5')->fee->toString());
        $this->expectException(InvalidArgumentException::class);
        DistanceFee::forKm($this->tariff(), 1, '0.9');
    }

    public function test_a_distance_that_is_none_is_refused(): void
    {
        // A point that is no point is no 0 km either: it is out of every radius
        $this->assertSame([INF, INF], [\App\Domain\Marketplace\GeoGrid::distanceKm(41.3, INF, 41.3, 69.2), \App\Domain\Marketplace\GeoGrid::distanceKm(NAN, 69.2, 41.3, 69.2)]);
        foreach ([NAN, INF, -1.0] as $km) {
            try {
                DistanceFee::between($this->tariff(), $km);
                $this->fail("{$km} km has no fee");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
