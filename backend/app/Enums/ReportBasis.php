<?php

namespace App\Enums;

/**
 * What a report figure is counted on (the `basis` of a response): the moment the order was placed, the moment a
 * refund was decided, the moment money was taken at the till, or (T4 step 16, the Mini App funnel) the moment the
 * server received the app's event. Reports never mix two bases in one figure.
 */
enum ReportBasis: string
{
    case CreatedAt = 'created_at';
    case DecidedAt = 'decided_at';
    case PaidAt = 'paid_at';
    case ReceivedAt = 'received_at';
}
