<?php

namespace App\Domain\Fiscal\Ofd;

use RuntimeException;

/**
 * The document could not be signed: the key file is missing or unreadable, does not match the certificate, or OpenSSL
 * refused. Never carries key material in its message.
 */
class OfdSigningException extends RuntimeException {}
