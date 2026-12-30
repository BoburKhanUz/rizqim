<?php

namespace App\Domain\Pos\Billing;

use App\Models\Device;
use App\Models\User;
use Closure;

/**
 * Who says that a receipt was made on another device (ManualFiscalMark): a person of the store, or a RIZQIM admin.
 */
final readonly class ManualMarkedBy
{
    /**
     * @param  int|null  $approvedBy  whose PIN allows it, when the cashier needed one
     * @param  Closure|null  $approve  uses that approval up: run once, in the transaction that writes a new mark
     */
    public function __construct(
        public ?User $user = null,
        public ?Device $device = null,
        public ?int $approvedBy = null,
        public ?Closure $approve = null,
        public ?User $admin = null,
    ) {}
}
