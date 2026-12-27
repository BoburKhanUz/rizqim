<?php

namespace App\Domain\AreaDemand;

use App\Models\District;
use App\Models\Region;

/**
 * The region and district of a request, as rows of the platform's own reference data (regions / districts, Tizim →
 * Viloyatlar va tumanlar). What the client sends is only a hint: a name is kept when it means exactly one row of
 * that list, and the row's own spelling is what is stored. Anything else (a street, a house, a typed sentence) is
 * dropped, so no free text of a customer reaches the table or the control centre's demand list.
 *
 * A row counts whether or not it is switched on: `is_active` says where the platform works today, and a request is
 * made exactly where it does not yet.
 *
 * The matching is the Mini App's (features/address/placeNames.ts): Latin or Cyrillic, any apostrophe, any case,
 * "tuman" / "tumani" / "rayon"; "Andijon tumani" and "Andijon shahri" are different places, and a name without its
 * kind is a city's ("Toshkent" is "Toshkent shahri"). A row is known by its Uzbek and its Russian name (the geocoder
 * uses Russian where OpenStreetMap has no Uzbek), and an office names its place ("Nukus shahri hokimiyati"). Names
 * are compared whole, never by stem or likeness. Both matchers run tests/Fixtures/place_name_cases.json.
 */
final class PlaceNames
{
    private const DISTRICT = 'tumani';

    private const CITY = 'shahri';

    private const REGION = 'viloyati';

    private const CYRILLIC = [
        'а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'yo', 'ж' => 'j', 'з' => 'z',
        'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm', 'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r',
        'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'x', 'ц' => 's', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sh',
        'ъ' => '', 'ы' => 'i', 'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'ў' => 'o', 'қ' => 'q', 'ғ' => 'g',
        'ҳ' => 'h',
    ];

    private const KINDS = [
        'tumani' => self::DISTRICT, 'tuman' => self::DISTRICT, 'rayon' => self::DISTRICT,
        'shahri' => self::CITY, 'shahar' => self::CITY, 'gorod' => self::CITY,
        'viloyati' => self::REGION, 'viloyat' => self::REGION, 'oblast' => self::REGION, 'respublikasi' => self::REGION,
    ];

    private const OFFICE_WORDS = ['hokimiyati', 'hokimiyat', 'hokimligi', 'hokimlik', 'xokimiyati', 'xokimiyat', 'xokimligi', 'xokimlik'];

    /** Spellings a list once had, by the right one: texts already stored or typed with them still mean the place */
    private const OLD_SPELLINGS = ['angiren' => 'angren'];

    /** Longer than any real name: such a text is not looked at */
    private const MAX_LENGTH = 80;

    /**
     * The reference rows the two names mean, by their own names; null for a name that means no row, or more than one.
     * A district is kept with its region (the district's own, when the region was not named or not recognised).
     *
     * @return array{region: string|null, district: string|null}
     */
    public static function canonical(mixed $region, mixed $district): array
    {
        $regionName = self::parse($region);
        $districtName = self::parse($district);
        if ($regionName === null && $districtName === null) {
            return ['region' => null, 'district' => null];
        }

        // Every column, not a list with name_ru: an earlier data migration calls this before that column exists
        $regions = Region::query()->orderBy('id')->get();
        $foundRegion = $regionName === null ? null : self::only($regions->filter(
            fn (Region $row) => self::isRow($regionName, $row)
        )->values()->all());

        $foundDistrict = null;
        if ($districtName !== null) {
            $foundDistrict = self::only(District::query()
                ->when($foundRegion !== null, fn ($query) => $query->where('region_id', $foundRegion->getKey()))
                ->orderBy('id')
                ->get()
                ->filter(fn (District $row) => self::isRow($districtName, $row))
                ->values()
                ->all());
            $foundRegion ??= $foundDistrict === null ? null : $regions->firstWhere('id', $foundDistrict->getAttribute('region_id'));
        }

        return [
            'region' => $foundRegion === null ? null : (string) $foundRegion->getAttribute('name_uz'),
            'district' => $foundDistrict === null || $foundRegion === null ? null : (string) $foundDistrict->getAttribute('name_uz'),
        ];
    }

    /**
     * Whether two spellings are the same name of the same place.
     */
    public static function samePlace(string $one, string $other): bool
    {
        $named = self::parse($one);

        return $named !== null && self::same($named, $other);
    }

    /**
     * @param  array{base: string, kind: string|null}  $named
     */
    private static function isRow(array $named, Region|District $row): bool
    {
        return self::same($named, (string) $row->getAttribute('name_uz')) || self::same($named, (string) $row->getAttribute('name_ru'));
    }

    /**
     * @template T of \Illuminate\Database\Eloquent\Model
     *
     * @param  array<int, T>  $rows
     * @return T|null the row when there is exactly one
     */
    private static function only(array $rows)
    {
        return count($rows) === 1 ? $rows[0] : null;
    }

    /**
     * @param  array{base: string, kind: string|null}  $named
     */
    private static function same(array $named, string $listed): bool
    {
        $row = self::parse($listed);

        return $row !== null && $named['base'] === $row['base'] && ($named['kind'] ?? self::CITY) === ($row['kind'] ?? self::CITY);
    }

    /**
     * @return array{base: string, kind: string|null}|null null for what cannot be a name at all
     */
    private static function parse(mixed $name): ?array
    {
        if (!is_string($name) || mb_strlen($name) > self::MAX_LENGTH || !mb_check_encoding($name, 'UTF-8')) {
            return null;
        }

        $text = strtr(mb_strtolower($name), self::CYRILLIC);
        $text = (string) preg_replace("/['‘’ʻʼ`´]/u", '', $text);
        $kind = null;
        $base = [];
        foreach (preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (isset(self::KINDS[$word])) {
                $kind = self::KINDS[$word];
            } elseif (!in_array($word, self::OFFICE_WORDS, true)) {
                $base[] = $word;
            }
        }

        $base = implode(' ', $base);

        return $base === '' ? null : ['base' => self::OLD_SPELLINGS[$base] ?? $base, 'kind' => $kind];
    }
}
