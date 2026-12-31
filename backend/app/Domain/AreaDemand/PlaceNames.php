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
     * Address texts with their regions and districts named in Uzbek: a comma-separated part that is a listed place written
     * in Cyrillic gets the row's own spelling ("Асакинский район" → "Asaka tumani"), every other part stays as it is
     * (streets are searched for by the name they have).
     *
     * A part without its kind may as well be a cafe or a mahalla, so it counts only at the end of the text, among the
     * regions and districts, and in its own region; it stays without a kind ("Андижан" → "Andijon").
     *
     * @param  list<string>  $addresses
     * @return list<string>
     */
    public static function inUzbek(array $addresses): array
    {
        if (!preg_grep('/\p{Cyrillic}/u', $addresses)) {
            return $addresses;
        }

        $regions = self::byName(Region::query()->orderBy('id')->get()->all());
        $districts = self::byName(District::query()->orderBy('id')->get()->all());

        return array_map(fn (string $address): string => self::addressInUzbek($address, $regions, $districts), $addresses);
    }

    /**
     * @param  array<string, array<int, Region>>  $regions
     * @param  array<string, array<int, District>>  $districts
     */
    private static function addressInUzbek(string $address, array $regions, array $districts): string
    {
        $parts = explode(',', $address);
        $regionId = null;
        $amongPlaces = true;

        // From the end: the region comes last and says whose districts the parts before it are
        foreach (array_reverse($parts, true) as $index => $part) {
            $named = self::parse(trim($part));
            $row = null;
            if ($named !== null && !$named['office'] && ($named['kind'] !== null || $amongPlaces)) {
                $key = self::key($named);
                $region = $named['kind'] !== null || $regionId === null ? self::only(array_values($regions[$key] ?? [])) : null;
                $regionId ??= $region?->getKey();

                $listed = $districts[$key] ?? [];
                $row = $region
                    ?? self::only(array_values(array_filter($listed, fn (District $district): bool => $district->getAttribute('region_id') === $regionId)))
                    ?? ($named['kind'] !== null ? self::only(array_values($listed)) : null);
            }

            $amongPlaces = $amongPlaces && $row !== null;
            if ($named !== null && $row !== null && preg_match('/\p{Cyrillic}/u', $part) === 1) {
                $uzbek = (string) $row->getAttribute('name_uz');
                $parts[$index] = str_replace(trim($part), $named['kind'] !== null ? $uzbek : (string) preg_replace('/\s+shahri$/ui', '', $uzbek), $part);
            }
        }

        return implode(',', $parts);
    }

    /**
     * @template T of Region|District
     *
     * @param  array<int, T>  $rows
     * @return array<string, array<int, T>> the rows by each of their two names, then by id
     */
    private static function byName(array $rows): array
    {
        $byName = [];
        foreach ($rows as $row) {
            foreach (['name_uz', 'name_ru'] as $column) {
                $name = self::parse($row->getAttribute($column));
                if ($name !== null) {
                    $byName[self::key($name)][(int) $row->getKey()] = $row;
                }
            }
        }

        return $byName;
    }

    /**
     * @param  array{base: string, kind: string|null, office: bool}  $name
     */
    private static function key(array $name): string
    {
        return $name['base'] . '|' . ($name['kind'] ?? self::CITY);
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
     * @param  array{base: string, kind: string|null, office: bool}  $named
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
     * @param  array{base: string, kind: string|null, office: bool}  $named
     */
    private static function same(array $named, string $listed): bool
    {
        $row = self::parse($listed);

        return $row !== null && self::key($named) === self::key($row);
    }

    /**
     * @return array{base: string, kind: string|null, office: bool}|null null for what cannot be a name at all
     */
    private static function parse(mixed $name): ?array
    {
        if (!is_string($name) || mb_strlen($name) > self::MAX_LENGTH || !mb_check_encoding($name, 'UTF-8')) {
            return null;
        }

        $text = strtr(mb_strtolower($name), self::CYRILLIC);
        $text = (string) preg_replace("/['‘’ʻʼ`´]/u", '', $text);
        $kind = null;
        $office = false;
        $base = [];
        foreach (preg_split('/[^a-z0-9]+/', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
            if (isset(self::KINDS[$word])) {
                $kind = self::KINDS[$word];
            } elseif (in_array($word, self::OFFICE_WORDS, true)) {
                $office = true;
            } else {
                $base[] = $word;
            }
        }

        $base = implode(' ', $base);

        return $base === '' ? null : ['base' => self::OLD_SPELLINGS[$base] ?? $base, 'kind' => $kind, 'office' => $office];
    }
}
