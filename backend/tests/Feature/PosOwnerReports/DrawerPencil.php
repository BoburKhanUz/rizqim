<?php

namespace Tests\Feature\PosOwnerReports;

use App\Support\Money;

/** Adds up the cash of an owner's message by hand. */
trait DrawerPencil
{
    /**
     * What a person with a pencil does with the message: the drawer's opening sum, plus every line under "Kirdi",
     * less every line under "Chiqdi".
     *
     * @return array{0: string, 1: string} the sum by hand, the expected cash the message names
     */
    private function pencil(string $text, string $expectedLabel): array
    {
        $sum = null;
        $sign = 0;
        $expected = null;
        foreach (explode("\n", $text) as $line) {
            $line = trim($line);
            // The first amount after the label's colon ("80 000 (bozorlik 60 000, ...)": 80 000)
            $amount = preg_match('/^[^:]+: ([\d ]*\d)/u', $line, $m) === 1 ? Money::of(str_replace(' ', '', $m[1])) : null;
            if (str_starts_with($line, 'Smena boshida')) {
                $sum = $amount;
            } elseif ($line === 'Kirdi:') {
                $sign = 1;
            } elseif ($line === 'Chiqdi:') {
                $sign = -1;
            } elseif (str_starts_with($line, $expectedLabel)) {
                $expected = $amount?->toString();
                break;
            } elseif ($sum !== null && $sign !== 0 && $amount !== null) {
                $sum = $sign > 0 ? $sum->plus($amount) : $sum->minus($amount);
            }
        }

        return [(string) $sum?->toString(), (string) $expected];
    }
}
