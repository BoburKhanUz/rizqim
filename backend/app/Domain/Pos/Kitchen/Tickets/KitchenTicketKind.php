<?php

namespace App\Domain\Pos\Kitchen\Tickets;

/**
 * What a kitchen ticket a till is asked to print says (pos_kitchen_ticket_requests.kind).
 */
enum KitchenTicketKind: string
{
    /** Dishes to cook. */
    case SENT = 'sent';

    /** "O'CHIRILDI": dishes of a printed ticket that are not to be cooked. */
    case VOID = 'void';

    /** "STOL O'ZGARDI": dishes of a printed ticket that go to another table now. */
    case MOVED = 'moved';
}
