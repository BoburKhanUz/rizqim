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
     * applications; `contacted` (in the lists too) is about those. `pay`: of an open place, for the month of today.
     */
    public const PLACE = 'array{' . self::ROW . ', version: int, editable: bool, owner_name: string|null, owner_phone: string|null, tin: string|null, menu: list<' . self::DISH . '>, work: ' . self::WORK . '|null,'
        . ' photo_at: string|null, stand_photo_at: string|null, consent: array{asked_at: string|null, given_at: string|null},'
        . ' missing: list<array{key: \App\Domain\Agents\Enums\AgentPlaceMissing, label: string}>, checks: ' . self::CHECKS . '|null, call_phone: string|null,'
        . ' pos_wanted: bool, from_site: bool, due_on: string|null, events: list<array{kind: \App\Domain\Agents\Enums\AgentPlaceEventKind, label: string, at: string}>, pay: ' . self::PAY_PLACE . '|null, created_at: string|null}';

    public const PLACE_NAME = 'array{uuid: string, name: string}';

    /**
     * What one place brought its agent in a month: never per order, so that no customer's can be read from it. `orders` and `sum`: those a share
     * was written for, and the shares; the pay for its opening is not in them. `opening`: as it stands today, whatever the month; `counted` of `need` people, `left_days` only while they are
     * counted, `sum` only once it is earned.
     */
    public const PAY_PLACE = 'array{uuid: string, name: string, kind: \App\Enums\StoreFormat, orders: int, sum: string,'
        . ' opening: array{state: \App\Domain\Agents\Enums\AgentOpeningState, counted: int|null, need: int|null, left_days: int|null, sum: string|null}}';

    public const DISPUTE = 'array{uuid: string, kind: \App\Domain\Agents\Enums\AgentDisputeKind, kind_label: string, place: ' . self::PLACE_NAME . '|null, month: string, text: string|null,'
        . ' state: \App\Domain\Agents\Enums\AgentDisputeState, answer: string|null, created_at: string, answered_at: string|null, due_on: string|null}';

    /**
     * "Haqim": one month of an agent's pay. Months are YYYY-MM, sums may be below zero. `total` is opening.sum + share.sum + floor.filled +
     * the corrections. `set` false: the office has not typed the terms, so nothing is said of them. `opening.sum_each`, `orders`, `days`
     * and the percents are the month's terms: a place opened earlier may have had others, so `count` times `sum_each` need not be
     * `sum`. `contract`: the one of today, or the last one; null: none was ever typed. `floor.filled` null: the month is not over, or
     * it was not earned. `next`: null while the pay-days are not typed or nothing above zero is owed;
     * its `tax` and `net` null: a tax there is, of how much the office has not typed; `tax` 0.00: nothing is withheld; `late`: `pays_on` has
     * passed and it is not paid. `debt`: by how much what the earlier months left unpaid is below zero; it is taken from the next payment.
     * Null: nothing, or no contract runs to take it from. `next`, `debt` and `disputes` are of today, whatever the month. `paid`, the latest
     * first: under this month every payment, under one that is over those with something of it inside, whole.
     */
    public const PAY = 'array{month: string, months: list<string>, today: string, total: string,'
        . ' contract: array{kind: \App\Domain\Agents\Enums\AgentContractKind, state: \App\Domain\Agents\Enums\AgentContractState, starts_on: string, ends_on: string|null}|null,'
        . ' opening: array{set: bool, sum_each: string|null, orders: int|null, days: int|null, count: int, sum: string},'
        . ' share: array{set: bool, percent: string|null, first_months: int|null, later_percent: string|null, sum: string, places: int},'
        . ' floor: array{sum: string, filled: string|null, needs: list<array{key: \App\Domain\Agents\Enums\AgentFloorNeed, label: string, have: int, need: int}>, month_no: int, months: int}|null,'
        . ' corrections: list<array{on: string, amount: string, reason: string, place: ' . self::PLACE_NAME . '|null}>,'
        . ' next: array{pays_on: string, late: bool, from: string, to: string, gross: string, tax: string|null, net: string|null}|null, debt: string|null,'
        . ' paid: list<array{from: string, to: string, net: string, tax: string, paid_on: string}>,'
        . ' places: list<' . self::PAY_PLACE . '>, disputes: list<' . self::DISPUTE . '>, dispute_days: int|null}';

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
