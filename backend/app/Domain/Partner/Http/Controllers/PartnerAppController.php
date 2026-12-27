<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\App\AppBootstrap;
use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerShapes;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 8, wave H1 (docs/PHASE8_PLAN.md 6.2): the partner app itself. Fixtures: `app.*`.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class PartnerAppController extends Controller
{
    /**
     * Ilova boshlanishi: who is signed in, where, and whether an alarm would be heard
     *
     * The first request after signing in and after each return to the app. `branches`: those the caller works in, each
     * with `alert_ready` (false: a new order rings on no phone of the store's own accounts where the test alarm was
     * heard, so it escalates at once; a phone linked from another store does not count). `linked_stores`: other stores of
     * the same person whose alarms ring on this phone too. `alert.ready`: the phone this sign-in is on. `app`: below
     * `min_build` (the highest minimum in force) the app closes its other screens; the server refuses no version, on no
     * route. 403 `role_not_supported`: not the owner or a manager.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::BOOTSTRAP . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, role_not_supported', type: PartnerShapes::ERROR)]
    public function bootstrap(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!AppBootstrap::supports($user)) {
            return PartnerAnswer::roleNotSupported();
        }

        return PartnerAnswer::ok(app(AppBootstrap::class)->of($user));
    }
}
