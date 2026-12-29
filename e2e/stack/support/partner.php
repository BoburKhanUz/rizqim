<?php

/**
 * Phase 8, H2 (tests/branch-pause.spec.ts): what the test needs and no screen does. Run by support/backend.ts with the
 * stack's own environment, from the backend directory:
 *
 *   php partner.php on <store id>       the store has the partner app (the flag `partner_app`)
 *   php partner.php off <store id>      it has not
 *   php partner.php passes <branch id>  the branch's pause as if all its time had gone by
 */

use App\Domain\Partner\Models\BranchPause;
use App\Features\Features;
use App\Models\Store;
use Illuminate\Contracts\Console\Kernel;
use Laravel\Pennant\Feature;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('e2e')) {
    fwrite(STDERR, "partner.php is for the e2e stack only\n");
    exit(2);
}
[$action, $id] = [(string) ($argv[1] ?? ''), (int) ($argv[2] ?? 0)];

match ($action) {
    'on' => Feature::for(Store::findOrFail($id))->activate(Features::PARTNER_APP),
    'off' => Feature::for(Store::findOrFail($id))->deactivate(Features::PARTNER_APP),
    'passes' => (function () use ($id) {
        $pause = BranchPause::query()->open()->where('branch_id', $id)->firstOrFail();
        $length = (int) $pause->started_at->diffInSeconds($pause->until) + 1;
        $pause->update(['started_at' => $pause->started_at->subSeconds($length), 'until' => $pause->until->subSeconds($length)]);
    })(),
};
