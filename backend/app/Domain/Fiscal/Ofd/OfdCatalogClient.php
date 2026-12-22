<?php

namespace App\Domain\Fiscal\Ofd;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The OFD's helper APIs (technical instruction v6.5, sections 7-10), read only:
 *
 *  - txkm-api (Bearer token from `auth/login` with the login and password the OFD gave; the server's address must be
 *    on the OFD's allow-list): the komitents of a commission agent (9), whether a taxpayer pays VAT (9.2), the state
 *    of a VFM (7.3);
 *  - tasnif cl-api (no login): an MXIK code with its package codes (10.1), the code that replaced a changed one (10.2).
 *
 * In the `emulator` environment both are served by the emulator under the OFD address: {base}/api/txkm-api and
 * {base}/api/cl-api (routes/ofd_emulator.php), whatever the configured URLs say, so a rehearsal never asks the tax
 * committee's servers.
 *
 * Every method throws OfdCatalogException when the API cannot be asked or answers something else than the
 * specification shows: the caller reports "not checked". Nothing here is on the path of a payment or a receipt.
 *
 * Assumed (the document does not say): the login request's field names (`username`, `password`) and that the token
 * comes back as `access_token` (at the top level or under `data`).
 */
class OfdCatalogClient
{
    public const TXKM_PATH = '/api/txkm-api';

    public const TASNIF_PATH = '/api/cl-api';

    private const TOKEN_CACHE_KEY = 'ofd:txkm:token:';

    /** The document gives no lifetime for the token: it is kept shortly and asked again on a 401 */
    private const TOKEN_TTL_SECONDS = 600;

    public function __construct(private readonly OfdClient $ofd) {}

    /**
     * Whether the txkm checks can be asked at all: the emulator needs nothing, the real API a login and a password.
     */
    public function configured(): bool
    {
        if ($this->emulated()) {
            return $this->txkmUrl() !== null;
        }

        return $this->txkmUrl() !== null && filled(config('fiscal.ofd_marketplace.txkm.login')) && filled(config('fiscal.ofd_marketplace.txkm.password'));
    }

    /**
     * RIZQIM's own TIN (the commission agent whose komitents the restaurants are); null when not configured.
     */
    public function commissionerTin(): ?string
    {
        $tin = preg_replace('/\D/', '', (string) config('fiscal.ofd_marketplace.txkm.commissioner_tin')) ?? '';

        return preg_match('/^(\d{9}|\d{14})$/', $tin) === 1 ? $tin : null;
    }

    /**
     * The komitents registered for the commission agent $commissionerTin (RIZQIM's by default), as the API lists them
     * (9): every row, also the ones whose contract ended or that were deleted (OfdCatalogClient::covers() decides).
     *
     * @return list<array{tin: string|null, pinfl: string|null, name: string|null, begins_at: CarbonImmutable|null, ends_at: CarbonImmutable|null, deleted_at: CarbonImmutable|null}>
     *
     * @throws OfdCatalogException
     */
    public function commitents(?string $commissionerTin = null): array
    {
        $commissionerTin ??= $this->commissionerTin();
        if ($commissionerTin === null || preg_match('/^\d{9,14}$/', $commissionerTin) !== 1) {
            throw new OfdCatalogException('RIZQIM STIRi sozlanmagan (OFD_COMMISSIONER_TIN).');
        }

        $body = $this->txkm('/emr-api/catalog/commitent/list/' . $commissionerTin);
        if (($body['success'] ?? null) !== true || !is_array($body['data'] ?? null)) {
            throw new OfdCatalogException("Komitentlar ro'yxati olinmadi" . $this->reason($body) . '.');
        }

        $rows = [];
        foreach ($body['data'] as $row) {
            if (!is_array($row)) {
                continue;
            }
            $rows[] = [
                'tin' => $this->digits($row['tin'] ?? null),
                'pinfl' => $this->digits($row['pinfl'] ?? null),
                'name' => is_string($row['companyName'] ?? null) ? $row['companyName'] : null,
                'begins_at' => $this->date($row['contractBeginDate'] ?? null),
                'ends_at' => $this->date($row['contractEndDate'] ?? null),
                // The example names the field `deletedDate`, the field table `deleteDate`
                'deleted_at' => $this->date($row['deletedDate'] ?? $row['deleteDate'] ?? null),
            ];
        }

        return $rows;
    }

    /**
     * Whether a komitent row is in force at $at: the contract has begun, has not ended (its last day counts) and the
     * row was not deleted before $at.
     *
     * @param  array{begins_at: CarbonImmutable|null, ends_at: CarbonImmutable|null, deleted_at: CarbonImmutable|null}  $row
     */
    public static function covers(array $row, ?\DateTimeInterface $at = null): bool
    {
        $at = CarbonImmutable::instance($at ?? now());

        return ($row['begins_at'] === null || $row['begins_at']->lte($at))
            && ($row['ends_at'] === null || $row['ends_at']->endOfDay()->gte($at))
            && ($row['deleted_at'] === null || $row['deleted_at']->gt($at));
    }

    /**
     * Whether the taxpayer (TIN or PINFL) is a VAT payer (9.2).
     *
     * @throws OfdCatalogException
     */
    public function isVatPayer(string $tinOrPinfl): bool
    {
        if (preg_match('/^(\d{9}|\d{14})$/', $tinOrPinfl) !== 1) {
            throw new OfdCatalogException("STIR 9 (yoki JShShIR 14) ta raqam bo'lishi kerak.");
        }

        $body = $this->txkm('/emr-api/catalog/check/is-vat/' . $tinOrPinfl);
        $data = $body['data'] ?? null;
        // "data": {true} in the document: a bare boolean, or wrapped
        if (is_array($data) && count($data) === 1) {
            $data = reset($data);
        }
        if (is_string($data) && in_array(strtolower($data), ['true', 'false'], true)) {
            $data = strtolower($data) === 'true';
        }
        if (($body['success'] ?? null) !== true || !is_bool($data)) {
            throw new OfdCatalogException('QQS to\'lovchi holati olinmadi' . $this->reason($body) . '.');
        }

        return $data;
    }

    /**
     * The state of a VFM as the tax committee holds it (7.3, 8.5); null when it does not know the terminal.
     * `status` is the API's own number (the document gives no list of values; 0 on its example of a working VFM).
     *
     * @return array{terminal_id: string, expires_at: CarbonImmutable|null, status: int|null}|null
     *
     * @throws OfdCatalogException
     */
    public function terminalInfo(string $terminalId, ?string $environment = null): ?array
    {
        if (preg_match('/^[A-Za-z0-9]{1,32}$/', $terminalId) !== 1) {
            throw new OfdCatalogException("VFM raqami noto'g'ri.");
        }
        $environment ??= OfdMarketplace::environment();
        $path = '/emr-api/catalog/info/vfm/' . ($environment === OfdMarketplace::ENV_TEST ? 'test/' : '') . $terminalId;

        $body = $this->txkm($path);
        $data = $body['data'] ?? null;
        if (is_array($data) && !array_is_list($data)) {
            $data = [$data];
        }
        if (!is_array($data)) {
            if (($body['success'] ?? null) === false) {
                return null;
            }
            throw new OfdCatalogException('VFM holati olinmadi' . $this->reason($body) . '.');
        }

        foreach ($data as $row) {
            if (is_array($row) && ($row['terminalId'] ?? null) === $terminalId) {
                return [
                    'terminal_id' => $terminalId,
                    'expires_at' => $this->date($row['expiryDate'] ?? null),
                    'status' => is_numeric($row['status'] ?? null) ? (int) $row['status'] : null,
                ];
            }
        }

        return null;
    }

    /**
     * An MXIK code as the catalogue knows it (10.1), with the package codes that belong to it; null when the
     * catalogue has no such code.
     *
     * @return array{mxik: string, name: string|null, packages: list<string>}|null
     *
     * @throws OfdCatalogException
     */
    public function mxik(string $code): ?array
    {
        if (preg_match('/^\d{17}$/', $code) !== 1) {
            return null;
        }

        $body = $this->get($this->tasnifUrl() . '/integration-mxik/get/information', ['mxikCode' => $code]);
        if (($body['success'] ?? null) !== true || !is_array($body['data'] ?? null)) {
            throw new OfdCatalogException("MXIK ma'lumoti olinmadi" . $this->reason($body) . '.');
        }

        foreach ($body['data'] as $row) {
            if (!is_array($row) || (string) ($row['mxik'] ?? '') !== $code) {
                continue;
            }
            $packages = [];
            foreach ((array) ($row['packages'] ?? []) as $package) {
                if (is_array($package) && is_scalar($package['code'] ?? null)) {
                    $packages[] = (string) $package['code'];
                }
            }

            return ['mxik' => $code, 'name' => is_string($row['name'] ?? null) ? $row['name'] : null, 'packages' => $packages];
        }

        return null;
    }

    /**
     * The code that is in force for $code today (10.2): $code itself when it was never changed, another code when it
     * was replaced, null when the catalogue has no history of it.
     *
     * @throws OfdCatalogException
     */
    public function currentMxik(string $code): ?string
    {
        if (preg_match('/^\d{17}$/', $code) !== 1) {
            return null;
        }

        // The document spells the path "integratiom-mxik"; the catalogue's other paths say "integration-mxik"
        $body = null;
        foreach (['integration-mxik', 'integratiom-mxik'] as $prefix) {
            $body = $this->get($this->tasnifUrl() . "/{$prefix}/get/history/{$code}", [], allowNotFound: true);
            if ($body !== null) {
                break;
            }
        }
        if ($body === null) {
            throw new OfdCatalogException('MXIK tarixi olinmadi (HTTP 404).');
        }

        $current = is_array($body['data'] ?? null) ? ($body['data']['mxikCode'] ?? null) : null;
        if (is_scalar($current) && preg_match('/^\d{17}$/', (string) $current) === 1) {
            return (string) $current;
        }
        if (array_key_exists('success', $body)) {
            return null;
        }

        throw new OfdCatalogException('MXIK tarixi olinmadi.');
    }

    /** The txkm base URL in use, without a trailing slash; null when none */
    public function txkmUrl(): ?string
    {
        if ($this->emulated()) {
            $base = $this->ofd->baseUrl(OfdMarketplace::ENV_EMULATOR);

            return $base !== null ? $base . self::TXKM_PATH : null;
        }

        return $this->secureUrl(config('fiscal.ofd_marketplace.txkm.url'));
    }

    /** The tasnif base URL in use, without a trailing slash; null when none */
    public function tasnifUrl(): ?string
    {
        if ($this->emulated()) {
            $base = $this->ofd->baseUrl(OfdMarketplace::ENV_EMULATOR);

            return $base !== null ? $base . self::TASNIF_PATH : null;
        }

        return $this->secureUrl(config('fiscal.ofd_marketplace.tasnif_url'));
    }

    private function emulated(): bool
    {
        return OfdMarketplace::environment() === OfdMarketplace::ENV_EMULATOR;
    }

    /**
     * A GET of the txkm API with the Bearer token; a refused token (401/403) is asked for again once.
     *
     * @return array<array-key, mixed>
     */
    private function txkm(string $path): array
    {
        $base = $this->txkmUrl();
        if ($base === null || !$this->configured()) {
            throw new OfdCatalogException($this->urlProblems()[0] ?? 'OFD yordamchi API sozlanmagan (OFD_TXKM_LOGIN, OFD_TXKM_PASSWORD).');
        }

        $response = $this->send(fn () => $this->request()->withToken($this->token($base))->get($base . $path));
        if (in_array($response->status(), [401, 403], true)) {
            Cache::forget(self::TOKEN_CACHE_KEY . sha1($base));
            $response = $this->send(fn () => $this->request()->withToken($this->token($base))->get($base . $path));
        }

        return $this->json($response);
    }

    private function token(string $base): string
    {
        $key = self::TOKEN_CACHE_KEY . sha1($base);
        $cached = Cache::get($key);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->send(fn () => $this->request()->asJson()->post($base . '/auth/login', [
            'username' => (string) config('fiscal.ofd_marketplace.txkm.login'),
            'password' => (string) config('fiscal.ofd_marketplace.txkm.password'),
        ]));
        $body = $this->json($response);
        $token = $body['access_token'] ?? (is_array($body['data'] ?? null) ? ($body['data']['access_token'] ?? null) : null);
        if (!is_string($token) || $token === '') {
            throw new OfdCatalogException('OFD yordamchi API login yoki parolni qabul qilmadi.');
        }
        Cache::put($key, $token, self::TOKEN_TTL_SECONDS);

        return $token;
    }

    /**
     * @param  array<string, string>  $query
     * @return ($allowNotFound is true ? array<array-key, mixed>|null : array<array-key, mixed>)
     */
    private function get(?string $url, array $query, bool $allowNotFound = false): ?array
    {
        if ($url === null || str_starts_with($url, '/')) {
            throw new OfdCatalogException(collect($this->urlProblems())->first(fn (string $text) => str_starts_with($text, 'OFD_TASNIF_URL')) ?? 'MXIK katalogi manzili sozlanmagan (OFD_TASNIF_URL).');
        }

        $response = $this->send(fn () => $this->request()->get($url, $query));
        if ($allowNotFound && $response->status() === 404) {
            return null;
        }

        return $this->json($response);
    }

    private function request(): PendingRequest
    {
        $options = [];
        // The same egress as the receipts: the helper API also answers allow-listed addresses only
        $proxy = config('fiscal.ofd_marketplace.proxy');
        if (is_string($proxy) && $proxy !== '') {
            $options['proxy'] = $proxy;
        }

        return Http::acceptJson()
            ->connectTimeout(max(1, (int) config('fiscal.ofd_marketplace.connect_timeout', 5)))
            ->timeout(max(1, (int) config('fiscal.ofd_marketplace.timeout', 15)))
            ->withOptions($options);
    }

    /**
     * @param  \Closure(): Response  $call
     */
    private function send(\Closure $call): Response
    {
        try {
            return $call();
        } catch (OfdCatalogException $e) {
            throw $e;
        } catch (Throwable $e) {
            // The exception's own text may name the proxy or the address, and what an HTTP client attaches to it may
            // hold the request (the login body, the token): only its class goes on, and nothing is chained to it
            throw new OfdCatalogException("OFD yordamchi API bilan bog'lanib bo'lmadi (" . class_basename($e) . ').');
        }
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(Response $response): array
    {
        if ($response->status() !== 200) {
            throw new OfdCatalogException("OFD yordamchi API HTTP {$response->status()} javob berdi.");
        }
        $decoded = json_decode($response->body(), true);
        if (!is_array($decoded)) {
            throw new OfdCatalogException('OFD yordamchi API javobi JSON emas.');
        }

        return $decoded;
    }

    /**
     * @param  array<array-key, mixed>  $body
     */
    private function reason(array $body): string
    {
        $reason = $body['reason'] ?? $body['text'] ?? null;

        return is_string($reason) && trim($reason) !== '' ? ' (' . mb_substr(trim($reason), 0, 200) . ')' : '';
    }

    private function url(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? rtrim(trim($value), '/') : null;
    }

    /**
     * A configured address of the tax committee's helper API: https:// only (the login and password, the token and the
     * stores' TINs never travel in the clear). Anything else counts as not configured; urlProblems() says why.
     */
    private function secureUrl(mixed $value): ?string
    {
        $url = $this->url($value);

        return $url !== null && stripos($url, 'https://') === 0 ? $url : null;
    }

    /**
     * What is wrong with the configured helper API addresses, in Uzbek, for app:check-production and the operator
     * (empty in the emulator environment, where the emulator's own routes answer).
     *
     * @return list<string>
     */
    public function urlProblems(): array
    {
        if ($this->emulated()) {
            return [];
        }
        $problems = [];
        foreach (['OFD_TXKM_URL' => config('fiscal.ofd_marketplace.txkm.url'), 'OFD_TASNIF_URL' => config('fiscal.ofd_marketplace.tasnif_url')] as $name => $value) {
            $url = $this->url($value);
            if ($url !== null && stripos($url, 'https://') !== 0) {
                $problems[] = "{$name} https:// bilan boshlanishi kerak (login, parol va STIRlar ochiq kanalda yuborilmaydi).";
            }
        }

        return $problems;
    }

    private function digits(mixed $value): ?string
    {
        $digits = is_scalar($value) ? (preg_replace('/\D/', '', (string) $value) ?? '') : '';

        return $digits !== '' ? $digits : null;
    }

    /** "2015-02-03 00:00:00.0" (Tashkent time) */
    private function date(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value) || preg_match('/^(\d{4}-\d{2}-\d{2})(?:[ T](\d{2}:\d{2}:\d{2}))?/', $value, $m) !== 1) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('Y-m-d H:i:s', $m[1] . ' ' . ($m[2] ?? '00:00:00'), OfdMarketplace::timezone()) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
