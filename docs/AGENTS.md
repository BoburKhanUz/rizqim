# RIZQIM Agents: implementation notes (stage 1)

RIZQIM's field agents connect new restaurants from a Telegram Mini App of their own bot. An agent walks up to a place, types it in,
gets the owner's consent, sends it to the office, and after the office's approval opens it. The restaurant does not exist until the
office approves. Off by default (`AGENTS_ENABLED`). Built: connecting places (stage 1) and the agents' pay (stage 2). No visits yet.
No rate, sum or condition of the pay is written in the code or here: the superadmin types them in the settings.

Switching on and off, a lost phone, a blocked agent: [OPERATIONS.md](OPERATIONS.md), 59. Deploy: [DEPLOY.md](DEPLOY.md), 2.
Routes: [API.md](API.md), "RIZQIM agentlari". Token: [AUTH.md](AUTH.md). Office screens: [the guide](guides/boshqaruv-markazi.md#agentlar).

## Parts

| Part | Place |
|---|---|
| Server | `backend/app/Domain/Agents` (pay in `Pay/`), routes `routes/api_agents.php` (agent), `routes/api_admin_agents.php` and `api_admin_agent_pay.php` (office) |
| Mini App | `customer/miniapp/src/agents`, built with `vite build --mode agents`, served at `https://<app address>/agents/` |
| Office | control centre, **Agentlar** (`platform/admin`) |
| Bot | a bot of its own (`services.agent_telegram`), webhook `POST /api/v1/telegram/agents/webhook` |
| Contract | `packages/api-spec/fixtures/agents/*.json`, checked by `AgentContractTest` |
| Settings | `config/agents.php` (technical), control centre group `agents` (business) |

## Identity and the wall

- An agent is a `users` row with role `agent` and a name only (no phone, Telegram id, store or PIN: `User` refuses to save one), plus a
  row in `agents` (phone, Telegram id, area, invitation, block). So no customer, staff or courier lookup can find one.
- Every launch of the Mini App: `POST /agents/session` with Telegram's signed `init_data`, verified with the agents' bot token. The
  token lives 12 hours, in memory only, with no refresh token. The first launch uses up the invitation and ties the Telegram account.
- `AgentWall`: an agent's token opens `api/v1/agents/*` and `auth/logout`, nothing else, whatever a route's own middleware asks. A new
  route refuses them without anybody remembering it.
- Agent requests run with every store shut (`TenantContext::closed()`). The tables `agents`, `agent_places`, `agent_place_events` are
  the platform's: reached only through `Agents::rows()`, from code under `Domain/Agents`.
- Another agent's place is 404. The owner's phone and name are masked in the office without the full-phone permission.

## States of a place

The step is never stored: `AgentPlace::step()` computes it from the application's stage and the place's own dates.

| Step | Means | Application stage |
|---|---|---|
| `draft` | begun, no consent yet | none |
| `lead` | an application from the site, given to the agent | application or review |
| `agreed` | the owner gave the code | application |
| `in_review` | sent to the office | review (and `submitted_at`) |
| `returned` | sent back with a reason | application |
| `approved` | the store exists, hidden | menu, devices, training, trial |
| `open` | customers see it | active |
| `released` | nobody's | rejected, or `released_at` |

- The agent edits a place in `draft`, `lead`, `agreed`, `returned`. Writes carry `version`: a stale one is 409 `version_changed`; the app then
  joins both phones' menus by the dish (what was done to a dish on this phone wins).
- `released` reasons: given up, reservation over, "not me", refused by the office.
- `agent_place_events` is the append-only history, with the holder at that moment (the pay reads it: who opened, who held).
- Approve (office): one transaction makes the store through `ApplicationPipeline::convert`: **cash only**, menu, manager account (if the
  owner is not the one taking orders), `partner_app` (and `self_delivery` if the place delivers). The store is hidden; the owner gets
  their Telegram link by SMS. The office types TIN and legal name and must tick that it has called.
- The office's other answer is "return": with the days the place lay there given back, so the stage board refuses to move an application
  with a living place backwards (`use_return`). Refusing for good is the application's own "reject", which releases the place.

## The owner's consent

- `consent/send` sends a 6-digit code with the terms (`ConsentText`): by the customers' bot when the phone has one account there, else by
  SMS. The agent may ask for SMS; they are never told which way it went; that the SMS is down is
  said to who asked for the SMS alone.
- The agent types the code (`consent`). The first verified consent for a phone wins (a unique index). The exact words, the commission and
  the agent's and the place's names are kept in `consent_terms`; the office is shown a place renamed since.
- An application of the site keeps the restaurant's name, phone, owner's name and TIN as it was written, whatever phone the agent got
  the consent on. When the two differ, the office's page shows both with a warning, and a released place leaves the application as it
  was written, and not called yet unless somebody has called.
- "Bu men emasman" under the code in the customers' bot makes an office task and stops codes to that phone for a while, and releases the
  place if it still has the phone (not once the office has approved it). It counts for the phone the message went to: another phone typed
  since, or the place given up, does not silence it. Kept as the place's event `denied`, with a keyed hash of the phone; the task
  names the agent who wrote, and the application that is closed with it keeps the phone masked.
- A phone that already has a restaurant, or an agent's phone, cannot be used. A changed phone ends the consent.
- An agent's phone is also another number of theirs: one whose account has an agent's Telegram. (A SIM without it nobody can tell: the
  office's call is for that.)
- Nor can any agent's phone, a former one's too, be the phone of the staff who take the orders: the sending names it (`staff_phone`,
  once nothing else is missing; the draft does not, and the sendings of a day are limited) and the approval refuses it (`agent_phone`).
- Somebody who owns a restaurant or works at one can still be invited: two accounts, each as it was. The office is told
  (`store_staff`), and cannot give them a place or an application of that restaurant (`own_place`).
- Limits per phone, agent and place: `config/agents.php`. Tries of `consent/send` have their own, counted before anything is said of the
  phone, and a phone that said no answers as one whose codes of the day are used up: an agent learns little about numbers this way.

## Test order and opening

Four checks before `open`: staff trained (the agent's word), QR stand photo (the agent's), the alarm (the server sees a staff phone
that rings; where nobody has the app, that the test order was accepted in Telegram), test order accepted (the server).

- The test order is a real pickup, cash order of the cheapest dish by `CreateOrderAction`, through `OpeningDoor` (the only way into a
  hidden store). It carries the note `SINOV BUYURTMA`; only a member of that store's staff counts as accepting it.
- Then the server cancels it and soft-deletes it with its alarm and notification rows. It can never be marked delivered, so there is no
  commission, ledger, keshbek or receipt. The office's order lists and "unaccepted" alerts leave it out.
- It waits `agents.test_order_minutes`; `FinishTestOrder` (queue) and the sweep both take it back.
- `open` moves the application to active. After that the agent writes nothing to the store except the "POS wanted" mark.

## Pay

`agents:pay` works out from the store ledgers what every agent should have earned and writes only what is missing, or an opposite line of
what is too much. Nothing hooks into the path of an order, so a late booking, a late refund or a day of downtime is the same case: the
next run. Lines are never edited or deleted. Every 10 minutes it reads the orders whose money moved lately; at night, and before a list
is made, every order, and the floors. Running it and what to look at: [OPERATIONS.md](OPERATIONS.md), 59.

**Contracts decide the days.** The office types each agent's contract from the signed paper: kind (civil-law or YaTT), number, start,
and an end if it has one. A day that no contract covers earns nothing of any kind. A contract typed late with its true start is filled
in by the next night run or list, days before stage 2 too. Two contracts never share a day. Once something was paid under a contract its
kind and number stay; no day on which something was earned, and none of the days a listed floor was given for, can be left outside it.
A floor in no list yet is worked out anew with the change. Blocking an agent ends the contract that day;
unblocking does not bring it back.

Three things are earned, each only while all its values are set:

- **An opened place**, a fixed sum, once per place. It goes to the agent who opened it, even if the place moved later, and only if the
  owner had given consent (not a place the office opened without it). The place needs the set number of different customers whose orders
  were delivered within the set days of the opening, and the contract must cover both the opening day and the day of the last of them.
- **A share of RIZQIM's commission** of each delivered order, to whoever holds the place at the moment of delivery: one percent in the
  place's first months, another after (a move does not start them again). The base is what RIZQIM kept: booked less given back by
  refunds, whether or not the restaurant has paid its debt. Half up to whole so'm. An order delivered before
  the place was opened brings nothing. The agent and the percent of an order's first line
  are kept for good, so a refund months later is taken back from who got it. A paid month is never changed: the difference is a new line.
- **A floor**: when a month is over and the agent opened at least the set number of places in it, RIZQIM adds what the month's pay
  lacks up to the set sum. Only in the first set months counted from the month of the first contract; a month a contract covers a part
  of asks and gives that part. The month's corrections count as one sum, and only if it is above zero: what the office took
  away on the whole, and what was refunded after the month, is not filled up. Blocked within the month, the agent gets none for it; the
  months that were over by then stay theirs. It has no condition on visits (they are not counted yet).

Beside these the office writes **corrections** (plus or minus, with a reason the agent reads).

### What counts as a customer

An order counts towards an opening if it was delivered (not refunded as a whole, not deleted), placed after the opening through
RIZQIM's own apps (Telegram or the mobile app, not the hall, the till or an aggregator), by a signed-in customer. The test order never
counts. Accounts are one person when they share a device, or a delivery address (point or, without one, the words; with floor and flat,
"7", "kv 7" and "07" being one; never for pickup). Erased accounts are all one person. Such a group counts once, and not at all if one
of it is: a RIZQIM agent (former ones too) or team member; the restaurant's owner or staff, those who left since the opening too; or has
a phone named on the place or its application. The agent is told only that one customer or one address counts once.

The share leaves nobody's order out: one's own order costs the restaurant more commission than the agent gets.

### Values and from when they count

The settings are listed below. A changed value of the opening, share or floor counts **from the 1st of the next month** (Tashkent), so
nothing promised changes after the fact; until anything of that kind has been earned by anybody it counts from the beginning (the first
value, or a typo in it). An opening uses the values of the month the place opened, a share those of the delivery month, a floor those of
its month. Clearing a value stops that kind from the next month. Taxes, pay-days and the answer term are read as they are now; a payout
keeps the tax percents it was made with.

### Lists and payment

Both pay-days set: a month is paid in two halves; only the end-of-month one: once a month; without it no list can be made. A list is of
the last period that is over and takes every line no list has yet, older ones too. One row per agent and contract; a row of nothing or
less is left out and its lines wait: the office is told who owes and under which contract (`debts`), the agent what comes out of the next
payment (`debt`). What is owed under a contract that is over is taken by nobody by itself: the office writes a correction, which goes
under the contract of its day, and the warning goes by as much. One list is made at a time: whoever presses meanwhile gets 409
`list_being_made`. A civil-law contract has income tax withheld and social tax on top (both must be typed, zero
counts); a YaTT contract has neither. A superadmin, and not the maker, approves; then the money is sent by hand in the bank and each row
is marked paid with the transfer's number (never a card number), which cannot be changed. The app draws no act: the Excel file has the
figures for it.

An opening or a floor is worked out anew until it is in a list (a refund may undo it); after that only a correction changes it. So a list
says at every reading how many of the counted customers still have their order (`counted_now`), and for 90 days after the payment the
office is warned of such an opening (`openings_given_back`) until a correction below zero is written for the place. A share is always
followed.

| Who (default roles) | May |
|---|---|
| Superadmin | everything; alone approves a list |
| Finance | read the lists; make, reject, mark paid; corrections; Excel |
| Sales | contracts, disputes, one agent's month |
| Operator, Viewer | read only (the viewer reads the lists too; the operator does not) |

- Reading the lists: `finance.view` or `payouts.approve`. One agent's month: those or `admin.agents.view`. Excel needs `export` too.
- Making, rejecting, marking paid, corrections: `payouts.approve`, a fresh step-up and an `Idempotency-Key`.
- Approving: a superadmin who did not make the list, wrote no correction in it and is not paid by it (by phone or Telegram).
- The only superadmin writes no correction (nobody could approve the list): another staff member writes it.
- Contracts: `admin.agents.manage` and a step-up. Disputes: read `admin.agents.view`, answer `admin.agents.manage`; without the view
  permission the words of a dispute are not shown.
- "Tuzatish" stands in an agent's row of the To'lov tab (the next period and a list), on the agent and on a dispute; the last two need
  `admin.agents.view` as well.

### Disputes

"Xato haqida yozish": an order missing, an opening not paid, or something else (needs words), of one month and optionally one place. One
open per month, kind and place. The office answers once and the agent is told; a sum is put right by a correction. A dispute stops no
payment.

### Marked for whoever approves, never blocking

Beside an opening: the customers counted, orders not counted as the same customer or address, customers also counted at another agent's
place, accounts made after the opening, cash pickups, the first and last order, and whether the restaurant's commission debt is over its
limit; orders left out for being RIZQIM's or the restaurant's people (`left_out`) and customers living close together (`near`). Beside a
floor: places opened that month with no counted order yet. Beside each share line: how many different customers, and the restaurant's
commission debt. Beside the agent: places moved to them in the period, from whom and by whom, and a contract typed after its first day
(`typed_late`), by whom and when. The screen says only what is out of the ordinary: no zero, no debt of nothing, no customers when every
order had its own, no contract typed in time.

### Known limits

- "The same bank card" cannot be checked: no card detail is stored. A person with several phones and addresses and no app passes.
- The agent's page is per place and month, but by watching it after each run an agent can work out one order's commission.
- `idempotency_keys` keeps the whole answer of each step of a list (names and sums) for 24 hours.

## Sweep and data

`agents:sweep` every minute: ends reservations that are over (`agreed`, `returned`), lets go of places whose application was refused
while the agents were switched off, and takes back test orders. `--daily` (morning,
Tashkent): reminds of reservations that end tomorrow, and clears the owner's phone and name, the staff's, the agent's position and the
photos of places nobody agreed to (not while the site's application behind one is open) or that were released (`agents.retention`),
the last even when switched off. Account erasure clears the owner's and the staff's, switched off too. The staff's name and phone leave
the place with the approval: the manager's account has them.
- Known, left as it is: switched off for long, an agreed place whose reservation is over and one whose application was refused keep the
  owner's phone, for nothing releases them until the agents are on again.
- Known, left as it is: `idempotency_keys` keeps the whole answer of a sending, a consent or an opening, with the phones of the place,
  for its usual term.

## Settings (control centre → Tizim sozlamalari → Agentlar)

Superadmin types them; there is no default anywhere. Empty means no such limit, and the app shows its text without a number.

| Key | What |
|---|---|
| `agents_reserve_days` | how long a place stays the agent's after consent |
| `agents_min_dishes` | dishes needed to send a place (empty: one) |
| `agents_point_radius_m` | from what distance the office is warned that the agent stood away; never told to the agent |
| `agents_pay_text` | the sentence about pay in the app |
| `agents_office_contact` | phone `+998…` or `@name` the agent writes to |
| `agents_opening_sum`, `_opening_orders`, `_opening_days` | pay for an opened place: sum, customers, days |
| `agents_share_first`, `_share_first_months`, `_share_later` | share of the commission: percent, months, later percent |
| `agents_floor_sum`, `_floor_months`, `_floor_places` | floor: sum, for how many months, places to open in a month |
| `agents_tax_percent`, `agents_social_percent` | taxes of a civil-law contract |
| `agents_payday_mid`, `agents_payday_end` | pay-days |
| `agents_dispute_days` | the term of an answer shown to the agent |

Environment: `AGENTS_ENABLED`, `AGENTS_CONSENT_VERSION` (the agent's own data agreement: change it when the text changes),
`AGENT_TELEGRAM_BOT_TOKEN`, `AGENT_TELEGRAM_BOT_USERNAME`, `AGENT_TELEGRAM_WEBHOOK_SECRET`. The app address comes from
`TELEGRAM_WEBAPP_URL` (`Agents::appUrl()`).

## Switch

Off: every agents' route (agent, office, webhook) is 404 `not_found`, the menu item and settings group are hidden, nothing is earned (the next
night run after switching on fills the gap), nothing is swept (but
a test order that was still out, and the personal data above), no message is sent, and agents' applications follow the ordinary
checklists again. Other data stays. Hidden stores stay hidden.

## The second bot

Its own token, username and webhook secret, so a launch of one bot is never good in the other. It has one job: a button that opens the
app (anyone else is told it is for agents). `telegram:set-webhook --bot=agents` sets the webhook, the menu button "Ilova" and the
short description; the backend container runs it at every start. Messages to an agent (`AgentMessages`: joined, application given,
approved, returned, reservation ending, places moved, pay sent, dispute answered) are queued, sent after commit, and carry no owner's
phone or name, and no sum.

## Not built yet

- Stage 3: visits to connected restaurants.
- Also not here: menu from a photo, a weekly day off, automatic sharing of the site's applications, editing an agent's name, phone or
  area, connecting a second restaurant of an owner who already has one (the office does that by hand).
