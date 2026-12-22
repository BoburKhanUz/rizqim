<?php

namespace App\Domain\Fiscal\Ofd;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * HTTP transport to the OFD (technical instruction v6.5, 6.2.1 and 6.3): one signed document per request,
 * `POST {base}/emp/v3/receipt` or `POST {base}/emp/v3/dreport`, `Content-Type: application/octet-stream`, the body is
 * the DER bytes of the PKCS#7/CMS attached document. The answer is HTTP 200 with a JSON object (OfdAnswer).
 *
 * No retry inside a call: the caller's retry machinery (FiscalService) decides. TLS is verified against the configured
 * OFD root certificate when one is set (config fiscal.ofd_marketplace.ca_file), else against the system's store.
 */
class OfdClient
{
    public const RECEIPT_PATH = '/emp/v3/receipt';

    public const DAILY_REPORT_PATH = '/emp/v3/dreport';

    public const CONTENT_TYPE = 'application/octet-stream';

    /**
     * @throws OfdTransportException when no usable answer came back
     */
    public function sendReceipt(string $der, ?string $environment = null): OfdAnswer
    {
        return $this->post(self::RECEIPT_PATH, $der, $environment);
    }

    /**
     * @throws OfdTransportException when no usable answer came back
     */
    public function sendDailyReport(string $der, ?string $environment = null): OfdAnswer
    {
        return $this->post(self::DAILY_REPORT_PATH, $der, $environment);
    }

    /**
     * The OFD address of $environment (the configured one by default), without a trailing slash; null when none is
     * usable: none is known (production before the address is configured), or the address of the test or production
     * OFD is not https:// (a signed receipt never travels in the clear; only the emulator may be plain http).
     */
    public function baseUrl(?string $environment = null): ?string
    {
        $url = $this->configuredUrl($environment ?? OfdMarketplace::environment());

        return $url !== null && $this->baseUrlProblem($environment) === null ? $url : null;
    }

    /**
     * Why baseUrl() is null (Uzbek, for the operator), or null when the address is usable.
     */
    public function baseUrlProblem(?string $environment = null): ?string
    {
        $environment ??= OfdMarketplace::environment();
        $url = $this->configuredUrl($environment);
        if ($url === null) {
            return 'OFD manzili sozlanmagan (OFD_MARKETPLACE_BASE_URL).';
        }
        if ($environment !== OfdMarketplace::ENV_EMULATOR && stripos($url, 'https://') !== 0) {
            return "OFD manzili https:// bilan boshlanishi kerak (OFD_MARKETPLACE_BASE_URL, muhit: {$environment}).";
        }

        return null;
    }

    private function configuredUrl(string $environment): ?string
    {
        $url = $environment === OfdMarketplace::environment() ? config('fiscal.ofd_marketplace.base_url') : null;
        if (!is_string($url) || trim($url) === '') {
            $url = config("fiscal.ofd_marketplace.default_base_urls.{$environment}");
        }

        return is_string($url) && trim($url) !== '' ? rtrim(trim($url), '/') : null;
    }

    private function post(string $path, string $der, ?string $environment): OfdAnswer
    {
        $base = $this->baseUrl($environment);
        if ($base === null) {
            throw OfdTransportException::notSent((string) $this->baseUrlProblem($environment));
        }

        // A redirect is never followed: the signed document goes to the configured address or nowhere
        $options = ['allow_redirects' => false];
        $ca = config('fiscal.ofd_marketplace.ca_file');
        if (is_string($ca) && $ca !== '') {
            $options['verify'] = $ca;
        }
        $proxy = config('fiscal.ofd_marketplace.proxy');
        if (is_string($proxy) && $proxy !== '') {
            $options['proxy'] = $proxy;
        }

        try {
            $response = Http::withBody($der, self::CONTENT_TYPE)
                ->accept('application/json')
                ->connectTimeout(max(1, (int) config('fiscal.ofd_marketplace.connect_timeout', 5)))
                ->timeout(max(1, (int) config('fiscal.ofd_marketplace.timeout', 15)))
                ->withOptions($options)
                ->post($base . $path);
        } catch (Throwable $e) {
            // The exception's own text may name the proxy or the address: only its class goes into the message
            throw new OfdTransportException('OFD bilan bog\'lanib bo\'lmadi (' . class_basename($e) . ').', 0, $e, self::mayHaveLeft($e));
        }

        if ($response->status() !== 200) {
            throw new OfdTransportException("OFD HTTP {$response->status()} javob berdi.");
        }

        $decoded = json_decode($response->body(), true);
        $answer = is_array($decoded) ? OfdAnswer::fromArray($decoded) : null;
        if ($answer === null) {
            throw new OfdTransportException("OFD javobi JSON emas yoki unda Code yo'q.");
        }

        return $answer;
    }

    /**
     * cURL errors that happen before a single byte of the request is written: 5 and 6 (the proxy or the host is not
     * resolved), 7 (the connection is refused), 35, 58, 59, 60, 77, 83 and 90 (the TLS handshake or its certificates).
     * A timeout (28) is not among them: it may be the answer that was lost.
     */
    private const NEVER_LEFT_CURL_ERRORS = [5, 6, 7, 35, 58, 59, 60, 77, 83, 90];

    /**
     * Whether the request behind $e may have reached the OFD. Unknown counts as "may have".
     */
    private static function mayHaveLeft(Throwable $e): bool
    {
        for ($cause = $e; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof ConnectException) {
                $errno = $cause->getHandlerContext()['errno'] ?? null;

                return !(is_int($errno) && in_array($errno, self::NEVER_LEFT_CURL_ERRORS, true));
            }
        }

        return true;
    }
}
