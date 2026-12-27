<?php

namespace App\Domain\Partner\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Phase 8, H0-S0: the base of the partner app's request bodies. Who may call is the route's; a form request only says
 * what a well-formed body is, so that a malformed one is a 422 before anything else runs, and so that the API
 * description and the generated clients carry the fields. What needs the store's rows (is the branch this store's, is
 * the phone the caller's) is the handler's.
 */
abstract class PartnerRequest extends FormRequest
{
    /** ISO 8601 with a zone (`Z` or an offset): a time without one would be read as the server's own */
    public const TIME_PATTERN = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d{1,9})?(Z|[+-]\d{2}:?\d{2})$/';

    public function authorize(): bool
    {
        return true;
    }
}
