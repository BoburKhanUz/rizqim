<?php

namespace App\Domain\MenuPhoto\Printed;

use App\Domain\MenuPhoto\MenuImports;
use App\Domain\PhotoImport\NameKey;
use App\Enums\MenuPriceDoubt;

/**
 * The dishes of an import's photos as one list, in the order of the paper: a dish found twice is there once, a price with a
 * wrong number of zeros is left empty, a dish the menu has already says so.
 *
 * @phpstan-import-type Dish from DishList
 * @phpstan-import-type Box from DishList
 * @phpstan-import-type Variant from DishList
 * @phpstan-type Existing array{product_id: int, variant_id: int|null, price: int|null}
 * @phpstan-type OnMenu array{product_id: int, variants: list<array{id: int, name: string|null, unit: string, price: int}>}
 * @phpstan-type Item array{key: string, photo: int, box: Box|null, name: string, heading: string, category_id: int|null, variants: list<Variant>, existing: Existing|null}
 */
final class ImportItems
{
    /** Two prices of one size: the higher is so many times the lower at most */
    private const NEAR = 1.3;

    /** An item's name within its import: the photo's number and the dish's place on it, both from 1. */
    public static function key(int $photo, int $index): string
    {
        return $photo . '-' . ($index + 1);
    }

    /**
     * @param  array<int, list<Dish>>  $photos  a photo's number => its dishes
     * @param  array<string, OnMenu>  $menu  NameKey => the store's dish of that name
     * @return list<Item>
     */
    public static function of(array $photos, array $menu): array
    {
        $items = [];
        $seen = [];
        foreach ($photos as $n => $dishes) {
            foreach ($dishes as $index => $dish) {
                $name = NameKey::of($dish['name']);
                $same = $name . '|' . json_encode(array_map(fn (array $variant) => ['name' => NameKey::of((string) $variant['name'])] + $variant, $dish['variants']));
                if ($name !== '' && isset($seen[$same])) {
                    continue;
                }
                $seen[$same] = true;
                $items[] = [
                    'key' => self::key($n, $index),
                    'photo' => $n,
                    'box' => $dish['box'],
                    'name' => $dish['name'],
                    'heading' => $dish['heading'],
                    'category_id' => $dish['category_id'],
                    'variants' => $dish['variants'],
                    'existing' => $name !== '' && isset($menu[$name]) ? self::existing($menu[$name], $dish['variants']) : null,
                ];
            }
        }

        return self::withoutWrongZeros($items);
    }

    /**
     * @param  OnMenu  $dish
     * @param  list<Variant>  $variants
     * @return Existing
     */
    private static function existing(array $dish, array $variants): array
    {
        // Two sizes against one, half a portion against a whole one, or a portion against a kilo: which price stands for which is
        // a person's to say
        $one = count($variants) === 1 && count($dish['variants']) === 1 && $variants[0]['unit'] === $dish['variants'][0]['unit']
            && self::sameSize($variants[0], $dish['variants'][0]) ? $dish['variants'][0] : null;

        return ['product_id' => $dish['product_id'], 'variant_id' => $one['id'] ?? null, 'price' => $one['price'] ?? null];
    }

    /**
     * Whether two sizes may be one: the same name, or the paper names none. A size on the paper against a dish whose only variant
     * is called nothing: while the prices are near. "Yarim" for 24 000 is not the portion of 38 000.
     *
     * @param  Variant  $paper
     * @param  array{id: int, name: string|null, unit: string, price: int}  $menu
     */
    private static function sameSize(array $paper, array $menu): bool
    {
        $nameless = ['', NameKey::of(MenuImports::ONLY_VARIANT)];
        $onPaper = NameKey::of((string) $paper['name']);
        $onMenu = NameKey::of((string) $menu['name']);
        if ($onPaper === $onMenu || in_array($onPaper, $nameless, true)) {
            return true;
        }

        return in_array($onMenu, $nameless, true) && $paper['price'] !== null
            && max($paper['price'], $menu['price']) <= self::NEAR * min($paper['price'], $menu['price']);
    }

    /**
     * Compared by heading and unit: a kilo's price says nothing about a portion's.
     *
     * @param  list<Item>  $items
     * @return list<Item>
     */
    private static function withoutWrongZeros(array $items): array
    {
        $groups = [];
        foreach ($items as $i => $item) {
            // Dishes without a heading have only their photo in common
            $heading = NameKey::of($item['heading']);
            foreach ($item['variants'] as $v => $variant) {
                if ($variant['price'] !== null) {
                    $groups[($heading !== '' ? $heading : "#{$item['photo']}") . '|' . $variant['unit']][] = [$i, $v, $variant['price']];
                }
            }
        }
        foreach ($groups as $group) {
            $prices = array_column($group, 2);
            foreach ($group as $index => [$i, $v, $price]) {
                $likely = PriceZeros::likely($prices, $index);
                if ($likely !== null) {
                    $items[$i]['variants'][$v] = array_replace($items[$i]['variants'][$v], ['price' => null, 'reason' => MenuPriceDoubt::ZEROS->value, 'options' => [$likely, $price]]);
                }
            }
        }

        return $items;
    }
}
