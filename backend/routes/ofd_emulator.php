<?php

use App\Domain\Fiscal\Ofd\Emulator\OfdEmulatorController;
use Illuminate\Support\Facades\Route;

// The OFD emulator (App\Domain\Fiscal\Ofd\Emulator), for development and staging rehearsals: nothing is registered
// unless OFD_EMULATOR_ENABLED=true, and app:check-production refuses it on production. No session, CSRF or auth: the
// sender signs its documents, as with the real OFD. Not under /api, so it is not in the OpenAPI document and the Mini
// App nginx does not proxy it. Loaded from bootstrap/app.php. Base URLs: /_ofd-emulator (OFD),
// /_ofd-emulator/api/txkm-api, /_ofd-emulator/api/cl-api.
if (!config('fiscal.ofd_marketplace.emulator.enabled')) {
    return;
}

Route::prefix('_ofd-emulator')->group(function () {
    Route::post('emp/{path}', [OfdEmulatorController::class, 'ofd'])->where('path', '.*')->name('ofd-emulator.ofd');
    Route::match(['get', 'post'], 'api/txkm-api/{path}', [OfdEmulatorController::class, 'txkm'])->where('path', '.*')->name('ofd-emulator.txkm');
    Route::get('api/cl-api/{path}', [OfdEmulatorController::class, 'tasnif'])->where('path', '.*')->name('ofd-emulator.tasnif');
});
