<?php

namespace App\Http\Requests\Fiscal;

use App\Domain\Fiscal\RefusedWaysOut;
use App\Support\UzValidation;

/**
 * What the till, the panel and the admin panel send to say that a receipt was made on another device
 * (App\Domain\Fiscal\ManualReceiptMark). One set of rules for the three. With a photo the request is multipart
 * (`confirm_may_be_registered` is then 1 or 0). That the sum is the sale's and the time not before its payment is
 * FiscalService::recordManual's to say.
 */
final class ManualMarkRules
{
    /** ISO 8601 with its offset: a time without one would be read in the server's zone */
    public const INSTANT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:\d{2})$/';

    /** A positive decimal string */
    public const AMOUNT = '/^(?=.*[1-9])\d{1,13}(\.\d{1,2})?$/';

    /**
     * @return array<string, list<mixed>>
     */
    public static function rules(): array
    {
        return [
            // The other device: its terminal (fiscal module) number and the receipt's number on it
            'terminal' => ['required', 'string', 'max:64'],
            'number' => ['required', 'string', 'max:64'],
            'issued_at' => ['required', 'string', 'date', 'regex:' . self::INSTANT],
            'amount' => ['required', 'string', 'regex:' . self::AMOUNT],
            // The fiscal sign, when the paper shows one
            'sign' => ['nullable', 'string', 'max:64'],
            'photo' => [RefusedWaysOut::photoRequired() ? 'required' : 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            // The second yes after 409 `may_be_registered`: our own receipt may be registered too
            'confirm_may_be_registered' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return UzValidation::messages([
            'issued_at.regex' => "Chek vaqti vaqt mintaqasi bilan yozilishi kerak (2026-06-15T12:30:00+05:00).",
            'amount.regex' => "Chek summasi noto'g'ri (masalan 130000.00).",
            'photo.required' => 'Chek rasmi majburiy.',
            'photo.mimes' => "Chek rasmi JPG, PNG yoki WEBP bo'lishi kerak.",
        ]);
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return [
            'terminal' => 'Kassa raqami', 'number' => 'Chek raqami', 'issued_at' => 'Chek vaqti', 'amount' => 'Chek summasi',
            'sign' => 'Fiskal belgi', 'photo' => 'Chek rasmi', 'reason' => 'Sabab', 'confirm_may_be_registered' => 'Tasdiq',
        ];
    }
}
