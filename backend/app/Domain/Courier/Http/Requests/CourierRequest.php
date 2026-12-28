<?php

namespace App\Domain\Courier\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 7, K1-S0: the base of the courier app's request bodies. Who may call is the route's (courier.access, or a
 * permission of /dispatch/*); a form request only says what a well-formed body is, so that a malformed one is a 422
 * before anything else runs, and so that the API description and the generated clients carry the fields. What needs
 * the store's rows (is the delivery this courier's, is the courier assignable) is the handler's.
 */
abstract class CourierRequest extends FormRequest
{
    /**
     * `version` of the /dispatch/deliveries/{uuid}/* writes: the delivery's version the staff's page showed. Sent and no
     * longer the current one: 409 `version_conflict` with the current `version` and `state`, nothing done (without it a
     * "reassign" pressed on an accepted delivery becomes a hand-over on the way when the courier has just picked it up).
     * Public: the API description reads the rule.
     */
    public const VERSION = 'nullable|integer|min:1';

    /** K2: cash that changes hands, in so'm: above zero, two decimals at most. Public: the API description reads the rule. */
    public const AMOUNT = 'numeric|decimal:0,2|gt:0|max:9999999999';

    public function authorize(): bool
    {
        return true;
    }

    /** The `version` of the body; null when it was left out (not checked). */
    public function seenVersion(): ?int
    {
        return $this->filled('version') ? $this->integer('version') : null;
    }
}
