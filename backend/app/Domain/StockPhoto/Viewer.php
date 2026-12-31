<?php

namespace App\Domain\StockPhoto;

use App\Models\StockImport;
use App\Models\User;

/** Who looks at an import: what they may be shown and compared with (docs/STOCK.md §8). */
final readonly class Viewer
{
    public function __construct(
        public User $user,
        /** StockView::seesMoney */
        public bool $seesMoney,
        /** Bound to one branch; null: sees the whole store */
        public ?int $branchId,
    ) {}

    /** Without the right to see costs, only what they brought themselves: another's paper is full of prices */
    public function sees(StockImport $import): bool
    {
        return $this->seesMoney || $import->created_by === $this->user->id;
    }
}
