<?php

namespace App\Domain\Pos\Reports\DayStory;

use App\Domain\Pos\Reports\DayReportText;
use App\Enums\MenuUnit;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The day story (DayStory::build) as the lines of the nightly Telegram messages: what it is compared with, and the reasons,
 * one short line each. Plain text, like DayReportText; the sums are whole so'm, half up.
 */
final class DayStoryText
{
    private const MONTHS = [1 => 'yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];

    /**
     * "O'tgan chorshanbadan 970 000 so'm kam"; null when there is nothing to compare with.
     *
     * @param  array<string, mixed>|null  $story  DayStory::SHAPE
     * @param  string|null  $what  what is compared, put before it ("taomlar tushumi o'tgan …")
     */
    public static function comparison(?array $story, ?string $what = null): ?string
    {
        if ($story === null || $story['state'] !== StoryState::COMPARED->value) {
            return null;
        }
        $day = CarbonImmutable::parse((string) $story['base_date'], 'UTC');
        $weekday = DayReportText::WEEKDAYS[$day->dayOfWeekIso];
        // Farther than a week back it is no longer "the last Wednesday"
        $name = ($story['holiday'] ? 'bayram kunida ' : '')
            . (CarbonImmutable::parse((string) $story['date'], 'UTC')->subWeek()->equalTo($day) ? "o'tgan {$weekday}" : $day->day . '-' . self::MONTHS[$day->month] . ", {$weekday}");
        $name = $what === null ? mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1) : $what . $name;

        return match (StoryDirection::from((string) $story['direction'])) {
            StoryDirection::UP => "{$name}dan " . DayReportText::som($story['difference']) . " ko'p",
            StoryDirection::DOWN => "{$name}dan " . DayReportText::som(Money::of($story['difference'])->abs()->toString()) . ' kam',
            default => "{$name} bilan deyarli bir xil",
        } . ($story['compared_value'] !== null ? " (faqat retsepti o'zgarmagan taomlar solishtirildi)" : '');
    }

    /**
     * "Nega kamaydi" and a line per reason; empty when nothing changed enough to be explained.
     *
     * @param  array<string, mixed>|null  $story  DayStory::SHAPE
     * @return list<string>
     */
    public static function reasons(?array $story): array
    {
        if ($story === null || !in_array($story['direction'], [StoryDirection::UP->value, StoryDirection::DOWN->value], true)) {
            return [];
        }
        $title = $story['direction'] === StoryDirection::UP->value ? "Nega ko'paydi" : 'Nega kamaydi';
        if ($story['reasons'] === []) {
            return ["{$title}: bitta katta sabab topilmadi"];
        }
        $lines = [$title, ...array_map(fn (array $reason) => self::reason($reason, StoryMode::from((string) $story['mode'])) . ': ' . self::signed((string) $reason['amount']) . self::under($reason), $story['reasons'])];
        $other = self::signed((string) $story['other']);

        return $other === '0' ? $lines : [...$lines, "Boshqa sabablar: {$other}"];
    }

    /**
     * @param  array<string, mixed>  $reason  DayStory::REASON
     */
    private static function reason(array $reason, StoryMode $mode): string
    {
        $up = Money::of($reason['amount'])->isPositive();
        $name = DayReportText::clip((string) $reason['name'], 60);
        $here = $name . ($reason['branch'] !== null ? ' (' . DayReportText::clip((string) $reason['branch'], 40) . ')' : '');
        $channel = $reason['channel'] !== null ? StoryChannel::from((string) $reason['channel']) : null;

        return match (StoryReasonKind::from((string) $reason['kind'])) {
            StoryReasonKind::BRANCH_CLOSED => "Filialda sotuv bo'lmadi ({$name})",
            StoryReasonKind::BRANCH_OPENED => "Filial sotuvi qo'shildi ({$name})",
            // Fewer sold is a plus: the row is about the number, the loss of each stands under it
            StoryReasonKind::SOLD_AT_LOSS => "Zarar keltiradigan {$name}" . self::place($reason['branch'], $channel) . ($up ? ' kam sotildi' : " ko'p sotildi"),
            StoryReasonKind::SOLD_OUT => "{$here} {$reason['at']} da tugadi",
            StoryReasonKind::TAKEN_OFF => "{$here} {$reason['at']} da sotuvdan olindi",
            StoryReasonKind::NOT_ON_SALE => "{$here} kun bo'yi sotuvda bo'lmadi",
            StoryReasonKind::DISH_QUANTITY => $name . ($up ? " ko'proq sotildi" : ' kamroq sotildi'),
            StoryReasonKind::CHANNEL_ORDERS => match ($channel) {
                StoryChannel::TAKEAWAY => 'Olib ketish',
                StoryChannel::AGGREGATOR => 'Agregator buyurtmasi',
                StoryChannel::ONLINE => 'Onlayn buyurtma',
                default => 'Zalda buyurtma',
            } . ($up ? " ko'paydi" : ' kamaydi'),
            StoryReasonKind::AVERAGE_BILL => self::at($channel) . " o'rtacha chek" . ($up ? ' kattalashdi' : ' kichraydi') . ' (' . DayReportText::plain($reason['base_price']) . ' → ' . DayReportText::plain($reason['price']) . ')',
            StoryReasonKind::ADDITIONS => "Qo'shimchalar " . ($mode === StoryMode::PROFIT ? 'foydasi' : 'tushumi') . ($up ? " ko'paydi" : ' kamaydi'),
            StoryReasonKind::DISCOUNT => 'Chegirma ' . ($up ? 'kamroq' : "ko'proq") . ' berildi',
            StoryReasonKind::MENU_PRICE => "{$name} narxi" . ($up ? ' oshdi' : ' tushdi'),
            StoryReasonKind::INGREDIENT_PRICE => $name . ($up ? ' arzonlashdi' : ' qimmatlashdi'),
            StoryReasonKind::DISH_COST => 'Taomlar tannarxi' . ($up ? ' tushdi' : ' oshdi'),
        };
    }

    /**
     * The line under a reason; empty for most.
     *
     * @param  array<string, mixed>  $reason  DayStory::REASON
     */
    private static function under(array $reason): string
    {
        if ($reason['kind'] !== StoryReasonKind::SOLD_AT_LOSS->value) {
            return '';
        }

        return "\nHar " . self::one($reason) . ' ' . DayReportText::som($reason['price']) . ' zarar keltiradi. '
            . ((float) $reason['base_quantity'] > 0 ? self::pieces($reason, 'base_quantity') . ' edi, ' : 'Oldin sotilmagan edi, ')
            . ((float) $reason['quantity'] > 0 ? self::pieces($reason, 'quantity') . ' sotildi.' : 'bu kuni sotilmadi.');
    }

    /** " (Zalda, Chilonzor)": where it is so, when not everywhere */
    private static function place(?string $branch, ?StoryChannel $channel): string
    {
        $places = array_filter([$channel !== null ? self::at($channel) : null, $branch !== null ? DayReportText::clip($branch, 40) : null]);

        return $places === [] ? '' : ' (' . implode(', ', $places) . ')';
    }

    private static function at(?StoryChannel $channel): string
    {
        return match ($channel) {
            StoryChannel::TAKEAWAY => 'Olib ketishda',
            StoryChannel::AGGREGATOR => 'Agregatorda',
            StoryChannel::ONLINE => 'Onlayn buyurtmada',
            default => 'Zalda',
        };
    }

    /** @param  array<string, mixed>  $reason */
    private static function one(array $reason): string
    {
        return match (MenuUnit::tryFrom((string) $reason['unit'])) {
            MenuUnit::KG => 'kilosi',
            MenuUnit::LITRE => 'litri',
            default => 'biri',
        };
    }

    /** @param  array<string, mixed>  $reason */
    private static function pieces(array $reason, string $fact): string
    {
        $unit = MenuUnit::tryFrom((string) $reason['unit']) ?? MenuUnit::PIECE;

        return str_replace('.', ',', (string) $reason[$fact]) . ($unit === MenuUnit::PIECE ? ' ta' : ' ' . $unit->label());
    }

    private static function signed(string $amount): string
    {
        $text = DayReportText::plain($amount);

        return $text === '0' || Money::of($amount)->isNegative() ? $text : "+{$text}";
    }
}
