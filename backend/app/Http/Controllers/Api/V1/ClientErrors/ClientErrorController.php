<?php

namespace App\Http\Controllers\Api\V1\ClientErrors;

use App\Domain\ClientErrors\ClientErrorApp;
use App\Domain\ClientErrors\ClientErrorCaller;
use App\Domain\ClientErrors\ClientErrorIngestor;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Traits\ApiResponse;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Wave P, step 6 (docs/ANALYTICS_PLAN.md 4.7, A.4; docs/API.md "Ilova xatolari"): the apps report their own errors to
 * our server (no third-party SDK). Not tenant routes (client_error_reports is a platform journal no store reads) and
 * outside the shared `api` limit: their own limiters, so a screen failing in a loop never spends the budget of an
 * order or a payment call.
 */
#[Group('Client errors', "Ilova xatolari: ilovalar o'z xatolarini serverimizga yuboradi (P to'lqini, 6-qadam).")]
class ClientErrorController extends Controller
{
    use ApiResponse;

    /**
     * Report errors of a web app
     *
     * The partner web panel, the control centre and the Mini App send 1-10 reports. No sign-in is needed (an error on
     * the sign-in page is reported too, under stricter limits); with a `Bearer` token the report is tied to that
     * user and their store. Each report: `app` (`partner_web`, `platform_admin` or `miniapp`), `type` (the error's
     * class) and/or `message`, and optionally `stack`, `release`, `platform`, `path` and a flat `context` map.
     * `platform_admin` is taken only with a live control centre session token.
     *
     * A report without a token only adds to its error's count: it raises no alert, cannot reopen a resolved error or
     * set its release, at most 3 of its samples are stored per error and hour, and one address opens at most 10 new
     * errors an hour.
     *
     * The server scrubs every text before anything is stored (phone numbers in any spelling, tokens, `Bearer`
     * values, Telegram initData, handles and names in `"name":"..."` pairs, e-mail addresses, card numbers, query
     * strings, any seven digits), turns `path` into a route (`/orders/:id`), groups reports by app, type and the
     * first stack frames, and keeps at most 20 samples per group and hour. `release` is kept only as a version
     * (`1.4.2`, `1.4.2+57`, `web-1.4.2`) or a git commit (7-12 or 40 hex characters); `platform` only from a list
     * (`web`, `android`, `ios`, `windows`, `linux`, `macos`, `sunmi`, `unknown`, optionally with a version:
     * `android 14`). `context` keeps only these keys, with a boolean, a number below seven digits or a text of at most
     * 120 bytes each: `screen`, `route`, `component`, `action`, `online`, `locale`, `app_version`, `build`, `status`,
     * `status_code`, `method`, `endpoint`, `connection`, `retry`, `count`, `device_model`, `os`, `os_version`,
     * `orientation`, `memory_mb`, `offline_queue`, `paired`, and the numeric ids `branch_id`, `order_id`; any other
     * key and any nested value is dropped. It never stores an IP address or a User-Agent. Do not put a person's name,
     * phone or address in an error.
     *
     * Answers 202 with how many reports were accepted and dropped (never which): a report that is not an object, with
     * an unknown `app` (or a POS app) or without `type` and `message` is dropped. 422 only for a malformed envelope
     * (no `reports`, more than 10, an unknown top-level field), 413 for a body over 128 KB, 429 over a limit.
     */
    #[BodyParameter('reports', description: '1-10 reports: {app, type?, message?, stack?, release?, platform?, path?, context?}.', type: 'array<array{app: string, type?: string, message?: string, stack?: string, release?: string, platform?: string, path?: string, context?: array<string, mixed>}>', required: true)]
    #[ApiDocResponse(202, description: 'Accepted and dropped counts.', type: 'array{success: true, message: string, data: array{accepted: int, dropped: int}}')]
    #[ApiDocResponse(413, description: 'The body is over 128 KB.', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function store(Request $request): JsonResponse
    {
        return $this->take($request, ClientErrorCaller::ofWeb($request), ClientErrorApp::web());
    }

    /**
     * Report errors of a POS app
     *
     * The same as `POST /client-errors`, for the POS apps, with the terminal's own token (`auth:device`): `app` is
     * `pos_cashier`, `pos_waiter`, `pos_kds` or `pos_display`. The report is tied to the terminal and its store. The
     * apps keep up to 50 reports in a file while offline and send them later; with an `Idempotency-Key` (optional) a
     * batch sent again after a lost answer is counted once. A terminal is counted for at most 2000 reports a day and
     * opens at most 30 new errors an hour; what is over is dropped (still 202).
     */
    #[BodyParameter('reports', description: '1-10 reports: {app, type?, message?, stack?, release?, platform?, path?, context?}.', type: 'array<array{app: string, type?: string, message?: string, stack?: string, release?: string, platform?: string, path?: string, context?: array<string, mixed>}>', required: true)]
    #[ApiDocResponse(202, description: 'Accepted and dropped counts.', type: 'array{success: true, message: string, data: array{accepted: int, dropped: int}}')]
    #[ApiDocResponse(413, description: 'The body is over 128 KB.', type: 'array{success: false, message: string, data: array{reason: string}}')]
    public function storePos(Request $request): JsonResponse
    {
        /** @var Device $device */
        $device = $request->user('device');

        return $this->take($request, ClientErrorCaller::ofDevice($device), ClientErrorApp::pos());
    }

    /**
     * @param  list<ClientErrorApp>  $apps
     */
    private function take(Request $request, ClientErrorCaller $caller, array $apps): JsonResponse
    {
        // A backstop: by the time this runs Laravel's global middleware has already read and decoded the JSON body
        $max = (int) config('client_errors.limits.max_body_bytes', 131072);
        if ((int) $request->header('Content-Length', '0') > $max || strlen((string) $request->getContent()) > $max) {
            return $this->error("So'rov hajmi juda katta.", ['reason' => 'payload_too_large'], 413);
        }

        $body = $request->json()->all();
        $validator = Validator::make($body, [
            'reports' => 'required|array|list|min:1|max:' . (int) config('client_errors.limits.max_reports', 10),
        ], [
            'reports.max' => "Bir so'rovda ko'pi bilan :max ta xato yuboriladi.",
        ]);
        $validator->after(function ($validator) use ($body) {
            foreach (array_diff(array_keys($body), ['reports']) as $key) {
                $validator->errors()->add((string) $key, "Noma'lum maydon.");
            }
        });
        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        /** @var list<mixed> $reports */
        $reports = $body['reports'];

        return $this->success(app(ClientErrorIngestor::class)->ingest($reports, $caller, $apps), '', 202);
    }
}
