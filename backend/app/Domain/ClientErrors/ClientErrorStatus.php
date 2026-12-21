<?php

namespace App\Domain\ClientErrors;

/**
 * Wave P, step 6: client_error_groups.status. `open`: counted and alerted on. `resolved`: fixed; a new report of it
 * opens it again. `muted`: known noise; still counted, never alerted on, stays muted.
 */
enum ClientErrorStatus: string
{
    case OPEN = 'open';
    case RESOLVED = 'resolved';
    case MUTED = 'muted';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_map(fn (self $status) => $status->value, self::cases());
    }
}
