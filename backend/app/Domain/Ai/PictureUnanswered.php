<?php

namespace App\Domain\Ai;

use RuntimeException;
use Throwable;

/** Nobody was there to ask, or there was no whole answer. The message is for the log: never a piece of the answer. */
final class PictureUnanswered extends RuntimeException
{
    /**
     * @param  array<string, int>  $usage  tokens spent all the same
     */
    public function __construct(string $message, public readonly array $usage = [], ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
