<?php

namespace App\Domain\Fiscal;

/**
 * What the provider said when asked "do you have this receipt" (FiscalService::askProvider).
 */
enum ProviderAnswer
{
    /** It has it: our receipt is `issued` now, with the content that was sent */
    case FOUND;
    /** It does not have it: its own word, or the receipt was never sent */
    case NOT_THERE;
    /** It gave no answer, or its driver has no such question */
    case UNKNOWN;
    /** An attempt is at the provider with the receipt right now: that one answers */
    case BUSY;
}
