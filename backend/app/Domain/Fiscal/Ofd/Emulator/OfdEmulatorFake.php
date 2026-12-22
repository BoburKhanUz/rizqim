<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * Tests: Http::fake that answers the OFD, txkm and tasnif base URLs from the emulator, in process. Other URLs are left
 * to other fakes.
 */
final class OfdEmulatorFake
{
    public static function install(?EmulatorCa $ca = null, ?string $ofdUrl = null): OfdEmulatorEndpoints
    {
        if ($ca !== null) {
            app()->instance(EmulatorCa::class, $ca);
        }
        $endpoints = app(OfdEmulatorEndpoints::class);

        // Every OFD address the application may use (the configured one and the per-environment defaults), with the
        // helper APIs under it (as routes/ofd_emulator.php serves them), then the helper APIs' own addresses
        $bases = [];
        $ofd = [$ofdUrl, config('fiscal.ofd_marketplace.base_url'), ...array_values((array) config('fiscal.ofd_marketplace.default_base_urls')), 'https://test.ofd.uz'];
        foreach (array_filter($ofd) as $url) {
            $url = rtrim((string) $url, '/');
            $bases += ["{$url}/api/txkm-api/" => 'txkm', "{$url}/api/cl-api/" => 'tasnif', "{$url}/" => 'ofd'];
        }
        $bases[rtrim((string) (config('fiscal.ofd_marketplace.txkm.url') ?: 'https://txkm.soliq.uz/api/txkm-api'), '/') . '/'] = 'txkm';
        $bases[rtrim((string) (config('fiscal.ofd_marketplace.tasnif_url') ?: 'https://tasnif.soliq.uz/api/cl-api'), '/') . '/'] = 'tasnif';

        Http::fake(function (Request $request) use ($bases) {
            // Resolved per request: the authority bound last is the one the emulator trusts (a test may switch it)
            $endpoints = app(OfdEmulatorEndpoints::class);
            foreach ($bases as $base => $service) {
                if (!str_starts_with($request->url(), $base)) {
                    continue;
                }
                $path = (string) parse_url('/' . substr($request->url(), strlen($base)), PHP_URL_PATH);
                parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
                $token = preg_match('/^Bearer (.+)$/D', $request->header('Authorization')[0] ?? '', $m) === 1 ? $m[1] : null;

                [$status, $json] = match ($service) {
                    'ofd' => $endpoints->ofd($request->method(), $path, $request->body()),
                    'txkm' => $endpoints->txkm($request->method(), $path, $token),
                    'tasnif' => $endpoints->tasnif($request->method(), $path, $query),
                };
                if ($service === 'ofd' && $endpoints->emulator()->takeLostAnswer()) {
                    return Http::failedConnection('OFD emulator: the answer was lost')($request);
                }

                // JSON_HEX_AMP: the OFD escapes "&" in QRCodeURL as \u0026 (spec 6.2.1)
                return Http::response((string) json_encode($json, JSON_HEX_AMP | JSON_UNESCAPED_UNICODE), $status, ['Content-Type' => 'application/json']);
            }

            return null;
        });

        return $endpoints;
    }
}
