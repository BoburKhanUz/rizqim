<?php

namespace App\Domain\Fleet;

/**
 * The server switch of RIZQIM's own couriers (config/fleet.php): asked before anything of them is read, so that with it off no
 * query of today changes.
 */
final class Fleet
{
    public static function enabled(): bool
    {
        return (bool) config('fleet.enabled', false);
    }
}
