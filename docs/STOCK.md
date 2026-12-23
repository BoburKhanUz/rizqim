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
- **Triggers:** `UPDATE` and `DELETE` on `stock_movements` are refused (SQLSTATE 23001). A `BEFORE INSERT` trigger on
  each of the three tables refuses a row whose branch, ingredient or cash movement is another store's (23514).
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
| void of a receipt line (q, a) | Q − q | (Q·A − a) / (Q − q) when Q − q > 0 and the result > 0; otherwise A |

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
without cost figures; a line refused even then is logged and left.

**Qozon (`batch_open`).** A qozon's ingredients leave when it is filled, not per portion. The sweep **reconciles to the
batch's total**: for batches that are open, or started within the lookback, whose `menu_batches.quantity_produced` is
above what the ledger already holds, it posts `(produced − posted) × unit recipe in force at started_at` (the
variant's recipe, else dish recipe ÷ yield). So a top-up posts only the difference. Write-offs and closing move
nothing. A batch with no recipe at its start posts nothing.

**Returns.** A line that was deducted, then voided with `sent_at IS NULL` (it never reached the kitchen), and is on a
paid bill of the swept shifts, gets the exact negation of its `sale` rows, once. A line that was sent stays deducted.
A line voided before payment was never deducted. Refunds move nothing: the food was served.

**Offline and online.** Till and sync code are unchanged. Offline lines are posted by the next sweep after they arrive:
`occurred_at` is the sale instant (the till's clock within 48 h), `posted_at` is now. A delivered online order is
deducted by the same rules at its branch.

## 5. Where a line's cost comes from

`CostHistory::at($instant, $branchId)` prices a raw ingredient at the **later** of

1. the branch's last `avg_cost_after` with `posted_at <= instant`, and
2. the price journal row with `effective_from <= instant`.

A tie goes to the average (a receipt writes both in one second). Without an average the journal price is used, so a
store that never enters stock-in keeps its A1 figures. A journal row newer than the average wins until the next
receipt. That includes a price typed by hand, and the price a receipt of **another branch** wrote (the journal is per
store).

`order_item_costs.cost_source`: `ledger_average` (every priced ingredient came from an average), `recipe_price` (none
did) or `mixed`. Rows written before A2 are `recipe_price` and are not recomputed. The profit report's
`totals.cost_sources` gives the `cost` and `share` of each; no formula changed. With `basis=current` everything is
`recipe_price`; the menu table and what-if use the journal price. The panel shows the `ledger_average` share as
"Haqiqiy xarid narxida".

## 6. Stock-in (kirim)

`POST /api/v1/owner/stock/receipts`: `branch_id`, `lines[]` (`ingredient_id`, `quantity`, `unit` g / kg / ml / l /
piece, optional `amount`), optional `note`, `cash_movement_uuid`, `confirm`.

- `amount` is what was **paid for the line**, not a unit price. Empty: an opening balance or a gift. A typed 0 is
  refused.
- Only active raw ingredients with a base unit. At most 50 lines, 100 000 base units per line.
- A priced line also writes `ingredient_prices` with `source = receipt` (an unchanged price writes nothing).
- **Idempotency:** `Idempotency-Key` header or `idempotency_key` in the body; without one 428. The same key answers the
  first receipt (200, `replayed`) and writes nothing; a key of another branch's receipt: 409
  `idempotency_key_reused`.
- **`price_jump`** (422 until `confirm: true`): a unit price more than 3× or less than ⅓ of the known one. For a caller
  who may see costs, "known" is the ingredient's current journal price. For anyone else it is only the last price that
  person entered in this branch, so the owner's price cannot be probed. A form check, never a sale check.
- **Bozorlik link:** `GET /owner/stock/purchases` lists the shifts' `purchase` cash movements (`bazaar`, `meat`,
  `bread`, `other`; not `supplies`) with what was already received. Several receipts may share one expense; their sum
  may be below or above it. The cash movement is never changed. `meat` and `bread` preselect the ingredient last
  received under such an expense.
- **Void** (`POST /owner/stock/receipts/{uuid}/void` with a `reason`): posts the reversal of every line and marks the
  header; the balance may go below zero. Where an ingredient's current price is still the one this receipt wrote, the
  price before it is put back (a new journal row); a price changed since, or an ingredient with no earlier price, is
  left alone. Repeating a void writes nothing (`already`). Sales already costed are unchanged.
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
- A line whose movements the database always refuses stays without a cost row ("pending" in the report) until it
  leaves the 35-day window.
- The average is in posting order: a stock-in entered while sales are still unposted computes it on a quantity that
  lacks them.
- An unpriced first receipt that adopts the journal price counts as `ledger_average` afterwards.
- A cook granted `stock.manage` knows what they typed, can void any receipt of their branch, and changes the store's
  price journal through a priced line. It is audited; the owner chooses who gets the grant.
- The ledger is not partitioned. Its queries and the sweep have **not been measured** on the M4 large data set.
- **Later:** A3 (low-stock alerts, count correction, waste), B-stages ([INVENTORY_ANALYSIS.md](INVENTORY_ANALYSIS.md)
  §7).
