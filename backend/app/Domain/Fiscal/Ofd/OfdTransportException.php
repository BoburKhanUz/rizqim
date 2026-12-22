<?php

namespace App\Domain\Fiscal\Ofd;

use RuntimeException;
use Throwable;

/**
 * The OFD gave no usable answer: no connection, a timeout, an HTTP status other than 200, or a body that is not the
 * answer JSON. Whether the document reached the OFD is unknown, unless `$sent` is false: then the request certainly
 * never left (no address configured, the host not resolved, the connection refused, the TLS handshake failed).
 */
class OfdTransportException extends RuntimeException
{
    public function __construct(string $message = '', int $code = 0, ?Throwable $previous = null, public readonly bool $sent = true)
    {
        parent::__construct($message, $code, $previous);
    }

    /** The request never left this server: the OFD cannot hold the document */
    public static function notSent(string $message, ?Throwable $previous = null): self
    {
        return new self($message, 0, $previous, false);
    }
}
