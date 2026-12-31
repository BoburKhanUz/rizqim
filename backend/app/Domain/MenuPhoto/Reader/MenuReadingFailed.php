<?php

namespace App\Domain\MenuPhoto\Reader;

use RuntimeException;
use Throwable;

/** The reader was not there or gave no whole answer. The message is for the log: never a piece of the answer. */
final class MenuReadingFailed extends RuntimeException
{
    /**
     * @param  array<string, int>  $usage  tokens spent all the same
     */
    public function __construct(string $message, public readonly array $usage = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
