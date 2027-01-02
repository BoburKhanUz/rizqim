<?php

namespace App\Domain\Agents\Http\Controllers;

use App\Domain\Agents\Consent\OwnerConsent;
use App\Domain\Agents\Enums\AgentConsentChannel;
use App\Domain\Agents\Http\AgentShapes;
use App\Support\UzValidation;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The agents' app: the consent of the restaurant's owner, a code sent to their phone and told to the agent. */
#[Group('RIZQIM agent', 'RIZQIM agenti: joylar, rozilik, ochish.')]
class AgentConsentController extends AgentController
{
    /**
     * Send the owner a code
     *
     * To the draft's `owner_phone`. The answer is the same whichever way the code went. `channel` sms: when it has not come.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::CONSENT_SENT . '}')]
    #[ApiDocResponse(409, 'phone_connected, phone_reserved, already_agreed, not_editable', type: AgentShapes::ERROR)]
    #[ApiDocResponse(422, 'phone_invalid, own_phone', type: AgentShapes::ERROR)]
    #[ApiDocResponse(429, 'too_many_codes', type: AgentShapes::ERROR_WAIT)]
    #[ApiDocResponse(503, 'sms_unavailable', type: AgentShapes::ERROR)]
    public function send(Request $request, string $uuid, OwnerConsent $consent): JsonResponse
    {
        $data = $request->validate(['channel' => ['required', Rule::enum(AgentConsentChannel::class)]], UzValidation::messages());

        $consent->send($this->agent($request), $this->ownPlace($request, $uuid), AgentConsentChannel::from((string) $data['channel']));

        return $this->success(['sent' => true, 'resend_in' => (int) config('agents.limits.consent.resend_seconds')], 'Kod yuborildi.');
    }

    /**
     * Give the owner's code
     *
     * The first agent whose code fits has the restaurant; the other gets 409 `phone_reserved`. An Idempotency-Key is honoured.
     */
    #[ApiDocResponse(200, type: 'array{success: true, message: string, data: ' . AgentShapes::PLACE . '}')]
    #[ApiDocResponse(409, 'phone_reserved, not_editable', type: AgentShapes::ERROR)]
    #[ApiDocResponse(422, 'code_invalid, code_expired', type: AgentShapes::ERROR)]
    public function give(Request $request, string $uuid, OwnerConsent $consent): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^\d{6}$/']], UzValidation::messages());

        return $this->placeNow($consent->give($this->agent($request), $this->ownPlace($request, $uuid), (string) $data['code']));
    }
}
