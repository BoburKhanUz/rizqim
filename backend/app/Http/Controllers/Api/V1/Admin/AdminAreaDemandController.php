<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Models\AreaDemandRequest;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Wave X7: Ovqatxonalar → Talab. Where customers wait for a store: the open "Do'kon ochilsa xabar bering" requests
 * counted by the geocoder's region and district names. Counts only: no customer and no point leaves the table.
 * admin.stores.view.
 */
#[Group('Admin')]
class AdminAreaDemandController extends AdminController
{
    private const ROWS = 200;

    /**
     * Demand by area
     *
     * Open requests by region and district, the biggest first (up to 200 rows), each with how many were made in the
     * last 30 days; `total` and `last_30_days` count every open request. A request without a name (the geocoder gave
     * none) is counted under null.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: array{total: int, last_30_days: int, rows: list<array{region: string|null, district: string|null, open: int, last_30_days: int}>}}')]
    public function index(): JsonResponse
    {
        $since = now()->subDays(30);
        $open = fn () => AreaDemandRequest::query()->where('status', AreaDemandRequest::OPEN);

        $rows = $open()
            ->select('region', 'district')
            ->selectRaw('count(*) as open_count')
            ->selectRaw('sum(case when created_at >= ? then 1 else 0 end) as recent_count', [$since])
            ->groupBy('region', 'district')
            ->orderByDesc(DB::raw('count(*)'))
            ->orderBy('region')
            ->orderBy('district')
            ->limit(self::ROWS)
            ->toBase()
            ->get();

        return $this->success([
            'total' => $open()->count(),
            'last_30_days' => $open()->where('created_at', '>=', $since)->count(),
            'rows' => $rows->map(fn (object $row) => [
                'region' => $row->region,
                'district' => $row->district,
                'open' => (int) $row->open_count,
                'last_30_days' => (int) $row->recent_count,
            ])->values()->all(),
        ]);
    }
}
