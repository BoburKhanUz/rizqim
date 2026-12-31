<?php

namespace App\Domain\MenuPhoto;

use App\Features\Features;
use App\Http\Middleware\BindTenant;
use App\Http\Middleware\EnsureFeature;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The routes of entering a menu from photos: 403 `menu_photo_off` unless MenuPhoto::onFor() the caller's store. As the
 * `feature` middleware, which knows only the store's flag.
 */
class EnsureMenuPhoto
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!MenuPhoto::onFor(BindTenant::storeOf($request->user()))) {
            return response()->json([
                'success' => false,
                'message' => "Menyuni rasmdan kiritish restoraningiz uchun yoqilmagan.",
                'data' => ['reason' => EnsureFeature::reason(Features::MENU_PHOTO)],
            ], 403);
        }

        return $next($request);
    }
}
