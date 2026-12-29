<?php

namespace App\Domain\Partner\Http\Controllers;

use App\Domain\Partner\Http\PartnerAnswer;
use App\Domain\Partner\Http\PartnerBranch;
use App\Domain\Partner\Http\PartnerShapes;
use App\Domain\Partner\Http\Requests\AlertSettingsRequest;
use App\Domain\Partner\Http\Requests\ConfirmSmsPhoneRequest;
use App\Domain\Partner\Http\Requests\PartnerRequest;
use App\Domain\Partner\Http\Requests\SmsPhoneRequest;
use App\Domain\Partner\Http\Requests\UpdateAlertSettingsRequest;
use App\Domain\Partner\Models\PartnerAlertSettings;
use App\Domain\Partner\Settings\AlertSettings;
use App\Domain\Partner\Settings\PhoneRefusal;
use App\Domain\Partner\Settings\SmsPhoneCodes;
use App\Enums\Permission;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\User;
use App\Services\Audit\AuditRedactor;
use App\Services\Auth\PhoneOtpService;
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
    public function show(AlertSettingsRequest $request): JsonResponse
    {
        $branch = $this->branch($request, Permission::ORDERS_MANAGE);

        return $this->settings($branch !== null ? AlertSettings::of((int) $branch->store_id, (int) $branch->id) : null);
    }

    /**
     * SMS ni yoqish yoki o'chirish: the owner's
     *
     * The numbers stay. How many SMS a store and the platform may send is RIZQIM's and not settable.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ALERT_SETTINGS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no settings.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    public function update(UpdateAlertSettingsRequest $request): JsonResponse
    {
        $branch = $this->branch($request);

        return $this->settings($branch !== null ? app(AlertSettings::class)->switchSms((int) $branch->store_id, (int) $branch->id, $request->boolean('sms_enabled')) : null);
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
    #[ApiDocResponse(503, 'sms_failed', type: PartnerShapes::ERROR)]
    public function sendCode(SmsPhoneRequest $request): JsonResponse
    {
        $branch = $this->branch($request);
        if ($branch === null) {
            return PartnerAnswer::noSuchBranch();
        }
        $phone = (string) $request->validated('phone');
        $refusal = app(AlertSettings::class)->refusal($branch, $phone);
        if ($refusal !== null) {
            return $this->refused($refusal);
        }
        if (!app(SmsPhoneCodes::class)->send((int) $branch->store_id, $phone)) {
            return PartnerAnswer::smsFailed();
        }

        return PartnerAnswer::ok([
            'phone' => AuditRedactor::maskPhone($phone),
            'expires_in' => PhoneOtpService::CODE_TTL_SECONDS,
            'resend_in' => SmsPhoneCodes::RESEND_IN_S,
        ]);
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
    public function confirm(ConfirmSmsPhoneRequest $request): JsonResponse
    {
        $branch = $this->branch($request);

        $result = $branch !== null
            ? app(AlertSettings::class)->confirm((int) $branch->store_id, (int) $branch->id, (string) $request->validated('phone'), (string) $request->validated('code'))
            : null;

        return $result instanceof PhoneRefusal ? $this->refused($result) : $this->settings($result);
    }

    /**
     * Qo'shimcha raqamni o'chirish
     *
     * `n` of the number. Gone already: 200, nothing changes. The other number keeps its own `n`.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . PartnerShapes::ALERT_SETTINGS . '}')]
    #[ApiDocResponse(403, 'partner_app_off, staff_session_not_allowed, or no settings.manage', type: PartnerShapes::ERROR)]
    #[ApiDocResponse(404, 'not_found', type: PartnerShapes::ERROR)]
    public function remove(AlertSettingsRequest $request, string $n): JsonResponse
    {
        $branch = $this->branch($request);

        return $this->settings($branch !== null ? app(AlertSettings::class)->remove((int) $branch->store_id, (int) $branch->id, (int) $n) : null);
    }

    /** The branch the request names, if it is the caller's to see or to change. */
    private function branch(PartnerRequest $request, Permission $permission = Permission::SETTINGS_MANAGE): ?Branch
    {
        $user = $request->user();

        return $user instanceof User ? PartnerBranch::find($user, (int) $request->validated('branch_id'), $permission) : null;
    }

    /** null: no such branch. */
    private function settings(?PartnerAlertSettings $settings): JsonResponse
    {
        return $settings !== null ? PartnerAnswer::ok(AlertSettings::shown($settings)) : PartnerAnswer::noSuchBranch();
    }

    /** Apart from settings(): the API document would promise these 409 on every route here. */
    private function refused(PhoneRefusal $refusal): JsonResponse
    {
        return match ($refusal) {
            PhoneRefusal::PHONE_EXISTS => PartnerAnswer::phoneExists(),
            PhoneRefusal::PHONE_LIMIT => PartnerAnswer::phoneLimit(),
            PhoneRefusal::CODE_INVALID => PartnerAnswer::codeInvalid(),
            PhoneRefusal::CODE_EXPIRED => PartnerAnswer::codeExpired(),
        };
    }
}
