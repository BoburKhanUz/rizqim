<?php

use App\Http\Controllers\Api\V1\Admin\AdminAgentContractController;
use App\Http\Controllers\Api\V1\Admin\AdminAgentDisputeController;
use App\Http\Controllers\Api\V1\Admin\AdminAgentPayController;
use App\Support\RowId;
use Illuminate\Support\Facades\Route;

// Agentlar → To'lov: what RIZQIM's field agents earn and are paid (docs/AGENTS.md). Loaded from routes/api_admin.php beside
// api_admin_agents.php, under the same `agents.admin` (404 while AGENTS_ENABLED is off). What others earn is read with
// admin.finance.view or admin.payouts.approve, one agent's own month with admin.agents.view as well; money is moved with
// admin.payouts.approve, a step-up and an Idempotency-Key (that an approval is a superadmin's is said by the service). Contracts and
// disputes are the office's: admin.agents.*. The route name is the audit action. The Excel file is in api_admin_metrics.php.

Route::middleware('agents.admin')->name('agents.')->group(function () {
    Route::middleware('admin.can:finance.view,payouts.approve')->group(function () {
        Route::get('/agent-pay', [AdminAgentPayController::class, 'index'])->name('payouts');
        Route::get('/agent-pay/lists/{id}', [AdminAgentPayController::class, 'show'])->where('id', RowId::ROUTE_PATTERN)->name('payouts.list');
    });
    Route::get('/agents/{id}/pay', [AdminAgentContractController::class, 'month'])->where('id', RowId::ROUTE_PATTERN)
        ->middleware('admin.can:agents.view,finance.view,payouts.approve')->name('month');

    Route::middleware(['admin.can:payouts.approve', 'admin.recent'])->group(function () {
        Route::post('/agent-pay/lists', [AdminAgentPayController::class, 'store'])->middleware('idempotency.required:admin.agents.payouts.store')->name('payouts.created');
        Route::post('/agent-pay/lists/{id}/approve', [AdminAgentPayController::class, 'approve'])->where('id', RowId::ROUTE_PATTERN)
            ->middleware('idempotency.required:admin.agents.payouts.approve')->name('payouts.approved');
        Route::post('/agent-pay/lists/{id}/reject', [AdminAgentPayController::class, 'reject'])->where('id', RowId::ROUTE_PATTERN)
            ->middleware('idempotency.required:admin.agents.payouts.reject')->name('payouts.rejected');
        Route::post('/agent-pay/lists/{id}/paid', [AdminAgentPayController::class, 'paid'])->where('id', RowId::ROUTE_PATTERN)
            ->middleware('idempotency.required:admin.agents.payouts.paid')->name('payouts.paid');
        Route::post('/agents/{id}/pay/corrections', [AdminAgentPayController::class, 'correct'])->where('id', RowId::ROUTE_PATTERN)
            ->middleware('idempotency.required:admin.agents.pay_corrected')->name('pay_corrected');
    });

    Route::middleware(['admin.can:agents.manage', 'admin.recent'])->group(function () {
        Route::post('/agents/{id}/contracts', [AdminAgentContractController::class, 'store'])->where('id', RowId::ROUTE_PATTERN)->name('contract_added');
        Route::put('/agents/{id}/contracts/{contract}', [AdminAgentContractController::class, 'update'])->where(['id' => RowId::ROUTE_PATTERN, 'contract' => RowId::ROUTE_PATTERN])->name('contract_changed');
    });

    Route::get('/agent-disputes', [AdminAgentDisputeController::class, 'index'])->middleware('admin.can:agents.view')->name('disputes');
    Route::post('/agent-disputes/{uuid}/answer', [AdminAgentDisputeController::class, 'answer'])->whereUuid('uuid')->middleware('admin.can:agents.manage')->name('dispute_answered');
});
