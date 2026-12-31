<?php

namespace App\Domain\StockPhoto;

use App\Features\Features;
use App\Http\Middleware\BindTenant;
use App\Http\Middleware\EnsureFeature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The routes of entering a stock receipt from a photo: 403 `stock_photo_off` unless StockPhoto::onFor() the caller's store. */
class EnsureStockPhoto
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!StockPhoto::onFor(BindTenant::storeOf($request->user()))) {
            return response()->json([
                'success' => false,
                'message' => "Kirimni rasmdan kiritish restoraningiz uchun yoqilmagan.",
                'data' => ['reason' => EnsureFeature::reason(Features::STOCK_PHOTO)],
            ], 403);
        }

        return $next($request);
    }
}
