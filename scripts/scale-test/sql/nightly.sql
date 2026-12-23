-- The night's owner reports made due (load.mjs `nightly`):  psql -d scale_big -v profit=1 -f nightly.sql
-- Every generated store's owner gets a Telegram chat id (the report goes to the owners' private chats; the kit's
-- reports worker answers api.telegram.org itself, php/rt/reports-worker.php) and a settings row that is due now for
-- yesterday's 23:30 Tashkent (business day = the last generated day): the default settings (stock message on), and
-- with profit=1 the profit message switched on for the stores that have recipes (it is off by default: the
-- worst case, every such store sweeps and reads its profit). Runs of an earlier nightly phase are removed, so the phase
-- can be repeated. Prints the number of stores made due.
\set ON_ERROR_STOP 1
BEGIN;
UPDATE users u SET telegram_id = (700000000 + u.id)::text FROM scale_stores s WHERE u.id = s.owner_id AND u.telegram_id IS NULL;
DELETE FROM owner_report_runs r USING scale_stores s WHERE r.store_id = s.store_id;
INSERT INTO owner_report_settings (store_id, enabled, send_time, recipients, per_branch, next_due_at, include_profit, include_low_stock, created_at, updated_at)
SELECT s.store_id, true, '23:30', 'owners', false, (current_date - 1) + time '18:30', (:profit = 1 AND s.stock_mode IS NOT NULL), true, now(), now() FROM scale_stores s
ON CONFLICT (store_id) DO UPDATE SET enabled = true, send_time = '23:30', recipients = 'owners', next_due_at = EXCLUDED.next_due_at, include_profit = EXCLUDED.include_profit,
       include_low_stock = true, last_error = NULL;
COMMIT;
\pset tuples_only on
\pset format unaligned
SELECT count(*) FROM owner_report_settings o JOIN scale_stores s USING (store_id) WHERE o.next_due_at <= now();
