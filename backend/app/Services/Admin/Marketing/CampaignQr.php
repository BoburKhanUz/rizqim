<?php

namespace App\Services\Admin\Marketing;

use App\Enums\QrFormat;
use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Http\Response;

/**
 * T3 steps 4 and 21: a link as a QR code, drawn on the server (chillerlan/php-qrcode, as TwoFactorService): SVG for
 * print, PNG for a download. Error correction M and a quiet zone of 4 modules, so a printed code on a table tent or a
 * flyer scans.
 */
final class CampaignQr
{
    public function render(string $url, QrFormat $format): string
    {
        $options = new QROptions([
            'outputType' => $format === QrFormat::SVG ? QROutputInterface::MARKUP_SVG : QROutputInterface::GDIMAGE_PNG,
            'outputBase64' => false,
            'eccLevel' => EccLevel::M,
            'addQuietzone' => true,
            'quietzoneSize' => 4,
            // PNG: 12 px a module (about 500-600 px a side for our links)
            'scale' => 12,
            'svgAddXmlHeader' => true,
            'drawLightModules' => true,
            'connectPaths' => true,
        ]);

        return (string) (new QRCode($options))->render($url);
    }

    /** The image as a download-friendly, uncached-by-proxies answer */
    public function response(string $url, QrFormat $format, string $filename): Response
    {
        return response($this->render($url, $format), 200, [
            'Content-Type' => $format->contentType(),
            'Content-Disposition' => 'inline; filename="' . preg_replace('/[^A-Za-z0-9_.-]/', '_', $filename) . '.' . $format->value . '"',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }
}
