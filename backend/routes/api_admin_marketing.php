<?php

use App\Http\Controllers\Api\V1\Admin\AdminMarketingBannerController;
use App\Http\Controllers\Api\V1\Admin\AdminMarketingCampaignController;
use App\Http\Controllers\Api\V1\Admin\AdminMarketingCategoryController;
use App\Http\Controllers\Api\V1\Admin\AdminMarketingLookupController;
use App\Http\Controllers\Api\V1\Admin\AdminMarketingPromoCodeController;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

// P4-31: Marketing. Loaded from routes/api_admin.php inside the auth:admin group (prefix /api/v1/admin, names admin.*).
// Reads need admin.marketing.view; every change admin.marketing.manage and a `reason`; deleting also a step-up
// (admin.recent). The route name is the audit action.

$id = RowId::ROUTE_PATTERN;

Route::middleware('admin.can:marketing.view')->group(function () use ($id) {
    Route::get('/marketing/lookup', [AdminMarketingLookupController::class, 'index'])->name('marketing.lookup');

    Route::get('/marketing/promos', [AdminMarketingBannerController::class, 'index'])->name('marketing.promos');
    Route::get('/marketing/promos/preview', [AdminMarketingBannerController::class, 'preview'])->name('marketing.promos.preview');
    Route::get('/marketing/promos/{id}/image', [AdminMarketingBannerController::class, 'image'])->where('id', $id)->name('marketing.promos.image');

    Route::get('/marketing/promo-codes', [AdminMarketingPromoCodeController::class, 'index'])->name('marketing.promo_codes');
    Route::get('/marketing/promo-codes/{id}', [AdminMarketingPromoCodeController::class, 'show'])->where('id', $id)->name('marketing.promo_code');

    Route::get('/marketing/categories', [AdminMarketingCategoryController::class, 'index'])->name('marketing.categories');
    Route::get('/marketing/categories/{id}/image', [AdminMarketingCategoryController::class, 'image'])->where('id', $id)->name('marketing.categories.image');
});

Route::middleware('admin.can:marketing.manage')->group(function () use ($id) {
    // Banners and promotions (images: multipart/form-data, so an update is a POST)
    Route::post('/marketing/promos', [AdminMarketingBannerController::class, 'store'])->name('marketing.promos.created');
    Route::put('/marketing/promos/order', [AdminMarketingBannerController::class, 'reorder'])->name('marketing.promos.reordered');
    Route::post('/marketing/promos/{id}', [AdminMarketingBannerController::class, 'update'])->where('id', $id)->name('marketing.promos.updated');

    // Promo codes
    Route::post('/marketing/promo-codes', [AdminMarketingPromoCodeController::class, 'store'])->name('marketing.promo_codes.created');
    Route::patch('/marketing/promo-codes/{id}', [AdminMarketingPromoCodeController::class, 'update'])->where('id', $id)->name('marketing.promo_codes.updated');
    Route::post('/marketing/promo-codes/{id}/activate', [AdminMarketingPromoCodeController::class, 'activate'])->where('id', $id)->name('marketing.promo_codes.activated');
    Route::post('/marketing/promo-codes/{id}/deactivate', [AdminMarketingPromoCodeController::class, 'deactivate'])->where('id', $id)->name('marketing.promo_codes.deactivated');

    // Categories
    Route::post('/marketing/categories', [AdminMarketingCategoryController::class, 'store'])->name('marketing.categories.created');
    Route::put('/marketing/categories/order', [AdminMarketingCategoryController::class, 'reorder'])->name('marketing.categories.reordered');
    Route::post('/marketing/categories/{id}', [AdminMarketingCategoryController::class, 'update'])->where('id', $id)->name('marketing.categories.updated');

    // Deleting needs a fresh confirmation
    Route::middleware('admin.recent')->group(function () use ($id) {
        Route::delete('/marketing/promos/{id}', [AdminMarketingBannerController::class, 'destroy'])->where('id', $id)->name('marketing.promos.deleted');
        Route::delete('/marketing/promo-codes/{id}', [AdminMarketingPromoCodeController::class, 'destroy'])->where('id', $id)->name('marketing.promo_codes.deleted');
        Route::delete('/marketing/categories/{id}', [AdminMarketingCategoryController::class, 'destroy'])->where('id', $id)->name('marketing.categories.deleted');
    });
});

// T3 step 4: campaigns (links told apart by `c_<code>`). Never deleted, so there is no DELETE; `code` and `store_id`
// never change. Counts only
Route::middleware('admin.can:marketing.view')->group(function () use ($id) {
    Route::get('/marketing/campaigns', [AdminMarketingCampaignController::class, 'index'])->name('marketing.campaigns');
    Route::get('/marketing/campaigns/{id}', [AdminMarketingCampaignController::class, 'show'])->where('id', $id)->name('marketing.campaign');
    Route::get('/marketing/campaigns/{id}/qr', [AdminMarketingCampaignController::class, 'qr'])->where('id', $id)->name('marketing.campaigns.qr');
});

Route::middleware('admin.can:marketing.manage')->group(function () use ($id) {
    Route::post('/marketing/campaigns', [AdminMarketingCampaignController::class, 'store'])->name('marketing.campaigns.created');
    Route::patch('/marketing/campaigns/{id}', [AdminMarketingCampaignController::class, 'update'])->where('id', $id)->name('marketing.campaigns.updated');
    Route::post('/marketing/campaigns/{id}/activate', [AdminMarketingCampaignController::class, 'activate'])->where('id', $id)->name('marketing.campaigns.activated');
    Route::post('/marketing/campaigns/{id}/deactivate', [AdminMarketingCampaignController::class, 'deactivate'])->where('id', $id)->name('marketing.campaigns.deactivated');
});

// T4 step 17 (B5): the reports of Kampaniyalar, Do'st taklifi and Sayt. Read-only; counts and sums (the referral
// report's top list shows phones through AdminPii)
Route::middleware('admin.can:marketing.view')->group(function () use ($id) {
    Route::get('/marketing/campaigns/report', [\App\Http\Controllers\Api\V1\Admin\AdminMarketingReportController::class, 'campaigns'])->name('marketing.campaigns.report');
    Route::get('/marketing/campaigns/{id}/report', [\App\Http\Controllers\Api\V1\Admin\AdminMarketingReportController::class, 'campaign'])->where('id', $id)->name('marketing.campaign.report');
    Route::get('/marketing/referrals', [\App\Http\Controllers\Api\V1\Admin\AdminMarketingReportController::class, 'referrals'])->name('marketing.referrals');
    Route::get('/marketing/landing', [\App\Http\Controllers\Api\V1\Admin\AdminMarketingReportController::class, 'landing'])->name('marketing.landing');
});
