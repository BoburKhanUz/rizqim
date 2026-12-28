<?php

namespace App\Domain\Partner\Http\Requests;

use Illuminate\Validation\Validator;

/**
 * POST /owner/branches/{id}/pause: for so many minutes (the server's clock counts) or until the branch closes. One of
 * the two, never both.
 */
class BranchPauseRequest extends PartnerRequest
{
    public const MINUTES = [15, 30, 60, 120];

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            /** From now, by the server's clock: 15, 30, 60 or 120. Not together with `until_close`. */
            'minutes' => ['integer', 'min:15', 'max:120'],
            /** `true`: until the end of the working hours the branch is in now. One of `minutes` and `until_close` is required. */
            'until_close' => ['boolean'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            $sent = array_intersect_key((array) $this->all(), ['minutes' => true, 'until_close' => true]);
            if (count($sent) !== 1) {
                $validator->errors()->add('minutes', $sent === [] ? 'Pauza muddati yozilmagan.' : 'Pauza muddati ikki xil yozilgan.');
            } elseif (array_key_exists('minutes', $sent) && !in_array((int) $sent['minutes'], self::MINUTES, true)) {
                // Not an `in:` rule: the API document would list the numbers as strings
                $validator->errors()->add('minutes', 'Pauza 15, 30, 60 yoki 120 daqiqa bo\'ladi.');
            } elseif (array_key_exists('until_close', $sent) && !$this->boolean('until_close')) {
                $validator->errors()->add('until_close', 'Pauza muddati yozilmagan.');
            }
        }];
    }
}
