# Stock ledger and control (ombor daftari, waves A2 and A3)

What each branch has in its store room of every raw ingredient: stock comes in by **kirim** (stock-in) and leaves by
itself when a sale is final or a qozon is filled. A3 (nazorat) adds counts, write-offs, a "low stock" threshold, a
nightly stock message and the list of dishes sold without a recipe (§7–§12). It builds on costing ([COSTING.md](COSTING.md)): the same
ingredients, recipes and price journal. On every plan and in every format: no module, no plan gate. **Nothing on the
sale, payment, close, receipt or sync path reads or writes the ledger**, and a balance never blocks anything. Paths are
under `backend/` unless said otherwise. The owner's guide (Uzbek) is [guides/ombor.md](guides/ombor.md); request and
response shapes are in the OpenAPI spec (`/owner/stock/*`).

Code: `app/Domain/Pos/Stock/` (ledger, average, consumption, stock-in, views, `Control/`, `Sweep/`), `routes/api_stock.php`,
`app/Http/Controllers/Api/V1/Management/Stock/`. Quantities and money are decimal strings (brick/math), never floats:
quantities in the ingredient's **base unit** with 6 decimals (screens show 3), unit costs and averages with 4, sums
with 2.

## 1. Data model

| Table | What it holds |
|---|---|
| `stock_movements` | the ledger, **append-only**, one row per ingredient and event: `kind`, signed `quantity`, `unit_cost`, `amount` (`in` only), `quantity_after`, `avg_cost_after`, source (`source_type`, `source_id`, `seq`, `source_quantity`), `occurred_at`, `posted_at`, `created_by`, `note` |
| `ingredient_stocks` | balance and moving average per branch and ingredient (`quantity` **may be negative**, `avg_cost`, `last_in_at`, `last_movement_id`); rebuildable from the ledger |
| `stock_receipts` | header of one stock-in: `uuid`, branch, `cash_movement_id`, `total_amount`, `note`, `idempotency_key`, `received_at`, who, and the void columns. Its lines are its `in` movements |
| `stock_thresholds` | the "low" quantity per branch and ingredient (`min_quantity` > 0, base unit); no row: no threshold |
| `stock_counts`, `stock_count_lines` | a count and its typed quantities; at approval each line freezes `expected_quantity`, `difference`, `unit_cost`, `counted_at`, `previous_line_id`, `movement_id` |
| `stock_writeoffs` | header of one manual write-off (`reason`, `note`, `written_at`, who, void columns). Its lines are its `waste` movements |
| `stock_sweep_cursors` | per store: how far the cooked-void pass has walked (§10) and `created_at`, A3's go-live for the store |
| `order_items.void_restock` | A3: whether a voided line was given back (`true`, "not cooked") or not (`false`); null: not voided, or voided before A3 |

- `StockLedger` is the only writer of `stock_movements` and `ingredient_stocks` (`stock:rebuild` rewrites the second
  from the first). `post()` writes one multi-row insert and one upsert of the touched balances.
- **One writer per store:** every posting runs in `StockLedger::locked()`, a transaction holding
  `pg_advisory_xact_lock` of the store (transaction-scoped, safe behind PgBouncer). The sweeper waits; a stock-in or
  void waits 3 seconds and then answers 409 `stock_busy`.
- **Idempotency:** `UNIQUE (source_type, source_id, kind, ingredient_id, seq)`. A second posting of one event raises
  23505 and the whole transaction rolls back.
- `source_type` is `order_item`, `menu_batch`, `receipt`, `count` or `writeoff`.
- **One open count per branch** (partial unique index). A posted or cancelled count and its lines cannot be changed by
  anyone (triggers, 23001). The five A3 tables are under the same tenant policy and `NO ACTION` keys, and refuse
  another store's branch, ingredient or count (23514).
- Sources have **no foreign keys** to order tables, so a ledger row never blocks or slows a write there.
- **Triggers:** `UPDATE` and `DELETE` on `stock_movements` are refused (SQLSTATE 23001). A trigger on each of the
  three tables refuses a row whose branch, ingredient or cash movement is another store's (23514): `BEFORE INSERT`,
  and on `stock_receipts` and `ingredient_stocks` also `BEFORE UPDATE OF` `store_id`, `branch_id` and
  `ingredient_id` / `cash_movement_id`, so a row cannot be pointed at another store's parent after it was made.
- **Tenancy:** the three tables are under the tenant RLS policy (`TenantRls::TABLES`); every foreign key is
  `NO ACTION`.
- **Recipes bound to their store** (migration `2026_12_30_100150_bind_recipes_to_their_store`, the A1 review's S4):
  composite keys `recipe_lines (recipe_id, store_id)`, `recipe_lines (ingredient_id, store_id)` and
  `recipes (ingredient_id, store_id)`, plus the trigger `recipes_target_store` for a recipe's dish, variant or modifier.
  The migration counts the rows that already break the rule and stops with their ids; it changes none.

## 2. Movement kinds

| `kind` | Sign | Source | When |
|---|---|---|---|
| `in` | + (a void's reversal: −) | `receipt` | stock-in |
| `sale` | − | `order_item` | a sold line became final |
| `batch_open` | − | `menu_batch` | a qozon was opened or topped up |
| `return` | + | `order_item` | a deducted line was voided before it reached the kitchen |
| `adjust` ("Sanoq tuzatishi") | + or − | `count` | a count was approved: counted − expected (§7) |
| `waste` ("Chiqit") | − (a void's reversal: +) | `writeoff` | a manual write-off (§9) |
| `waste` | − | `order_item` | a line was cooked and voided before payment (§10) |

## 3. Moving average

Kept per branch and ingredient, pure math in `AverageCost`. Before the event: quantity Q, average A (may be unknown).
The average changes on `in` rows, with one
exception for `adjust` (below the table).

| Event | New quantity | New average |
|---|---|---|
| stock-in of q for amount a (p = a / q), Q > 0 and A known | Q + q | (Q·A + a) / (Q + q) |
| stock-in, Q ≤ 0 or A unknown | Q + q | p: the receipt covers what was oversold, what is left is worth p |
| stock-in without an amount (opening balance, a gift) | Q + q | A; if unknown, the journal price; if there is none, unknown |
| sale or qozon of x | Q − x | A |
| return of x | Q + x | A |
| count adjustment d (A3) | Q + d | A; if A is unknown and d > 0: the row's unit cost (the journal price), else unknown |
| write-off or cooked void of x (A3) | Q − x | A |
| void of a write-off (A3) | Q + x | A (a `waste` row never adopts a price) |
| void of a receipt line (q, a) | Q − q | (Q·A − a) / (Q − q) when Q − q > 0 and the result > 0; otherwise the **restored** average (below) |

- **Void with nothing left.** When the formula cannot apply (nothing is left, or what is left would be worth nothing),
  the voided line's own price must not stay the average. The average goes back to the last `avg_cost_after` of that
  branch and ingredient that this receipt did not set; without one, to the journal price (the void puts the earlier
  journal price back first); without that, it stays. The figure is written as the reversal row's `avg_cost_after`,
  and `stock:rebuild` reads it from there for exactly this case, so the replay stays exact.
- **`avg_cost_after`** is written only on `in` rows that carry an amount. An unpriced stock-in that adopted the
  journal price values the balance (`ingredient_stocks.avg_cost`, used for weighting the next receipt) but writes no
  `avg_cost_after`: that figure is the journal's, not a purchase.

- `adjust` and `waste` rows carry `unit_cost` (the branch's average, else the journal price, else null) and never
  `amount` or `avg_cost_after`, so they do not change what a sale is costed at (§5). An average adopted by a first
  count only values the balance, as an unpriced stock-in does.
- **Negative stock** is allowed everywhere. What was sold while Q ≤ 0 keeps the cost it was written with: nothing is
  costed backwards.
- The average is kept in **posting order**. A stock-in is stamped with the server's time; there is no backdating.

## 4. Deduction in the cost sweep

There is no second sweeper. `Costing\Sweep\CostSweeper` ([COSTING.md](COSTING.md) §3) writes a line's
`order_item_costs` row and its `sale` movements **in one transaction** under the store's ledger lock: **"has a cost
row" is "was deducted"**. So the line set, the windows (72 h / 168 h, nightly 35 days), the sale instant and
`costing:sweep --from` are the sweeper's own. Each run does four passes: qozons, lines, returns, cooked voids
(§10). A failed stock pass (all but the lines) is logged and never stops the costing. Stores without any recipe are not swept at all, so nothing is
deducted for them.

**What a line takes** (`Consumption`, by the recipes of its sale instant):

| Line | Leaves the store room |
|---|---|
| piece line | the variant's recipe, else dish recipe ÷ yield × `batch_consumption`; × quantity; each recipe line gross (`quantity / (1 − loss %)`) |
| weighed line | the recipe per `yield` kg × the line's final weight |
| line with `batch_id`, or a `batch_tracked` dish | **nothing for the dish**, its modifiers only |
| modifiers | modifier recipe × taken (× quantity for a piece line); negative lines subtract |
| combo | the sum of its parts' kitchen lines |
| daily set | part variants × part quantity × line quantity; `batch_tracked` parts give nothing |
| prepared ingredient | its raw ingredients (its recipe ÷ yield), one level; prepared items hold no stock |
| no recipe, or an ingredient without a base unit | nothing for that part |

Quantities are summed exactly per ingredient and rounded once; a sum below zero counts as 0. A missing **price** never
stops a deduction. A line of an order without a branch is costed and not deducted.

**Repair and failures.** A line whose cost row was removed for a repair but whose movements exist is costed again and
**not deducted twice**. A refused batch is retried line by line, each line's row and movements together, then once more
without cost figures. A line refused even then:

- after an **integrity** refusal (SQLSTATE class 22 or 23: the same rows would be refused for ever) of a line that has
  movements, its **cost row is written alone** and an error is logged with the store and order item ids. This is the
  one case of a cost row without its deduction; the line is not deducted later.
- after a passing failure (deadlock `40P01`, serialization `40001`, lock or statement timeout `55P03` / `57014`, a
  lost connection) nothing is written and the next run takes the line whole.

**Qozon (`batch_open`).** A qozon's ingredients leave when it is filled, not per portion. The sweep **reconciles to the
batch's total**: for batches that are open, or started within the lookback, whose `menu_batches.quantity_produced` is
above what the ledger already holds, it posts `(produced − posted) × unit recipe in force at started_at` (the
variant's recipe, else dish recipe ÷ yield). So a top-up posts only the difference. Write-offs and closing move
nothing.

- **Go-live floor.** A qozon started before the store's ledger went live is never posted, and neither are its
  top-ups. "Live" is the earliest event of the store's first posting: the moment of the first stock-in, or the
  earliest sale or qozon start the first sweep posted. So the nightly 35-day catch-up cannot take qozons cooked
  before the opening count out of the opening balance. A store with no ledger row yet is reached only as far back as
  the five-minute run reaches (72 h), whichever run it is.
- **Qozon before its recipe.** A batch whose dish (and variant) had no recipe at `started_at` posts nothing until one
  is written; from then on the batch, and every later top-up, follows the **first recipe version written after it
  was started**, priced by the book of that version's first moment. `occurred_at` stays `started_at`.

**Returns.** A line that was deducted, then voided with `fire_mode IS NOT NULL` and `sent_at IS NULL` (a till line
that never reached the kitchen), and is on a paid bill of the swept shifts, gets the exact negation of its `sale`
rows, once. A line that was sent keeps its `sale` rows (also with `restock: true`), and so does a line without a `fire_mode` (an online order's line is
in the kitchen from the start). The candidate reads of the qozon and return passes run under the sweeper's
`statement_timeout`, like the lines'.
A line voided before payment has no `sale` rows; if it was cooked it leaves as waste (§10). Refunds move nothing: the
food was served.

**Offline and online.** Till and sync code are unchanged. Offline lines are posted by the next sweep after they arrive:
`occurred_at` is the sale instant (the till's clock within 48 h), `posted_at` is now. A delivered online order is
deducted by the same rules at its branch.

## 5. Where a line's cost comes from

`CostHistory::at($instant, $branchId)` prices a raw ingredient **the branch has an average for** at the **later** of

1. the branch's last `avg_cost_after` with `posted_at <= instant`, and
2. the last journal row **typed by hand** (`ingredient_prices.source = manual`) with `effective_from <= instant`.

A tie goes to the average. A journal row with `source = receipt` (a stock-in of this or another branch, or the row a
void puts back) **never competes with a branch's average**: the journal is per store, and one branch's purchase must
not reprice another branch's shelf. Such a row prices only the branches that have no average for the ingredient, the
menu table and what-if. A price typed by hand after a branch's last receipt prices that branch until its next
receipt; a later receipt elsewhere does not undo it. A receipt's journal row and its ledger rows carry the same
instant.

Where the branch has no `avg_cost_after` for the ingredient, the journal row in force is used whatever wrote it, so a
store that never enters stock-in keeps its A1 figures. An unpriced first receipt writes no `avg_cost_after` (§3), so
its ingredients stay `recipe_price` until a priced receipt arrives.

`order_item_costs.cost_source`: `ledger_average` (every priced ingredient came from an average), `recipe_price` (none
did) or `mixed`. Rows written before A2 are `recipe_price` and are not recomputed. The profit report's
`totals.cost_sources` gives the `cost` and `share` of each; no formula changed. The three parts are rounded alike and
the largest takes the rounding remainder, so they add up to the cost and a report of one source shows 0.00 elsewhere. With `basis=current` everything is
`recipe_price`; the menu table and what-if use the journal price. The panel shows the `ledger_average` share as
"Haqiqiy xarid narxida".

## 6. Stock-in (kirim)

`POST /api/v1/owner/stock/receipts`: `branch_id`, `lines[]` (`ingredient_id`, `quantity`, `unit` g / kg / ml / l /
piece, optional `amount`), optional `note`, `cash_movement_uuid`, `confirm`.

- `amount` is what was **paid for the line**, not a unit price. Empty: an opening balance or a gift. A typed 0 is
  refused.
- Only active raw ingredients with a base unit. At most 50 lines, 100 000 base units per line. A line's amount and
  the receipt's total are at most 999 999 999 999.99 (422 on `lines.N.amount` / `lines`).
- A priced line also writes `ingredient_prices` with `source = receipt` (an unchanged price writes nothing), with
  one exception for a caller who may not see costs (a cook granted `stock.manage`, a manager without `costs.view` /
  `costs.manage`):
  - **Held price.** Their line always posts the ledger row and the branch's average. It becomes the ingredient's
    journal price only when the ingredient has **no** journal price yet, or when the unit price is within 3× of the
    current one (not above 3×, not below ⅓). Otherwise the journal is not written. `confirm` does not change this.
  - The answer is the same whether the price was taken or held, so the rule cannot be used to find the owner's price.
  - The owner sees it in the audit log: the `stock.received` row carries `price_held: true`, also on each held line.
    To accept the price, the owner sets it by hand (Tannarx → Masalliqlar) or enters the receipt themselves.
  - A current journal price of 0 holds every price typed by such a caller.
  - Ingredient rows are locked in id order, as the bulk price save does.
- **Idempotency:** `Idempotency-Key` header or `idempotency_key` in the body; without one 428. The same key answers the
  first receipt (200, `replayed`) and writes nothing; a key of another branch's receipt: 409
  `idempotency_key_reused`.
- **`price_jump`** (422 until `confirm: true`): a unit price more than 3× or less than ⅓ of the known one. For a caller
  who may see costs, "known" is the ingredient's current journal price. For anyone else it is only the last **sum
  that person typed** in this branch: a line with an amount, of a receipt that is not voided. An unpriced line is
  never compared with (its unit cost comes from the journal), so the owner's price cannot be probed. A form check,
  never a sale check.
- **Bozorlik link:** `GET /owner/stock/purchases` lists the shifts' `purchase` cash movements (`bazaar`, `meat`,
  `bread`, `other`; not `supplies`) with what was already received. Several receipts may share one expense; their sum
  may be below or above it. The cash movement is never changed. `meat` and `bread` preselect the ingredient last
  received under such an expense.
- **Void** (`POST /owner/stock/receipts/{uuid}/void` with a `reason`): posts the reversal of every line and marks the
  header; the balance may go below zero. For each ingredient the receipt priced: a current price typed by hand, or
  written by a receipt that is not voided, is left alone. Otherwise (it is this receipt's price, or what an earlier
  void left) the newest journal row that is manual or belongs to a live receipt is put back as a new row
  (`source = receipt`, note `Kirim №N bekor qilindi`). So voiding several receipts in any order never leaves a voided
  receipt's price in force while an older legitimate one exists. An ingredient with no such row keeps its price. The
  void looks through the ingredient's newest 200 journal rows. Where nothing is left on the shelf, the average is restored (§3). Repeating a void writes nothing (`already`). Sales already costed are unchanged.
- **A void belongs to the time of what it voids.** A reversal row carries the `occurred_at` of the row it takes back
  (the receipt's time), and `posted_at` = the moment of the void (the header's `voided_at`). So a receipt and its void
  net out in every reading by event time (a count's "what moved after `counted_at`", a variance period) whenever the
  void is typed. The average, `stock:rebuild`, cost history and the Harakatlar list go by posting order (`id`,
  `posted_at`) and are not affected. The same holds for a voided write-off (§9).
- Audit: `stock.received`, `stock.receipt_voided` (and `ingredient.price_changed`).

## 7. Stock counts (sanoq)

A count is a document of one branch: `draft` → `submitted` → `posted`, or `cancelled`. Only approval writes to the
ledger. Code: `Control/StockCounts`, `Control/CountView`.

| Step | Endpoint (`/owner/stock/counts…`) | What it does |
|---|---|---|
| open | `POST /counts` (`Idempotency-Key`) | a draft. While the branch has a draft or a submitted count: 409 `count_open` |
| type | `PUT /counts/{uuid}/lines` | upsert by ingredient (g / kg / ml / l / piece, converted to the base unit). `0` is a count; `null` removes the line. An ingredient without a line is **not counted and not touched**. At most 500 lines, 100 000 base units each. Only **the count's opener and the owner** type or remove lines: anybody else, an approver included, gets 403 `not_own_draft` |
| submit | `POST …/submit` | needs a line; `counted_at` = the server's clock now (no backdating). Only **the count's opener and the owner** send a draft in: anybody else, an approver included, gets 403 `not_own_draft` (a counter who did not open it: 404). A count already submitted is answered as it is |
| send back | `POST …/reopen` (`reason`) | approver; back to draft, `counted_at` cleared, the reason is shown to the counter |
| review | `GET …/review` | approver; runs the store's sweep first (below), then counted, expected, difference and `entered_by` (who set the line's figure), and the receipts and write-offs stamped after `counted_at` |
| approve | `POST …/post` | approver; runs the store's sweep first, then posts the adjustments and freezes the count |
| cancel | `POST …/cancel` (`reason`) | approver: any open count; a counter: their own draft (their own in another state: 403 `not_own_draft`) |

**Posting**, under the store's ledger lock, with C = `counted_at`:

```
after      = sum of the branch's movements of the ingredient with occurred_at > C
expected   = balance now − after
difference = counted − expected          → one `adjust` row when not 0, occurred_at = C
new balance = balance now + difference  = counted + after
```

**The sweep runs first.** Stock leaves the ledger up to five minutes after a payment (§4). A sale paid before the
count that the ledger has not seen yet would make `expected` too high: the approval would adjust it away and the next
sweep would deduct it a second time. So the review and the approval of a submitted count run the store's cost sweep
once before they read the balances (`StockCounts::sweepFirst`: outside the ledger lock, the sweeper's own short
transactions; not for a count that is posted already, nor for a caller the approval is refused to). When the sweep
fails it is logged and the count goes on with the ledger as it is. An offline till that syncs after the approval is
still outside this (§15).

**Cooked voids too.** The sweep's cooked-void pass looks at a void only 2 minutes after it happened (§10). A count
approved inside those 2 minutes would adjust the cooked food away, and the pass would then post the same plate as
`waste` stamped before `counted_at`: deducted twice. So right after that sweep the review and the approval also post
the cooked voids the pass has not reached yet, up to now (`CookedVoids::unsettled`, through
`StockSweep::unsettledCookedVoids`): a void from before the count is in `expected`, one after it is part of `after`.
The pass's cursor does not move; the five-minute run and the nightly repair skip what is already in the ledger. A
failure is logged and the count goes on.

A receipt or a write-off from before the count that is **voided** between submit and approval is not part of `after`
(its reversal carries the time of the document, §6): the count sees the books without it.

So what was sold or received between submit and approval stays applied on top of the counted figure. An ingredient
never stocked here has `expected` 0: counting it in is a way to enter an opening balance (it adopts the journal price
as the average). Repeating an approval writes nothing (`already`); a count whose state changed: 409 `count_changed`;
the lock not free in 3 s: 409 `stock_busy`.

- **Blind count.** Whoever only counts (`stock.count`) sees only **the counts they opened themselves**, and in them the
  header, the state and what was typed: no expected quantity, difference, balance, `differing_lines` or so'm. The entry
  page shows no balance to anybody. Somebody else's count answers them 404 in any state, and the `count_open` refusal
  for a count they did not open names no `uuid` or status. The blindness is as good as the grants: with `stock.view` the same person reads the
  balances on the Qoldiq page.
- **Two people.** A count takes effect only after the owner or a manager with `stock.adjust` approves it. A manager
  cannot approve a count **they had a hand in** (403 `own_count`): one they opened, sent in, or typed a line of — a
  line replaced or removed since included (`stock_counts.editors` remembers everybody who changed a line). The owner
  can. An approver who did not open the count **does not edit its lines and does not send its draft in** (they could
  not approve it afterwards, and it would freeze the counter's work in progress): they correct a submitted count by
  sending it back with a reason (`reopen`), and the counter fixes it.
- `stock.adjust` counts only on the owner's and a manager's role, on the counters' pages too: a stray override row on
  a floor role opens no count page (such a caller is asked for `stock.count`).
- Audit: `stock.count_opened`, `…_lines_changed` (every change of a line, by anybody: ingredient, old → new quantity;
  nothing when nothing changed; a call that changes more than 200 lines writes several rows of at most 200 entries,
  each with `part` and `parts`, `changed` being the call's whole number: nothing is dropped), `…_submitted`,
  `…_reopened`, `…_cancelled`, `…_posted` (number of lines and of differing ones, the three largest differences, and
  the so'm of shortage and surplus of the adjustments, with `shortage_amount_partial` / `surplus_amount_partial` when
  a differing ingredient had no price).

## 8. Variance report (farq hisoboti)

`GET /owner/stock/counts/{uuid}/variance`, a posted count only, computed **on read** (`Control/CountVariance`). For
each line, C0 = `counted_at` of the previous posted line of the same branch and ingredient, C1 = this line's. Over the
movements with `C0 < occurred_at <= C1`, whatever their `posted_at`:

```
opening       O = the previous line's counted quantity
receipts      R = sum of `in`                             (a voided receipt nets out)
theoretical   T = −(sum of `sale` + `batch_open` + `return`)
waste         W = −(sum of `waste`)                       (write-offs and cooked voids; a voided write-off nets out)
closing         = this line's counted quantity
actual_usage    = O + R − closing
variance      V = actual_usage − T − W                    V > 0: kamomad (shortage); V < 0: ortiqcha (surplus)
variance_percent = V / T × 100                            one decimal; null unless T > 0
variance_amount  = V × the line's frozen unit cost        2 decimals; null without a price
```

- `adjust` rows are never summed. Without a late movement, V = −`difference`.
- Example: opening 20 kg, receipts 50, theoretical 38, waste 2, counted 24. Actual usage = 20 + 50 − 24 = 46;
  V = 46 − 38 − 2 = **6 kg shortage**, 15.8 % of theoretical; at 12 000 so'm per kg, 72 000 so'm.
- Flags: `first_count` (no previous line: only expected, counted, difference), `negative_before` (the ledger was below
  zero), `no_receipts` (a surplus with no receipt in the period), `late_postings` (movements of the period posted after
  the approval; the report moves with them, the balance does not).
- A receipt or write-off of the period that is voided **after** the count was approved nets out in that period (its
  reversal has the document's `occurred_at`) and counts as a late posting there: the quantity shows as variance of the
  period it belongs to, not as negative waste or a negative receipt in the next one. The balance takes the reversal at
  once; the next count's `difference` puts the books right.
- `theoretical` for a qozon is its **planned** consumption (output × recipe). Qozon write-offs are not in `waste`: their
  ingredients are already in `theoretical`.
- Needs `stock.adjust` and the owner or manager role. `variance_amount` and `totals` (`shortage_amount`,
  `surplus_amount`, both positive, never netted) only with a cost permission. A row's amount is one line's: whole or
  null. A total that lacks a row (a variance other than zero whose line had no price) says so:
  `totals.shortage_amount_partial`, `totals.surplus_amount_partial`; the screen shows "qisman" next to it.

## 9. Write-offs and the waste report (chiqit)

**Manual write-off** (`POST /owner/stock/writeoffs`, `Control/StockWriteoffs`): `reason` `spoiled` (Buzildi),
`expired` (Muddati o'tdi), `dropped` (To'kildi yoki tushib ketdi), `staff_meal` (Xodimlar ovqati) or `other` (Boshqa
sabab, `note` required); `lines[]` of quantities (no sum is typed), at most 50 lines, 100 000 base units each. It takes
effect at once, `written_at` is the server's clock, and the balance may go below zero. `Idempotency-Key` required (428).
422 `large_writeoff` until `confirm: true` when the lines take more of an ingredient than the branch holds, while it
holds more than zero.

- Writing off needs `stock.manage` (the people who enter stock-in). **Voiding** (`…/{uuid}/void`, `reason`) needs
  `stock.adjust` and the owner or manager role; it posts the exact negation of the rows, once. The reversal rows carry
  the write-off's own `occurred_at` (`posted_at` and `voided_at` say when it was voided): a voided write-off belongs
  to its original time (§6), so it nets out for a count taken in between and in the variance of its period.
- Audit: `stock.written_off`, `stock.writeoff_voided` (quantities, no money).

**Waste report** (`GET /owner/stock/waste?from=&to=`, default the last 30 days, at most 93 apart; `Control/WasteReport`).
Two sections that are never added together:

1. `ingredients`: `waste` rows by reason and ingredient: the write-offs that are not voided, and cooked voids
   (`voided_cooked`, §10).
2. `dishes`: ready food written off a qozon (`menu_batch_writeoffs`), by dish and reason. It does **not** move the
   ledger (the ingredients left when the qozon was started). Unsold leftovers have their own total.

So'm figures only with a cost permission. A `waste` row written while its ingredient had no price is worth nothing in
a sum, and a figure that lacks such rows says so: an `ingredients` row carries `amount_partial: true` when it adds up
priced and unpriced rows (`amount` is the priced part; a row with no price at all has `amount: null`), and
`ingredients_amount_partial: true` when the section's total lacks any quantity. The same mark stands next to every
other sum, present only with the so'm keys:

| Figure | Mark | True when |
|---|---|---|
| a write-off's `total_amount` (list, create, void) | `total_amount_partial` | some of its lines had no price (`total_amount` is the priced lines; null, and the mark false, when no line had one) |
| a `dishes` row's `amount` | `amount_partial` | some of the qozon write-offs the row adds up could not be costed (no recipe, or an ingredient without a price) |
| `dishes_amount` (losses) | `dishes_amount_partial` | any loss write-off is not in the total (a partial row, or a row with `amount: null`) |
| `unsold_amount` (leftovers) | `unsold_amount_partial` | the same for the leftovers |

The screens show such a figure with the note "qisman".

## 10. Cooked voids

A till line that reached the kitchen and was voided before payment is food nobody paid for. The fourth sweep pass
(`Sweep/CookedVoids`, off the sale path, reads the order tables only) posts what it took as `waste`
(`source_type = order_item`, `occurred_at = voided_at`), by the recipes in force when it was **sent** and with the same
consumption rules as a sale.

- Taken: `voided_at`, `sent_at` and `fire_mode` set, the order has a branch, no `sale` row yet.
- **Not taken:** a line voided with `restock: true` (`order_items.void_restock`: it was not cooked); an online order's
  line (no `fire_mode`); a line paid and deducted before it was voided (its `sale` rows stay); a dish without a recipe.
  A store without any recipe is not swept.
- **Paid, then voided before the sweep ran.** The cost sweep never costs a voided line, so a line that was sent, paid
  and voided (without restock) inside the five minutes before its first sweep gets no `sale` row and no
  `order_item_costs` row: this pass posts it as `waste`, once. The food left the store room either way; it is in the
  waste report, not in the profit report's cost.
- **Only from A3's go-live for the store:** the first run of this pass (`stock_sweep_cursors.created_at`). Older voids
  are never posted. The floor never moves: a cursor row from before the column gets its last write as `created_at`
  on the next walk, once, and the moment the ledger went live plays no part (for a store without a ledger row that
  moment follows the clock).
- The five-minute run walks forward from the cursor, looking at a void 2 minutes after it happened, at most 200 lines a
  run. The nightly catch-up (and `costing:sweep --from`) repairs what the cursor passed, never before the floor: at
  most 50 batches of 200 lines that have something to post. A batch of lines without a recipe (they never get a row,
  so they are read again every night) is passed without counting, up to 1 000 batches read in all.
- **Why 2 minutes, and when not.** The wait protects the cursor only: it must not walk past a void whose transaction
  has not committed. It is not a wait for a decision: `voided_at` and `void_restock` are written by one statement and
  never change. So a pass that does not move the cursor may post a committed void at once, and the review and the
  approval of a stock count do (§7), by the same rules (floor, restock mark, recipe of the send, `occurred_at =
  voided_at`).
- No `order_item_costs` row is written, so the profit report does not change.

## 11. Low stock and the nightly stock message

**Threshold** (`PUT /owner/stock/thresholds`, `stock.manage`): one quantity per branch and ingredient; `null` clears
it; audited as `stock.threshold_changed`. An ingredient is **low** when a threshold is set and the balance is at or below
it (no balance counts as 0). It is evaluated **when read**: nothing fires at the moment stock crosses the line, and the
till shows no warning. The Qoldiq page marks low rows (`low=1` filters them) with `days_left`: the balance ÷ the average
daily use of the last 7 days, one decimal, rounded down. Use is `sale` + `batch_open` less `return`, by when it
happened (`occurred_at`: old sales of an offline till posted today are not this week's use). A branch whose ledger has
been live for less than 7 days divides by the days it has been live (at least one), not by 7.

**Stock message** (`Control/StockNote`): after the evening Telegram report is sent, a second message to the same chats,
per branch of the report:

- the low ingredients (at most 15, the most urgent first, then "va yana N ta"), archived ones left out;
- how many counts wait for approval;
- how many write-offs (not voided) the business day had.

It has **no so'm**, so it may go to the store's group. In a **group chat** (any chat that is not an owner's private
one) a low ingredient is its **name and threshold only**, listed by name: no held quantity, no "minusda" — the floor
reads the group and a count is blind. The owners' private chats get the quantities. Nothing to say: no message. On by default; the owner switches it
off with `include_low_stock` ("Ombor xabari") in the daily report settings. Before reading balances the job runs the
sweeper when a branch has a threshold. A failure here never holds up the report.

## 12. Dishes sold without a recipe

`GET /owner/stock/no-recipe?from=&to=` (default the last 30 business days): the sold lines marked `no_recipe`, by dish
(with `revenue` for those who see costs), and the qozons started in the period that took nothing and whose dish still
has no recipe. Nothing is deducted for them, so balances and variance miss them. Lines without a variant (a combo, a
daily set) are not listed.

## 13. Permissions

| Permission | Allows |
|---|---|
| `stock.view` | balances, movements and receipts of one's branch, quantities only |
| `stock.manage` | the above, plus stock-in and its void, the bozorlik expenses list, thresholds and writing off |
| `stock.count` | open, type, submit a count; cancel one's own draft; sees only their own counts, blind (§7) |
| `stock.adjust` | approve, send back, cancel any count, the variance report, void a write-off; also counts |

- Owner and manager hold all four by default. The owner may grant `stock.view`, `stock.manage` and `stock.count` to
  **any** staff role; `stock.adjust` to **managers only**, and its routes also require the owner or manager role, so a
  stray override row never lets a floor role approve.
- The waste report and write-off list are read with `stock.view` or `stock.manage`; the no-recipe list also with
  `costs.view` or `costs.manage` (owner or manager).
- **So'm figures** (average, unit cost, amount, value, totals) need the owner or a manager role **and** `costs.view` or
  `costs.manage`. Otherwise the keys are absent from the answer. A cook with `stock.manage` types a sum and gets
  quantities back.
- Always one branch. A branch-bound person works in their own (another: 403); another store's records: 404.
- Web panel and Mini App sign-in only; a till's PIN session or terminal token is refused. The screens are in the
  partner panel; the Mini App and the Flutter apps have none.

## 14. Rebuild

`php artisan stock:rebuild --store=ID [--check]` replays the store's ledger in id order under the store lock and
rewrites the rows of `ingredient_stocks` that differ. `--check` writes nothing and exits 1 when a row differs. The
ledger is never changed.

## 15. Known limits and deferred work

- **Habit, not code.** Without regular stock-in the balances go deeply negative until a count corrects them.
- **Enter the receipts before counting.** Goods on the shelf when counted but typed after `counted_at` are counted
  twice. The review lists such receipts and write-offs; only the approver's attention stands against it.
- `counted_at` is one instant (the submit). What is sold while a long count is being typed shows as variance: count
  while the kitchen is closed.
- A sale that happened before `counted_at` but arrives after the approval (an offline till), and a qozon topped up
  after a count that was started before it, are deducted again on top of the count: the balance stays too low by that
  until the next count. (A sale the till had already sent is not in this: the approval sweeps first, §7.) The same
  when the sweep before an approval fails, or stops at its batch limit on a large backlog.
- A cooked void from before `counted_at` is in the count's figures even when it is seconds old (§7). Still outside:
  a void whose request is in flight at the very moment of the approval, one the cursor walked past (left to the
  nightly repair), and one made on a till that syncs after the approval; each is deducted on top of the count, like
  the late sale above.
- **One-second ties.** Every instant has one-second resolution and "after the count" is strictly later than
  `counted_at`. A sale, receipt or write-off stamped in the very second of the submit counts as **before** the count
  (part of `expected`, and of the period that ends with this count), although it may have happened just after the
  shelf was looked at. Two counts submitted in the same second share their instant: the period between them is empty.
  A price or recipe version that starts in the second of a sale is in force for it (§5). Count while nothing is being
  sold or received.
- A receipt or write-off voided after a count was approved changes that period's variance afterwards (flagged
  `late_postings`), and the waste report of the write-off's own day; reports already read or sent are not re-sent.
- A so'm figure lacks what was written down while an ingredient had no price. Every such sum is marked (`*_partial`,
  §8 and §9: the waste report's rows and totals, a write-off's total, the variance totals); the missing part itself
  is not estimated afterwards.
- Variance does not say why: a theft, a wrong recipe, a wrong qozon yield or a missing recipe all look like shortage.
- A posted count cannot be undone; a wrong one is corrected by a new count.
- An approver who did not open a count cannot change its figures nor send its draft in: they **correct it by sending
  it back** with a reason once it is submitted. A draft whose opener is away waits for the owner (who may type and
  send it) or is cancelled by an approver. Nobody but the owner approves a count they opened, sent in or typed into (§7). A manager still holds
  `stock.manage` and `stock.adjust`, so can write off and void a write-off without a second person. The audit log
  and the nightly message are the control.
- The nightly stock message in a **group chat** carries names and thresholds only, never the held quantity.
- A void with "Taom pishmagan: qoldiqqa qaytarish" (`restock: true`) is **not waste**: nothing is written off. That
  mark is decided by whoever may void the line; nobody in the store room confirms it.
- The database refuses a `stock_writeoffs.reason` outside the form's five, and a `stock_movements` row whose source
  is `count` with a kind other than `adjust`, or `writeoff` with a kind other than `waste`.
- Low stock is read when looked at and at report time; there is no push alert and no till warning. A store that sets
  thresholds but enters no stock-in gets the same list every night.
- **Lag:** stock leaves at payment (plus up to five minutes), so an open tab is not deducted yet.
- Cooked voids: lines voided before A3 went live for the store, and cancelled online orders, are not counted. A line
  voided without the restock mark although it was not cooked is written off; a count corrects it.
- Qozon consumption follows the planned output, not what the cook really put in. A recipe whose yield was typed in
  other units than the batch counts deducts wrongly by that factor.
- A wrong or missing recipe is not corrected backwards. Lines older than 35 days, and everything costed before A2,
  never reach the ledger.
- A line whose movements the database refuses for an integrity reason is costed **without** being deducted (§4); the
  error log names it. Nothing deducts it later.
- A qozon started before the store's ledger went live is never deducted, even when it is topped up afterwards. The
  floor is per store, not per branch: a branch that starts counting later than the store's first posting has no
  floor of its own.
- A qozon opened before its recipe is deducted in full once a recipe is written, by that first version, also for the
  part cooked before the recipe existed. Its portions sold before the recipe stay `no_recipe`.
- When a voided receipt leaves nothing on the shelf, the restored average is a past figure (or the journal price),
  not a recomputation; sales costed while the wrong receipt stood keep its price.
- A store with no recipe at all is not swept: nothing is deducted, only stock-in moves its balances.
- The average is in posting order: a stock-in entered while sales are still unposted computes it on a quantity that
  lacks them.
- An unpriced first receipt values the balance at the journal price of that moment; sales stay `recipe_price` (the
  journal as it changes) until a priced receipt. The balance's value and the sales' cost may therefore differ.
- A price typed by hand does not change a branch's `ingredient_stocks.avg_cost`: it prices the sales until the next
  receipt, which weighs with the stored average again.
- A cook granted `stock.manage` knows what they typed and can void any receipt of their branch. Their priced line
  moves the branch's average whatever the sum, and the store's price journal within 3× of the current price (or
  when the ingredient has no price); repeated receipts can therefore walk the price step by step. All of it is
  audited; the owner chooses who gets the grant.
- An ingredient whose only prices came from receipts that are all voided keeps the last of them: the journal has no
  "no price" row.
- The store-match triggers check a stock row when it is written. They do not follow the **parents**: nothing in the
  application moves a branch, an ingredient or a cash movement to another store (`branches.store_id`,
  `ingredients.store_id`, `cash_movements.store_id`, `products.store_id`), and a statement that did so would leave
  the stock rows behind without a refusal.
- The ledger is not partitioned. Its queries and the sweep have **not been measured** on the M4 large data set.
- **Later:** B-stages ([INVENTORY_ANALYSIS.md](INVENTORY_ANALYSIS.md) §7).
