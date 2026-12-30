<?php

namespace App\Domain\Courier\Enums;

/**
 * Phase 7: whose courier carries the delivery: the store's own, or RIZQIM's (stage 2 of docs/PHASE8_COURIERS_PLAN.md). A
 * delivery nobody carries is `own`: written with the courier (App\Domain\Fleet\FleetAssignments, DeliveryWriter::given()).
 *
 * Two releases: a server older than this one cannot read a row that says `fleet`. FLEET_ENABLED is switched on only once every
 * server runs this code, and a roll-back below it waits until no such row is left on the way.
 */
enum CourierKind: string
{
    case OWN = 'own';
    case FLEET = 'fleet';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
