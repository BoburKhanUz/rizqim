<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use RuntimeException;

/** A refusal with the OFD's code (spec 6.4); the emulator turns it into the answer's Code and Message. */
final class OfdEmulatorError extends RuntimeException
{
    public function __construct(public readonly int $ofdCode, string $message)
    {
        parent::__construct($message);
    }
}
