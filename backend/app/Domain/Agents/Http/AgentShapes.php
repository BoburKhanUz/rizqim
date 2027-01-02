<?php

namespace App\Domain\Agents\Http;

/**
 * What the agents' app is answered, key by key, and nothing else: no model is ever serialised here, no other agent is named,
 * no customer, no takings. A field without a value is null, never absent. Money is a string with two decimals, a moment ISO 8601,
 * a day YYYY-MM-DD. The examples are packages/api-spec/fixtures/agents/*.json; AgentContractTest holds both together.
 */
final class AgentShapes
{
    public const SESSION = 'array{token: string|null, expires_at: string|null, agent: array{id: int, name: string, area: string}|null, needs_consent: array{version: string, text: string}|null}';

    /** `commission`: per cent, by the way an order is carried. `texts`: null is not said at all */
    public const ME = 'array{id: int, name: string, area: string, region: array{id: int, name: string}, district: array{id: int, name: string}|null,'
        . ' districts: list<array{id: int, name: string}>, categories: list<array{id: int, name: string}>,'
        . ' kinds: list<array{key: \App\Enums\StoreFormat, label: string}>,'
        . ' texts: array{min_dishes: int|null, pay_text: string|null, office_contact: string|null},'
        . ' commission: array{rizqim_courier: string, own_delivery: string, pickup: string}}';

    public const ROW = 'uuid: string, name: string, kind: \App\Enums\StoreFormat, kind_label: string, address: string|null, district: array{id: int, name: string}|null, lat: float|null, lng: float|null,'
        . ' step: \App\Domain\Agents\Enums\AgentPlaceStep, step_label: string, reserved_until: string|null, submitted_at: string|null, returned_at: string|null, return_reason: string|null, updated_at: string|null, contacted: bool';

    public const PLACE_ROW = 'array{' . self::ROW . '}';

    public const TODAY = 'array{date: string, go: list<array{place: ' . self::PLACE_ROW . ', why: \App\Domain\Agents\Enums\AgentTodayWhy, due_on: string|null}>,'
        . ' done_today: list<array{uuid: string, name: string, kind: \App\Domain\Agents\Enums\AgentPlaceEventKind, label: string, at: string}>}';

    /** `counts`: of all the agent's places, whatever `step` and `q` are */
    public const PLACES = 'array{places: list<' . self::PLACE_ROW . '>, counts: array{draft: int, lead: int, agreed: int, in_review: int, returned: int, approved: int, open: int, released: int}, total: int, page: int, has_more: bool}';

    public const TEST = 'array{state: \App\Domain\Agents\Enums\AgentTestState, expires_at: string|null, passed_at: string|null}';

    public const CHECKS = 'array{staff_trained: array{done: bool, at: string|null}, alarm: array{done: bool, staff_name: string|null}, stand: array{done: bool, at: string|null}, test_order: ' . self::TEST . ', can_open: bool}';

    public const DISH = 'array{key: string, name: string, price: string|null, category_id: int|null}';

    public const WORK = 'array{delivery: bool, pickup: bool, delivery_fee: string|null, open: string|null, close: string|null, staff: array{self: bool, name: string|null, phone: string|null}|null}';

    /**
     * The whole place. `missing`: what it needs before it can be sent. `checks`: only between the office's approval and the opening.
     * `call_phone`: the owner's until the opening, the restaurant's own after it. `from_site`: the office gave it from the site's
     * applications; `contacted` (in the lists too) is about those.
     */
    public const PLACE = 'array{' . self::ROW . ', version: int, editable: bool, owner_name: string|null, owner_phone: string|null, tin: string|null, menu: list<' . self::DISH . '>, work: ' . self::WORK . '|null,'
        . ' photo_at: string|null, stand_photo_at: string|null, consent: array{asked_at: string|null, given_at: string|null},'
        . ' missing: list<array{key: \App\Domain\Agents\Enums\AgentPlaceMissing, label: string}>, checks: ' . self::CHECKS . '|null, call_phone: string|null,'
        . ' pos_wanted: bool, from_site: bool, due_on: string|null, events: list<array{kind: \App\Domain\Agents\Enums\AgentPlaceEventKind, label: string, at: string}>, created_at: string|null}';

    public const SIMILAR = 'array{places: list<array{name: string, address: string|null, badge: \App\Domain\Agents\Enums\AgentSimilarBadge, until: string|null}>}';

    /** The same words whoever the phone belongs to and whichever way the code went */
    public const CONSENT_SENT = 'array{sent: true, resend_in: int}';

    /** A refusal: `reason` is an App\Domain\Agents\Enums\AgentReason */
    public const ERROR = 'array{success: false, message: string, data: array{reason: \App\Domain\Agents\Enums\AgentReason}}';

    /** 409 version_changed: with the place as it is now */
    public const ERROR_VERSION = 'array{success: false, message: string, data: array{reason: \App\Domain\Agents\Enums\AgentReason, place?: ' . self::PLACE . '}}';

    /** 422 incomplete */
    public const ERROR_INCOMPLETE = 'array{success: false, message: string, data: array{reason: \App\Domain\Agents\Enums\AgentReason, missing?: list<array{key: \App\Domain\Agents\Enums\AgentPlaceMissing, label: string}>}}';

    /** 422 checks_missing */
    public const ERROR_CHECKS = 'array{success: false, message: string, data: array{reason: \App\Domain\Agents\Enums\AgentReason, missing?: list<array{key: \App\Domain\Agents\Enums\AgentCheck, label: string}>}}';

    /** 429 too_many_codes: seconds to wait, when it is known */
    public const ERROR_WAIT = 'array{success: false, message: string, data: array{reason: \App\Domain\Agents\Enums\AgentReason, retry_in?: int|null}}';
}
