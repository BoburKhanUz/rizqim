<?php

namespace App\Domain\Fiscal\Gateways;

/**
 * fiscal_settings.sandbox.lose_answer: how the sandbox provider loses an answer. Our side sees the same silence; only
 * its status() tells the two apart.
 */
enum SandboxLostAnswer: string
{
    /** It took the receipt, and the answer never came back */
    case REGISTERED = 'registered';
    /** The receipt never reached it */
    case NOT_REGISTERED = 'not_registered';
}
