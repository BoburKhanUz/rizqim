<?php

namespace App\Domain\Partner\Alerts;

use App\Models\Branch;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Phase 8 (docs/PHASE8_PLAN.md 5.3): 409 `last_listener`: after the change nobody would hear the alarm of $branches.
 */
class LastListenerException extends RuntimeException
{
    /**
     * @param  Collection<int, Branch>  $branches
     */
    public function __construct(public readonly Collection $branches)
    {
        parent::__construct("Bu filialda signalni eshitadigan boshqa xodim yo'q. Avval filialni yoping yoki boshqa xodimga topshiring.");
    }
}
