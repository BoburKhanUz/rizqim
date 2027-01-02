<?php

namespace App\Domain\Agents\Http;

/**
 * What the control centre is answered about the field agents (Boshqaruv markazi → Agentlar). Phones pass App\Services\Admin\AdminPii.
 * As in AgentShapes: null, never absent; held to the fixtures `admin.*` by AgentContractTest.
 */
final class AdminAgentShapes
{
    public const AGENT = 'array{id: int, name: string, phone: string|null, telegram_username: string|null, area: string, region: array{id: int, name: string}, district: array{id: int, name: string}|null,'
        . ' state: \App\Domain\Agents\Enums\AgentState, state_label: string, invite_expires_at: string|null, joined_at: string|null, last_seen_at: string|null, blocked_at: string|null, block_reason: string|null,'
        . ' places: array{all: int, in_progress: int, open: int, opened_this_month: int}}';

    /** `waiting`, `unassigned`: places to be checked, and places not open yet whose agent is blocked. `areas`: where one can be sent */
    public const AGENTS = 'array{agents: list<' . self::AGENT . '>, totals: array{active: int, invited: int, blocked: int, waiting: int, unassigned: int},'
        . ' areas: list<array{id: int, name: string, districts: list<array{id: int, name: string}>}>}';

    /** `invite_link` is shown this once; `sms_sent`: whether it also went to the agent's phone; `store_staff`: that phone has an account at a restaurant, as its owner or staff */
    public const INVITED = 'array{agent: ' . self::AGENT . ', invite_link: string, sms_sent: bool, store_staff: bool}';

    public const MOVED = 'array{moved: int}';

    public const HOLDER = 'array{id: int, name: string, state: \App\Domain\Agents\Enums\AgentState}';

    public const QUEUE_ROW = 'array{uuid: string, name: string, kind: \App\Enums\StoreFormat, kind_label: string, address: string|null, district: string|null, agent: ' . self::HOLDER . ','
        . ' step: \App\Domain\Agents\Enums\AgentPlaceStep, step_label: string, submitted_at: string|null, duplicates: int, warnings: int}';

    public const QUEUE = 'array{places: list<' . self::QUEUE_ROW . '>, counts: array{check: int, unassigned: int}}';

    /**
     * One place before the office decides. `facts.*.ok` false is a warning to look at, never a refusal; what does refuse is in the
     * answer of approve. `point.metres`: from the point to where the agent stood, null when their position was not known.
     * `duplicates.rows.kind`: store, application or place.
     */
    public const REVIEW = 'array{uuid: string, version: int, name: string, kind: \App\Enums\StoreFormat, kind_label: string, address: string|null, district: array{id: int, name: string}|null, lat: float|null, lng: float|null,'
        . ' step: \App\Domain\Agents\Enums\AgentPlaceStep, step_label: string, agent: ' . self::HOLDER . ', application: array{uuid: string, stage: \App\Enums\StoreApplicationStage, source: string, store_id: int|null}|null,'
        . ' owner_name: string|null, owner_phone: string|null, tin: string|null,'
        . ' menu: list<array{key: string, name: string, price: string|null, category_id: int|null, category: string|null}>, work: ' . AgentShapes::WORK . '|null,'
        . ' photo: bool, stand_photo: bool, submitted_at: string|null, returned_at: string|null, return_reason: string|null, reserved_until: string|null,'
        . ' facts: array{'
        . 'consent: array{ok: bool, at: string|null, via: string|null, words: string|null, phone_had_consent_before: bool, applicant: array{name: string, phone: string}|null, asked_name: string|null, is_agent: bool},'
        . ' point: array{ok: bool, metres: int|null, accuracy_m: int|null, seen_at: string|null},'
        . ' menu: array{ok: bool, dishes: int, with_price: int, min: int|null},'
        . ' duplicates: array{ok: bool, rows: list<array{kind: string, name: string, address: string|null, metres: int|null, same: list<string>}>},'
        . ' staff: array{ok: bool, self: bool, name: string|null, phone: string|null, employee_elsewhere: bool, is_agent: bool}},'
        . ' events: list<array{kind: \App\Domain\Agents\Enums\AgentPlaceEventKind, label: string, at: string, by: string|null}>}';

    public const APPROVED = 'array{store_id: int, step: \App\Domain\Agents\Enums\AgentPlaceStep}';

    public const RETURNED = 'array{step: \App\Domain\Agents\Enums\AgentPlaceStep}';

    /** Also the key `agent` of an application's card (StorePresenter::applicationCard), null there while nobody has it */
    public const APPLICATION_AGENT = 'array{id: int, name: string, place_uuid: string, step: \App\Domain\Agents\Enums\AgentPlaceStep, step_label: string}';

    public const ERROR = 'array{success: false, message: string, code: \App\Domain\Agents\Enums\AgentReason, data: array{reason: \App\Domain\Agents\Enums\AgentReason}}';

    /** 409 duplicate: the restaurant that is there already */
    public const ERROR_DUPLICATE = 'array{success: false, message: string, code: \App\Domain\Agents\Enums\AgentReason, data: array{reason: \App\Domain\Agents\Enums\AgentReason, store?: array{id: int, name: string}|null}}';
}
