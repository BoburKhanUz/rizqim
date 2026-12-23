-- RIZQIM scale test: data generator (append mode).
--   psql -d scale_big -v g1=1 -v g2=1 -v days=30 -f gen.sql
-- Generates store groups g1..g2. One group = 20 market-only stores + 1 POS-only + 2 hybrid (the assumed 20:3 mix),
-- with `days` business days of history ending yesterday, FK-correct, using row shapes copied from ONE real POS order
-- and ONE real Mini App order made through the API on the seeded template (store 1, see templates.sql).
-- Requires: migrate + PosStackSeeder + templates.sql already run on this database.
\set ON_ERROR_STOP 1
BEGIN;
SET LOCAL synchronous_commit = off;
SET maintenance_work_mem = '256MB';
SET work_mem = '64MB';
SELECT setseed(0.42 + :g1 / 1000.0);
SELECT set_config('scale.g1', :'g1', false), set_config('scale.g2', :'g2', false);

CREATE TABLE IF NOT EXISTS scale_stores (
  store_id bigint PRIMARY KEY, branch_id bigint, kind text, grp int, rnk int,
  pos_per_day int, mkt_per_day int, lat numeric, lng numeric,
  owner_id bigint, manager_id bigint, cook_id bigint, cashier_ids bigint[], till_ids bigint[], kds_id bigint, display_id bigint,
  variant_ids bigint[], variant_uuids uuid[], hall_id bigint, table_ids bigint[], station_ids bigint[], staff_count int);
CREATE TABLE IF NOT EXISTS scale_customers (user_id bigint PRIMARY KEY, grp int);

-- Global categories shared by all generated menus (categories have no store_id in this schema)
INSERT INTO categories (uuid, name, slug, is_active, sort_order, created_at, updated_at)
SELECT gen_random_uuid(), 'Scale '||c, 'scale-cat-'||c, true, c, now(), now() FROM generate_series(1,12) c
ON CONFLICT DO NOTHING;

-- ---------------------------------------------------------------- tenants
DO $$
DECLARE
  g int; k int; kind text; sid bigint; bid bigint; uid bigint; n_prod int; n_till int; ppd int; mpd int;
  cats bigint[] := ARRAY(SELECT id FROM categories WHERE slug LIKE 'scale-cat-%' ORDER BY id);
  st bigint[]; tills bigint[]; cashiers bigint[]; hall bigint; tabs bigint[]; v_ids bigint[]; v_uuids uuid[];
  owner bigint; mgr bigint; cook bigint; kds bigint; disp bigint; lat numeric; lng numeric; nstaff int;
  g1 int := current_setting('scale.g1')::int; g2 int := current_setting('scale.g2')::int;
BEGIN
 FOR g IN g1..g2 LOOP
  FOR k IN 1..23 LOOP
   kind := CASE WHEN k <= 20 THEN 'market' WHEN k = 21 THEN 'pos' ELSE 'hybrid' END;
   ppd := CASE k WHEN 21 THEN 150 WHEN 22 THEN 180 WHEN 23 THEN 120 ELSE 0 END;
   ppd := round(ppd * (0.85 + random()*0.3));
   mpd := CASE WHEN k <= 20 THEN 10 + round(20 / sqrt(k)) WHEN k = 22 THEN 25 WHEN k = 23 THEN 15 ELSE 0 END;
   lat := 41.22 + random()*0.18; lng := 69.13 + random()*0.27;
   INSERT INTO stores (uuid, name, slug, is_active, timezone, currency, language, theme_color, payment_settings, commission_rate,
       is_open, open_time, close_time, min_order_amount, status, payment_account_type, settlement_type, accept_cash,
       credit_limit, min_payout_reserve, tin, tax_regime, fiscal_settings, created_at, updated_at)
   SELECT gen_random_uuid(), 'Scale '||kind||' g'||g||'-'||k, 'scale-'||g||'-'||k, true, timezone, currency, language, theme_color,
       payment_settings, commission_rate, true, '00:00:00', '00:00:00', 0, 'active', payment_account_type, settlement_type, true,
       credit_limit, min_payout_reserve, (400000000 + g*100 + k)::text, 'vat',
       CASE WHEN kind = 'market' THEN NULL ELSE jsonb_build_object('enabled', true, 'driver', 'sandbox') END, now() - interval '120 days', now()
   FROM stores WHERE id = 1 RETURNING id INTO sid;
   INSERT INTO branches (store_id, name, latitude, longitude, radius_km, is_active, status, business_day_starts_at, created_at, updated_at)
   VALUES (sid, 'Filial '||g||'-'||k, lat, lng, 8, true, 'active', '05:00:00', now(), now()) RETURNING id INTO bid;
   -- staff (password/pin hashes copied from the seeded cashier; tokens are minted later, PINs are not used)
   INSERT INTO users (uuid, store_id, branch_id, name, password, phone, role, created_at, updated_at)
   VALUES (gen_random_uuid(), sid, NULL, 'Owner '||sid, (SELECT password FROM users WHERE id=3), '+99870'||lpad(sid::text,7,'0'), 'owner', now(), now()) RETURNING id INTO owner;
   INSERT INTO users (uuid, store_id, branch_id, name, password, phone, role, created_at, updated_at)
   VALUES (gen_random_uuid(), sid, bid, 'Manager '||sid, (SELECT password FROM users WHERE id=3), '+99871'||lpad(sid::text,7,'0'), 'manager', now(), now()) RETURNING id INTO mgr;
   n_prod := CASE WHEN kind = 'market' THEN 30 + floor(random()*30) ELSE 60 + floor(random()*60) END;
   INSERT INTO products (uuid, store_id, category_id, name, slug, status, type, kind, mxik_code, batch_tracked, quick_add, created_at, updated_at)
   SELECT gen_random_uuid(), sid, cats[1 + (p % 12)], 'Taom '||p, 'scale-'||sid||'-'||p, 'active', 'physical', 'dish',
          '1020200100'||lpad((p%9999)::text,7,'0'), false, false, now(), now()
   FROM generate_series(1, n_prod) p;
   INSERT INTO product_variants (uuid, product_id, name, price, stock, is_active, unit, created_at, updated_at)
   SELECT gen_random_uuid(), p.id, 'Porsiya', (5 + floor(random()*60)) * 1000, 100000, true, 'piece', now(), now()
   FROM products p WHERE p.store_id = sid;
   SELECT array_agg(v.id ORDER BY v.id), array_agg(v.uuid ORDER BY v.id) INTO v_ids, v_uuids
   FROM product_variants v JOIN products p ON p.id = v.product_id WHERE p.store_id = sid;
   cashiers := NULL; tills := NULL; cook := NULL; kds := NULL; disp := NULL; hall := NULL; tabs := NULL; st := NULL; nstaff := 2;
   IF kind <> 'market' THEN
     n_till := CASE WHEN ppd > 165 THEN 4 WHEN ppd > 135 THEN 3 ELSE 2 END;
     INSERT INTO users (uuid, store_id, branch_id, name, password, phone, role, staff_code, created_at, updated_at)
     SELECT gen_random_uuid(), sid, bid, 'Kassir '||sid||'-'||t, (SELECT password FROM users WHERE id=3), '+9987'||(2+t)||lpad(sid::text,7,'0'), 'cashier', (1000+t)::text, now(), now()
     FROM generate_series(1, n_till) t;
     SELECT array_agg(id ORDER BY id) INTO cashiers FROM users WHERE store_id = sid AND role = 'cashier';
     INSERT INTO users (uuid, store_id, branch_id, name, password, phone, role, staff_code, created_at, updated_at)
     VALUES (gen_random_uuid(), sid, bid, 'Oshpaz '||sid, (SELECT password FROM users WHERE id=3), '+99879'||lpad(sid::text,7,'0'), 'cook', '2000', now(), now()) RETURNING id INTO cook;
     INSERT INTO users (uuid, store_id, branch_id, name, password, phone, role, staff_code, created_at, updated_at)
     SELECT gen_random_uuid(), sid, bid, 'Ofitsiant '||sid||'-'||w, (SELECT password FROM users WHERE id=3), '+9988'||w||lpad(sid::text,7,'0'), 'waiter', (3000+w)::text, now(), now()
     FROM generate_series(1, 2) w;
     nstaff := 2 + n_till + 3;
     INSERT INTO devices (uuid, store_id, branch_id, type, name, platform, paired_by, sync_prefix, sync_last_seq, sync_pending_ops, smart_kassa, created_at, updated_at)
     SELECT gen_random_uuid(), sid, bid, 'pos', 'Kassa '||t, 'android', owner, 'K'||t, 0, 0, false, now(), now() FROM generate_series(1, n_till) t;
     SELECT array_agg(id ORDER BY id) INTO tills FROM devices WHERE store_id = sid AND type = 'pos';
     INSERT INTO devices (uuid, store_id, branch_id, type, name, platform, paired_by, sync_last_seq, sync_pending_ops, smart_kassa, created_at, updated_at)
     VALUES (gen_random_uuid(), sid, bid, 'kds', 'Oshxona', 'android', owner, 0, 0, false, now(), now()) RETURNING id INTO kds;
     INSERT INTO devices (uuid, store_id, branch_id, type, name, platform, paired_by, sync_last_seq, sync_pending_ops, smart_kassa, display_for_device_id, created_at, updated_at)
     VALUES (gen_random_uuid(), sid, bid, 'display', 'Ekran', 'android', owner, 0, 0, false, tills[1], now(), now()) RETURNING id INTO disp;
     INSERT INTO kitchen_stations (store_id, branch_id, name, kind, sort_order, is_active, show_on_kds, created_at, updated_at)
     VALUES (sid, bid, 'Issiq', 'kitchen', 1, true, true, now(), now()), (sid, bid, 'Sovuq', 'salad_bar', 2, true, true, now(), now());
     SELECT array_agg(id ORDER BY id) INTO st FROM kitchen_stations WHERE branch_id = bid;
     INSERT INTO kitchen_station_routes (store_id, branch_id, station_id, category_id, created_at, updated_at)
     SELECT sid, bid, st[1 + (c % 2)], cats[c], now(), now() FROM generate_series(1, 12) c;
     INSERT INTO halls (store_id, branch_id, name, sort_order, is_active, created_at, updated_at) VALUES (sid, bid, 'Zal', 1, true, now(), now()) RETURNING id INTO hall;
     INSERT INTO dining_tables (store_id, branch_id, hall_id, name, kind, seats, sort_order, is_active, created_at, updated_at)
     SELECT sid, bid, hall, 'Stol '||t, 'table', 4, t, true, now(), now() FROM generate_series(1, 15) t;
     SELECT array_agg(id ORDER BY id) INTO tabs FROM dining_tables WHERE branch_id = bid;
   END IF;
   INSERT INTO scale_stores VALUES (sid, bid, kind, g, k, ppd, mpd, lat, lng, owner, mgr, cook, cashiers, tills, kds, disp, v_ids, v_uuids, hall, tabs, st, nstaff);
  END LOOP;
  -- customers of the marketplace: 1 500 per group
  WITH c AS (
    INSERT INTO users (uuid, name, password, phone, role, telegram_id, created_at, updated_at)
    SELECT gen_random_uuid(), 'Mijoz '||g||'-'||i, (SELECT password FROM users WHERE id=7), '+99890'||lpad((g*10000+i)::text,7,'0'), 'customer', (800000000 + g*10000 + i)::text, now() - interval '100 days', now()
    FROM generate_series(1, 1500) i RETURNING id)
  INSERT INTO scale_customers SELECT id, g FROM c;
 END LOOP;
END $$;

-- ---------------------------------------------------------------- shifts (one closed shift per till per day)
CREATE TEMP TABLE sh AS
SELECT nextval('pos_shifts_id_seq') AS id, s.store_id, s.branch_id, t.till, t.i AS till_no, d, (current_date - d) AS bdate
FROM scale_stores s CROSS JOIN LATERAL unnest(s.till_ids) WITH ORDINALITY t(till, i) CROSS JOIN generate_series(1, :days) d
WHERE s.grp BETWEEN :g1 AND :g2 AND s.kind <> 'market';
INSERT INTO pos_shifts (id, uuid, store_id, branch_id, device_id, business_date, status, opened_by, opened_at, opening_cash, closed_by, closed_at,
                        expected_cash, counted_cash, difference, z_number, force_closed, summary, created_at, updated_at)
SELECT sh.id, gen_random_uuid(), sh.store_id, sh.branch_id, sh.till, sh.bdate, 'closed', s.cashier_ids[sh.till_no], sh.bdate + time '03:00', 100000,
       s.cashier_ids[sh.till_no], sh.bdate + time '18:00', 1000000, 1000000, 0, sh.id, false,
       '{"orders":120,"cash":"1000000.00","card":"500000.00"}'::json, sh.bdate + time '03:00', sh.bdate + time '18:00'
FROM sh JOIN scale_stores s USING (store_id);

-- ---------------------------------------------------------------- orders plan
-- times are stored in UTC (Tashkent = UTC+5); local hour picked from a lunch/dinner-humped distribution
CREATE TEMP TABLE o AS
SELECT nextval('orders_id_seq') AS id, s.store_id, s.branch_id, s.kind, ch, d, (current_date - d) AS bdate,
       ((current_date - d) + make_interval(hours => (CASE WHEN ch = 'pos'
            THEN (ARRAY[9,10,11,12,12,12,12,13,13,13,13,14,14,15,16,17,18,19,19,19,20,20,21,22])[1 + floor(random()*24)::int]
            ELSE (ARRAY[10,11,12,12,13,13,14,15,16,17,18,19,19,20,20,20,21,21,22,23])[1 + floor(random()*20)::int] END) - 5,
            mins => floor(random()*60)::int, secs => floor(random()*60)::int)) AS created_at,
       CASE WHEN ch = 'pos' THEN 1 + floor(random()*4)::int + floor(random()*4)::int ELSE 1 + floor(random()*3)::int + floor(random()*2)::int END AS n_items,
       random() AS r1, random() AS r2, random() AS r3,
       1 + floor(random() * coalesce(array_length(s.till_ids,1),1))::int AS till_no
FROM scale_stores s
CROSS JOIN LATERAL (VALUES ('pos'), ('mkt')) c(ch)
CROSS JOIN generate_series(1, :days) d
CROSS JOIN LATERAL generate_series(1, round((CASE WHEN ch = 'pos' THEN s.pos_per_day ELSE s.mkt_per_day END) * (0.75 + random()*0.5))::int) k
WHERE s.grp BETWEEN :g1 AND :g2 AND (CASE WHEN ch = 'pos' THEN s.pos_per_day ELSE s.mkt_per_day END) > 0;
ALTER TABLE o ADD PRIMARY KEY (id);
ANALYZE o;

-- items plan
CREATE TEMP TABLE oi AS
SELECT nextval('order_items_id_seq') AS id, o.id AS order_id, o.ch, i AS line_no,
       s.variant_ids[1 + floor(random()*array_length(s.variant_ids,1))::int] AS variant_id,
       CASE WHEN random() < 0.2 THEN 2 ELSE 1 END AS qty, o.created_at, s.station_ids
FROM o JOIN scale_stores s USING (store_id) CROSS JOIN LATERAL generate_series(1, o.n_items) i;
CREATE TEMP TABLE oi2 AS
SELECT oi.*, v.price AS unit_price, p.name AS pname FROM oi JOIN product_variants v ON v.id = oi.variant_id JOIN products p ON p.id = v.product_id;
DROP TABLE oi;
CREATE INDEX ON oi2 (order_id); ANALYZE oi2;
CREATE TEMP TABLE ot AS SELECT order_id, sum(unit_price*qty) AS total FROM oi2 GROUP BY 1;

CREATE TEMP TABLE cust AS SELECT array_agg(user_id ORDER BY user_id) AS a FROM scale_customers;
INSERT INTO orders (id, uuid, short_code, store_id, user_id, status, payment_status, order_type, subtotal, delivery_price, total_price, currency,
    shipping_address, created_at, updated_at, payment_method, commission_amount, branch_id, payment_owner, discount, settlement_attempts, channel,
    service_charge_amount, place_fee_amount, guests_count, hall_id, table_id, device_id, version, room_fee_amount, min_spend_topup_amount,
    shift_id, business_date, queue_number, closed_at, cancel_reason, fiscalized_by, packaging_amount, banquet_amount, synced_at, offline_created_at, external_id)
SELECT o.id, gen_random_uuid(), 'G'||o.id, o.store_id,
       CASE WHEN o.ch = 'pos' THEN s.cashier_ids[o.till_no]
            ELSE (SELECT a[1 + floor(o.r2 * array_length(a, 1))::int] FROM cust) END,
       CASE WHEN o.r1 < 0.05 THEN 'canceled' ELSE 'delivered' END,
       CASE WHEN o.r1 < 0.05 THEN 'pending' ELSE 'paid' END,
       CASE WHEN o.ch = 'pos' THEN (CASE WHEN o.r3 < 0.6 THEN 'dine_in' ELSE 'pickup' END) ELSE (CASE WHEN o.r3 < 0.7 THEN 'delivery' ELSE 'pickup' END) END,
       ot.total, CASE WHEN o.ch = 'mkt' AND o.r3 < 0.7 THEN 10000 ELSE 0 END, ot.total + CASE WHEN o.ch = 'mkt' AND o.r3 < 0.7 THEN 10000 ELSE 0 END, 'UZS',
       CASE WHEN o.ch = 'mkt' THEN jsonb_build_object('address', 'Chilonzor 9-kvartal, 12-uy', 'latitude', s.lat + 0.01, 'longitude', s.lng - 0.01) END,
       o.created_at, o.created_at + interval '35 minutes',
       CASE WHEN o.ch = 'pos' THEN 'cash' WHEN o.r2 < 0.6 THEN 'cash' ELSE 'click' END,
       CASE WHEN o.ch = 'mkt' THEN round(ot.total * 0.10, 2) ELSE 0 END, o.branch_id, 'STORE', 0, 0,
       CASE WHEN o.ch = 'mkt' THEN 'telegram' WHEN o.r3 < 0.6 THEN 'pos_hall' ELSE 'pos_takeaway' END,
       0, 0, CASE WHEN o.ch = 'pos' AND o.r3 < 0.6 THEN 2 END,
       CASE WHEN o.ch = 'pos' AND o.r3 < 0.6 THEN s.hall_id END,
       CASE WHEN o.ch = 'pos' AND o.r3 < 0.6 THEN s.table_ids[1 + (o.id % 15)::int] END,
       CASE WHEN o.ch = 'pos' THEN s.till_ids[o.till_no] END,
       CASE WHEN o.ch = 'pos' THEN 6 ELSE 4 END, 0, 0,
       sh.id, CASE WHEN o.ch = 'pos' THEN o.bdate END,
       CASE WHEN o.ch = 'pos' THEN row_number() OVER (PARTITION BY o.branch_id, o.bdate, o.ch ORDER BY o.created_at) END,
       CASE WHEN o.r1 >= 0.05 THEN o.created_at + interval '35 minutes' END,
       CASE WHEN o.r1 < 0.05 THEN 'customer_request' END,
       CASE WHEN o.ch = 'pos' AND o.r1 >= 0.05 THEN 'pos' END, 0, 0,
       CASE WHEN o.ch = 'pos' AND o.r2 < 0.05 THEN o.created_at + interval '40 minutes' END,
       CASE WHEN o.ch = 'pos' AND o.r2 < 0.05 THEN o.created_at END,
       CASE WHEN o.ch = 'pos' AND o.r2 < 0.05 THEN gen_random_uuid()::text END
FROM o JOIN scale_stores s USING (store_id) JOIN ot ON ot.order_id = o.id
LEFT JOIN sh ON sh.till = s.till_ids[o.till_no] AND sh.d = o.d AND o.ch = 'pos';

INSERT INTO order_items (id, order_id, product_variant_id, product_name, variant_name, quantity, unit_price, total_price, created_at, updated_at,
    unit, modifiers_total, kitchen_status, ready_at, round_no, fire_mode, station_id, sent_at, added_by)
SELECT oi2.id, oi2.order_id, oi2.variant_id, oi2.pname, 'Porsiya', oi2.qty, oi2.unit_price, oi2.unit_price*oi2.qty, oi2.created_at, oi2.created_at + interval '20 minutes',
       'piece', 0, 'served', oi2.created_at + interval '15 minutes', CASE WHEN oi2.line_no > 3 THEN 2 ELSE 1 END, 'now',
       CASE WHEN oi2.ch = 'pos' THEN oi2.station_ids[1 + (oi2.line_no % 2)] END, oi2.created_at + interval '1 minute',
       CASE WHEN oi2.ch = 'pos' THEN (SELECT user_id FROM orders WHERE id = oi2.order_id) END
FROM oi2;

-- status history: POS accepted/preparing/delivered; Mini App new/accepted/preparing/delivered; cancelled: new/canceled
INSERT INTO order_status_histories (order_id, user_id, status, from_status, notes, created_at, updated_at)
SELECT o.id, NULL::bigint, h.status, h.prev, h.note, o.created_at + h.off, o.created_at + h.off
FROM o CROSS JOIN LATERAL (VALUES
   ('accepted', NULL, 'POS: buyurtma ochildi', interval '0'), ('preparing', 'accepted', 'POS: oshxonaga yuborildi', interval '1 minute'),
   ('delivered', 'preparing', 'POS: to''landi va yopildi', interval '35 minutes')) h(status, prev, note, off)
WHERE o.ch = 'pos' AND o.r1 >= 0.05
UNION ALL
SELECT o.id, NULL::bigint, h.status, h.prev, h.note, o.created_at + h.off, o.created_at + h.off
FROM o CROSS JOIN LATERAL (VALUES
   ('new', NULL, 'Order created via Mini App', interval '0'), ('accepted', 'new', NULL, interval '2 minutes'),
   ('preparing', 'accepted', NULL, interval '5 minutes'), ('delivered', 'preparing', NULL, interval '35 minutes')) h(status, prev, note, off)
WHERE o.ch = 'mkt' AND o.r1 >= 0.05
UNION ALL
SELECT o.id, NULL::bigint, h.status, h.prev, NULL, o.created_at + h.off, o.created_at + h.off
FROM o CROSS JOIN LATERAL (VALUES ('new', NULL, interval '0'), ('canceled', 'new', interval '10 minutes')) h(status, prev, off)
WHERE o.r1 < 0.05;

-- bills: one per paid POS order, 8 % split by items into two
CREATE TEMP TABLE b AS
SELECT nextval('order_bills_id_seq') AS id, o.id AS order_id, o.store_id, o.branch_id, o.created_at, n AS number, (o.r2 > 0.92 AND o.n_items > 1) AS split, o.till_no
FROM o CROSS JOIN LATERAL generate_series(1, CASE WHEN o.r2 > 0.92 AND o.n_items > 1 THEN 2 ELSE 1 END) n
WHERE o.ch = 'pos' AND o.r1 >= 0.05;
CREATE TEMP TABLE bi AS
SELECT b.id AS bill_id, oi2.id AS item_id, oi2.unit_price*oi2.qty AS amount, oi2.qty, oi2.pname, oi2.unit_price
FROM b JOIN oi2 ON oi2.order_id = b.order_id AND (NOT b.split OR (oi2.line_no % 2) + 1 = b.number);
CREATE INDEX ON bi (bill_id); ANALYZE bi;
CREATE TEMP TABLE bt AS SELECT bill_id, sum(amount) AS total, count(*) AS n FROM bi GROUP BY 1;
ALTER TABLE bt ADD PRIMARY KEY (bill_id); ANALYZE bt;
DELETE FROM b WHERE id NOT IN (SELECT bill_id FROM bt);
ALTER TABLE b ADD COLUMN fr_uuid uuid DEFAULT gen_random_uuid(), ADD COLUMN uuid uuid DEFAULT gen_random_uuid(), ADD COLUMN tender text;
ALTER TABLE b ADD PRIMARY KEY (id);
ANALYZE b;
UPDATE b SET tender = CASE WHEN random() < 0.55 THEN 'cash' WHEN random() < 0.78 THEN 'card' ELSE 'qr' END;

INSERT INTO order_bills (id, uuid, store_id, branch_id, order_id, number, status, split_mode, subtotal, discount, room_fee_amount, min_spend_topup_amount,
    service_charge_amount, place_fee_amount, total, basis, printed_count, paid_at, shift_id, fiscal_receipt_uuid, fiscal_status, created_by, created_at, updated_at,
    packaging_amount, banquet_amount)
SELECT b.id, b.uuid, b.store_id, b.branch_id, b.order_id, b.number, 'paid', CASE WHEN b.split THEN 'items' ELSE 'single' END, bt.total, 0, 0, 0, 0, 0, bt.total,
       encode(sha256(b.uuid::text::bytea), 'hex'), 1, b.created_at + interval '34 minutes', o.shift_id, b.fr_uuid, 'issued', o.user_id,
       b.created_at + interval '30 minutes', b.created_at + interval '34 minutes', 0, 0
FROM b JOIN bt ON bt.bill_id = b.id JOIN orders o ON o.id = b.order_id;

INSERT INTO order_bill_items (bill_id, order_item_id, quantity, amount, discount_amount, created_at, updated_at)
SELECT bi.bill_id, bi.item_id, bi.qty, bi.amount, 0, now(), now() FROM bi;

INSERT INTO payments (uuid, order_id, provider, amount, status, paid_at, created_at, updated_at, bill_id, shift_id, device_id, received_by, tendered_amount, change_amount,
                      card_type, transaction_id)
SELECT gen_random_uuid(), b.order_id, CASE b.tender WHEN 'cash' THEN 'cash' WHEN 'card' THEN 'card' ELSE 'uzqr' END, bt.total, 'paid', b.created_at + interval '34 minutes',
       b.created_at + interval '34 minutes', b.created_at + interval '34 minutes', b.id, o.shift_id, o.device_id, o.user_id,
       CASE WHEN b.tender = 'cash' THEN ceil(bt.total / 50000) * 50000 END, CASE WHEN b.tender = 'cash' THEN ceil(bt.total / 50000) * 50000 - bt.total END,
       CASE WHEN b.tender = 'card' THEN 'uzcard' END, CASE WHEN b.tender <> 'cash' THEN md5(b.uuid::text) END
FROM b JOIN bt ON bt.bill_id = b.id JOIN orders o ON o.id = b.order_id;
INSERT INTO payments (uuid, order_id, provider, amount, status, paid_at, created_at, updated_at, transaction_id)
SELECT gen_random_uuid(), x.id, x.payment_method, x.total_price, CASE WHEN x.status = 'canceled' THEN 'cancelled' ELSE 'paid' END,
       x.created_at + interval '1 minute', x.created_at, x.created_at + interval '1 minute', CASE WHEN x.payment_method = 'click' THEN md5(x.uuid::text) END
FROM orders x JOIN o ON o.id = x.id WHERE o.ch = 'mkt';

-- fiscal receipts: one per POS bill, lines/payments/provider_payload shaped like the real sandbox receipt (templates.sql)
INSERT INTO fiscal_receipts (uuid, store_id, branch_id, device_id, type, payment_form, status, driver, idempotency_key, subject_type, subject_id, tax_regime,
    total, vat_total, lines, payments, non_fiscal, fiscal_sign, receipt_number, qr_url, terminal_id, provider_payload, attempts, issued_at, created_at, updated_at, sold_at)
SELECT b.fr_uuid, b.store_id, b.branch_id, o.device_id, 'sale', CASE WHEN b.tender = 'cash' THEN 'cash' ELSE 'card' END, 'issued', 'sandbox',
       'pos-bill:'||b.uuid||':sale', 'order_bill', b.id, 'vat', bt.total, round(bt.total * 12 / 112, 2),
       (SELECT jsonb_agg(t.line || jsonb_build_object('name', bi.pname||' (Porsiya)', 'amount', bi.amount::text, 'quantity', bi.qty::text||'.000', 'unit_price', bi.unit_price::text))
          FROM bi CROSS JOIN scale_tpl t WHERE bi.bill_id = b.id),
       (SELECT t.payments FROM scale_tpl t), true, (100000000000 + b.id)::text, (10000000 + b.id)::text,
       'https://fiscal-sandbox.invalid/check?t=SANDBOX-000001&r='||(10000000 + b.id), 'SANDBOX-000001', (SELECT t.provider_payload FROM scale_tpl t), 1,
       b.created_at + interval '34 minutes', b.created_at + interval '34 minutes', b.created_at + interval '34 minutes', b.created_at + interval '34 minutes'
FROM b JOIN bt ON bt.bill_id = b.id JOIN orders o ON o.id = b.order_id;

-- audit_logs: the 7 rows a real POS order writes (opened, round, status_changed, items_sent, bills_created, payment, closed);
-- Mini App orders: 3 order.status_changed (accept, prepare, deliver) as written when staff move the order
INSERT INTO audit_logs (user_id, action, model_type, model_id, payload_json, created_at, store_id, branch_id, device_id, before, after)
SELECT o2.user_id, a.action, 'App\Models\Order', o.id, a.payload_json, o.created_at + (a.ord * interval '5 minutes'), o.store_id, o.branch_id, o2.device_id, a.before, a.after
FROM o JOIN orders o2 ON o2.id = o.id JOIN scale_tpl_audit a ON a.kind = 'pos'
WHERE o.ch = 'pos' AND (o.r1 >= 0.05 OR a.ord < 3)
UNION ALL
SELECT s.manager_id, a.action, 'App\Models\Order', o.id, a.payload_json, o.created_at + (a.ord * interval '5 minutes'), o.store_id, o.branch_id, NULL, a.before, a.after
FROM o JOIN scale_stores s USING (store_id) JOIN scale_tpl_audit a ON a.kind = 'mkt'
WHERE o.ch = 'mkt';

-- notification_logs: a real Mini App order writes one new_order row per staff member of the store (+1); plus 3 status
-- notifications to the customer [E: status pushes measured as rows only, Telegram is off in this test]
INSERT INTO notification_logs (user_id, order_id, type, status, sent_at, is_read)
SELECT u.id, o.id, 'new_order', 'sent', o.created_at, random() < 0.7
FROM o JOIN users u ON u.store_id = o.store_id AND u.role IN ('owner','manager','cashier','cook','waiter') WHERE o.ch = 'mkt'
UNION ALL
SELECT x.user_id, o.id, t, 'sent', o.created_at + interval '10 minutes', random() < 0.5
FROM o JOIN orders x ON x.id = o.id CROSS JOIN unnest(ARRAY['new_order','order_status','order_status','order_status']) t WHERE o.ch = 'mkt';

-- pos_sync_operations: the 5 % POS orders that were taken offline (external_id set): 4 ops each
INSERT INTO pos_sync_operations (store_id, branch_id, device_id, op_id, seq, type, staff_id, occurred_at, payload, status, result, client_ref, order_id, clock_skew_seconds,
                                 received_at, applied_at, created_at, updated_at)
SELECT x.store_id, x.branch_id, x.device_id, gen_random_uuid(), 100000 * x.id + op.n, op.t, x.user_id, x.created_at + op.n * interval '5 minutes',
       jsonb_build_object('order', x.external_id, 'channel', x.channel, 'items', jsonb_build_array(jsonb_build_object('variant_id', gen_random_uuid(), 'quantity', 1, 'unit_price', '25000.00')),
                          'menu_taken_at', x.created_at - interval '2 hours', 'send', true),
       'applied', jsonb_build_object('order_uuid', x.uuid, 'status', 'applied'), x.external_id, x.id, 2,
       x.synced_at, x.synced_at, x.synced_at, x.synced_at
FROM orders x JOIN o ON o.id = x.id CROSS JOIN (VALUES (1,'order.open'),(2,'bill.create'),(3,'bill.pay'),(4,'order.close')) op(n,t)
WHERE o.ch = 'pos' AND x.external_id IS NOT NULL;

-- idempotency_keys: only the last 24 h exist (TTL); ~5 per POS order with the stored response (shape of the real rows)
INSERT INTO idempotency_keys (scope, actor_type, actor_id, key, request_hash, response_status, response_body, response_content_type, expires_at, created_at, updated_at)
SELECT sc, 'user', x.user_id, gen_random_uuid()::text, encode(sha256((x.id||sc)::bytea),'hex'), 200, t.idem_body, 'application/json',
       x.created_at + interval '1 day', x.created_at, x.created_at
FROM orders x JOIN o ON o.id = x.id CROSS JOIN scale_tpl t
CROSS JOIN unnest(CASE WHEN o.ch = 'pos' THEN ARRAY['pos.orders.open','pos.orders.rounds','pos.orders.send','pos.bills.create','pos.bills.pay'] ELSE ARRAY['orders.store'] END) sc
WHERE o.d = 1;

-- ---------------------------------------------------------------- costing and stock (waves A1-A3)
-- For two of the three POS stores of a group, the rows the app and the five-minute cost sweep would have written over
-- the same `days` (docs/COSTING.md, docs/STOCK.md):
--   rnk 21 (POS-only)  stock_mode 'full'    : ingredients, price journal, recipes, stock-in every 3 days (moving
--                                             average, journal rows of source `receipt`), 4 write-offs, 2 posted counts
--                                             + 1 waiting for approval, thresholds
--   rnk 22 (hybrid)    stock_mode 'recipes' : ingredients, price journal, recipes only (costing without a warehouse:
--                                             the sweep still deducts, the balances go below zero)
--   rnk 23 (hybrid)    no recipe            : never swept, as before
-- Every final line (on a paid POS bill, or of a delivered online order) gets its order_item_costs row and its `sale`
-- movements, computed by the sweeper's rules: the recipe version and the price in force at the line's created_at
-- (the later of the branch's average and the hand-typed journal price; a tie goes to the average), posted in the
-- five-minute run after the payment. stock_movements ids are in posting order, quantity_after / avg_cost_after and
-- ingredient_stocks are the ledger's own replay (`php artisan stock:rebuild --check` finds nothing to change), and a
-- real `costing:sweep --from` over a store whose cost rows were removed writes the same rows (run.sh `check`).
-- Loss percents are 0 / 20 / 37.5 / 50 and quantities whole grams, so every figure is an exact decimal as in PHP.
-- Prices 4 000..49 000 so'm per kg or litre and 10..140 g a line: a portion costs about a third of its menu price.
-- 1 variant in 8 has no recipe (`no_recipe` rows, coverage below 100 %), 1 recipe in 33 uses an ingredient that never
-- had a price (`partial` rows), 1 recipe in 10 has a second version inside the window.
-- Not generated: audit rows of the stock documents, qozon (menu_batches) postings, voided lines (returns, cooked voids).
ALTER TABLE scale_stores ADD COLUMN IF NOT EXISTS stock_mode text;
UPDATE scale_stores SET stock_mode = CASE rnk WHEN 21 THEN 'full' WHEN 22 THEN 'recipes' END WHERE grp BETWEEN :g1 AND :g2;
CREATE TEMP TABLE t0 AS SELECT date_trunc('second', now()::timestamp) - interval '120 days' AS at;

CREATE TEMP TABLE ing AS
SELECT nextval('ingredients_id_seq') AS id, s.store_id, s.branch_id, s.stock_mode, s.owner_id, s.manager_id, n,
       CASE WHEN n % 8 = 0 THEN 'l' WHEN n % 10 = 9 THEN 'piece' ELSE 'kg' END AS base_unit,
       (CASE WHEN n % 10 = 9 THEN 500 + floor(random()*40)*100 ELSE (4 + floor(random()*46)) * 1000 END)::numeric AS p0
FROM scale_stores s CROSS JOIN generate_series(1, 41) n
WHERE s.grp BETWEEN :g1 AND :g2 AND s.stock_mode IS NOT NULL;
ALTER TABLE ing ADD PRIMARY KEY (id); CREATE INDEX ON ing (store_id, n); ANALYZE ing;
INSERT INTO ingredients (id, uuid, store_id, name, base_unit, kind, created_at, updated_at)
SELECT id, gen_random_uuid(), store_id, 'Masalliq '||n, base_unit, 'raw', (SELECT at FROM t0), (SELECT at FROM t0) FROM ing;

-- price journal: the first price 120 days ago; a third of the ingredients were repriced by hand inside the window
-- (ingredient 41 never had a price); the receipts' rows are added below
CREATE TEMP TABLE pj AS
SELECT nextval('ingredient_prices_id_seq') AS id, i.store_id, i.id AS ingredient_id, i.p0 AS price, (SELECT at FROM t0) AS effective_from, 'manual'::text AS source, i.owner_id AS created_by
FROM ing i WHERE i.n <= 40;
INSERT INTO pj
SELECT nextval('ingredient_prices_id_seq'), i.store_id, i.id, round(i.p0 * (0.9 + random()::numeric*0.4), -2),
       (current_date - (1 + floor(random() * (:days - 1)))::int) + make_interval(hours => 4 + floor(random()*7)::int, mins => floor(random()*60)::int), 'manual', i.owner_id
FROM ing i WHERE i.n <= 40 AND random() < 0.35;

-- recipes: one per variant (7 of 8), version 2 for one in ten
CREATE TEMP TABLE rc AS
SELECT nextval('recipes_id_seq') AS id, s.store_id, s.owner_id, v.variant_id, 1 AS version_no, (SELECT at FROM t0) AS valid_from, NULL::timestamp AS valid_to, random() AS r
FROM scale_stores s CROSS JOIN LATERAL unnest(s.variant_ids) v(variant_id)
WHERE s.grp BETWEEN :g1 AND :g2 AND s.stock_mode IS NOT NULL AND v.variant_id % 8 <> 0;
INSERT INTO rc
SELECT nextval('recipes_id_seq'), store_id, owner_id, variant_id, 2,
       (current_date - (2 + floor(random() * greatest(:days - 4, 1)))::int) + make_interval(hours => 3 + floor(random()*3)::int, mins => floor(random()*60)::int), NULL, 1
FROM rc WHERE r < 0.10;
UPDATE rc a SET valid_to = b.valid_from FROM rc b WHERE b.variant_id = a.variant_id AND b.version_no = 2 AND a.version_no = 1;
ALTER TABLE rc ADD PRIMARY KEY (id); CREATE INDEX ON rc (variant_id, valid_from); ANALYZE rc;
INSERT INTO recipes (id, uuid, store_id, product_variant_id, version_no, valid_from, valid_to, yield_quantity, yield_unit, source, created_by, created_at, updated_at)
SELECT id, gen_random_uuid(), store_id, variant_id, version_no, valid_from, valid_to, 1, 'piece', 'manual', owner_id, valid_from, coalesce(valid_to, valid_from) FROM rc;
-- 3..7 lines of distinct ingredients; gb = what one portion takes, gross, in the base unit
CREATE TEMP TABLE rl AS
SELECT rc.id AS recipe_id, rc.store_id, i.id AS ingredient_id, x.ord::int AS ord,
       (CASE i.base_unit WHEN 'piece' THEN 1 + floor(random()*2) ELSE 10 + floor(random()*14)*10 END)::numeric(12,3) AS quantity,
       CASE i.base_unit WHEN 'kg' THEN 'g' WHEN 'l' THEN 'ml' ELSE 'piece' END AS unit,
       (CASE WHEN i.base_unit = 'kg' THEN (ARRAY[0,0,0,20,37.5,50])[1 + floor(random()*6)::int] ELSE 0 END)::numeric(5,2) AS loss
FROM rc CROSS JOIN LATERAL (
       SELECT q.n, row_number() OVER () AS ord FROM (SELECT n FROM generate_series(1, 40) n ORDER BY random() + rc.id * 0 LIMIT 3 + (rc.id % 5)::int) q
       UNION ALL SELECT 41, 99 WHERE rc.id % 33 = 0) x
JOIN ing i ON i.store_id = rc.store_id AND i.n = x.n;
ALTER TABLE rl ADD COLUMN gb numeric;
UPDATE rl SET gb = quantity * 100 / (100 - loss) * CASE unit WHEN 'piece' THEN 1 ELSE 0.001 END;
CREATE INDEX ON rl (recipe_id); ANALYZE rl;
INSERT INTO recipe_lines (store_id, recipe_id, ingredient_id, quantity, unit, loss_percent, sort_order)
SELECT store_id, recipe_id, ingredient_id, quantity, unit, loss, ord FROM rl;

-- the final lines of the swept stores, with the recipe version in force at their sale instant and the run that took
-- them (the first five-minute run after the payment / the delivery, 35 minutes after the order)
CREATE TEMP TABLE sl AS
SELECT oi2.id AS item_id, oi2.order_id, o.store_id, o.branch_id, oi2.variant_id, oi2.qty::numeric AS qty, oi2.created_at AS sold_at,
       CASE WHEN o.ch = 'pos' THEN o.bdate ELSE oi2.created_at::date END AS bdate,
       date_bin('5 minutes', oi2.created_at + interval '35 minutes', timestamp '2000-01-01') + interval '5 minutes 3 seconds' AS posted_at,
       rc.id AS recipe_id
FROM oi2 JOIN o ON o.id = oi2.order_id JOIN scale_stores s ON s.store_id = o.store_id
LEFT JOIN rc ON rc.variant_id = oi2.variant_id AND rc.valid_from <= oi2.created_at AND (rc.valid_to IS NULL OR rc.valid_to > oi2.created_at)
WHERE s.stock_mode IS NOT NULL AND o.r1 >= 0.05;
CREATE INDEX ON sl (recipe_id); ANALYZE sl;

-- every ledger event of the window, without figures yet: ord_kind breaks ties inside one second
CREATE TEMP TABLE mv (
  id bigint, store_id bigint, branch_id bigint, ingredient_id bigint, kind text, quantity numeric(16,6), unit_cost numeric(14,4), amount numeric(14,2),
  quantity_after numeric(18,6), avg_cost_after numeric(14,4), source_type text, source_id bigint, seq int, occurred_at timestamp, posted_at timestamp,
  created_by bigint, gb numeric, line_qty numeric, src text);
INSERT INTO mv (store_id, branch_id, ingredient_id, kind, quantity, source_type, source_id, seq, occurred_at, posted_at, gb, line_qty)
SELECT sl.store_id, sl.branch_id, rl.ingredient_id, 'sale', -round(sl.qty * rl.gb, 6), 'order_item', sl.item_id, 0, sl.sold_at, sl.posted_at, rl.gb, sl.qty
FROM sl JOIN rl ON rl.recipe_id = sl.recipe_id;
-- average use per day and ingredient: sizes the receipts and the thresholds
CREATE TEMP TABLE use_day AS SELECT ingredient_id, -sum(quantity) / :days AS u FROM mv GROUP BY 1;
ALTER TABLE use_day ADD PRIMARY KEY (ingredient_id);

-- stock-in ('full' stores): an opening receipt of everything the day before the window, then every third morning
-- (07:30 Tashkent) half of the ingredients; every line is priced
CREATE TEMP TABLE rcp AS
SELECT nextval('stock_receipts_id_seq') AS id, s.store_id, s.branch_id, s.owner_id, k AS no,
       (current_date - (:days + 1 - 3 * k)) + time '02:30' AS received_at
FROM scale_stores s CROSS JOIN generate_series(0, :days / 3) k
WHERE s.grp BETWEEN :g1 AND :g2 AND s.stock_mode = 'full';
CREATE TEMP TABLE rcl AS
SELECT r.id AS receipt_id, r.store_id, r.branch_id, r.owner_id, r.received_at, i.id AS ingredient_id, (row_number() OVER (PARTITION BY r.id ORDER BY i.id) - 1)::int AS seq,
       greatest(round(coalesce(u.u, 0.2) * CASE WHEN r.no = 0 THEN 4 ELSE 6 END * (0.85 + random()::numeric*0.4), 1), 1.0)::numeric(16,6) AS quantity,
       i.p0 * (0.95 + 0.004 * 3 * r.no) * (0.95 + random()::numeric*0.1) AS p
FROM rcp r JOIN ing i ON i.store_id = r.store_id AND i.n <= 40 AND (r.no = 0 OR (i.n + r.no) % 2 = 0) LEFT JOIN use_day u ON u.ingredient_id = i.id;
ALTER TABLE rcl ADD COLUMN amount numeric(14,2);
UPDATE rcl SET amount = greatest(round(quantity * p, -2), 100);
INSERT INTO stock_receipts (id, uuid, store_id, branch_id, total_amount, note, idempotency_key, received_at, created_by, created_at, updated_at)
SELECT r.id, gen_random_uuid(), r.store_id, r.branch_id, (SELECT sum(amount) FROM rcl WHERE receipt_id = r.id), CASE WHEN r.no = 0 THEN 'Boshlang''ich qoldiq' ELSE 'Bozorlik' END,
       gen_random_uuid(), r.received_at, r.owner_id, r.received_at, r.received_at FROM rcp r;
INSERT INTO mv (store_id, branch_id, ingredient_id, kind, quantity, unit_cost, amount, source_type, source_id, seq, occurred_at, posted_at, created_by)
SELECT store_id, branch_id, ingredient_id, 'in', quantity, round(amount / quantity, 4), amount, 'receipt', receipt_id, seq, received_at, received_at, owner_id FROM rcl;
-- a priced line whose unit price differs from the journal's writes the journal (source `receipt`)
INSERT INTO pj
SELECT nextval('ingredient_prices_id_seq'), store_id, ingredient_id, round(amount / quantity, 4), received_at, 'receipt', owner_id FROM rcl;
CREATE INDEX ON pj (ingredient_id, effective_from DESC, id DESC); ANALYZE pj;
INSERT INTO ingredient_prices (id, store_id, ingredient_id, price, effective_from, source, created_by, created_at)
SELECT id, store_id, ingredient_id, price, effective_from, source, created_by, effective_from FROM pj ORDER BY effective_from, id;

-- write-offs ('full' stores): four evenings, two ingredients each
CREATE TEMP TABLE wo AS
SELECT nextval('stock_writeoffs_id_seq') AS id, s.store_id, s.branch_id, s.manager_id, k,
       (current_date - greatest(:days - 5 - 7 * k, 1)) + time '16:10' AS written_at, (ARRAY['spoiled','expired','dropped','staff_meal'])[k + 1] AS reason
FROM scale_stores s CROSS JOIN generate_series(0, 3) k
WHERE s.grp BETWEEN :g1 AND :g2 AND s.stock_mode = 'full' AND :days - 5 - 7 * k >= 1;
INSERT INTO stock_writeoffs (id, uuid, store_id, branch_id, reason, idempotency_key, written_at, created_by, created_at, updated_at)
SELECT id, gen_random_uuid(), store_id, branch_id, reason, gen_random_uuid(), written_at, manager_id, written_at, written_at FROM wo;
INSERT INTO mv (store_id, branch_id, ingredient_id, kind, quantity, source_type, source_id, seq, occurred_at, posted_at, created_by)
SELECT w.store_id, w.branch_id, i.id, 'waste', -round((0.3 + random()*1.5)::numeric, 3), 'writeoff', w.id, j, w.written_at, w.written_at, w.manager_id
FROM wo w CROSS JOIN generate_series(0, 1) j JOIN ing i ON i.store_id = w.store_id AND i.n = 3 + 5 * w.k + 2 * j;

-- stock counts ('full' stores): two approved ones (01:00 Tashkent, approved half an hour later: nothing is sold or
-- received in between) of ingredients 1..20, and one sent in last night that waits for approval
CREATE TEMP TABLE cn AS
SELECT nextval('stock_counts_id_seq') AS id, s.store_id, s.branch_id, s.owner_id, s.manager_id, k,
       (current_date - (CASE k WHEN 1 THEN least(16, :days - 1) WHEN 2 THEN 2 ELSE 1 END)) + time '20:00' AS counted_at,
       CASE WHEN k = 3 THEN 'submitted' ELSE 'posted' END AS status
FROM scale_stores s CROSS JOIN generate_series(1, 3) k
WHERE s.grp BETWEEN :g1 AND :g2 AND s.stock_mode = 'full' AND :days >= 4;
CREATE TEMP TABLE cl AS
SELECT nextval('stock_count_lines_id_seq') AS id, c.id AS count_id, c.k, c.store_id, c.branch_id, c.owner_id, c.manager_id, c.counted_at, c.status, i.id AS ingredient_id, random()::numeric AS r,
       NULL::numeric AS expected, NULL::numeric AS counted, NULL::numeric AS diff
FROM cn c JOIN ing i ON i.store_id = c.store_id AND i.n <= CASE WHEN c.k = 3 THEN 10 ELSE 20 END;
-- expected = what the ledger holds at the count: everything posted before it, plus the first count's own adjustment
CREATE INDEX ON mv (ingredient_id, posted_at);
UPDATE cl SET expected = coalesce((SELECT sum(m.quantity) FROM mv m WHERE m.ingredient_id = cl.ingredient_id AND m.posted_at < cl.counted_at), 0);
UPDATE cl SET counted = CASE WHEN expected > 0 THEN round(expected * (0.93 + r * 0.09), 3) ELSE round(r * 2, 3) END WHERE k = 1;
UPDATE cl SET diff = counted - expected WHERE k = 1;
UPDATE cl c2 SET expected = c2.expected + c1.diff FROM cl c1 WHERE c2.k = 2 AND c1.k = 1 AND c1.ingredient_id = c2.ingredient_id;
UPDATE cl SET counted = CASE WHEN expected > 0 THEN round(expected * (0.93 + r * 0.09), 3) ELSE round(r * 2, 3) END WHERE k = 2;
UPDATE cl SET diff = counted - expected WHERE k = 2;
UPDATE cl c3 SET expected = c3.expected + c1.diff + c2.diff, counted = round(greatest(c3.expected + c1.diff + c2.diff, 0) * 0.98 + c3.r, 3)
FROM cl c1, cl c2 WHERE c3.k = 3 AND c1.k = 1 AND c2.k = 2 AND c1.ingredient_id = c3.ingredient_id AND c2.ingredient_id = c3.ingredient_id;
INSERT INTO mv (store_id, branch_id, ingredient_id, kind, quantity, source_type, source_id, seq, occurred_at, posted_at, created_by)
SELECT store_id, branch_id, ingredient_id, 'adjust', diff, 'count', count_id, 0, counted_at, counted_at + interval '30 minutes', owner_id FROM cl WHERE k < 3 AND diff <> 0;

-- ids in posting order, the running balance, then the moving average over the receipts (AverageCost::in)
CREATE TEMP TABLE mvbase AS SELECT nextval('stock_movements_id_seq') AS base, (SELECT count(*) FROM mv) AS n;
SELECT setval('stock_movements_id_seq', base + n) FROM mvbase;
CREATE TEMP TABLE mvo AS
SELECT (SELECT base FROM mvbase) + row_number() OVER (ORDER BY posted_at, CASE kind WHEN 'in' THEN 0 WHEN 'sale' THEN 1 WHEN 'waste' THEN 2 ELSE 3 END, source_id, ingredient_id) AS id,
       store_id, branch_id, ingredient_id, kind, quantity, unit_cost, amount, source_type, source_id, seq, occurred_at, posted_at, created_by, gb, line_qty
FROM mv;
DROP TABLE mv;
CREATE TEMP TABLE mvq AS SELECT m.*, sum(quantity) OVER (PARTITION BY ingredient_id ORDER BY id) AS quantity_after FROM mvo m;
DROP TABLE mvo;
CREATE TEMP TABLE rin AS
SELECT ingredient_id, id, posted_at, quantity, amount, quantity_after - quantity AS qb, row_number() OVER (PARTITION BY ingredient_id ORDER BY id) AS k
FROM mvq WHERE kind = 'in';
CREATE INDEX ON rin (ingredient_id, k); ANALYZE rin;
CREATE TEMP TABLE avgtl AS
WITH RECURSIVE a AS (
  SELECT ingredient_id, k, id, posted_at, round(amount / quantity, 4) AS avg FROM rin WHERE k = 1
  UNION ALL
  SELECT n.ingredient_id, n.k, n.id, n.posted_at,
         CASE WHEN n.qb > 0 THEN round((n.qb * a.avg + n.amount) / (n.qb + n.quantity), 4) ELSE round(n.amount / n.quantity, 4) END
  FROM a JOIN rin n ON n.ingredient_id = a.ingredient_id AND n.k = a.k + 1)
SELECT * FROM a;
CREATE INDEX ON avgtl (ingredient_id, posted_at DESC, id DESC); CREATE INDEX ON avgtl (id); ANALYZE avgtl;

-- the price of an ingredient at any instant, as CostHistory::at gives it: the branch's last average unless a price
-- was typed by hand after it; without an average the journal row in force, whatever wrote it
CREATE TEMP TABLE tl AS
SELECT e.ingredient_id, e.at,
       CASE WHEN av.avg IS NOT NULL THEN CASE WHEN ty.at IS NULL OR av.posted_at >= ty.at THEN av.avg ELSE ty.price END ELSE jr.price END AS price,
       CASE WHEN av.avg IS NOT NULL AND (ty.at IS NULL OR av.posted_at >= ty.at) THEN 'a' ELSE 'j' END AS src
FROM (SELECT ingredient_id, posted_at AS at FROM avgtl UNION SELECT ingredient_id, effective_from FROM pj) e
LEFT JOIN LATERAL (SELECT avg, posted_at FROM avgtl a WHERE a.ingredient_id = e.ingredient_id AND a.posted_at <= e.at ORDER BY a.posted_at DESC, a.id DESC LIMIT 1) av ON true
LEFT JOIN LATERAL (SELECT price, effective_from AS at FROM pj p WHERE p.ingredient_id = e.ingredient_id AND p.source = 'manual' AND p.effective_from <= e.at ORDER BY p.effective_from DESC, p.id DESC LIMIT 1) ty ON true
LEFT JOIN LATERAL (SELECT price FROM pj p WHERE p.ingredient_id = e.ingredient_id AND p.effective_from <= e.at ORDER BY p.effective_from DESC, p.id DESC LIMIT 1) jr ON true;
CREATE INDEX ON tl (ingredient_id, at DESC); ANALYZE tl;

-- the ledger rows: a sale is priced at its sale instant, a write-off and a count adjustment when they are posted
CREATE TEMP TABLE mvf AS
SELECT m.*, CASE WHEN m.kind = 'in' THEN m.unit_cost ELSE p.price END AS cost, p.src,
       CASE WHEN m.kind = 'in' THEN (SELECT a.avg FROM avgtl a WHERE a.id = m.id) END AS avg_after
FROM mvq m
LEFT JOIN LATERAL (SELECT price, src FROM tl WHERE tl.ingredient_id = m.ingredient_id AND tl.at <= CASE WHEN m.kind = 'sale' THEN m.occurred_at ELSE m.posted_at END
                   ORDER BY tl.at DESC LIMIT 1) p ON m.kind <> 'in';
DROP TABLE mvq;
INSERT INTO stock_movements (id, store_id, branch_id, ingredient_id, kind, quantity, unit_cost, amount, quantity_after, avg_cost_after, source_type, source_id, seq,
                             occurred_at, posted_at, created_by)
SELECT id, store_id, branch_id, ingredient_id, kind, quantity, round(cost, 4), amount, quantity_after, avg_after, source_type, source_id, seq, occurred_at, posted_at, created_by
FROM mvf ORDER BY id;
CREATE INDEX ON mvf (source_id) WHERE kind = 'sale';
CREATE INDEX ON mvf (ingredient_id, id DESC); ANALYZE mvf;

-- the counts one after another (a branch has one open count at a time): the header as a draft, its lines as an
-- approval freezes them, then the count leaves `draft` (a posted count and its lines never change)
DO $$
BEGIN
 FOR kk IN 1..3 LOOP
  INSERT INTO stock_counts (id, uuid, store_id, branch_id, status, idempotency_key, created_by, editors, lines_count, created_at, updated_at)
  SELECT id, gen_random_uuid(), store_id, branch_id, 'draft', gen_random_uuid(), manager_id, jsonb_build_array(manager_id), CASE WHEN k = 3 THEN 10 ELSE 20 END,
         counted_at - interval '1 hour', counted_at - interval '1 hour' FROM cn WHERE k = kk;
  INSERT INTO stock_count_lines (id, count_id, store_id, branch_id, ingredient_id, counted_quantity, entered_by, expected_quantity, difference, unit_cost, counted_at,
                                 previous_line_id, movement_id, created_at, updated_at)
  SELECT c.id, c.count_id, c.store_id, c.branch_id, c.ingredient_id, c.counted, c.manager_id,
         CASE WHEN c.k < 3 THEN c.expected END, CASE WHEN c.k < 3 THEN c.diff END,
         CASE WHEN c.k < 3 THEN (SELECT round(price, 4) FROM tl WHERE tl.ingredient_id = c.ingredient_id AND tl.at <= c.counted_at + interval '30 minutes' ORDER BY tl.at DESC LIMIT 1) END,
         CASE WHEN c.k < 3 THEN c.counted_at END,
         CASE WHEN c.k = 2 THEN (SELECT p.id FROM cl p WHERE p.k = 1 AND p.ingredient_id = c.ingredient_id) END,
         CASE WHEN c.k < 3 THEN (SELECT m.id FROM mvf m WHERE m.kind = 'adjust' AND m.source_id = c.count_id AND m.ingredient_id = c.ingredient_id) END,
         c.counted_at - interval '50 minutes', c.counted_at
  FROM cl c WHERE c.k = kk ORDER BY c.id;
  UPDATE stock_counts sc SET status = c.status, submitted_at = c.counted_at, submitted_by = c.manager_id, counted_at = c.counted_at,
         posted_at = CASE WHEN c.k < 3 THEN c.counted_at + interval '30 minutes' END, posted_by = CASE WHEN c.k < 3 THEN c.owner_id END,
         updated_at = CASE WHEN c.k < 3 THEN c.counted_at + interval '30 minutes' ELSE c.counted_at END
  FROM cn c WHERE sc.id = c.id AND c.k = kk;
 END LOOP;
END $$;

-- balances = the last row of each ingredient; thresholds of two days' use on 15 ingredients; the cooked-void cursor
INSERT INTO ingredient_stocks (branch_id, ingredient_id, store_id, quantity, avg_cost, last_in_at, last_movement_id, updated_at)
SELECT DISTINCT ON (m.ingredient_id) m.branch_id, m.ingredient_id, m.store_id, m.quantity_after,
       (SELECT a.avg FROM avgtl a WHERE a.ingredient_id = m.ingredient_id ORDER BY a.id DESC LIMIT 1),
       (SELECT max(a.posted_at) FROM avgtl a WHERE a.ingredient_id = m.ingredient_id), m.id, m.posted_at
FROM mvf m ORDER BY m.ingredient_id, m.id DESC;
INSERT INTO stock_thresholds (branch_id, ingredient_id, store_id, min_quantity, updated_by, created_at, updated_at)
SELECT i.branch_id, i.id, i.store_id, greatest(round(coalesce(u.u, 0) * 2, 3), 0.5), i.owner_id, now(), now()
FROM ing i LEFT JOIN use_day u ON u.ingredient_id = i.id WHERE i.stock_mode = 'full' AND i.n <= 15;
INSERT INTO stock_sweep_cursors (store_id, void_cursor_at, void_cursor_id, updated_at, created_at)
SELECT store_id, date_trunc('minute', now()::timestamp) - interval '10 minutes', 9223372036854775807, date_trunc('minute', now()::timestamp) - interval '10 minutes', current_date - (:days + 1)
FROM scale_stores WHERE grp BETWEEN :g1 AND :g2 AND stock_mode IS NOT NULL;

-- order_item_costs: one row per final line (CostCalculator::soldLine): exact sum, unit cost 4 dp, money 2 dp
INSERT INTO order_item_costs (order_item_id, order_id, store_id, branch_id, product_variant_id, business_date, sold_at, quantity, unit_cost, modifiers_cost, cost_total,
                              recipe_id, status, cost_source, computed_at)
SELECT sl.item_id, sl.order_id, sl.store_id, sl.branch_id, sl.variant_id, sl.bdate, sl.sold_at, sl.qty,
       CASE WHEN sl.recipe_id IS NOT NULL THEN round(c.unit, 4) END, 0, CASE WHEN sl.recipe_id IS NOT NULL THEN round(c.unit * sl.qty, 2) END, sl.recipe_id,
       CASE WHEN sl.recipe_id IS NULL THEN 'no_recipe' WHEN c.missing > 0 THEN 'partial' ELSE 'costed' END,
       CASE WHEN coalesce(c.n_avg, 0) = 0 THEN 'recipe_price' WHEN c.n_j = 0 THEN 'ledger_average' ELSE 'mixed' END, sl.posted_at
FROM sl LEFT JOIN LATERAL (
       SELECT coalesce(sum(m.gb * m.cost), 0) AS unit, count(*) FILTER (WHERE m.cost IS NULL) AS missing,
              count(*) FILTER (WHERE m.cost IS NOT NULL AND m.src = 'a') AS n_avg, count(*) FILTER (WHERE m.cost IS NOT NULL AND m.src = 'j') AS n_j
       FROM mvf m WHERE m.kind = 'sale' AND m.source_id = sl.item_id) c ON sl.recipe_id IS NOT NULL;
DROP TABLE mvf;

-- bookkeeping for the bytes/order measurement
CREATE TABLE IF NOT EXISTS scale_orders_kind (order_id bigint PRIMARY KEY, kind text, ch text);
INSERT INTO scale_orders_kind SELECT id, kind, ch FROM o;
UPDATE devices d SET last_seen_at = now() FROM scale_stores s WHERE d.store_id = s.store_id AND s.grp BETWEEN :g1 AND :g2;
SELECT :g1 AS g1, :g2 AS g2, (SELECT count(*) FROM o) AS orders, (SELECT count(*) FROM oi2) AS items, (SELECT count(*) FROM b) AS bills,
       (SELECT count(*) FROM sl) AS cost_rows, (SELECT n FROM mvbase) AS stock_movements, (SELECT count(*) FROM rc) AS recipes;
COMMIT;
