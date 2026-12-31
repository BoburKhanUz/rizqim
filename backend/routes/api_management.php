<?php

/*
| P2-12: management endpoints for the partner web panel (docs/API.md, "Boshqaruv API xaritasi"): delivery zones,
| branches and working hours, staff, sales reports with CSV export, and the store's money history. Required from
| routes/api.php inside its /v1 prefix group. Store and branch scoping live in the controllers (ManagementController).
*/

use App\Http\Controllers\Api\V1\Management\BranchController;
use App\Http\Controllers\Api\V1\Management\CustomerReportController;
use App\Http\Controllers\Api\V1\Management\DailyReportSettingsController;
use App\Http\Controllers\Api\V1\Management\DeliveryPricingController;
use App\Http\Controllers\Api\V1\Management\DeliveryZoneManageController;
use App\Http\Controllers\Api\V1\Management\FinanceHistoryController;
use App\Http\Controllers\Api\V1\Management\FunnelReportController;
use App\Http\Controllers\Api\V1\Management\OwnerMarketingController;
use App\Http\Controllers\Api\V1\Management\ReportController;
use App\Http\Controllers\Api\V1\Management\StaffController;
use App\Http\Controllers\Api\V1\Management\StatementController;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'staff.store', 'tenant', 'throttle:api'])->group(function () {
    // Sales reports (the same figures as /owner/analytics); a CSV download is a heavier read, so it has its own limit
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/owner/reports/sales', [ReportController::class, 'sales']);
        Route::get('/owner/reports/top-products', [ReportController::class, 'topProducts']);
        Route::get('/owner/reports/export', [ReportController::class, 'export'])->middleware('throttle:report-csv');
        // Plan steps 9 and 19: branches side by side, cancellations and service quality (orders by the day placed)
        Route::get('/owner/reports/branches', [ReportController::class, 'branches']);
        Route::get('/owner/reports/cancellations', [ReportController::class, 'cancellations']);
        Route::get('/owner/reports/quality', [ReportController::class, 'quality']);
    });

    // T4 step 14 (B2): the store's customers (new and returning of a period, the regulars as short names and masked
    // phones) and the cohort table (store-wide: a branch-bound caller 403 store_wide_report). Files: /owner/reports/export.
    // A report about people: never from a staff PIN session on a shared terminal (as /owner/reports/day below; the
    // shared export route refuses these two reports itself, CustomerReportController::exportData)
    Route::middleware(['not-staff-session', 'permission:reports.view'])->group(function () {
        Route::get('/owner/reports/customers', [CustomerReportController::class, 'customers']);
        Route::get('/owner/reports/cohorts', [CustomerReportController::class, 'cohorts']);
    });

    // T4 step 16 (B4): the store's Mini App funnel and menu conversion. Store-wide (a branch-bound caller: 403
    // store_wide_report); whole weeks with at least analytics.min_group customers only; read from the rollups
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/owner/reports/funnel', [FunnelReportController::class, 'funnel']);
        Route::get('/owner/reports/menu-conversion', [FunnelReportController::class, 'menuConversion']);
    });

    // H wave: sales by the hour and the accountant's workbook; money views, never from a staff PIN session on a terminal
    Route::middleware(['not-staff-session', 'permission:reports.view'])->group(function () {
        Route::get('/owner/reports/day', [ReportController::class, 'day']);
        Route::get('/owner/reports/day-story', [ReportController::class, 'dayStory']);
        Route::get('/owner/reports/hourly', [ReportController::class, 'hourly']);
        Route::get('/owner/reports/hourly/export', [ReportController::class, 'hourlyExport'])->middleware('throttle:report-csv');
        Route::get('/owner/reports/accounting-export', [ReportController::class, 'accountingExport'])->middleware('throttle:report-csv');
    });

    // Wave A1 (tannarx kartasi): the profit of a period (sales, their recorded cost, coverage). Cost is the owner's:
    // costs.view or costs.manage (not in a manager's defaults), never from a staff PIN session on a terminal, and never
    // the floor roles whatever they were granted (role:owner,manager, as routes/api_costing.php)
    Route::middleware(['not-staff-session', 'role:owner,manager', 'permission:costs.view,costs.manage'])->group(function () {
        Route::get('/owner/reports/profit', [ReportController::class, 'profit']);
    });

    // T3 step 21: the store's customer link (s_<uuid>), its QR code and its own campaigns. Store-wide (a branch-bound
    // caller: 403 store_wide_only); counts from the store's own orders only; changes need settings.manage and are audited
    Route::middleware('permission:reports.view')->group(function () {
        Route::get('/owner/marketing/link', [OwnerMarketingController::class, 'link']);
        Route::get('/owner/marketing/link/qr', [OwnerMarketingController::class, 'qr']);
        Route::get('/owner/marketing/campaigns', [OwnerMarketingController::class, 'campaigns']);
    });
    // T4 step 17 (B5): one campaign by day (visits, sign-ups, the store's own orders and revenue). A money view: never
    // from a staff PIN session on a terminal (403 staff_session_not_allowed, as /owner/reports/day)
    Route::middleware(['not-staff-session', 'permission:reports.view'])->group(function () {
        Route::get('/owner/marketing/campaigns/{id}/report', [OwnerMarketingController::class, 'report'])->where('id', RowId::ROUTE_PATTERN);
    });
    Route::middleware(['not-staff-session', 'permission:settings.manage'])->group(function () {
        Route::post('/owner/marketing/campaigns', [OwnerMarketingController::class, 'store']);
        Route::patch('/owner/marketing/campaigns/{id}', [OwnerMarketingController::class, 'update'])->where('id', RowId::ROUTE_PATTERN);
        Route::post('/owner/marketing/campaigns/{id}/deactivate', [OwnerMarketingController::class, 'deactivate'])->where('id', RowId::ROUTE_PATTERN);
    });

    // Branch list for anyone who works with orders, the menu, staff or reports; a branch-bound caller sees their own
    Route::get('/owner/branches', [BranchController::class, 'index'])
        ->middleware('permission:branches.manage,settings.manage,orders.view,menu.view,staff.view,reports.view');
    Route::get('/owner/branches/{id}', [BranchController::class, 'show'])->where('id', RowId::ROUTE_PATTERN)
        ->middleware('permission:branches.manage,settings.manage,orders.view,menu.view,staff.view,reports.view');

    // Settings, staff and money: never from a staff PIN session on a terminal (docs/AUTH.md)
    Route::middleware('not-staff-session')->group(function () {
        Route::post('/owner/branches', [BranchController::class, 'store'])->middleware('permission:settings.manage');
        Route::patch('/owner/branches/{id}', [BranchController::class, 'update'])->where('id', RowId::ROUTE_PATTERN)->middleware('permission:branches.manage');
        Route::get('/owner/branches/{id}/attached', [BranchController::class, 'attached'])->where('id', RowId::ROUTE_PATTERN)->middleware('permission:branches.manage');
        Route::delete('/owner/branches/{id}', [BranchController::class, 'destroy'])->where('id', RowId::ROUTE_PATTERN)->middleware('permission:settings.manage');

        Route::middleware('permission:zones.manage')->group(function () {
            Route::get('/owner/delivery-zones', [DeliveryZoneManageController::class, 'index']);
            Route::post('/owner/delivery-zones', [DeliveryZoneManageController::class, 'store']);
            Route::get('/owner/delivery-zones/{id}', [DeliveryZoneManageController::class, 'show'])->where('id', RowId::ROUTE_PATTERN);
            Route::patch('/owner/delivery-zones/{id}', [DeliveryZoneManageController::class, 'update'])->where('id', RowId::ROUTE_PATTERN);
            Route::delete('/owner/delivery-zones/{id}', [DeliveryZoneManageController::class, 'destroy'])->where('id', RowId::ROUTE_PATTERN);

            // Delivery by the kilometre (docs/PHASE8_COURIERS_PLAN.md 3): which way the store prices, and its branches' numbers
            Route::middleware('feature:' . \App\Features\Features::DELIVERY_BY_DISTANCE)->group(function () {
                Route::get('/owner/delivery-pricing', [DeliveryPricingController::class, 'show']);
                Route::put('/owner/delivery-pricing', [DeliveryPricingController::class, 'update']);
                Route::get('/owner/delivery-pricing/table', [DeliveryPricingController::class, 'table']);
            });
        });

        Route::middleware('permission:staff.view')->group(function () {
            Route::get('/owner/staff', [StaffController::class, 'index']);
            // Who may add or edit whom: StaffAccountService (the panel's employee screen rules)
            Route::post('/owner/staff', [StaffController::class, 'store'])->middleware('throttle:staff-admin');
            Route::patch('/owner/staff/{id}', [StaffController::class, 'update'])->where('id', RowId::ROUTE_PATTERN)->middleware('throttle:staff-admin');
        });

        // H wave: the owner's nightly Telegram report. Not behind billing.unlocked: it can be switched off while locked
        Route::middleware('permission:settings.manage')->group(function () {
            Route::get('/owner/reports/daily-settings', [DailyReportSettingsController::class, 'show']);
            Route::put('/owner/reports/daily-settings', [DailyReportSettingsController::class, 'update']);
            Route::post('/owner/reports/daily-settings/test', [DailyReportSettingsController::class, 'test'])->middleware('throttle:6,60');
        });

        Route::middleware('permission:finance.view')->group(function () {
            Route::get('/owner/finance/ledger', [FinanceHistoryController::class, 'ledger']);
            Route::get('/owner/finance/wallet', [FinanceHistoryController::class, 'wallet']);
            Route::get('/owner/payouts', [FinanceHistoryController::class, 'payouts']);
            Route::get('/owner/payments', [FinanceHistoryController::class, 'payments']);
            // T2: the period statement (Davr akti). Read only; a branch-bound caller is refused in the controller
            Route::get('/owner/finance/statement', [StatementController::class, 'show'])->middleware('throttle:statement-view');
            Route::get('/owner/finance/statement/export', [StatementController::class, 'export'])->middleware('throttle:report-csv');
        });
    });
});
