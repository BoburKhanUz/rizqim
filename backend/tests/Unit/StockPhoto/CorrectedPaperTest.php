<?php

namespace Tests\Unit\StockPhoto;

use App\Domain\Ai\PictureAnswer;
use App\Domain\StockPhoto\Printed\LineNumbers;
use App\Domain\StockPhoto\Printed\Paper;
use App\Enums\MenuUnit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** What was paid once a number of a line was changed by hand, and when the price is of a kilogram and the count of sacks. */
class CorrectedPaperTest extends TestCase
{
    /** @return array<string, array{string|list<string>, string|list<string>, string|list<string>, string|null, list<string>, list<string|null>}> count, price, sum; the amount, its marks, the amounts offered */
    public static function corrections(): array
    {
        $changed = ['corrected'];
        $doubt = ['corrected', 'unsure'];

        return [
            'the printed sum belongs to the older count' => [['28', '30'], '4 000', '120 000', '112000.00', $changed, ['112000.00', '120000.00']],
            'with VAT in the sum' => [['8', '10'], '50 000', '560 000', '448000.00', $changed, ['448000.00', '560000.00']],
            'the price leaves its thousands out' => [['8', '10'], '50', '500 000', '400000.00', $changed, ['400000.00', '500000.00']],
            'both leave them out' => [['8', '10'], '50', '500', '400000.00', $doubt, ['400000.00', '400.00']],
            'the sum alone does' => [['8', '10'], '50 000', '500', '400000.00', $changed, ['400000.00', '500000.00']],
            'the sum was worked out anew without a stroke' => [['28', '30'], '4 000', '112 000', '112000.00', $changed, ['112000.00', '120000.00']],
            'a sum that fits neither' => [['28', '30'], '4 000', '100 000', '112000.00', ['corrected', 'sum'], ['112000.00', '100000.00']],
            'no price' => [['28', '30'], '', '120 000', '112000.00', $changed, ['112000.00', '120000.00']],
            'no sum' => [['28', '30'], '4 000', '', '112000.00', $changed, ['112000.00', '120000.00']],
            'the price was changed' => ['10', ['5 000', '4 000'], '40 000', '50000.00', $changed, ['50000.00', '40000.00']],
            'the price was changed, the sum has VAT' => ['10', ['5 000', '4 000'], '44 800', '56000.00', $changed, ['56000.00', '44800.00']],
            'both were' => [['8', '10'], ['5 000', '4 000'], '40 000', '40000.00', $changed, ['40000.00', '40000.00']],
            'the sum was changed too' => [['28', '30'], '4 000', ['110 000', '120 000'], '110000.00', $changed, ['110000.00', '120000.00']],
        ];
    }

    /**
     * @param  string|list<string>  $count
     * @param  string|list<string>  $price
     * @param  string|list<string>  $sum
     * @param  list<string>  $marks
     * @param  list<string|null>  $offered
     */
    #[DataProvider('corrections')]
    public function test_the_sum_follows_the_corrected_number(string|array $count, string|array $price, string|array $sum, ?string $amount, array $marks, array $offered): void
    {
        $line = $this->line('кг', $count, $price, $sum);
        $this->assertSame([$amount, $marks, $offered], [$line['amount'], array_column($line['marks'], 'value'), array_column($line['options'], 'amount')]);
    }

    public function test_a_corrected_count_of_sacks_beside_the_price_of_a_kilogram(): void
    {
        $line = $this->line('меш', ['2', '3'], '18 000', '1 350 000', 'Рис 25 кг');
        $this->assertSame(['50', '900000.00', ['corrected']], [$line['quantity'], $line['amount'], array_column($line['marks'], 'value')]);
    }

    /** 18 000 beside two sacks of 25: for a sack, or for a kilogram? */
    public function test_the_price_of_a_sack_or_of_a_kilogram(): void
    {
        $is = function (string $price, ?string $known) {
            $line = $this->line('меш', '2', $price, '', 'Рис 25 кг', $known);

            return [$line['amount'], array_column($line['marks'], 'value'), array_column($line['options'], 'amount')];
        };
        // The last price tells
        $this->assertSame(['900000.00', [], []], $is('18 000', '17500'));
        $this->assertSame(['900000.00', [], []], $is('450 000', '17500'));
        $this->assertSame(['900000.00', [], []], $is('18 000', '12000'), 'dearer than last time, and no sack costs that little');
        // Nobody can: both are offered
        $this->assertSame(['36000.00', ['unsure'], ['36000.00', '900000.00']], $is('18 000', null));
        $this->assertSame(['unsure'], array_slice($is('18 000', '1')[1], 0, 1), 'like neither');
        // The sum stands there: nothing to ask
        $line = $this->line('меш', '2', '18 000', '900 000', 'Рис 25 кг');
        $this->assertSame(['900000.00', []], [$line['amount'], $line['marks']]);
    }

    /**
     * @param  string|list<string>  $count
     * @param  string|list<string>  $price
     * @param  string|list<string>  $sum
     * @return array<string, mixed>
     */
    private function line(string $unit, string|array $count, string|array $price, string|array $sum, string $name = 'Tovar', ?string $known = null): array
    {
        $number = fn (string|array $seen) => is_array($seen) ? ['state' => 'corrected', 'seen' => $seen] : ['state' => 'clear', 'printed' => $seen];
        $page = Paper::of(new PictureAnswer(['readable' => true, 'lines' => [[
            'name' => $name, 'unit' => $unit, 'pack' => '', 'count' => $number($count), 'price' => $number($price), 'sum' => $number($sum), 'kept' => 'kg', 'sure' => true,
        ]]], 900, 1000), []);
        $this->assertNotNull($page);

        return LineNumbers::of($page['lines'][0], MenuUnit::KG, known: $known, priced: true);
    }
}
