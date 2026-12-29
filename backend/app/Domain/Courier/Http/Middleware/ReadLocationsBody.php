<?php

namespace App\Domain\Courier\Http\Middleware;

use App\Domain\Courier\Http\CourierRefusal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\InputBag;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7, K3: `courier.locations-body`: the body of POST /courier/locations, plain or `Content-Encoding: gzip`. At most
 * `courier.gps.max_body_bytes` as sent (nginx says the same before a worker is taken) and unpacked: a small packed body never
 * grows in memory past the cap. Too large: 413 `payload_too_large`. A body that is no JSON object, or packed in a way
 * the route does not read, reaches the validation as an empty one (422).
 */
class ReadLocationsBody
{
    /**
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $max = (int) config('courier.gps.max_body_bytes');
        $body = (string) $request->getContent();
        if (strlen($body) > $max) {
            throw CourierRefusal::payloadTooLarge();
        }
        $encoding = strtolower(trim((string) $request->header('Content-Encoding')));
        if ($encoding === 'gzip') {
            $body = $this->unpack($body, $max);
        } elseif ($encoding !== '' && $encoding !== 'identity') {
            $body = '';
        }
        $json = json_decode($body, true);
        $request->setJson(new InputBag(is_array($json) ? $json : []));

        return $next($request);
    }

    private function unpack(string $packed, int $max): string
    {
        $context = inflate_init(ZLIB_ENCODING_GZIP);
        $body = '';
        // Small pieces: deflate packs 1 to 1000 at most, so one piece grows by a quarter of a megabyte and no more
        foreach (str_split($packed, 256) as $piece) {
            $part = $context !== false ? @inflate_add($context, $piece) : false;
            if ($part === false) {
                return '';
            }
            $body .= $part;
            if (strlen($body) > $max) {
                throw CourierRefusal::payloadTooLarge();
            }
        }

        return $body;
    }
}
