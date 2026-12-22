<?php

namespace App\Domain\Fiscal\Ofd\Emulator;

use Carbon\CarbonImmutable;

/**
 * The emulator's HTTP surface, used by both transports (routes/ofd_emulator.php and OfdEmulatorFake). Paths are
 * relative to the service's base URL. Answers: [HTTP status, JSON body].
 */
class OfdEmulatorEndpoints
{
    public function __construct(private readonly OfdEmulator $emulator, private readonly EmulatorDirectory $directory) {}

    public function emulator(): OfdEmulator
    {
        return $this->emulator;
    }

    /**
     * The OFD server (spec 6): emp/v3/receipt, emp/v3/dreport.
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function ofd(string $method, string $path, string $body): array
    {
        return match ($method . ' ' . trim($path, '/')) {
            'POST emp/v3/receipt' => [200, $this->emulator->receipt($body)],
            'POST emp/v3/dreport' => [200, $this->emulator->dailyReport($body)],
            default => $this->notFound(),
        };
    }

    /**
     * txkm-api (spec 7-9). Everything except auth/login needs "Authorization: Bearer <access_token>".
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function txkm(string $method, string $path, ?string $token): array
    {
        $path = trim($path, '/');
        if ($method === 'POST' && $path === 'auth/login') {
            return [200, ['success' => true, 'code' => 0, 'access_token' => EmulatorDirectory::TOKEN, 'token_type' => 'Bearer']];
        }
        if ($token !== EmulatorDirectory::TOKEN) {
            return [401, ['success' => false, 'code' => 401, 'reason' => 'Unauthorized']];
        }
        if ($method !== 'GET') {
            return $this->notFound();
        }

        if (preg_match('#^emr-api/catalog/commitent/list/(\d+)$#D', $path, $m) === 1) {
            return [200, ['success' => true, 'code' => 0, 'text' => 'OK', 'data' => $this->directory->commitents($m[1])]];
        }
        if (preg_match('#^emr-api/catalog/check/is-vat/(\d+)$#D', $path, $m) === 1) {
            return [200, ['success' => true, 'reason' => 'OK', 'data' => $this->directory->isVatPayer($m[1])]];
        }
        // The VFM's state (spec 7.3, 8.5): any certificate this emulator issued, or the whole list
        if (preg_match('#^emr-api/catalog/info/vfm(?:/test)?(?:/([A-Z0-9]+))?$#D', $path, $m) === 1) {
            $rows = $this->terminals($m[1] ?? null);

            return [200, ['success' => $rows !== [] || !isset($m[1]), 'code' => 200, 'text' => 'OK', 'data' => $rows]];
        }

        return $this->notFound();
    }

    /**
     * tasnif cl-api (spec 10).
     *
     * @param  array<array-key, mixed>  $query
     * @return array{0: int, 1: array<string, mixed>}
     */
    public function tasnif(string $method, string $path, array $query): array
    {
        $path = trim($path, '/');
        if ($method === 'GET' && $path === 'integration-mxik/get/information') {
            $row = $this->directory->mxik((string) ($query['mxikCode'] ?? ''));

            return [200, ['success' => true, 'code' => 200, 'reason' => 'Success', 'data' => $row === null ? [] : [$row],
                'recordTotal' => $row === null ? 0 : 1, 'errors' => null]];
        }
        // The spec spells the history path "integratiom-mxik"; both are answered
        if ($method === 'GET' && preg_match('#^integrati(?:on|om)-mxik/get/history/(\d+)$#D', $path, $m) === 1) {
            $code = $this->directory->replacementOf($m[1]) ?? ($this->directory->mxik($m[1]) !== null ? $m[1] : null);

            return [200, ['success' => $code !== null, 'code' => $code === null ? 404 : 200, 'reason' => $code === null ? 'Not found' : 'success',
                'data' => $code === null ? null : ['mxikCode' => $code, 'isActive' => '1']]];
        }

        return $this->notFound();
    }

    /** @return list<array{ofdMainId: int, terminalId: string, expiryDate: string, status: int}> */
    private function terminals(?string $terminalId): array
    {
        preg_match_all('/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', $this->emulator->ca()->issuedBundle(), $matches);

        $rows = [];
        foreach ($matches[0] as $pem) {
            $certificate = openssl_x509_parse($pem);
            $id = $certificate['subject']['CN'] ?? null;
            if ($certificate === false || !is_string($id) || ($terminalId !== null && $id !== $terminalId)) {
                continue;
            }
            // status 0 = active: the document gives no list of values
            $rows[] = [
                'ofdMainId' => count($rows) + 1,
                'terminalId' => $id,
                'expiryDate' => CarbonImmutable::createFromTimestamp($certificate['validTo_time_t'], ReceiptRules::TIMEZONE)->format('Y-m-d H:i:s.0'),
                'status' => $certificate['validTo_time_t'] > time() ? 0 : 1,
            ];
        }

        return $rows;
    }

    /** @return array{0: int, 1: array<string, mixed>} */
    private function notFound(): array
    {
        return [404, ['success' => false, 'code' => 404, 'reason' => 'Not found']];
    }
}
