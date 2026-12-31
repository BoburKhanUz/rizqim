# Costing (tannarx kartasi, wave A1)

Recipes, ingredient prices and the profit of what was sold. It works **without a warehouse**; a store that enters
stock-in also gets the stock ledger (wave A2, [STOCK.md](STOCK.md)) and costs at its real purchase prices. On every plan and in every format: no module, no plan gate.
Nothing on the sale, payment, close, receipt or sync path calls costing. Paths are under `backend/` unless said
otherwise. The owner's guide (Uzbek) is [guides/tannarx.md](guides/tannarx.md); the request and response shapes are
in the OpenAPI spec (`/owner/costing/*`, `/owner/reports/profit`).

Code: `app/Domain/Pos/Costing/` (services, calculator, `Sweep/`, `Reports/`, `Menu/`), `routes/api_costing.php`.
Money and quantities are decimal strings (brick/math), never floats. A browser never computes a cost.

## 1. Data model

| Table | What it holds |
|---|---|
| `ingredients` (existing, the stop-list dictionary) | new columns: `base_unit` (`kg`, `l`, `piece`; null = old stop-list row, chosen once before pricing), `kind` (`raw` \| `prepared`), `supplier_note`, `archived_at` |
| `ingredient_prices` | price journal, **append-only**: `price` (so'm per base unit, 4 dp), `effective_from` (server time, no backdating), `source`, `note`, `created_by` |
| `recipes` | **one row is one version**: target (exactly one of dish, variant, modifier, prepared ingredient), `version_no`, `valid_from`, `valid_to` (null = current), `yield_quantity`, `yield_unit`, `source` (`manual`, `copy`, `osh_calculator`) |
| `recipe_lines` | `ingredient_id`, `quantity`, `unit` (`g`, `kg`, `ml`, `l`, `piece`), `loss_percent`, `store_id` |
| `order_item_costs` | what one sold line cost: `order_item_id` (primary key), `sold_at`, `quantity`, `unit_cost`, `modifiers_cost`, `cost_total`, `recipe_id`, `status` (`costed` \| `partial` \| `no_recipe`), `cost_source` (`recipe_price` \| `ledger_average` \| `mixed`) |

- The current price is the latest journal row; the price at instant t is the latest row with `effective_from <= t`.
  A priced stock-in writes a row too (`source = receipt`). A sold line may be priced by the branch's stock average
  instead (§3).
  A wrong price is corrected by a new row; lines already costed keep the old one. The same price again writes nothing.
- Saving a recipe closes the current version and inserts the next one (`expected_version`, 409 on a mismatch). An
  identical save writes nothing. Removing closes without a successor. Versions are never edited.
- A used ingredient is archived, never deleted (also from the stop-list screen); creating the same name restores it.
  `base_unit` and `kind` are locked once a price or a recipe uses the ingredient.
- `order_item_costs` has **no foreign keys**: a cost row can never block or slow a write on orders or the menu.
- Audit: `ingredient.*` (including `ingredient.price_changed`), `recipe.saved`, `recipe.removed`, `recipe.copied`.

## 2. Calculator rules

`CostCalculator` is the one place a cost is computed. It is pure: it reads a `CostBook` (recipes and prices in force
at one instant).

```
gross quantity = quantity / (1 - loss_percent / 100), in the ingredient's base unit
line cost      = gross quantity x price per base unit
unit cost      = sum of line costs / yield
```

Arithmetic is exact; unit cost leaves with 4 decimals, money with 2, rounded once, half-up.

- **Units** convert only inside a family (g and kg, ml and l, piece). No density, no packs.
- **Loss %** is 0..95. With 0 the typed quantity is what leaves the store room (gross).
- **Yield** > 0, default 1. It covers a portion (1), a weighed dish (1 kg), a qozon (50 portions) and a
  semi-finished product (3 l of sauce). The server sets `yield_unit`.
- **Which recipe a variant uses:** its own; otherwise the dish's recipe x `variant.batch_consumption` (default 1).
- **`batch_consumption` and "porsiya (qozondan)".** A dish-level recipe is divided by its yield and then multiplied by
  each variant's `batch_consumption`. So for a batch-tracked dish, or one with a variant whose `batch_consumption` is
  not 1, the yield is counted in **batch units**, not in what the till sells. The API says so
  (`yield_in_batch_units`) and the editor labels the field "porsiya (qozondan)".
- **Prepared ingredients:** `kind = prepared` has no price rows; its price is the unit cost of its own recipe. That
  recipe may name raw ingredients only: exactly **one level**, so no cycles.
- **Modifiers:** a recipe per one take; lines may be negative (only here). In a sold line a modifier counts
  x quantity for a piece dish and once per line for a weighed one ([MENU.md](MENU.md) §3).
- **Combos and daily sets** have no recipe of their own. A combo line costs the sum of its parts' kitchen lines; a
  daily set the sum of its `set_parts` variants x part quantity. Some parts costed and some not: the line is partial.
- A missing price (or an ingredient without a base unit) makes the result `price_missing`, never an error.
- A sold line never costs less than 0.
- Input limits: at most 100 lines per recipe, one line per ingredient, at most 10 000 base units in a line (catches
  kg typed for g), copy to at most 50 targets.

**Osh import** creates missing raw ingredients and a dish recipe from the banquet osh norms (one way; the calculator
is only read). The **menu table** (`GET /owner/costing/menu`) and **what-if** (`POST /owner/costing/menu/what-if`,
nothing stored) use the same calculator at today's prices.

## 3. The sweeper (historical cost)

A sold line's cost is written **once, after the sale**, by `Sweep\CostSweeper`, run by the job `CostSoldLines` on the
`sweep` queue (its own worker, `queue-sweep`; OPERATIONS §45). It only reads the order tables (under `statement_timeout`, no row locks). The rows are inserted
under the store's stock ledger lock, after a check for existing ones, together with the line's stock movements
([STOCK.md](STOCK.md) §4). Only stores that have a recipe are swept. The same run writes off lines that were cooked
and voided unpaid, and of failed deliveries that were cancelled ([STOCK.md](STOCK.md) §10).

**Which lines are final** (not deleted, not voided, not a combo's part line, no cost row yet):

1. lines on a **paid bill** of the store's recent shifts (shift → paid bill → bill item → order item), or
2. lines of a **delivered online order** whose money is in no shift, also when it was **refunded** since (only a
   delivered order can be): the food was served, whichever of the refund and the sweep came first. The profit report
   leaves a refunded online order out, its revenue and its cost alike.

**Sale instant** (the recipe version and prices in force then): the line's `created_at`. For an order taken offline
it is the till's `offline_created_at`, when that lies within 48 h before the line reached the server, and only for
lines created **within 10 s of the order** (they came with the sync). A line added to the order later is costed at its
own creation time.

**Windows and schedule** (`routes/console.php`):

| Run | Looks back |
|---|---|
| `costing:sweep`, every 5 minutes | paid bills: shifts with a business day within 72 h (plus one day of slack) or still open; online: orders placed within 168 h |
| `costing:sweep --catch-up`, daily at 04:17 Asia/Tashkent | 35 days: after a queue outage, a bill paid late in an old shift, an order delivered more than a week after it was placed |

**Price of an ingredient:** the later of the branch's moving average from the stock ledger (`posted_at <=` the sale
instant) and the journal row (`effective_from <=` the instant); a tie goes to the average. A branch without stock-in
has no average, so its figures are the journal's. `cost_source` records the result: `ledger_average` (every priced
ingredient from an average), `recipe_price` (none), `mixed` ([STOCK.md](STOCK.md) §5).

A row is never recomputed: a later recipe, price or refund does not change it, and a line sold before its dish had a
recipe stays `no_recipe`. Figures that do not fit the columns are written as `partial` **without figures** and logged;
a refused batch is retried row by row, so one bad line never stops the store.

**Command** `costing:sweep [--store=ID] [--from=YYYY-MM-DD] [--catch-up] [--sync]`:

- `--from` is a repair: it looks back to that day instead of the windows. `--sync` costs in this process and prints
  the counts; without it the job is queued.
- The job is unique per **store and window** (`uniqueId` = store id, or store id and `from`), so a repair is queued
  although the scheduled job waits. The command says how many stores were already waiting. The lock lasts at most an
  hour. The job is tried once; a windowed run repeats up to 5 rounds.
- Safe to repeat: a line with a row is never touched.

## 4. Profit report

`GET /api/v1/owner/reports/profit?from=&to=&branch_id=&group_by=dish|category|day&basis=recorded|current`, at most
93 business days.

**Revenue** is the lines on the **paid bills** of the shifts whose business day is in the period (quantity and amount
as billed), plus **delivered online orders** that did not pass the till, by the business day they were placed. Lines
voided after payment are out.

**Coverage.** Only `costed` lines have a cost. `profit = costed_revenue - cost`; food cost % and margin % are of
costed revenue; `coverage_percent = costed_revenue / revenue`. Uncovered revenue is shown apart, never mixed into the
profit, and split into:

- `no_recipe`: the row says so; or there is no row and no run will write one (older than the **35-day** catch-up
  window, deleted line, or a store without any recipe);
- `price_missing`: `partial` rows;
- `pending`: no row yet, and a sweep will still take it (an open shift or a business day within 35 days; online:
  placed within 35 days).

Nothing is costed backwards.

**Discounts** are not spread over dishes: a row's profit is before discount. Totals give `discount` (all),
`costed_discount` (the part on covered lines: the bill items' own discount; an online order's by the share of its
covered lines) and `profit_after_discount = profit - costed_discount`.

**`totals.cost_sources`** splits the recorded cost by `cost_source` (`ledger_average`, `mixed`, `recipe_price`: each
with `cost` and `share` in percent). The formulas are unchanged.

**`basis=current`** is an estimate (`estimate: true`): quantity sold x the variant's unit cost by today's recipe and
prices. It is the only figure for sales made before the recipes. Limits: modifiers are not counted, and combos and
daily sets are not covered.

**Not included:** refunds (a paid bill stays a sale; the food was served), channel commission, wages, rent and other
costs, and bill charges that are not lines (service charge, room and place fees, packaging, banquet packages).

**How it is read (wave S, speed).** The report is computed from the sale rows on every request: there is no summary
table and no cache, so a late posting, a line voided after payment, a cost row written by a later sweep or by a
`costing:sweep --from` repair, and today's sales are in the next answer without any invalidation. What changed is the
shape of the queries; the figures did not move (`ProfitReportSameNumbersTest` holds the answers of the old code for a
mixed data set):

- **Online part.** "No paid or refunded payment on a shift" (`DayReport::paidOnAShift`, also used by the day report,
  the hourly sales and the workbook) names the store on `payments` and is served by the partial index
  `payments_shift_store_order_index (store_id, order_id) WHERE shift_id IS NOT NULL AND status IN ('paid', 'refunded')`:
  it reads this store's till payments from the index instead of every store's payments. The order's live lines are
  read per order (`LATERAL`, the index on `order_items (order_id)`), with the sum the discount is shared among in the
  same pass.
- **Rows by day** (recorded cost) are added up in the database: PHP gets one row per shift and one per online day
  instead of one per dish and shift (10 000 for a month). The cost stays rounded per dish and shift, as before: only a
  line billed in part has a share that is not whole tiyin, so only those lines keep their dish in the grouping
  (`round(whole + parts) = whole + round(parts)`). A negative billed quantity (no code writes one) would break that
  equation; such a period is added up per dish and shift, the old way. The estimate (`basis=current`) by day still
  reads per dish: it needs the variants.
- A daily summary table or a cache of closed days was **not** built: a closed day is not final (a bill paid late in an
  old shift, a void after payment, a late or repeated sweep), and nothing cheaper than the report's own joins tells
  that a day changed. Measured figures: [scale/RESULTS_A.md](scale/RESULTS_A.md) §6 (before) and the wave S report.

## 5. Accountant's workbook

`GET /api/v1/owner/reports/accounting-export`: the sheet "Sotuv" gets **`Tannarx`, `Foyda`, `Tannarx ulushi (%)`** only when
the requester is an owner or manager holding `costs.view` or `costs.manage` **and** the store has a recipe; otherwise
the file is as before. They come from the recorded cost of `costed` lines: empty when a row has none, and for a partly
covered row they describe the costed part. They are before discount. One line in "Ma'lumot → Cheklovlar" says so.

## 6. Telegram profit message

A separate message after the nightly owner report ([H_DESIGN.md](H_DESIGN.md)), built by `Reports\DailyProfitNote`.

- **Off by default** (`owner_report_settings.include_profit`). Switching it on needs a cost permission
  (403 `costs_permission_required`).
- Goes **only to private chats**, never to the store's group, whatever `recipients` says: to the owners and
  (owner's decision 23.12.2026) to the **managers who hold `costs.view` or `costs.manage`** — not blocked, with a linked
  Telegram account. A manager whose grant is taken away stops getting it. No other role ever gets it, whatever it was
  granted. The daily report itself still goes to no manager.
- A manager **not tied to a branch** gets the owners' message. A manager **tied to a branch** gets that branch's
  figures only (the branch is named), as `/owner/reports/profit` shows them their own branch only; nothing when the
  report's branches (`branch_ids`) leave their branch out or the branch had no sales.
- The store is swept first, then the recorded profit of the business day is read for the report's branches.
- It gives the profit **after discount** (`profit_after_discount`, the number of the profit report and of the "Kechagi kun"
  page) and food cost %. When not every dish sold has a cost it is called "Taxminiy foyda", with one line on the share of the
  sales it is of. When the day is finished and there is a day to compare it with, also how much more or less that is than on
  the same weekday before, and why (section 6a). With **coverage under 50 %** (`reports.daily.profit_min_coverage_percent`)
  it gives **no profit figure**, only says that coverage is low.
- The reasons and the sweep get `reports.daily.reasons_seconds` (20) in all (`App\Support\TimeBudget`): the messages go out
  without what is not ready by then.
- No message for a store without recipes or a day without sales. A failure never holds up the report.

## 6a. "Kechagi kun": why a day earned more or less

`GET /owner/reports/day-story`, the panel's `/reports/yesterday` and the nightly messages. Code: `Pos\Reports\DayStory`.

- **The rule:** a reason is said only for the part of the money that the numbers beside it explain. The rest goes to another
  reason that is true, or to `other`. `DifferenceTest` checks it on random days, for every kind.
- **The figure** is `profit_after_discount` of the day; for who may not see costs, or when one of the two days is under the
  coverage minimum, the dishes' takings after discount (mode `revenue`, no trace of costs).
- **The invariant:** the same sales, prices, discounts and purchase prices on both days are the same day: difference 0, no
  reason, whatever was typed into recipes, cards, holidays or settings in between (`DayStoryCostDataTest`).
- **The same cards on both days** (`CostCards`). A dish whose recipe was written, corrected or removed in between, or whose
  recorded cost is not what the book gives for that moment (a setting without a history: `batch_consumption`), is compared
  with nothing; so are the additions of a dish when one of them got another recipe. When what is left out would move the
  difference, `compared_value` and `base_value` are without it. The rest must be at least the coverage minimum of both days'
  sales, and the takings of what is left out may differ by 5 % of the base day's takings at most; else
  mode `revenue`.
- **Refunds** are not taken off the figure (as in the profit report); `refunded` says how much was given back on the day.
- **The day compared with:** the same weekday 1 to 4 weeks before; not a holiday of every branch that sold
  (`BusinessCalendar::holidays`), not one with an
  open shift, not one under 30 % of the median of these days.
- **The sales** are `ProfitReport`'s own lines (`billedLines`, `onlineLines`), grouped by branch, channel and dish variant (`DaySales`).
- **The sum** (`Difference`, pure, exact fractions, property-tested). For each cell, with `q` the quantity of the day (A) and of
  the compared day (B): quantity `(qA − qB) × B's profit per unit`, price `qA × (price A − price B)`, cost
  `−qA × (cost A − cost B)`, all without the additions. A dish whose profit per unit has another sign on day A than on day B
  (it lost and earns now, or the other way): quantity `(qA − qB) × A's profit per unit`, price and cost on `qB`, so that
  more of a dish that earns now is no loss and more of one that loses is no earning. Additions (less their own cost) and discounts as a whole. They add up
  to the whole difference.
- **Which reason gets a quantity effect:** a branch that sold on one of the days only, with all its money; dishes sold below
  their cost on the day (not sold then: on day B; the change of their number × the loss of each; told before the rest, and never in the orders or the average bill);
  dishes that went off sale, up to what the other day sold after that hour; then the largest of "one dish" (up to its count × its dearest unit),
  "more orders in one channel" (orders × an order of day B) and "a larger average bill" (orders × the change of the average).
- **What proves a reason:** off sale — `stop_list_history` (kept 400 days) or the last pot's end, at least an hour before the
  branch's last sale; it "ran out" when the stop has no reason (the buttons say "Tugadi") or one that says so, else it was
  "taken off sale"; menu price — `menu_price_history` (till channels only), the step × what was sold since; ingredient price —
  the ledger's `sale` rows, when they add up to the recorded cost of the dish on both days. Anything else is in `other`.
- Known limit: when every dish was sold a little less in the same number of orders, "a smaller average bill" is all that is said.

## 7. Permissions

| Permission | Allows |
|---|---|
| `costs.view` | read costs, the menu table, what-if, recipes, the profit report |
| `costs.manage` | the above, and write ingredients, prices and recipes |

- The owner has both. A **manager** only when the owner grants it. **No other role**: granting `costs.*` to one is
  refused (422), and the routes, the profit report and the workbook columns also check `role:owner,manager`.
- **Writes are store-wide only:** a manager bound to one branch gets 403 `store_wide_only` on every costing write and
  may read. In the profit report they see their own branch only.
- Web panel and Mini App only: a till's PIN session gets 403. No cost field is in any POS, waiter, kitchen, catalog,
  stop-list or customer response.

## 8. Tenancy

- `order_item_costs` and `ingredient_prices` are under the tenant **RLS** policy (`TenantRls::TABLES`). The sweeper
  writes from the queue or console with the store named in code.
- `ingredients`, `recipes` and `recipe_lines` are **store settings**, not under RLS: guarded by the `BelongsToStore`
  scope and the cross-tenant route suite (`TenantRlsInventoryTest::NOT_UNDER_RLS`).

## 9. Known limits and deferred work

- **Late sweep (S5).** Only recipes and prices are versioned. A variant's `batch_consumption`, unit and dish, and an
  ingredient's kind and base unit, are read as they are when the sweep runs. A late run, catch-up or `--from` repair
  after such a change may write a different figure than an on-time run.
- **Same-second ties.** Instants have one-second resolution: a price or version starting in the second of the sale
  counts for it; of two prices in one second the later row wins.
- **Offline lines added in a later sync** have no time of their own and are costed at that sync's time.
- The workbook's "Sotuv" sheet, unlike the profit report, does not filter out lines voided after their bill was paid.
- A price **typed by hand** after a branch's last priced stock-in beats that branch's average and prices its sales
  until its next stock-in. A journal row written by a receipt (any branch's, or put back by a void) never does: it
  prices only branches without an average, the menu table and what-if ([STOCK.md](STOCK.md) §5).
- An unpriced first stock-in sets no average for the cost book: those sales stay `recipe_price`.
- A line whose stock movements the database refuses for an integrity reason gets its cost row alone, with an error in
  the log ([STOCK.md](STOCK.md) §4).
- `totals.cost_sources`: the three parts are rounded alike and the largest takes the remainder.
- **Done in A2** ([STOCK.md](STOCK.md), with its own limits): stock and movements, costs from the ledger average, and
  the database-level guarantee that a recipe's store is its target's store.
- **Done in A3** ([STOCK.md](STOCK.md) §7–§12): counts and variance, write-offs and cooked voids as waste, and the
  list of dishes sold without a recipe. None of them writes `order_item_costs`, so no profit figure changed.
- **Still deferred:** real qozon output instead of the planned yield; one source for the osh norms and recipes.
