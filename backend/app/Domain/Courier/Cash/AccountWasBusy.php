<?php

namespace App\Domain\Courier\Cash;

/** Phase 7, K2-S3: an account was waited for in this transaction already, in vain: it is not waited for again (CashAccounts::quickly). */
class AccountWasBusy extends \RuntimeException {}
