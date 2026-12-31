<?php

namespace App\Enums;

/**
 * What an import of a menu from photos looks like to the restaurant. The first three are worked out from its photos
 * (App\Models\MenuImport::status), the last two are stored.
 */
enum MenuImportStatus: string
{
    case READING = 'reading';
    case READY = 'ready';
    case FAILED = 'failed';
    case APPLIED = 'applied';
    case DISCARDED = 'discarded';
}
