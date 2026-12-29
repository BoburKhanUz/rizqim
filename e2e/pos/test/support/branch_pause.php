<?php

/**
 * H2-I (e2e/pos/test/branch_pause_test.dart): what a branch's pause needs and no route gives. Run by the test with the
 * stack's own environment (support/backend.dart, `phpScript`), from the backend directory; one JSON answer:
 *
 *   php branch_pause.php start <store id>    the store has the partner app; the token of a Telegram customer
 *   php branch_pause.php passes <branch id>  the branch's pause as if all its time had gone by
 */

use App\Domain\Partner\Models\BranchPause;
use App\Features\Features;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

require getcwd() . '/vendor/autoload.php';
$app = require getcwd() . '/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (!$app->environment('e2e')) {
    fwrite(STDERR, "branch_pause.php is for the e2e stack only\n");
    exit(2);
}

$answer = match ((string) ($argv[1] ?? '')) {
    'start' => (function () use ($argv) {
        Feature::for(Store::findOrFail((int) $argv[2]))->activate(Features::PARTNER_APP);

        return User::create(['name' => 'Pauza Mijoz', 'phone' => '+998901190099', 'password' => bcrypt(Str::random(32))])->createToken('pos-e2e')->plainTextToken;
    })(),
    'passes' => (function () use ($argv) {
        $pause = BranchPause::query()->open()->where('branch_id', (int) $argv[2])->firstOrFail();
        $length = (int) $pause->started_at->diffInSeconds($pause->until) + 1;

        return $pause->update(['started_at' => $pause->started_at->subSeconds($length), 'until' => $pause->until->subSeconds($length)]);
    })(),
};
echo json_encode($answer, JSON_THROW_ON_ERROR);
