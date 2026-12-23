# Stock ledger (ombor daftari, wave A2)

What each branch has in its store room of every raw ingredient: stock comes in by **kirim** (stock-in) and leaves by
itself when a sale is final or a qozon is filled. It builds on costing ([COSTING.md](COSTING.md)): the same
ingredients, recipes and price journal. On every plan and in every format: no module, no plan gate. **Nothing on the
sale, payment, close, receipt or sync path reads or writes the ledger**, and a balance never blocks anything. Paths are
under `backend/` unless said otherwise. The owner's guide (Uzbek) is [guides/ombor.md](guides/ombor.md); request and
response shapes are in the OpenAPI spec (`/owner/stock/*`).

Code: `app/Domain/Pos/Stock/` (ledger, average, consumption, stock-in, views, `Sweep/`), `routes/api_stock.php`,
`app/Http/Controllers/Api/V1/Management/Stock/`. Quantities and money are decimal strings (brick/math), never floats:
quantities in the ingredient's **base unit** with 6 decimals (screens show 3), unit costs and averages with 4, sums
with 2.

## 1. Data model

| Table | What it holds |
|---|---|
| `stock_movements` | the ledger, **append-only**, one row per ingredient and event: `kind`, signed `quantity`, `unit_cost`, `amount` (`in` only), `quantity_after`, `avg_cost_after`, source (`source_type`, `source_id`, `seq`, `source_quantity`), `occurred_at`, `posted_at`, `created_by`, `note` |
| `ingredient_stocks` | balance and moving average per branch and ingredient (`quantity` **may be negative**, `avg_cost`, `last_in_at`, `last_movement_id`); rebuildable from the ledger |
| `stock_receipts` | header of one stock-in: `uuid`, branch, `cash_movement_id`, `total_amount`, `note`, `idempotency_key`, `received_at`, who, and the void columns. Its lines are its `in` movements |

- `StockLedger` is the only writer of `stock_movements` and `ingredient_stocks` (`stock:rebuild` rewrites the second
  from the first). `post()` writes one multi-row insert and one upsert of the touched balances.
- **One writer per store:** every posting runs in `StockLedger::locked()`, a transaction holding
  `pg_advisory_xact_lock` of the store (transaction-scoped, safe behind PgBouncer). The sweeper waits; a stock-in or
  void waits 3 seconds and then answers 409 `stock_busy`.
- **Idempotency:** `UNIQUE (source_type, source_id, kind, ingredient_id, seq)`. A second posting of one event raises
  23505 and the whole transaction rolls back.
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
| `adjust`, `waste` | | | reserved for A3; nothing writes them |

## 3. Moving average

Kept per branch and ingredient, pure math in `AverageCost`. Before the event: quantity Q, average A (may be unknown).
The average changes only on `in` rows.

| Event | New quantity | New average |
|---|---|---|
| stock-in of q for amount a (p = a / q), Q > 0 and A known | Q + q | (Q·A + a) / (Q + q) |
| stock-in, Q ≤ 0 or A unknown | Q + q | p: the receipt covers what was oversold, what is left is worth p |
| stock-in without an amount (opening balance, a gift) | Q + q | A; if unknown, the journal price; if there is none, unknown |
| sale or qozon of x | Q − x | A |
| return of x | Q + x | A |
| void of a receipt line (q, a) | Q − q | (Q·A − a) / (Q − q) when Q − q > 0 and the result > 0; otherwise the **restored** average (below) |

- **Void with nothing left.** When the formula cannot apply (nothing is left, or what is left would be worth nothing),
  the voided line's own price must not stay the average. The average goes back to the last `avg_cost_after` of that
  branch and ingredient that this receipt did not set; without one, to the journal price (the void puts the earlier
  journal price back first); without that, it stays. The figure is written as the reversal row's `avg_cost_after`,
  and `stock:rebuild` reads it from there for exactly this case, so the replay stays exact.
- **`avg_cost_after`** is written only on `in` rows that carry an amount. An unpriced stock-in that adopted the
  journal price values the balance (`ingredient_stocks.avg_cost`, used for weighting the next receipt) but writes no
  `avg_cost_after`: that figure is the journal's, not a purchase.

- **Negative stock** is allowed everywhere. What was sold while Q ≤ 0 keeps the cost it was written with: nothing is
  costed backwards.
- The average is kept in **posting order**. A stock-in is stamped with the server's time; there is no backdating.

## 4. Deduction in the cost sweep

There is no second sweeper. `Costing\Sweep\CostSweeper` ([COSTING.md](COSTING.md) §3) writes a line's
`order_item_costs` row and its `sale` movements **in one transaction** under the store's ledger lock: **"has a cost
row" is "was deducted"**. So the line set, the windows (72 h / 168 h, nightly 35 days), the sale instant and
`costing:sweep --from` are the sweeper's own. Each run does three passes: qozons, lines, returns. A failed qozon or
return pass is logged and never stops the costing. Stores without any recipe are not swept at all, so nothing is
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
rows, once. A line that was sent stays deducted, and so does a line without a `fire_mode` (an online order's line is
in the kitchen from the start). The candidate reads of the qozon and return passes run under the sweeper's
`statement_timeout`, like the lines'.
A line voided before payment was never deducted. Refunds move nothing: the food was served.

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
- Audit: `stock.received`, `stock.receipt_voided` (and `ingredient.price_changed`).

## 7. Permissions

| Permission | Allows |
|---|---|
| `stock.view` | balances, movements and receipts of one's branch, quantities only |
| `stock.manage` | the above, plus stock-in, void and the bozorlik expenses list |

- Owner and manager hold both by default; the owner may grant either to **any** staff role.
- **So'm figures** (average, unit cost, amount, value, totals) need the owner or a manager role **and** `costs.view` or
  `costs.manage`. Otherwise the keys are absent from the answer. A cook with `stock.manage` types a sum and gets
  quantities back.
- Always one branch. A branch-bound person works in their own (another: 403); another store's records: 404.
- Web panel and Mini App sign-in only; a till's PIN session or terminal token is refused. The screens are in the
  partner panel; the Mini App and the Flutter apps have none.

## 8. Rebuild

`php artisan stock:rebuild --store=ID [--check]` replays the store's ledger in id order under the store lock and
rewrites the rows of `ingredient_stocks` that differ. `--check` writes nothing and exits 1 when a row differs. The
ledger is never changed.

## 9. Known limits and deferred work

- **Habit, not code.** Without regular stock-in the balances go deeply negative. A3's count correction
  (`adjust`) is the fix; A2 has no way to lower a balance except voiding a receipt.
- **Lag:** stock leaves at payment (plus up to five minutes), so an open tab is not deducted yet.
- Food cooked and voided before payment is not deducted (waste, A3). `restock: true` on an already sent line is not
  seen.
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
- **Later:** A3 (low-stock alerts, count correction, waste), B-stages ([INVENTORY_ANALYSIS.md](INVENTORY_ANALYSIS.md)
  §7).
