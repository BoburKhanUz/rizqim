<?php

namespace App\Domain\Fiscal\Ofd;

use RuntimeException;

/**
 * A helper API (txkm, tasnif) could not be asked or answered something unusable: the check it served is "not
 * checked", never "failed". The text is Uzbek and holds no credential.
 */
class OfdCatalogException extends RuntimeException {}
