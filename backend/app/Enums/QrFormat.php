<?php

namespace App\Enums;

/** T3: the image format of a QR code endpoint (svg for print, png for a download). */
enum QrFormat: string
{
    case SVG = 'svg';
    case PNG = 'png';

    public function contentType(): string
    {
        return $this === self::SVG ? 'image/svg+xml' : 'image/png';
    }
}
