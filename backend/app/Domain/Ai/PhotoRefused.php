<?php

namespace App\Domain\Ai;

use RuntimeException;

/** The file is no photo we take. The message is for the person who sent it. */
final class PhotoRefused extends RuntimeException {}
