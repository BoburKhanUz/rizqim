<?php

namespace App\Enums;

/** Why a photo of a menu gave no dishes. */
enum MenuImportPhotoFailure: string
{
    /** The reader looked and says that no menu can be read on it: take it again */
    case UNREADABLE = 'unreadable';

    /** Nobody read it: the service was away or refused, the answer was cut short, the time was over */
    case UNAVAILABLE = 'unavailable';
}
