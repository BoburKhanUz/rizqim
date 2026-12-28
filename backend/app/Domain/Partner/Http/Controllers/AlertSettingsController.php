<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Http\NotImplemented;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\Requests\AlertSettingsRequest;
use App\Domain\Partner\Http\Requests\ConfirmSmsPhoneRequest;
use App\Domain\Partner\Http\Requests\SmsPhoneRequest;
use App\Domain\Partner\Http\Requests\UpdateAlertSettingsRequest;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;

/**
 * Phase 8, wave H2 (docs/PHASE8_PLAN.md 6.2, 6.8): who gets the SMS of a branch's unanswered alarm. The numbers are of
 * people who may have no account: whole in a request only, masked in every answer, log and audit entry. Fixtures:
 * `alert_settings.*`, `sms_phones.*`.
 */
#[Group('Partner app', "Hamkor ilovasi: yangi buyurtma signali (Phase 8).")]
class AlertSettingsController extends Controller
{
    /**
     * SMS sozlamasi: does the alarm of a branch send SMS, and to whom besides the owner and the managers
     *
     * Nothing changed yet: `sms_enabled` true, no numbers. 404 `not_found`: another store's branch, or another branch's
     * for a branch-bound caller.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ALERT_SETTINGS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no orders.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    public function show(AlertSettingsRequest $request): JsonResponse
    {
        return NotImplemented::response();
    }

    /**
     * SMS ni yoqish yoki o'chirish: the owner's
     *
     * The numbers stay. How many SMS a store and the platform may send is RIZQIM's and not settable.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ALERT_SETTINGS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no settings.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    public function update(UpdateAlertSettingsRequest $request): JsonResponse
    {
        return NotImplemented::response();
    }

    /**
     * Qo'shimcha raqam, 1-qadam: send a code to it
     *
     * Nothing is saved before the code comes back (POST .../confirm). The same request again after `resend_in`: another
     * code; the one before still works until it expires. The code signs nobody in. 409 `phone_limit`: two numbers
     * already; `phone_exists`: this one is there. 429 (with Retry-After): one code a minute and five an hour per person
     * and per number, ten a day per store. 503 `sms_failed`: the SMS did not leave.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::SMS_CODE . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no settings.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(409, 'phone_limit, phone_exists', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(429, 'A code too soon, or too many (Retry-After)', type: PartnerShapes::ERROR_EMPTY)]
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    #[ApiDocResponse(503, 'sms_failed', type: PartnerShapes::ERROR)]
    public function sendCode(SmsPhoneRequest $request): JsonResponse
    {
        return NotImplemented::response();
    }

    /**
     * Qo'shimcha raqam, 2-qadam: the code its owner received
     *
     * From here on the branch's SMS go to it too. The number is there already: 200, whatever the code (a repeat whose
     * first answer was lost). 422 `code_invalid`: try again; `code_expired`: over after five minutes or five tries, ask
     * for a new one. 409 `phone_limit`: two numbers were added meanwhile.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ALERT_SETTINGS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no settings.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(409, 'phone_limit', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(429, 'More than ten tries in a minute (Retry-After)', type: PartnerShapes::ERROR_EMPTY)]
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    public function confirm(ConfirmSmsPhoneRequest $request): JsonResponse
    {
        return NotImplemented::response();
    }

    /**
     * Qo'shimcha raqamni o'chirish
     *
     * `n` of the number. Gone already: 200, nothing changes. The other number keeps its own `n`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ALERT_SETTINGS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no settings.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(501, 'not_implemented (until H2-S3)', type: PartnerShapes::NOT_IMPLEMENTED)]
    public function remove(AlertSettingsRequest $request, string $n): JsonResponse
    {
        return NotImplemented::response();
    }
}
