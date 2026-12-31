<?php

namespace Tests\Unit\DayStory;

use App\Domain\Pos\Reports\DayStory\DayStoryText;
use App\Domain\Pos\Reports\DayStory\StoryReasonKind;
use App\Domain\Pos\Reports\DayStory\StoryChannel;
use PHPUnit\Framework\TestCase;

/** The day story's lines of the nightly Telegram messages (DayStoryText). */
class DayStoryTextTest extends TestCase
{
    /**
     * @param  list<array<string, mixed>>  $reasons
     * @return array<string, mixed>
     */
    private function story(string $difference, array $reasons = [], string $other = '0.00', string $base = '2026-12-23'): array
    {
        return [
            'date' => '2026-12-30', 'state' => 'compared', 'holiday' => false, 'mode' => 'profit', 'compared_value' => null, 'base_date' => $base, 'difference' => $difference, 'direction' => str_starts_with($difference, '-') ? 'down' : 'up', 'other' => $other,
            'reasons' => array_map(fn (array $reason) => $reason + ['name' => null, 'branch' => null, 'channel' => null, 'at' => null, 'price' => null, 'base_price' => null], $reasons),
        ];
    }

    public function test_the_drawn_message(): void
    {
        $story = $this->story('-970000.00', [
            ['kind' => 'sold_out', 'amount' => '-585200.00', 'name' => "Lag'mon", 'at' => '14:10'],
            ['kind' => 'discount', 'amount' => '-296800.00'],
            ['kind' => 'ingredient_price', 'amount' => '-238000.00', 'name' => "Go'sht"],
            ['kind' => 'channel_orders', 'amount' => '150000.00', 'channel' => 'online'],
        ]);

        $this->assertSame("O'tgan chorshanbadan 970 000 so'm kam", DayStoryText::comparison($story));
        $this->assertSame([
            'Nega kamaydi',
            "Lag'mon 14:10 da tugadi: −585 200",
            "Chegirma ko'proq berildi: −296 800",
            "Go'sht qimmatlashdi: −238 000",
            "Onlayn buyurtma ko'paydi: +150 000",
        ], DayStoryText::reasons($story));
    }

    public function test_every_kind_has_its_words_both_ways(): void
    {
        $line = fn (array $reason, string $mode = 'profit') => DayStoryText::reasons(['mode' => $mode] + $this->story('970000.00', [$reason]))[1];
        $said = [];
        foreach (StoryReasonKind::cases() as $kind) {
            foreach (['-20000.00', '20000.00'] as $amount) {
                foreach (in_array($kind, [StoryReasonKind::CHANNEL_ORDERS, StoryReasonKind::AVERAGE_BILL], true) ? StoryChannel::cases() : [null] as $channel) {
                    $said[] = $line(['kind' => $kind->value, 'amount' => $amount, 'name' => 'Manti', 'channel' => $channel?->value, 'at' => '14:10', 'quantity' => '5', 'base_quantity' => '20', 'unit' => 'piece', 'price' => '80000.00', 'base_price' => '40000.00']);
                }
            }
        }
        $this->assertSame([
            "Filialda sotuv bo'lmadi (Manti): −20 000", "Filialda sotuv bo'lmadi (Manti): +20 000",
            "Filial sotuvi qo'shildi (Manti): −20 000", "Filial sotuvi qo'shildi (Manti): +20 000",
            "Zarar keltiradigan Manti ko'p sotildi: −20 000\nHar biri 80 000 so'm zarar keltiradi. 20 ta edi, 5 ta sotildi.", "Zarar keltiradigan Manti kam sotildi: +20 000\nHar biri 80 000 so'm zarar keltiradi. 20 ta edi, 5 ta sotildi.",
            'Manti 14:10 da tugadi: −20 000', 'Manti 14:10 da tugadi: +20 000',
            'Manti 14:10 da sotuvdan olindi: −20 000', 'Manti 14:10 da sotuvdan olindi: +20 000',
            "Manti kun bo'yi sotuvda bo'lmadi: −20 000", "Manti kun bo'yi sotuvda bo'lmadi: +20 000",
            'Manti kamroq sotildi: −20 000', "Manti ko'proq sotildi: +20 000",
            'Zalda buyurtma kamaydi: −20 000', 'Olib ketish kamaydi: −20 000', 'Agregator buyurtmasi kamaydi: −20 000', 'Onlayn buyurtma kamaydi: −20 000',
            "Zalda buyurtma ko'paydi: +20 000", "Olib ketish ko'paydi: +20 000", "Agregator buyurtmasi ko'paydi: +20 000", "Onlayn buyurtma ko'paydi: +20 000",
            "Zalda o'rtacha chek kichraydi (40 000 → 80 000): −20 000", "Olib ketishda o'rtacha chek kichraydi (40 000 → 80 000): −20 000",
            "Agregatorda o'rtacha chek kichraydi (40 000 → 80 000): −20 000", "Onlayn buyurtmada o'rtacha chek kichraydi (40 000 → 80 000): −20 000",
            "Zalda o'rtacha chek kattalashdi (40 000 → 80 000): +20 000", "Olib ketishda o'rtacha chek kattalashdi (40 000 → 80 000): +20 000",
            "Agregatorda o'rtacha chek kattalashdi (40 000 → 80 000): +20 000", "Onlayn buyurtmada o'rtacha chek kattalashdi (40 000 → 80 000): +20 000",
            "Qo'shimchalar foydasi kamaydi: −20 000", "Qo'shimchalar foydasi ko'paydi: +20 000",
            "Chegirma ko'proq berildi: −20 000", 'Chegirma kamroq berildi: +20 000',
            'Manti narxi tushdi: −20 000', 'Manti narxi oshdi: +20 000',
            'Manti qimmatlashdi: −20 000', 'Manti arzonlashdi: +20 000',
            'Taomlar tannarxi oshdi: −20 000', 'Taomlar tannarxi tushdi: +20 000',
        ], $said);
        $this->assertSame("Qo'shimchalar tushumi ko'paydi: +20 000", $line(['kind' => 'additions', 'amount' => '20000.00'], 'revenue'));
        $this->assertSame('Manti (Chilonzor) 14:10 da tugadi: −20 000', $line(['kind' => 'sold_out', 'amount' => '-20000.00', 'name' => 'Manti', 'at' => '14:10', 'branch' => 'Chilonzor']));
        $this->assertSame("Zarar keltiradigan Osh (Olib ketishda, Chilonzor) kam sotildi: +13 500\nHar kilosi 9 000 so'm zarar keltiradi. 1,5 kg edi, bu kuni sotilmadi.",
            $line(['kind' => 'sold_at_loss', 'amount' => '13500.00', 'name' => 'Osh', 'channel' => 'takeaway', 'branch' => 'Chilonzor', 'quantity' => '0', 'base_quantity' => '1.5', 'unit' => 'kg', 'price' => '9000.00']));
    }

    public function test_the_rest_a_day_without_a_reason_and_one_almost_the_same(): void
    {
        $dish = ['kind' => 'dish_quantity', 'amount' => '500000.00', 'name' => "Uzun\n*nom* <b>" . str_repeat('a', 80)];
        $lines = DayStoryText::reasons($this->story('400000.00', [$dish], '-100000.00'));
        $this->assertSame(["Nega ko'paydi", 'Uzun *nom* <b>' . str_repeat('a', 45) . "… ko'proq sotildi: +500 000", 'Boshqa sabablar: −100 000'], $lines);
        // Less than half a so'm: nothing to say
        $this->assertCount(2, DayStoryText::reasons($this->story('400000.40', [$dish], '0.40')));

        $this->assertSame(["Nega kamaydi: bitta katta sabab topilmadi"], DayStoryText::reasons($this->story('-400000.00', [], '-400000.00')));

        $same = ['direction' => 'same'] + $this->story('1000.00', [], '1000.00');
        $this->assertSame([], DayStoryText::reasons($same));
        $this->assertSame("O'tgan chorshanba bilan deyarli bir xil", DayStoryText::comparison($same));
        $this->assertSame("taomlar tushumi o'tgan chorshanba bilan deyarli bir xil", DayStoryText::comparison($same, 'taomlar tushumi '));
        $this->assertSame("16-dekabr, chorshanbadan 1 000 so'm ko'p", DayStoryText::comparison($this->story('1000.00', [], '0', '2026-12-16')));
        $this->assertSame("O'tgan chorshanbadan 1 000 so'm ko'p (faqat retsepti o'zgarmagan taomlar solishtirildi)", DayStoryText::comparison(['compared_value' => '5000.00'] + $this->story('1000.00')));
        $this->assertSame("Bayram kunida o'tgan chorshanbadan 1 000 so'm ko'p", DayStoryText::comparison(['holiday' => true] + $this->story('1000.00')));
        $this->assertSame("taomlar tushumi bayram kunida o'tgan chorshanbadan 1 000 so'm kam", DayStoryText::comparison(['holiday' => true] + $this->story('-1000.00'), 'taomlar tushumi '));
        $this->assertNull(DayStoryText::comparison(null));
        $this->assertNull(DayStoryText::comparison(['direction' => 'none', 'state' => 'base_open'] + $this->story('0')));
    }
}
