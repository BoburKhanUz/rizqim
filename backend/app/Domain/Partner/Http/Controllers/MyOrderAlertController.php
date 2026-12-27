<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Alerts\AlertPreferences;
use App\Domain\Partner\Alerts\LastListenerException;
use App\Domain\Partner\App\AppBootstrap;
use App\Domain\Partner\Enums\OrderAlertMode;
use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\PartnerTime;
use App\Domain\Partner\Http\Requests\OrderAlertAwayRequest;
use App\Domain\Partner\Http\Requests\OrderAlertSubscriptionsRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 8, wave H0 (docs/PHASE8_PLAN.md 5.3, 6.2): the signed-in person's own alarms: from which branches, from which
 * step, and "not at work". Fixtures: `subscriptions.*`, `away.*`. Never from a staff
 * PIN session on a terminal.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class MyOrderAlertController extends Controller
{
    /**
     * Obuna: whose alarms the caller gets
     *
     * Only what the caller changed; a branch that is not here follows the row with `branch_id` null, and that one, when
     * it is not here or its `mode` is null, the default of the role: a manager `ring`; an owner `escalation` when a
     * manager of the branch has the partner app, else `ring`; anybody else none, whatever an old row says. `away_until`: null, or "not at work" until then.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::SUBSCRIPTIONS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed', type: PartnerShapes::ERROR)]
    public function subscriptions(Request $request): JsonResponse
    {
        return $this->answer($request->user());
    }

    /**
     * Obunani saqlash: replace the caller's list
     *
     * The whole list: a branch left out, or with `mode` null, goes back to the default. `away_until` is not touched. 422
     * `validation`: a branch twice, or one that is not a branch of the caller's. 409 `last_listener`: with this list the
     * caller would stop being the last person who hears the alarms of `branches` (on `ring` or `escalation`, not away,
     * with a phone that has a push token); nothing changes. Not refused where nobody hears them already. 403
     * `role_not_supported`: `ring` or `escalation` for anybody but the owner and a manager; the app is theirs, and nobody
     * else could answer the alarm there.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::SUBSCRIPTIONS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, role_not_supported', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(409, 'last_listener', type: PartnerShapes::ERROR_LAST_LISTENER)]
    public function updateSubscriptions(OrderAlertSubscriptionsRequest $request): JsonResponse
    {
        $rows = array_map(fn (array $row) => [
            'branch_id' => $row['branch_id'] !== null ? (int) $row['branch_id'] : null,
            'mode' => $row['mode'],
        ], array_values($request->validated('subscriptions')));
        $asked = array_filter($rows, fn (array $row) => !in_array($row['mode'], [null, OrderAlertMode::OFF->value], true));
        if ($asked !== [] && !AppBootstrap::supports($request->user())) {
            return PartnerAnswer::roleNotSupported();
        }
        try {
            app(AlertPreferences::class)->replace($request->user(), $rows);
        } catch (LastListenerException $e) {
            return PartnerAnswer::lastListener($e);
        }

        return $this->answer($request->user());
    }

    /**
     * Ishda emasman: no alarms on the caller's phones until a moment
     *
     * `minutes` from now by the server's clock, or `until` a moment; exactly one of the two, at most seven days.
     * `until` null: back at work. 409 `last_listener`: in the branches of `branches` nobody else would be left who hears
     * the alarm (close the branch or hand it over first); nothing changes.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::AWAY . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(409, 'last_listener', type: PartnerShapes::ERROR_LAST_LISTENER)]
    public function away(OrderAlertAwayRequest $request): JsonResponse
    {
        $until = $request->until();
        try {
            app(AlertPreferences::class)->away($request->user(), $until);
        } catch (LastListenerException $e) {
            return PartnerAnswer::lastListener($e);
        }

        return PartnerAnswer::ok(['away_until' => PartnerTime::isoOrNull($until)]);
    }

    private function answer(User $user): JsonResponse
    {
        $own = app(AlertPreferences::class)->of($user);

        return PartnerAnswer::ok(['subscriptions' => $own['subscriptions'], 'away_until' => PartnerTime::isoOrNull($own['away_until'])]);
    }
}
