<?php

namespace App\Enums;

enum MenuImportPhotoStatus: string
{
    case READING = 'reading';
    case DONE = 'done';
    case FAILED = 'failed';
}
