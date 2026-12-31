<?php

namespace App\Domain\StockPhoto;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\StockImport;
use App\Models\User;
use App\Enums\MenuUnit;
use App\Enums\StockRowUnit;
use LogicException;
use App\Domain\PhotoImport\PhotoImports;
use App\Domain\PhotoImport\ReadPhoto;
use App\Models\StockImportPhoto;
use Illuminate\Http\Request;

/**
 * An import of a stock receipt from photos: being built.
 *
 * @extends PhotoImports<StockImport>
 */
final class StockImports extends PhotoImports
{
    public const PHOTOS_MAX = 4;

    protected static function settings(): string { return 'stock.photo'; }
    protected static function folder(): string { return 'stock-imports'; }
    protected static function imports(): string { return StockImport::class; }
    protected static function photos(): string { return StockImportPhoto::class; }
    protected static function refused(): string { return StockImportRefused::class; }
    protected function reading(int $photoId, int $storeId): ReadPhoto { throw new LogicException('Not built yet'); }

    public function open(Branch $branch): ?StockImport
    {
        return $this->ofStore((int) $branch->store_id)->where('branch_id', $branch->id)->open()->with('photos')->first();
    }

    /** @return array<string, mixed> */
    public function present(StockImport $import, User $user, bool $seesMoney): array { throw new LogicException('Not built yet'); }

    public function start(Branch $branch, array $pictures, ?CashMovement $expense, User $user, Request $request): StockImport { throw new LogicException('Not built yet'); }

    /**
     * @return array{receipt_uuid: string, lines: int, created: int, total: string, already: bool}
     */
    public function apply(StockImport $import, array $paper, array $lines, array $seen, User $user, bool $seesMoney): array { throw new LogicException('Not built yet'); }
}
