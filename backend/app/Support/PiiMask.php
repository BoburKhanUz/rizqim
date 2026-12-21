<?php

namespace App\Support;

/**
 * P4-11: how personal data looks to a team member without admin.pii.view (every admin resource uses it through
 * App\Services\Admin\AdminPii): an Uzbek phone as `+998 90 *** ** 67`, a card as `8600 **** **** 1234`.
 */
final class PiiMask
{
    public static function phone(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return $phone;
        }

        $digits = (string) preg_replace('/\D/', '', $phone);

        // +998 XX XXX XX XX
        if (strlen($digits) === 12 && str_starts_with($digits, '998')) {
            return '+998 ' . substr($digits, 3, 2) . ' *** ** ' . substr($digits, -2);
        }

        // A local 9-digit number: XX XXX XX XX
        if (strlen($digits) === 9) {
            return substr($digits, 0, 2) . ' *** ** ' . substr($digits, -2);
        }

        if (strlen($digits) < 4) {
            return '***';
        }

        return (str_starts_with(trim($phone), '+') ? '+' : '') . substr($digits, 0, 2)
            . str_repeat('*', strlen($digits) - 4) . substr($digits, -2);
    }

    /**
     * T4 (T4 design 2, Q3): a customer's name as a store owner's report shows it — the first word and the first letter
     * of the second with a dot ("Aziz Rahimov Karimovich" => "Aziz R."); a one-word name stays.
     *
     * Review A S3 — the name is whatever the person (or Telegram) typed, so:
     * - A WORD is a run of letters (any script, with their combining marks) and apostrophes ("O'ktam", "Gʻulom").
     *   Everything else separates words: blanks of every kind, dots, commas, underscores, bars, brackets, quotes,
     *   emoji, zero-width and other invisible format characters — and hyphens and dashes too: "Aziz-Rahimov" is as
     *   likely a full name as a double first name, and the short form of a double first name ("Abdul-Aziz" =>
     *   "Abdul A.") loses nothing a report needs. So a full name written without blanks ("Rahimov.Aziz.Karimovich",
     *   "Aziz_Rahimov", "Aziz<ZWSP>Rahimov") is cut like any other.
     * - A "name" that could identify the person another way becomes "Mijoz": one with a digit of any script or form
     *   in it (a phone typed as the name; circled and fullwidth digits too), an at-sign of any width (a handle, an
     *   e-mail), a slash (a link: "t.me/aziz_r"), and one with no letter at all.
     */
    public static function shortName(?string $name): string
    {
        $name = (string) $name;
        // Not valid UTF-8 (preg returns false): nothing of it is shown
        if (preg_match('/[\p{N}@\x{FF20}\x{FE6B}\/\\\\]/u', $name) !== 0) {
            return 'Mijoz';
        }
        preg_match_all('/[\p{L}\p{M}\'`\x{00B4}\x{2018}\x{2019}]+/u', $name, $runs);
        $words = array_values(array_filter($runs[0], fn (string $run) => preg_match('/\p{L}/u', $run) === 1));
        if ($words === []) {
            return 'Mijoz';
        }

        $first = mb_substr($words[0], 0, 30);
        if (!isset($words[1]) || preg_match('/\p{L}/u', $words[1], $initial) !== 1) {
            return $first;
        }

        return $first . ' ' . mb_strtoupper($initial[0]) . '.';
    }

    /**
     * A phone in the usual spacing, unmasked: `+998 90 123 45 67`.
     */
    public static function formatPhone(?string $phone): ?string
    {
        if ($phone === null) {
            return null;
        }

        $digits = (string) preg_replace('/\D/', '', $phone);

        return strlen($digits) === 12 && str_starts_with($digits, '998')
            ? '+998 ' . substr($digits, 3, 2) . ' ' . substr($digits, 5, 3) . ' ' . substr($digits, 8, 2) . ' ' . substr($digits, 10, 2)
            : $phone;
    }

    public static function card(?string $card): ?string
    {
        if ($card === null || trim($card) === '') {
            return $card;
        }

        $digits = (string) preg_replace('/\D/', '', $card);
        if (strlen($digits) < 8) {
            return '****';
        }

        return substr($digits, 0, 4) . ' **** **** ' . substr($digits, -4);
    }
}
