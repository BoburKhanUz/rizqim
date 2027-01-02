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
        . ' places: array{all: int, in_progress: int, open: int, opened_this_month: int}, pay_this_month: string}';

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

    public const PERSON = 'array{id: int, name: string}';

    /** `locked`: something was paid by it, its kind and number stay; `earned_from`: the first day anything was earned, it cannot begin later */
    public const CONTRACT = 'array{id: int, kind: \App\Domain\Agents\Enums\AgentContractKind, kind_label: string, number: string, starts_on: string, ends_on: string|null,'
        . ' state: \App\Domain\Agents\Enums\AgentContractState, state_label: string, locked: bool, earned_from: string|null, created_by: ' . self::PERSON . '|null, created_at: string|null}';

    public const CONTRACTS = 'array{contracts: list<' . self::CONTRACT . '>}';

    /**
     * What is worth a look beside an opening; nothing here stops it. `counted`: the people it was paid for; `joined`: orders that fell out because
     * they were of one of them again, or of the same address; `left_out`: orders that count for nothing, of the agent's, RIZQIM's or the restaurant's own people;
     * `near`: of the counted, whose food was brought to the doorstep of another of them or to another flat of the house, neighbours too; `elsewhere`: of those people, who also counted for another agent's place;
     * `new_accounts`: whose account was made after the opening; `cash_pickup`: who paid cash and took the food themselves;
     * `first_at`, `last_at`: of the counted orders; `debt_over_limit`: the restaurant owes RIZQIM more than it may.
     */
    public const MARKS = 'array{counted: int, joined: int, left_out: int, near: int, elsewhere: int, new_accounts: int, cash_pickup: int, first_at: string|null, last_at: string|null, debt_over_limit: bool}';

    /**
     * One line of what was earned. Shares are shown by place, never line by line. `marks`: of an opening that stands; `floor`: of a floor, the
     * places opened in its month and how many of them no customer has counted for yet. `list_id`: the list it is in.
     * `counted_now`: of an opening that stands, how many of the people it was paid for (`marks.counted`) still have the order they were counted
     * by: read anew each time, for what a list holds is changed by nobody but a person.
     */
    public const ENTRY = 'array{id: int, kind: \App\Domain\Agents\Enums\AgentEntryKind, kind_label: string, amount: string, earned_on: string, month: string, place: ' . AgentShapes::PLACE_NAME . '|null,'
        . ' reason: string|null, by: ' . self::PERSON . '|null, marks: ' . self::MARKS . '|null, counted_now: int|null, floor: array{opened: int, without_orders: int}|null, list_id: int|null, created_at: string}';

    /**
     * `customers`: how many accounts made the orders. `debt`: the commission the restaurant has not paid RIZQIM, now and of all its orders, and
     * `debt_over_limit`: that it is more than it may owe.
     */
    public const SHARE = 'array{place: ' . AgentShapes::PLACE_NAME . ', orders: int, customers: int, amount: string, debt: string, debt_over_limit: bool}';

    /** `typed_at`, `typed_by`: when its first day was typed, or changed last, and by whom; `typed_late`: that day was over then, so days gone by are paid for */
    public const PAID_BY = 'array{id: int, kind: \App\Domain\Agents\Enums\AgentContractKind, number: string, starts_on: string, typed_at: string|null, typed_by: ' . self::PERSON . '|null, typed_late: bool}';

    /** A place the office gave them in the days of the list: what it earns since then is theirs */
    public const MOVED_IN = 'array{place: ' . AgentShapes::PLACE_NAME . ', from: ' . self::PERSON . '|null, at: string, by: ' . self::PERSON . '|null}';

    /**
     * What one agent gets by a list under one contract. In a list not made yet `id` and `paid` are null, and the taxes of a civil-law contract
     * too while their per cents are not typed. `tax_percent` null beside a `tax` of 0.00: nothing is withheld from this contract.
     */
    public const PAYOUT = 'array{id: int|null, agent: ' . self::PERSON . ', contract: ' . self::PAID_BY . ',' . self::PAYOUT_SUMS . '}';

    private const PAYOUT_SUMS = ' openings: int, opening_sum: string, share_sum: string, floor_sum: string, correction_sum: string, gross: string,'
        . ' tax_percent: string|null, tax: string|null, net: string|null, social_percent: string|null, social: string|null,'
        . ' paid: array{at: string, by: ' . self::PERSON . '|null, way: \App\Domain\Agents\Enums\AgentPayWay, way_label: string, ref: string}|null';

    /** The same with what it is made of */
    public const PAYOUT_WHOLE = 'array{id: int|null, agent: ' . self::PERSON . ', contract: ' . self::PAID_BY . ',' . self::PAYOUT_SUMS
        . ', entries: list<' . self::ENTRY . '>, shares: list<' . self::SHARE . '>, moved_in: list<' . self::MOVED_IN . '>}';

    /** `cost`: what the list takes from RIZQIM, gross and social together. Null as in PAYOUT */
    public const TOTALS = 'array{agents: int, openings: int, opening_sum: string, share_sum: string, floor_sum: string, correction_sum: string, gross: string, tax: string|null, net: string|null, social: string|null, cost: string|null}';

    /** Why a button cannot be pressed by this person, or now */
    public const WHY_NOT = 'array{reason: \App\Domain\Agents\Enums\AgentReason, text: string}|null';

    private const LIST_ROW = 'id: int, period_from: string, period_to: string, pays_on: string|null, state: \App\Domain\Agents\Enums\AgentPayoutState, state_label: string, totals: ' . self::TOTALS . ', paid: array{payouts: int, of: int, net: string},'
        . ' created_by: ' . self::PERSON . '|null, created_at: string, decided_by: ' . self::PERSON . '|null, decided_at: string|null, reject_reason: string|null';

    /** `paid`: how many of its payouts are marked as paid, and what they come to */
    public const PAY_LIST_ROW = 'array{' . self::LIST_ROW . '}';

    /** `approve_why_not` null: whoever asks may approve it now */
    public const PAY_LIST = 'array{' . self::LIST_ROW . ', approve_why_not: ' . self::WHY_NOT . ', payouts: list<' . self::PAYOUT_WHOLE . '>}';

    /**
     * "To'lov". `next`: the list that would be made now, worked out anew at every read: the last period that is over and has none, else the
     * one that runs (`why_not` is then period_open); null while the pay-days are not typed. `no_contract`: agents who work and whom no
     * contract covers today, `ended_on` of their last one, `starts_on` of the one to come. `debts`: who is not in `next` because what they earned
     * is less than what was given back, `sum` above zero; `old`: no contract of today, so nothing earned later makes up for it and the office
     * decides (gone once its corrections took as much). `openings_given_back`: paid lately, and counted orders were given back since; gone once
     * a correction below zero was written for the place. `unset`: what the office has still to type before anybody can be paid.
     */
    public const PAY = 'array{next: array{period_from: string, period_to: string, pays_on: string, totals: ' . self::TOTALS . ', payouts: list<' . self::PAYOUT . '>}|null, why_not: ' . self::WHY_NOT . ','
        . ' unset: array{payday: bool, tax: bool}, no_contract: list<array{id: int, name: string, ended_on: string|null, starts_on: string|null}>, ending_soon: list<array{id: int, name: string, ends_on: string}>,'
        . ' debts: list<array{agent: ' . self::PERSON . ', contract: array{id: int, number: string}, sum: string, old: bool}>,'
        . ' openings_given_back: list<array{agent: ' . self::PERSON . ', place: ' . AgentShapes::PLACE_NAME . ', list_id: int, counted: int, counted_now: int}>,'
        . ' open_disputes: int, lists: list<' . self::PAY_LIST_ROW . '>, next_cursor: string|null}';

    /** One month of an agent as they see it, with what the office sees beside it. The words of a dispute, `text` and `answer`, are null for who may not read the agents' disputes. `entries` are the openings, the floors and the corrections of it */
    public const AGENT_PAY = 'array{agent: ' . self::HOLDER . ', pay: ' . AgentShapes::PAY . ', contracts: list<' . self::CONTRACT . '>, entries: list<' . self::ENTRY . '>}';

    public const CORRECTED = 'array{entry: ' . self::ENTRY . '}';

    /** `corrected`: what the corrections written because of it come to; `late`: not answered by `due_on` */
    public const DISPUTE = 'array{uuid: string, agent: ' . self::HOLDER . ', place: ' . AgentShapes::PLACE_NAME . '|null, month: string, kind: \App\Domain\Agents\Enums\AgentDisputeKind, kind_label: string, text: string|null, created_at: string,'
        . ' due_on: string|null, late: bool, state: \App\Domain\Agents\Enums\AgentDisputeState, answer: string|null, answered_by: ' . self::PERSON . '|null, answered_at: string|null, corrected: string|null}';

    /** `open`: how many wait for an answer, whatever is asked */
    public const DISPUTES = 'array{disputes: list<' . self::DISPUTE . '>, open: int, next_cursor: string|null}';

    public const ERROR = 'array{success: false, message: string, code: \App\Domain\Agents\Enums\AgentReason, data: array{reason: \App\Domain\Agents\Enums\AgentReason}}';

    /** 409 duplicate: the restaurant that is there already */
    public const ERROR_DUPLICATE = 'array{success: false, message: string, code: \App\Domain\Agents\Enums\AgentReason, data: array{reason: \App\Domain\Agents\Enums\AgentReason, store?: array{id: int, name: string}|null}}';

    /** 409 list_exists: the list that is there */
    public const ERROR_LIST = 'array{success: false, message: string, code: \App\Domain\Agents\Enums\AgentReason, data: array{reason: \App\Domain\Agents\Enums\AgentReason, list_id?: int}}';
}
