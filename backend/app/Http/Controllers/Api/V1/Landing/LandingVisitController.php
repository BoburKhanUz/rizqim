<?php

namespace App\Http\Controllers\Api\V1\Landing;

use App\Domain\Landing\LandingVisits;
use App\Http\Controllers\Controller;
use Dedoc\Scramble\Attributes\BodyParameter;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response as ApiDocResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Wave P, step 5 (docs/ANALYTICS_PLAN.md 4.2, A.3): the rizqim.uz page-visit beacon. No token, not a tenant route, and
 * outside the shared `api` limit: its own limiter (`landing-visits`, App\Domain\Landing\LandingLimits).
 */
#[Group('Landing', "rizqim.uz sayti: sahifa ko'rishlari sanogi (P to'lqini, 5-qadam).")]
class LandingVisitController extends Controller
{
    /**
     * Count a page visit of rizqim.uz
     *
     * The site sends one beacon per page load: `path` (`/`, `/hamkor`, `/maxfiylik` or `/shartlar`), `utm_source`,
     * `utm_medium`, `utm_campaign`, `ref` (the referring page; only its host is kept) and `lang` (`uz` or `ru`). The
     * server only raises a daily counter per distinct combination; no cookie, identifier, IP address or User-Agent is
     * stored. Values are lower-cased, cut to 32 characters and reduced to `a-z`, `0-9`, `_`, `.`, `-`. A bot-like
     * User-Agent, a path outside the list and a malformed body are not counted.
     *
     * Always answers 204 with no body (also when the counter is switched off, the visit is not counted, or the body
     * is garbage): the page never learns whether it was counted. 429 over 30 requests a minute from one address.
     */
    #[BodyParameter('path', description: 'The page: `/`, `/hamkor`, `/maxfiylik` or `/shartlar`.', type: 'string')]
    #[BodyParameter('utm_source', description: 'utm_source of the visit (at most 32 characters of a-z, 0-9, _, ., -).', type: 'string')]
    #[BodyParameter('utm_medium', description: 'utm_medium of the visit (at most 32 characters of a-z, 0-9, _, ., -).', type: 'string')]
    #[BodyParameter('utm_campaign', description: 'utm_campaign of the visit: the campaign code (at most 32 characters of a-z, 0-9, _, ., -).', type: 'string')]
    #[BodyParameter('ref', description: 'The referring page (a URL or a host; only the host is kept).', type: 'string')]
    #[BodyParameter('lang', description: 'The page language: `uz` or `ru`.', type: 'string')]
    #[ApiDocResponse(204, description: 'Taken (or not counted); no body.')]
    public function store(Request $request): Response
    {
        LandingVisits::record($request);

        return response()->noContent();
    }
}
