<?php

namespace App\Domain\StockPhoto\Printed;

use App\Domain\PhotoImport\NameKey;
use App\Enums\MenuUnit;
use App\Enums\StockPackUnit;
use App\Enums\StockRowUnit;

/**
 * What a store calls its goods, and which of them a line of a paper is: the ingredient this store said it was last time, else
 * one of the same name (an archived one too: it comes back), else the reader's pick out of our list, else a new one.
 *
 * @phpstan-type Known array{id: int, name: string, base: MenuUnit|null, prepared: bool, archived: bool}
 * @phpstan-type Remembered array{ingredient_id: int, unit: StockRowUnit, pack_each: string|null, pack_unit: StockPackUnit|null, piece_each: string|null, piece_unit: StockRowUnit|null}
 */
final class Goods
{
    /** A bought one of something the kitchen also makes itself */
    private const BOUGHT = ' (sotib olingan)';

    private const NAME_MAX = 120;

    /** @var array<int, Known> */
    private array $byId = [];

    /** @var array<string, Known> */
    private array $byName = [];

    /**
     * @param  list<Known>  $ingredients  of two with one name the first counts
     * @param  array<string, Remembered>  $remembered  NameKey of the printed name => what it was
     */
    public function __construct(array $ingredients, private readonly array $remembered)
    {
        foreach ($ingredients as $ingredient) {
            $this->byId[$ingredient['id']] = $ingredient;
            $key = NameKey::of($ingredient['name']);
            if ($key !== '') {
                $this->byName[$key] ??= $ingredient;
            }
        }
    }

    /**
     * @return Remembered|null
     */
    public function remembered(string $printed): ?array
    {
        $kept = $this->remembered[NameKey::of($printed)] ?? null;

        // Archived, prepared or deleted since: what was said about it says nothing now
        return $kept !== null && self::receivable($this->byId[$kept['ingredient_id']] ?? null) ? $kept : null;
    }

    /**
     * @param  string  $printed  the name on the paper
     * @param  int|null  $picked  the reader's pick
     * @param  string  $newName  what the reader would call it
     * @return array{ingredient: Known|null, new: string|null, read: bool} one of the two; read: the reader's word alone says so
     */
    public function find(string $printed, ?int $picked, string $newName): array
    {
        $kept = $this->remembered($printed);
        if ($kept !== null) {
            return ['ingredient' => $this->byId[$kept['ingredient_id']], 'new' => null, 'read' => false];
        }
        foreach ([$printed, PackSize::cut($printed)] as $name) {
            $same = $this->byName[NameKey::of($name)] ?? null;
            if ($same !== null) {
                return $this->taken($same) + ['read' => false];
            }
        }
        if ($picked !== null && isset($this->byId[$picked])) {
            return $this->taken($this->byId[$picked]) + ['read' => true];
        }
        $newName = trim(mb_substr($newName === '' ? PackSize::cut($printed) : $newName, 0, self::NAME_MAX));
        $same = $this->byName[NameKey::of($newName)] ?? null;

        return ($same !== null ? $this->taken($same)
            : ['ingredient' => null, 'new' => mb_strtoupper(mb_substr($newName, 0, 1)) . mb_substr($newName, 1)]) + ['read' => true];
    }

    /**
     * One of ours. One the kitchen makes itself is not received: what was bought is another ingredient. One without a unit
     * gets its unit here, so it goes the way of a new one, under its own name.
     *
     * @param  Known  $ingredient
     * @return array{ingredient: Known|null, new: string|null}
     */
    private function taken(array $ingredient): array
    {
        if ($ingredient['prepared']) {
            $bought = $ingredient['name'] . self::BOUGHT;
            $same = $this->byName[NameKey::of($bought)] ?? null;
            if ($same !== null && self::receivable($same)) {
                return ['ingredient' => $same, 'new' => null];
            }

            return ['ingredient' => null, 'new' => mb_substr($ingredient['name'], 0, self::NAME_MAX - mb_strlen(self::BOUGHT)) . self::BOUGHT];
        }

        return $ingredient['base'] === null ? ['ingredient' => null, 'new' => $ingredient['name']]
            : ['ingredient' => $ingredient, 'new' => null];
    }

    /**
     * @param  Known|null  $ingredient
     */
    private static function receivable(?array $ingredient): bool
    {
        return $ingredient !== null && !$ingredient['prepared'] && $ingredient['base'] !== null;
    }
}
