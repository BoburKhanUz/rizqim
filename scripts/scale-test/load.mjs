// RIZQIM scale test load driver (Node 22, no dependencies).
//   node load.mjs --tokens tokens.json --cfg cfg.json --duration 300 --out results/run.json [--label name]
// cfg keys (each optional; a scenario runs when its key is present):
//   lunch   {stores, gap_s:[a,b], think_s:[a,b], hall_pct}      POS lunch flow per till: open -> round -> send -> bill -> cash -> close
//   poll    {stores, till_s, kds_s, display_s, web_s}            polling fleet as the apps do with Reverb off (15/15/5/15 s)
//   reports {owners, every_s, days}                              owner reports over `days`
//   market  {customers, think_s:[a,b], order_pct, start_s, end_s, ramp_s}  Mini App browsing (+ spike window)
//   sync    {tills, ops, at_s, spread_s}                         offline burst: each till uploads `ops` queued ops (<=50 per call)
//   hub     {stores, batch_s, orders_per_min}                    hub-first: one POST /pos/sync per store every batch_s, no polling
// Waves A1-A3 (costing and stock; need RT=1: the `reports` queue worker of server.sh, and a gen.sql with stock_mode):
//   sweep   {at_s:[..] | every_s, first_s, catch_up, receipts_s}  `php artisan costing:sweep` (--catch-up) as the scheduler runs it, at
//           those seconds of the run; waits for the queued jobs, splits the till's latency into "while a sweep ran" / "no sweep";
//           receipts_s: every 'full' store's owner also posts a real stock-in every receipts_s (the other taker of the ledger lock);
//           backlog_days: the cost rows of the last N days are removed first (kit database only), as if the worker had been down: the first sweep re-costs them
//   owner   {stores, think_s:[a,b], days}                         one owner per swept store reads profit, balances, movements, variance, waste...
//   nightly {profit, timeout_s}                                   sql/nightly.sql + `reports:dispatch-daily`; ends the run when every report is closed
// Phase 7, K3-L (needs GEO=1, SERVER=fpm; block f):
//   geo     {rps, phones, watchers, poll_s, checkout_rps, rounds, round_s, gap_s, settle_s}  the couriers' positions and the customers who
//           watch them, on and off in turns (a pair = one round with them, one without), over the till (`lunch`) and a steady checkout;
//           ends the run after the last pair and a look at `courier:geo-pressure`
// Every POST carries a fresh Idempotency-Key (but the positions, as the phone sends them). Stats: per-label latency percentiles, status counts, 10 s timeline of the
// till (POS) endpoints, CPU seconds of php and postgres processes, pg_stat_database deltas, pg_stat_activity samples.
import fs from 'fs';
import { exec, execFile, spawn } from 'child_process';

const args = Object.fromEntries(process.argv.slice(2).reduce((a, v, i, arr) => (v.startsWith('--') ? a.concat([[v.slice(2), arr[i + 1]]]) : a), []));
const T = JSON.parse(fs.readFileSync(args.tokens));
const cfg = JSON.parse(fs.existsSync(args.cfg || '') ? fs.readFileSync(args.cfg) : (args.cfg || '{}'));
const DURATION = +(args.duration || 120) * 1000;
const BASE = `http://127.0.0.1:${process.env.APP_PORT || 18500}/api/v1`;
const DB = process.env.DB_DATABASE || 'scale_big';
const t0 = Date.now();
const now = () => Date.now() - t0;
let S0 = 1e15; // scenario start (after setup)
const rel = () => now() - S0;
const running = () => rel() < DURATION;
const sleep = (ms) => new Promise((r) => setTimeout(r, ms));
const rnd = (a, b) => a + Math.random() * (b - a);
const pick = (arr) => arr[Math.floor(Math.random() * arr.length)];
const sh = (cmd) => new Promise((res) => exec(cmd, { maxBuffer: 1 << 24 }, (e, out) => res(e ? '' : out.trim())));
const psql = (sql) => sh(`sudo -n -u postgres psql -p ${process.env.DB_PORT || 5432} -X -At -d ${DB} -c "${sql.replace(/"/g, '\\"')}"`);

// ---------------------------------------------------------------- stats
const samples = []; // [t_ms, label, ms, status, group, body_bytes, unconditional(0/1/2: 2 = conditional sent)]
const errors = {};
const retryAfter = {}; // "status Retry-After" -> count (503/429 answers, e.g. the fpm market limits)
// cc (M2 conditional client, optional): {etags: Map(path -> {etag, data, json, rev, scope}), uncond: bool}. A GET with a
// kept ETag sends If-None-Match (unless cc.uncond, the apps' periodic full read); a 304 returns the kept body, as the
// Flutter interceptor (packages/dart/rizqim_api sync/conditional_get.dart) and the browser HTTP cache do.
async function call(group, label, method, path, token, body, xff, cc) {
  const s = performance.now();
  let status = 0, json = null, bytes = 0, sentCond = 0, kept = null, rev = null, scope = null;
  try {
    const headers = { Authorization: 'Bearer ' + token, Accept: 'application/json', 'Content-Type': 'application/json', 'Idempotency-Key': crypto.randomUUID(), 'X-Rizqim-App': 'scale-test', ...(xff ? { 'X-Forwarded-For': xff } : {}) };
    if (cc && method === 'GET') {
      kept = cc.etags.get(path);
      if (kept && !cc.uncond) { headers['If-None-Match'] = kept.etag; sentCond = 2; } else sentCond = 1;
    }
    const res = await fetch(path.startsWith('http') ? path : BASE + path, {
      method, signal: AbortSignal.timeout(60000), headers,
      body: body ? JSON.stringify(body) : undefined,
    });
    status = res.status;
    if (status === 429 || status === 503) { const k = `${group} ${status} Retry-After=${res.headers.get('retry-after')}`; retryAfter[k] = (retryAfter[k] || 0) + 1; }
    const text = await res.text();
    bytes = Buffer.byteLength(text);
    if (status === 304 && kept) { json = kept.json; rev = kept.rev; scope = kept.scope; }
    else {
      try { json = JSON.parse(text); } catch { json = null; }
      rev = res.headers.get('x-revision'); scope = res.headers.get('x-revision-scope');
      if (cc && method === 'GET' && status === 200) {
        const etag = res.headers.get('etag');
        if (etag) cc.etags.set(path, { etag, json, rev, scope }); else cc.etags.delete(path);
      }
    }
    if (status >= 400) {
      const k = `${label} ${status} ${(json?.data?.reason || json?.code || json?.message || text).toString().slice(0, 90)}`;
      errors[k] = (errors[k] || 0) + 1;
    }
  } catch (e) {
    status = -1; errors[`${label} EXC ${e.name}`] = (errors[`${label} EXC ${e.name}`] || 0) + 1;
  }
  samples.push([now(), label, performance.now() - s, status, group, bytes, sentCond]);
  return { status, data: json?.data, json, rev, scope, bytes };
}
function pct(sorted, p) { return sorted.length ? sorted[Math.min(sorted.length - 1, Math.floor((p / 100) * sorted.length))] : null; }
function summarize(list, seconds) {
  const by = {};
  for (const [, label, ms, status, , bytes, cond] of list) {
    const b = (by[label] ||= { lat: [], st: {}, bytes: 0, cond: 0, uncond: 0, lat304: [], lat200: [] });
    b.lat.push(ms); b.st[status] = (b.st[status] || 0) + 1; b.bytes += bytes || 0;
    if (cond === 2) b.cond++; else if (cond === 1) b.uncond++;
    if (status === 304) b.lat304.push(ms); else if (status === 200) b.lat200.push(ms);
  }
  const out = {};
  for (const [label, b] of Object.entries(by).sort()) {
    b.lat.sort((x, y) => x - y); b.lat304.sort((x, y) => x - y); b.lat200.sort((x, y) => x - y);
    const n = b.lat.length, bad = Object.entries(b.st).filter(([s]) => +s >= 500 || +s < 0 || +s === 429).reduce((a, [, c]) => a + c, 0);
    out[label] = { n, rps: +(n / seconds).toFixed(2), p50: +pct(b.lat, 50).toFixed(1), p95: +pct(b.lat, 95).toFixed(1), p99: +pct(b.lat, 99).toFixed(1), max: +b.lat[n - 1].toFixed(1), err_pct: +((100 * bad) / n).toFixed(2), status: b.st,
      pct304: +((100 * (b.st[304] || 0)) / n).toFixed(1), sent_inm: b.cond, sent_full: b.uncond, body_bytes: b.bytes,
      p50_200: b.lat200.length ? +pct(b.lat200, 50).toFixed(1) : null, p50_304: b.lat304.length ? +pct(b.lat304, 50).toFixed(1) : null };
  }
  return out;
}
async function cpuSnap() {
  // php = the web processes (php-fpm / artisan serve) as before; the M2 real-time processes (php too) are split out:
  // reverb (reverb:start), queue (queue:work: broadcasts), scheduler (schedule:work and its schedule:run children)
  const out = { php: 0, postgres: 0, pgbouncer: 0, nginx: 0, redis: 0, reverb: 0, queue: 0, scheduler: 0, reports: 0 };
  for (const pid of fs.readdirSync('/proc').filter((p) => /^\d+$/.test(p))) {
    try {
      const st = fs.readFileSync(`/proc/${pid}/stat`, 'utf8');
      const comm = st.slice(st.indexOf('(') + 1, st.lastIndexOf(')'));
      const f = st.slice(st.lastIndexOf(')') + 2).split(' ');
      const ticks = +f[11] + +f[12] + +f[13] + +f[14]; // utime stime cutime cstime
      if (comm.startsWith('php')) {
        const cmd = comm.startsWith('php-fpm') ? '' : fs.readFileSync(`/proc/${pid}/cmdline`, 'utf8');
        if (cmd.includes('reverb:start')) out.reverb += ticks; else if (cmd.includes('reports-worker.php')) out.reports += ticks; else if (cmd.includes('queue:work')) out.queue += ticks;
        else if (cmd.includes('schedule:')) out.scheduler += ticks; else out.php += ticks;
      } else if (comm.startsWith('postgres')) out.postgres += ticks; else if (comm === 'pgbouncer') out.pgbouncer += ticks; else if (comm === 'nginx') out.nginx += ticks; else if (comm.startsWith('redis-server')) out.redis += ticks;
    } catch {}
  }
  return out;
}
const dbStatSql = `select xact_commit+xact_rollback, tup_inserted, tup_updated, tup_deleted, tup_returned, tup_fetched, blks_hit, blks_read from pg_stat_database where datname='${DB}'`;
const activity = [];
async function sampleActivity() {
  while (running()) {
    const r = await psql(`select count(*), count(*) filter (where state='active'), count(*) filter (where wait_event_type='Lock'), count(*) filter (where state='idle in transaction') from pg_stat_activity where datname='${DB}'`);
    if (r) activity.push([now(), ...r.split('|').map(Number)]);
    await sleep(5000);
  }
}

// ---------------------------------------------------------------- tenants
const posStores = T.stores.filter((s) => s.kind !== 'market' && s.tills?.length);
const mktStores = T.stores.filter((s) => s.kind !== 'pos');
const take = (n, arr) => arr.slice(0, Math.min(n ?? arr.length, arr.length));
const items = (s, n) => Array.from({ length: n }, () => { const i = Math.floor(Math.random() * s.variants.length); return { variant_id: s.variants[i], quantity: Math.random() < 0.2 ? 2 : 1, _p: +s.prices[i] }; });
const clean = (its) => its.map(({ _p, ...x }) => x);
const total = (its) => its.reduce((a, x) => a + x._p * x.quantity, 0).toFixed(2);
const tillState = new Map(); // device_uuid -> open order uuid (for the order-page poll)

async function ensureShift(till) {
  const r = await call('setup', 'POST /pos/shifts', 'POST', '/pos/shifts', till.staff_token, { opening_cash: 100000 });
  if (r.status === 201) till.shift_uuid = r.data.uuid;
  else { const c = await call('setup', 'GET /pos/shifts/current', 'GET', '/pos/shifts/current', till.staff_token); till.shift_uuid = c.data?.shift?.uuid; }
}

// a) POS lunch peak: one till = one cashier taking orders one after another
async function lunchTill(s, till, ti, c) {
  const think = () => sleep(rnd(...(c.think_s || [3, 8])) * 1000);
  await sleep(rnd(0, (c.gap_s || [30, 60])[1]) * 1000);
  let k = 0;
  while (running()) {
    k++;
    const hall = Math.random() < (c.hall_pct ?? 0.6) && s.table_ids?.length;
    const body = hall
      ? { channel: 'pos_hall', table_id: s.table_ids[(ti * 3 + (k % 3)) % s.table_ids.length], guests_count: 2, items: clean(items(s, 2 + Math.floor(Math.random() * 3))) }
      : { channel: 'pos_takeaway', items: clean(items(s, 2 + Math.floor(Math.random() * 3))) };
    let r = await call('pos', 'POST /pos/orders', 'POST', '/pos/orders', till.staff_token, body);
    if (r.status !== 201) { await sleep(5000); continue; }
    const uuid = r.data.uuid; let v = r.data.version; tillState.set(till.device_uuid, uuid); tillHook(till, uuid); simEvent(s, uuid);
    await think();
    r = await call('pos', 'POST /pos/orders/:id/rounds', 'POST', `/pos/orders/${uuid}/rounds`, till.staff_token, { version: v, items: clean(items(s, 1 + Math.floor(Math.random() * 2))) });
    v = r.data?.version ?? v; simEvent(s, uuid); await think();
    r = await call('pos', 'POST /pos/orders/:id/send', 'POST', `/pos/orders/${uuid}/send`, till.staff_token, { version: v });
    v = r.data?.version ?? v; simEvent(s, uuid); await think();
    r = await call('pos', 'POST /pos/orders/:id/bills', 'POST', `/pos/orders/${uuid}/bills`, till.staff_token, { version: v, mode: 'single' });
    const bill = r.data?.bills?.[0]; simEvent(s, uuid);
    if (bill) {
      await think();
      r = await call('pos', 'POST /pos/bills/:id/payments', 'POST', `/pos/bills/${bill.uuid}/payments`, till.staff_token, { tenders: [{ tender: 'cash', amount: bill.total, tendered_amount: bill.total }] });
      v = r.data?.order?.version ?? v; simEvent(s, uuid);
      await call('pos', 'POST /pos/orders/:id/close', 'POST', `/pos/orders/${uuid}/close`, till.staff_token, { version: v });
    }
    tillState.delete(till.device_uuid); tillHook(till, null); simEvent(s, uuid);
    await sleep(rnd(...(c.gap_s || [30, 60])) * 1000);
  }
}

// b) polling fleet (Reverb off): till screen, KDS board, customer display, owner's LiveOrders tab
async function every(sec, fn) { await sleep(rnd(0, sec) * 1000); while (running()) { const s = Date.now(); await fn(); await sleep(Math.max(0, sec * 1000 - (Date.now() - s))); } }
function pollStore(s, c) {
  const jobs = [];
  for (const till of s.tills) jobs.push(every(c.till_s ?? 15, () => {
    const open = tillState.get(till.device_uuid);
    return open ? call('poll', 'GET /pos/orders/:id', 'GET', `/pos/orders/${open}`, till.staff_token) : call('poll', 'GET /pos/floor', 'GET', '/pos/floor', till.staff_token);
  }));
  if (s.kds) jobs.push(every(c.kds_s ?? 15, () => call('poll', 'GET /staff/kitchen/tickets', 'GET', '/staff/kitchen/tickets', s.kds)));
  if (s.display) jobs.push(every(c.display_s ?? 5, () => call('poll', 'GET /pos/display/state', 'GET', '/pos/display/state', s.display)));
  if (s.owner && c.web_s) jobs.push(every(c.web_s, async () => {
    await call('poll', 'GET /staff/orders?status=new', 'GET', '/staff/orders?status=new', s.owner);
    await call('poll', 'GET /staff/orders', 'GET', '/staff/orders', s.owner);
  }));
  return jobs;
}

// b2) M2 polling fleet (cfg.client.cond): each screen is a Dev, modelled on pos_data PosRefreshScheduler /
// KitchenBoardController / DisplayController and the partner web's react-query + browser cache:
//  - a periodic poll every `sec`; conditional (If-None-Match) except that when the poll time since the last full read
//    reaches cfg.client.unconditional_s (110: with 60 s polls every 2nd, with 15 s every 8th) the poll goes without it.
//    Browser screens (owner board) have no such full read (fetch always revalidates): unconditional_s = 0.
//  - an event on its channel (cfg.client.refresh: 'ws' = real Reverb sockets, 'sim' = one event per POS order write
//    of the branch, 50-250 ms after it): `rev` N+1 or unknown -> one debounced (300 ms) conditional read; rev == N -> none.
//  - one read at a time; asked again while reading -> one more read after it.
const devs = []; const devsByBranch = new Map(); const devsByStore = new Map();
const rt = { sockets: 0, subscribed: 0, auth_fail: 0, ws_errors: 0, ws_closed: 0, events: 0, heartbeats: 0, skipped_same: 0, event_reads: 0, heartbeat_reads: 0, poll_reads: 0, full_reads: 0,
  // m2b (rules 'paced'): relevant events that asked a read, skipped as already asked, ignored (fed S only), due reads dropped as covered by R, heartbeats that asked, owner board gaps / kitchen events applied from the payload, floor reads on return from an order (till 'stack')
  asked: 0, skipped_asked: 0, ignored: 0, dropped: 0, retries: 0, heartbeat_asks: 0, board_gap: 0, board_applied: 0, return_reads: 0 };
const readsByKind = {}; // m2b: reads per screen kind and cause
class Dev {
  constructor(group, kind, sec, read, { uncond_s, filter, scoped } = {}) {
    Object.assign(this, { group, kind, sec, read, uncond_s: uncond_s ?? 110, filter: filter || (() => true), scoped: scoped !== false });
    this.etags = new Map(); this.since = 0; this.nextFull = false; this.busy = false; this.pending = null; this.N = null; this.deb = null;
  }
  async trigger(reason) {
    if (!running()) return;
    if (this.busy) { this.pending = reason; return; }
    this.busy = true;
    try {
      let next = reason;
      while (next && running()) {
        const full = this.nextFull && next === 'poll';
        if (full) { this.nextFull = false; rt.full_reads++; }
        rt[next + '_reads'] = (rt[next + '_reads'] || 0) + 1;
        const r = await this.read({ etags: this.etags, uncond: full });
        this.N = this.scoped && r && r.status >= 200 && r.status < 400 && r.rev ? BigInt(r.rev) : null;
        next = this.pending; this.pending = null;
      }
    } finally { this.busy = false; }
  }
  start() {
    return (async () => {
      await sleep(rnd(0, this.sec) * 1000);
      while (running()) {
        const s = Date.now();
        this.since += this.sec;
        if (this.uncond_s > 0 && this.since >= this.uncond_s) { this.since = 0; this.nextFull = true; }
        await this.trigger('poll');
        await sleep(Math.max(0, this.sec * 1000 - (Date.now() - s)));
      }
    })();
  }
  event(data, chKey, name) {
    if (!this.filter(data, name)) return;
    const rev = data?.rev?.[chKey] !== undefined ? BigInt(data.rev[chKey]) : null;
    if (this.scoped && rev !== null && this.N !== null) {
      if (rev === this.N) { rt.skipped_same++; return; }
      if (rev === this.N + 1n) this.N = rev; else this.N = null;
    } else this.N = null;
    clearTimeout(this.deb); this.deb = setTimeout(() => this.trigger('event'), cfg.client?.debounce_ms ?? 300);
  }
  heartbeat(data, chKey) {
    const rev = data?.rev?.[chKey] !== undefined ? BigInt(data.rev[chKey]) : null;
    if (!this.scoped || rev === null || this.N === null || rev === this.N) return;
    this.N = null; this.trigger('heartbeat');
  }
}
// Which events re-read which screen (pos/apps: cashier floor_page.dart / order_page.dart, kds kitchen_board_controller.dart
// = every event, customer_display display_controller.dart = cart + queue events, partner web = order events)
const FLOOR_EVENTS = /^(order\.(created|status_changed|assigned|items_changed|bill_changed)|booking\.changed)$/;
const eventNames = {};
function pollStoreM2(s, c) {
  const reg = (d, key, map) => { devs.push(d); if (!map.has(key)) map.set(key, []); map.get(key).push(d); return d; };
  const uncond = cfg.client.unconditional_s ?? 110;
  for (const till of s.tills) {
    const d = new Dev('poll', 'till', c.till_s ?? 60, (cc) => {
      const open = tillState.get(till.device_uuid);
      return open ? call('poll', 'GET /pos/orders/:id', 'GET', `/pos/orders/${open}`, till.staff_token, undefined, undefined, cc) : call('poll', 'GET /pos/floor', 'GET', '/pos/floor', till.staff_token, undefined, undefined, cc);
    }, { uncond_s: uncond, filter: (data, name) => { const open = tillState.get(till.device_uuid); return open ? data?.order?.uuid === open : FLOOR_EVENTS.test(name); } });
    d.token = till.staff_token; d.channel = `private-pos-branch.${s.branch_id}`;
    reg(d, s.branch_id, devsByBranch);
  }
  if (s.kds) { const d = new Dev('poll', 'kds', c.kds_s ?? 15, (cc) => call('poll', 'GET /staff/kitchen/tickets', 'GET', '/staff/kitchen/tickets', s.kds, undefined, undefined, cc), { uncond_s: uncond }); d.token = s.kds; d.channel = `private-pos-branch.${s.branch_id}`; reg(d, s.branch_id, devsByBranch); }
  if (s.display) { const d = new Dev('poll', 'display', c.display_s ?? 30, (cc) => call('poll', 'GET /pos/display/state', 'GET', '/pos/display/state', s.display, undefined, undefined, cc), { uncond_s: uncond, filter: (data, name) => /^(display\.cart|queue\.)/.test(name) }); d.token = s.display; d.channel = `private-pos-branch.${s.branch_id}`; reg(d, s.branch_id, devsByBranch); }
  if (s.owner && c.web_s) {
    const d = new Dev('poll', 'owner', c.web_s, async (cc) => {
      await call('poll', 'GET /staff/orders?status=new', 'GET', '/staff/orders?status=new', s.owner, undefined, undefined, cc);
      return call('poll', 'GET /staff/orders', 'GET', '/staff/orders', s.owner, undefined, undefined, cc);
    }, { uncond_s: 0, scoped: false, filter: (data, name) => /^order\./.test(name) });
    d.token = s.owner; d.channel = `private-store.${s.store_id}`; reg(d, s.store_id, devsByStore);
  }
}
// 'sim' refresh: one event per POS write, to every screen of the branch and the store's owner board
function simEvent(s, uuid) {
  if (cfg.client?.refresh !== 'sim') return;
  for (const d of [...(devsByBranch.get(s.branch_id) || []), ...(devsByStore.get(s.store_id) || [])]) setTimeout(() => { rt.events++; d.event({ order: { uuid } }, null, 'order.status_changed'); }, rnd(50, 250));
}
// b3) M2 fix round 2 client (cfg.client.rules = 'paced', the `m2b` presets), modelled on rizqim_api
// sync/{refresh_pacing,screen_relevance,channel_revision}.dart, pos_data PosRefreshScheduler, the KDS / display
// controllers and, for the owner board, @rizqim/staff realtime/{throttle,revision,boardCache}.ts + partner/web
// LiveOrders.tsx / lib/realtime.ts:
//  - Throttle: a request with nothing pending fires after U(0, spread); the window W starts when it fires; requests
//    during W collapse into ONE fire at its end + a new U(0, spread). Flutter: a fire that reads nothing opens no window.
//  - Flutter screens: R (token a read proved, X-Revision of the screen's scope), S (accounted for), doubt; every event
//    of the channel feeds S; a relevant one reads (paced) unless rev == R or == the latest rev already asked for; a
//    heartbeat reads when rev != S, or rev == S with doubt (tills, KDS; never the display); a due read whose asks are
//    all covered by R is dropped. Every read (poll too) clears what was asked.
//  - KDS 2 s / 0-500 ms (kitchen events), floor 5 s / 0-1.5 s (floor events), open order 1 s / 0-300 ms (its order),
//    display 300 / 0-250 ms (display.cart, queue.*: the driver emits none). Polls are not paced: till 60 s periodic
//    (no If-None-Match every 110 s of polls, polls only), display 30 s periodic, KDS 15 s AFTER ITS LAST READ (the
//    controller re-arms its timer after every read); KDS and display send the full read on the next read of any cause.
//  - Owner board: every event feeds the RevisionTracker; relevant (order.created/status_changed/assigned/items_changed,
//    bill_changed payment/voided/none) -> GET /staff/orders/{uuid} paced 3 s / 0-1 s, distinct uuids once per batch,
//    > 5 uuids -> one open-list read; kitchen.item_status_changed applied from the payload; gap / heartbeat ahead ->
//    one open-list read (GET /staff/orders?scope=active) paced 30 s / 0-5 s; safety poll of the open list every web_s
//    (60 s), always If-None-Match (browser); no ?status=new poll (the badge is derived from the open list).
//  - cfg.client.till: 'alt' (default; as the m1/m2 driver: the floor screen does not read while an order page is open,
//    it only feeds its S) or 'stack' (as the app's Navigator.push: the floor stays mounted and reads under the order
//    page, and reads again at once when the order page closes, floor_page.dart refreshNow).
//  - cfg.client.pacing overrides {kds, floor, order, display, board_order, board_list: [window_ms, spread_ms]}.
const PACING = { kds: [2000, 500], floor: [5000, 1500], order: [1000, 300], display: [300, 250], board_order: [3000, 1000], board_list: [30000, 5000], ...(cfg.client?.pacing || {}) };
const REV_WINDOW = 100000n;
const below = (a, b) => { const d = b - a; return d > 0n && d <= REV_WINDOW; };
const covers = (b, a) => a === b || below(a, b);
const big = (v) => { try { return v === undefined || v === null || v === '' ? null : BigInt(v); } catch { return null; } };
const rtk = (kind, cause) => { const o = (readsByKind[kind] ||= {}); o[cause] = (o[cause] || 0) + 1; };
class Throttle {
  constructor([windowMs, spreadMs], onFire, alwaysWindow) { Object.assign(this, { windowMs, spreadMs, onFire, alwaysWindow }); this.lead = null; this.win = null; this.trailing = false; this.off = false; }
  request() { if (this.off || this.lead) return; if (this.win) { this.trailing = true; return; } this.lead = setTimeout(() => this.fire(), rnd(0, this.spreadMs)); }
  fire() { this.lead = null; if (this.off) return; const started = this.onFire(); if ((started || this.alwaysWindow) && this.windowMs > 0) this.win = setTimeout(() => this.endWindow(), this.windowMs); }
  endWindow() { this.win = null; if (this.off || !this.trailing) return; this.trailing = false; this.lead = setTimeout(() => this.fire(), rnd(0, this.spreadMs)); }
  cancel() { clearTimeout(this.lead); clearTimeout(this.win); this.lead = this.win = null; this.trailing = false; }
  dispose() { this.off = true; this.cancel(); }
}
const KNOWN_BRANCH_EVENTS = new Set(['order.created', 'order.status_changed', 'order.assigned', 'order.items_changed', 'order.bill_changed', 'order.bill_requested', 'order.course_ready', 'order.transferred', 'kitchen.item_status_changed', 'kitchen.order_assembled', 'queue.preparing', 'queue.ready', 'queue.handed', 'queue.canceled', 'qr.paid', 'qr.cancelled', 'qr.expired', 'qr.pending', 'bill.print_requested', 'kitchen.ticket_requested', 'booking.changed', 'table.state_changed', 'waitlist.changed', 'shift.changed', 'fiscal.receipt_updated', 'menu.availability_changed', 'display.cart', 'pos.lan_changed']);
const Relevance = {
  kitchen: (name) => name.startsWith('queue.') || ['order.created', 'order.status_changed', 'order.assigned', 'order.items_changed', 'kitchen.item_status_changed', 'kitchen.order_assembled'].includes(name) || !KNOWN_BRANCH_EVENTS.has(name),
  floor: (name, data) => { if (name === 'order.bill_changed') return data?.change !== 'payment' && data?.change !== 'fiscal'; if (name.startsWith('order.')) return true; return ['kitchen.item_status_changed', 'kitchen.order_assembled', 'booking.changed', 'table.state_changed'].includes(name) || !KNOWN_BRANCH_EVENTS.has(name); },
  display: (name) => name.startsWith('queue.') || name === 'display.cart', // the driver has one till's cart per display: every cart
  board: (name, data) => ['order.created', 'order.status_changed', 'order.assigned', 'order.items_changed'].includes(name) || (name === 'order.bill_changed' && (typeof data?.change !== 'string' || data.change === '' || ['payment', 'voided'].includes(data.change))),
};
// One Flutter screen: PacedRefresh + ChannelRevision + its own single-flight read and poll timer
class PacedScreen {
  constructor({ kind, pollS, pollAfterRead, uncondAnyRead, filter, pacing, readOnDoubt, read, etags, scope }) {
    Object.assign(this, { kind, pollS, pollAfterRead: !!pollAfterRead, uncondAnyRead: !!uncondAnyRead, filter, readOnDoubt: readOnDoubt !== false, read, etags, scope });
    this.R = null; this.S = null; this.doubt = false; this.asked = null; this.pending = []; this.pendingEvent = false; this.pendingDoubt = false; this.pendingFresh = false; this.inFlightFresh = false;
    this.busy = false; this.again = null; this.since = 0; this.nextFull = false; this.active = true; this.disposed = false; this.pollTimer = null;
    this.throttle = new Throttle(pacing, () => this.due(), false);
  }
  readStarted() { this.inFlightFresh = this.pendingFresh; this.pending = []; this.pendingEvent = false; this.pendingDoubt = false; this.pendingFresh = false; }
  readDone(proven) {
    this.inFlightFresh = false;
    if (proven === null) this.R = null;
    else { this.R = proven; if (this.S === null || !below(proven, this.S)) { this.S = proven; this.doubt = false; } }
    if (this.asked !== null && proven !== null && covers(proven, this.asked)) this.asked = null;
  }
  // a failed read that had taken fresh asks asks again ONCE, paced (review SR-2)
  readFailed() { this.R = null; if (this.S !== null) this.doubt = true; this.asked = null; const retry = this.inFlightFresh; this.inFlightFresh = false; if (!retry || this.disposed) return; rt.retries++; this.pending.push(null); this.pendingEvent = true; this.throttle.request(); }
  ignored(rev) {
    rt.ignored++;
    if (rev === null || this.S === null) return;
    if (rev === this.S || rev === this.S + 1n) this.S = rev; else if (below(rev, this.S)) { /* late, accounted for */ } else { this.S = rev; this.doubt = true; }
  }
  event(data, chKey, name) {
    if (this.disposed) return;
    const rev = big(data?.rev?.[chKey]);
    if (!this.active || !this.filter(name, data)) { this.ignored(rev); return; }
    if (rev !== null && rev === this.asked) { rt.skipped_asked++; return; }
    if (rev !== null && this.R !== null && rev === this.R) { rt.skipped_same++; return; }
    if (rev !== null && (this.S === null || !below(rev, this.S))) this.S = rev;
    if (rev !== null) this.asked = rev;
    this.pending.push(rev); this.pendingEvent = true; this.pendingFresh = true; rt.asked++;
    this.throttle.request();
  }
  heartbeat(data, chKey) {
    if (this.disposed || !this.active) return;
    const rev = big(data?.rev?.[chKey]);
    if (rev === null || this.S === null) return;
    if (rev !== this.S) { this.pending.push(rev); rtk(this.kind, 'hb_missed'); }
    else if (!this.doubt || !this.readOnDoubt) return;
    else { this.pending.push(rev); this.pendingDoubt = true; rtk(this.kind, 'hb_doubt'); }
    rt.heartbeat_asks++; this.pendingFresh = true;
    this.throttle.request();
  }
  due() {
    if (this.disposed || !this.pending.length) { rtk(this.kind, 'due_nothing'); return false; }
    if (this.R !== null && !(this.pendingDoubt && this.doubt) && this.pending.every((t) => t !== null && covers(this.R, t))) { rt.dropped++; rtk(this.kind, 'due_dropped'); this.readStarted(); return false; }
    this.trigger(this.pendingEvent ? 'event' : 'heartbeat');
    return true;
  }
  async trigger(reason) {
    if (this.disposed || !running()) return;
    if (this.busy) { this.again = reason; return; }
    this.busy = true;
    try {
      let next = reason;
      while (next && running() && !this.disposed) {
        const full = this.nextFull && (this.uncondAnyRead || next === 'poll');
        if (full) { this.nextFull = false; rt.full_reads++; }
        rt[next + '_reads'] = (rt[next + '_reads'] || 0) + 1; rtk(this.kind, next);
        this.readStarted();
        const r = await this.read({ etags: this.etags, uncond: full });
        if (r && (r.status === 200 || r.status === 304)) this.readDone(r.scope === this.scope ? big(r.rev) : null); else this.readFailed();
        next = this.again; this.again = null;
      }
    } finally { this.busy = false; }
    if (this.pollAfterRead) this.armAfterRead();
  }
  tick() { this.since += this.pollS; if (this.since >= 110) { this.since = 0; this.nextFull = true; } if (this.active) this.trigger('poll'); }
  armAfterRead() { clearTimeout(this.pollTimer); if (this.disposed || !running()) return; this.pollTimer = setTimeout(() => this.tick(), this.pollS * 1000); }
  // periodic (Timer.periodic: fixed schedule, not delayed by the reads) or, for the KDS, re-armed after each read
  start(firstMs = rnd(0, this.pollS) * 1000) {
    if (this.pollAfterRead) { this.pollTimer = setTimeout(() => this.tick(), firstMs); return; }
    const t0 = Date.now() + firstMs; let k = 0;
    const step = () => { if (this.disposed || !running()) return; this.tick(); k++; this.pollTimer = setTimeout(step, Math.max(0, t0 + k * this.pollS * 1000 - Date.now())); };
    this.pollTimer = setTimeout(step, firstMs);
  }
  dispose() { this.disposed = true; this.throttle.dispose(); clearTimeout(this.pollTimer); this.pending = []; }
}
// A till app: one socket (PosRealtime), the floor screen and, while an order is open, its order page
class TillApp {
  constructor(s, till, c) {
    Object.assign(this, { s, till, c, group: 'poll', kind: 'till', token: till.staff_token, channel: `private-pos-branch.${s.branch_id}` });
    this.etags = new Map(); this.stack = cfg.client.till === 'stack'; this.order = null;
    this.floor = new PacedScreen({ kind: 'floor', pollS: c.till_s ?? 60, filter: Relevance.floor, pacing: PACING.floor, etags: this.etags, scope: `branch:${s.branch_id}`,
      read: (cc) => call('poll', 'GET /pos/floor', 'GET', '/pos/floor', till.staff_token, undefined, undefined, cc) });
  }
  open(uuid) {
    this.order?.dispose();
    const o = new PacedScreen({ kind: 'order', pollS: this.c.till_s ?? 60, filter: (name, data) => data?.order?.uuid === uuid, pacing: PACING.order, etags: this.etags, scope: `branch:${this.s.branch_id}`,
      read: (cc) => call('poll', 'GET /pos/orders/:id', 'GET', `/pos/orders/${uuid}`, this.till.staff_token, undefined, undefined, cc) });
    o.start((this.c.till_s ?? 60) * 1000); this.order = o;
    if (!this.stack) this.floor.active = false;
  }
  close() {
    this.order?.dispose(); this.order = null;
    if (!this.stack) this.floor.active = true; else this.floor.trigger('return');
  }
  event(data, chKey, name) { this.floor.event(data, chKey, name); this.order?.event(data, chKey, name); }
  heartbeat(data, chKey) { this.floor.heartbeat(data, chKey); this.order?.heartbeat(data, chKey); }
  start() { this.floor.start(); return sleep(Math.max(0, DURATION - rel())); }
}
// Port of @rizqim/staff RevisionTracker (readTtlMs 150 s)
class RevisionTracker {
  constructor() { this.ch = new Map(); }
  st(c) { let s = this.ch.get(c); if (!s) this.ch.set(c, (s = { reads: new Map(), everRead: false, lastEvent: undefined, lastHeard: undefined, latest: undefined })); return s; }
  fresh(s) { const old = Date.now() - 150000; const out = []; for (const [k, r] of s.reads) { if (r.at < old) s.reads.delete(k); else out.push(r.token); } return out; }
  noteRead(scope, token, key) {
    const m = /^(branch|store|user):(\d+)$/.exec(scope || ''); if (!m || !/^\d{1,30}$/.test(token || '')) return;
    for (const c of m[1] === 'branch' ? [`pos-branch.${m[2]}`, `branch.${m[2]}`] : [`${m[1]}.${m[2]}`]) { const s = this.st(c); s.everRead = true; s.reads.set(key, { token, at: Date.now() }); s.latest = token; }
  }
  onEvent(c, rev) {
    const s = this.st(c); const v = this.classify(s, rev);
    const late = rev !== null && s.lastEvent !== undefined && BigInt(s.lastEvent) - BigInt(rev) > 0n && BigInt(s.lastEvent) - BigInt(rev) <= REV_WINDOW;
    if (rev !== null && !late) { s.lastEvent = rev; s.lastHeard = rev; s.latest = rev; }
    return v;
  }
  classify(s, rev) {
    const next = (a, b) => BigInt(a) + 1n === BigInt(b);
    if (!s.everRead || rev === null) return 'untracked';
    const reads = this.fresh(s);
    if (reads.length && reads.every((t) => t === rev)) return 'same';
    if (s.lastEvent !== undefined && (s.lastEvent === rev || next(s.lastEvent, rev))) return 'next';
    if (reads.length && reads.every((t) => t === rev || next(t, rev))) return 'next';
    if (!reads.length && s.lastEvent === undefined) return 'untracked';
    return 'missed';
  }
  onHeartbeat(c, rev) {
    if (rev === null) return 'fine';
    const s = this.st(c); const heard = s.lastHeard; s.lastHeard = rev;
    if (!s.everRead) return heard !== undefined && heard !== rev ? 'reread' : 'fine';
    const reads = this.fresh(s);
    if (reads.length && reads.every((t) => t === rev)) return 'fine';
    if (s.lastEvent === rev || s.latest === rev) return 'fine';
    if (!reads.length && s.lastEvent === undefined) return heard !== undefined && heard !== rev ? 'reread' : 'fine';
    return 'reread';
  }
}
// The owner's board tab (LiveOrders + the board page): store-wide channel for an owner
class OwnerBoard {
  constructor(s, c) {
    Object.assign(this, { s, c, group: 'poll', kind: 'owner', token: s.owner, channel: `private-store.${s.store_id}` });
    this.etags = new Map(); this.tracker = new RevisionTracker(); this.uuids = new Set();
    this.list = new Throttle(PACING.board_list, () => { this.readList('gap_or_heartbeat'); return true; }, true);
    this.orderT = new Throttle(PACING.board_order, () => {
      const u = [...this.uuids]; this.uuids.clear();
      if (!u.length) return true;
      if (u.length > 5) { this.readList('batch'); return true; }
      Promise.all(u.map((x) => this.get('GET /staff/orders/:id', `/staff/orders/${x}`, 'event'))).then((rs) => { if (rs.some((r) => !(r.status === 200 || r.status === 304 || r.status === 404 || r.status === 403))) this.list.request(); });
      return true;
    }, true);
  }
  async get(label, path, cause) {
    if (!running()) return { status: 0 };
    rt[(cause === 'event' || cause === 'batch' ? 'event' : cause === 'poll' ? 'poll' : 'heartbeat') + '_reads']++; rtk('owner', cause === 'event' ? 'order' : 'list_' + cause);
    const r = await call('poll', label, 'GET', path, this.token, undefined, undefined, { etags: this.etags, uncond: false });
    // a single-record read (a uuid in the path) never vouches for the scope (review SR-1)
    if ((r.status === 200 || r.status === 304) && r.scope && r.rev && !/\/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}(\/|$|\?)/i.test(path)) this.tracker.noteRead(r.scope, r.rev, path);
    return r;
  }
  readList(cause) { return this.get('GET /staff/orders?scope=active', '/staff/orders?scope=active', cause); }
  event(data, chKey, name) {
    const rev = data?.rev?.[chKey] !== undefined ? String(data.rev[chKey]) : null;
    const v = this.tracker.onEvent(chKey, rev); const relevant = Relevance.board(name, data);
    if (v === 'missed') { rt.board_gap++; this.list.request(); }
    if (name === 'kitchen.item_status_changed') rt.board_applied++;
    else if (relevant && v === 'same') rt.skipped_same++;
    else if (relevant) { const u = data?.order?.uuid; if (typeof u !== 'string') this.list.request(); else { if (this.uuids.size < 50) this.uuids.add(u); this.orderT.request(); } rt.asked++; }
    else rt.ignored++;
  }
  heartbeat(data, chKey) { const rev = data?.rev?.[chKey] !== undefined ? String(data.rev[chKey]) : null; if (this.tracker.onHeartbeat(chKey, rev) === 'reread') { rt.heartbeat_asks++; this.list.request(); } }
  start() { return every(this.c.web_s ?? 60, () => this.readList('poll')); }
}
const tillApps = new Map(); // device_uuid -> TillApp (m2b)
function pollStoreM2b(s, c) {
  for (const till of s.tills) { const a = new TillApp(s, till, c); tillApps.set(till.device_uuid, a); devs.push(a); }
  const mk = (kind, pollS, opts, path, label, token) => {
    const scr = new PacedScreen({ kind, pollS, etags: new Map(), scope: `branch:${s.branch_id}`, read: (cc) => call('poll', label, 'GET', path, token, undefined, undefined, cc), ...opts });
    Object.assign(scr, { group: 'poll', token, channel: `private-pos-branch.${s.branch_id}` });
    const start = scr.start.bind(scr); scr.start = () => { start(); return sleep(Math.max(0, DURATION - rel())); };
    devs.push(scr);
  };
  if (s.kds) mk('kds', c.kds_s ?? 15, { pollAfterRead: true, uncondAnyRead: true, filter: Relevance.kitchen, pacing: PACING.kds }, '/staff/kitchen/tickets', 'GET /staff/kitchen/tickets', s.kds);
  if (s.display) mk('display', c.display_s ?? 30, { uncondAnyRead: true, readOnDoubt: false, filter: Relevance.display, pacing: PACING.display }, '/pos/display/state', 'GET /pos/display/state', s.display);
  if (s.owner && c.web_s) devs.push(new OwnerBoard(s, c));
}
const tillHook = (till, uuid) => { const a = tillApps.get(till.device_uuid); if (!a) return; if (uuid) a.open(uuid); else a.close(); };

// 'ws' refresh: a real Pusher-protocol socket per screen (Node 22 WebSocket), subscribed with POST /api/broadcasting/auth
const RV = { port: process.env.REVERB_PORT || 18580, key: process.env.REVERB_APP_KEY || '' };
function openSocket(d) {
  return new Promise((resolve) => {
    let done = false; const finish = (ok) => { if (!done) { done = true; resolve(ok); } };
    const ws = new WebSocket(`ws://127.0.0.1:${RV.port}/app/${RV.key}?protocol=7&client=js&version=8.4.0&flash=false`);
    const chKey = d.channel.replace(/^private-/, '');
    rt.sockets++;
    ws.onerror = () => { rt.ws_errors++; finish(false); };
    ws.onclose = () => { rt.ws_closed++; finish(false); };
    ws.onmessage = async (m) => {
      let msg; try { msg = JSON.parse(m.data); } catch { return; }
      if (msg.event === 'pusher:connection_established') {
        const sid = JSON.parse(msg.data).socket_id;
        const r = await call('rt', 'POST /broadcasting/auth', 'POST', `http://127.0.0.1:${process.env.APP_PORT || 18500}/api/broadcasting/auth`, d.token, { socket_id: sid, channel_name: d.channel });
        if (r.json?.auth) ws.send(JSON.stringify({ event: 'pusher:subscribe', data: { auth: r.json.auth, channel: d.channel } })); else { rt.auth_fail++; finish(false); }
      } else if (msg.event === 'pusher:ping') ws.send(JSON.stringify({ event: 'pusher:pong', data: {} }));
      else if (msg.event === 'pusher_internal:subscription_succeeded') { rt.subscribed++; finish(true); }
      else if (msg.channel === d.channel) {
        let data = msg.data; try { data = typeof data === 'string' ? JSON.parse(data) : data; if (typeof data === 'string') data = JSON.parse(data); } catch {}
        if (String(msg.event).includes('heartbeat')) { rt.heartbeats++; d.heartbeat(data, chKey); } else { rt.events++; eventNames[msg.event] = (eventNames[msg.event] || 0) + 1; d.event(data, chKey, String(msg.event)); }
      }
    };
    d.ws = ws; setTimeout(() => finish(false), 15000);
  });
}

// c) owner reports
function ymd(d) { return new Date(d).toISOString().slice(0, 10); }
async function owner(s, c) {
  const to = ymd(Date.now()), from = ymd(Date.now() - (c.days || 30) * 86400000);
  await every(c.every_s || 30, async () => {
    await call('report', 'GET /owner/analytics?period=month', 'GET', '/owner/analytics?period=month', s.owner);
    await call('report', 'GET /owner/reports/sales', 'GET', `/owner/reports/sales?from=${from}&to=${to}&group_by=day`, s.owner);
    await call('report', 'GET /owner/reports/top-products', 'GET', `/owner/reports/top-products?from=${from}&to=${to}`, s.owner);
  });
}

// d) Mini App customers (browsing; order_pct of loops place a pickup order)
async function customer(token, i, c) {
  const start = (c.start_s || 0) * 1000 + (c.ramp_s ? (i / c.customers) * c.ramp_s * 1000 : rnd(0, 5000));
  const end = (c.end_s ? c.end_s * 1000 : DURATION);
  while (rel() < start) await sleep(200);
  const think = () => sleep(rnd(...(c.think_s || [3, 8])) * 1000);
  // Each customer its own client address (X-Forwarded-For from 127.0.0.1, a trusted proxy for nginx real_ip and Laravel), as
  // real customers arrive from many addresses; without it all 250 share 127.0.0.1 and nginx's per-address market limit
  // (NGINX_MARKET_CONN_PER_IP / IP_RATE) would shed what in production is spread over hundreds of addresses. XFF=0 disables.
  const xff = process.env.XFF === '0' ? undefined : `100.64.${(i >> 8) & 255}.${(i & 255) + 1}`;
  const get = (label, path) => call('mkt', label, 'GET', path, token, undefined, xff);
  while (running() && rel() < end) {
    const s = pick(mktStores), lat = (+s.lat + rnd(-0.02, 0.02)).toFixed(5), lng = (+s.lng + rnd(-0.02, 0.02)).toFixed(5);
    await get('GET /stores?geo', `/stores?lat=${lat}&lng=${lng}`); await think();
    if (!running() || rel() >= end) break;
    await get('GET /catalog?geo', `/catalog?lat=${lat}&lng=${lng}`); await think();
    if (!running() || rel() >= end) break;
    await get('GET /catalog?store_id', `/catalog?store_id=${s.store_id}`); await think();
    if (Math.random() * 100 < (c.order_pct ?? 2)) {
      await call('mkt', 'POST /orders', 'POST', '/orders', token, { store_id: s.store_id, type: 'pickup', branch_id: s.branch_id, payment_method: 'cash', items: clean(items(s, 2)) }, xff);
    }
    await get('GET /orders', '/orders');
    await get('GET /notifications', '/notifications'); await think();
  }
}

// d2) M2 Mini App customer (cfg.market.mode = 'm2'), modelled on customer/miniapp/src (hooks/useMarketplace.ts,
// useMenuAvailability.ts, useOrders.ts, useNotifications.ts, lib/polling.ts, pages/StoreDetail.tsx):
//  - one fixed address per customer (near a random market store), as a real user's saved location; the old mode moves it
//    every loop. Every GET goes through the customer's own ETag cache (the browser HTTP cache: always If-None-Match).
//  - home: GET /catalog?{loc}&view=cards&limit=50 and GET /stores?{loc}&page=1&per_page=10, each only when older than
//    its react-query staleTime (30 s / 60 s); scrolling: page 2 for scroll_pct (30 %), page 3 for a third of them.
//  - a store from the page: GET /catalog?store_id={uuid} (every open, as StoreDetail's useEffect) and
//    GET /catalog/availability?store_id={id} on open when older than 20 s, then every avail_s (20 s; 60 s when live)
//    while the customer stays on the store (dwell = 2-3 think times).
//  - background polls for the whole session: GET /notifications every notif_s (15 s), GET /orders?scope=active every
//    orders_s (60 s live, 10 s otherwise).
async function customerM2(token, i, c) {
  const start = (c.start_s || 0) * 1000 + (c.ramp_s ? (i / c.customers) * c.ramp_s * 1000 : rnd(0, 5000));
  const end = (c.end_s ? c.end_s * 1000 : DURATION);
  while (rel() < start) await sleep(200);
  const alive = () => running() && rel() < end;
  const think = () => sleep(rnd(...(c.think_s || [3, 8])) * 1000);
  const xff = process.env.XFF === '0' ? undefined : `100.64.${(i >> 8) & 255}.${(i & 255) + 1}`;
  const cc = { etags: new Map(), uncond: false };
  const last = new Map(); // react-query key -> last fetch (ms)
  const get = (label, path) => call('mkt', label, 'GET', path, token, undefined, xff, cc);
  const ifStale = async (key, staleMs, label, path) => { const t = last.get(key); if (t !== undefined && Date.now() - t < staleMs) return null; last.set(key, Date.now()); return get(label, path); };
  const home = pick(mktStores), loc = `lat=${(+home.lat + rnd(-0.02, 0.02)).toFixed(5)}&lng=${(+home.lng + rnd(-0.02, 0.02)).toFixed(5)}`;
  const bg = (sec, label, path) => (async () => { await sleep(rnd(0, sec) * 1000); while (alive()) { const s = Date.now(); await get(label, path); await sleep(Math.max(0, sec * 1000 - (Date.now() - s))); } })();
  const pollers = [bg(c.notif_s ?? 15, 'GET /notifications', '/notifications'), bg(c.orders_s ?? 60, 'GET /orders?scope=active', '/orders?scope=active')];
  let stores = [];
  while (alive()) {
    const [, st] = await Promise.all([
      ifStale('feed', 30000, 'GET /catalog?geo&view=cards', `/catalog?${loc}&view=cards&limit=50`),
      ifStale('stores1', 60000, 'GET /stores?geo&page', `/stores?${loc}&page=1&per_page=10`),
    ]);
    if (st?.data?.length) stores = st.data;
    await think(); if (!alive()) break;
    if (Math.random() * 100 < (c.scroll_pct ?? 30)) {
      const p2 = await ifStale('stores2', 60000, 'GET /stores?geo&page', `/stores?${loc}&page=2&per_page=10`);
      if (p2?.data?.length && Math.random() < 0.5) stores = stores.concat(p2.data);
      if (Math.random() < 1 / 3) await ifStale('stores3', 60000, 'GET /stores?geo&page', `/stores?${loc}&page=3&per_page=10`);
      await think(); if (!alive()) break;
    }
    const s = stores.length ? pick(stores) : { uuid: home.store_uuid, id: home.store_id };
    await Promise.all([get('GET /catalog?store_id', `/catalog?store_id=${s.uuid}`), ifStale('avail' + s.id, c.avail_s ? c.avail_s * 1000 : 20000, 'GET /catalog/availability', `/catalog/availability?store_id=${s.id}`)]);
    const dwellEnd = Date.now() + rnd(...(c.think_s || [3, 8])) * 1000 * (2 + Math.random());
    let nextAvail = Date.now() + (c.avail_s ?? 20) * 1000;
    while (alive() && Date.now() < dwellEnd) {
      await sleep(Math.max(0, Math.min(dwellEnd, nextAvail) - Date.now()));
      if (Date.now() >= nextAvail && alive()) { last.set('avail' + s.id, Date.now()); await get('GET /catalog/availability', `/catalog/availability?store_id=${s.id}`); nextAvail = Date.now() + (c.avail_s ?? 20) * 1000; }
    }
    if (!alive()) break;
    if (Math.random() * 100 < (c.order_pct ?? 2)) {
      const ms = mktStores.find((x) => x.store_id === s.id) || home;
      await call('mkt', 'POST /orders', 'POST', '/orders', token, { store_id: ms.store_id, type: 'pickup', branch_id: ms.branch_id, payment_method: 'cash', items: clean(items(ms, 2)) }, xff);
    }
    await think();
  }
  await Promise.all(pollers);
}

// e/f) offline operations as the till's outbox builds them (pos_sync Operation): order.open(+items, send) -> bill.create -> bill.pay -> order.close
let seqBase = Math.floor(Date.now() / 1000) * 1000;
function buildOps(s, till, nOrders) {
  const ops = [];
  for (let k = 0; k < nOrders; k++) {
    const order = crypto.randomUUID(), bill = crypto.randomUUID();
    const raw = items(s, 2 + Math.floor(Math.random() * 3)); const amount = total(raw);
    const its = clean(raw).map((x) => ({ ...x, line_id: crypto.randomUUID() }));
    const at = new Date(Date.now() - rnd(60, 1800) * 1000).toISOString();
    const base = { staff_id: till.staff_id, occurred_at: at };
    ops.push({ ...base, op_id: crypto.randomUUID(), seq: ++seqBase, type: 'order.open', payload: { order, channel: 'pos_takeaway', items: its, send: true, menu_taken_at: new Date(Date.now() - 3600e3).toISOString() } });
    ops.push({ ...base, op_id: crypto.randomUUID(), seq: ++seqBase, type: 'bill.create', payload: { order, bill, expected_total: amount } });
    ops.push({ ...base, op_id: crypto.randomUUID(), seq: ++seqBase, type: 'bill.pay', payload: { order, bill, tenders: [{ tender: 'cash', amount }], shift_uuid: till.shift_uuid } });
    ops.push({ ...base, op_id: crypto.randomUUID(), seq: ++seqBase, type: 'order.close', payload: { order } });
  }
  return ops;
}
async function postOps(group, till, ops) {
  const res = [];
  for (let i = 0; i < ops.length; i += 50) {
    const r = await call(group, 'POST /pos/sync', 'POST', '/pos/sync', till.device_token, { sent_at: new Date().toISOString(), operations: ops.slice(i, i + 50) });
    res.push(r);
    for (const x of r.data?.results || []) syncOutcome[x.status + (x.reason ? ':' + x.reason : '')] = (syncOutcome[x.status + (x.reason ? ':' + x.reason : '')] || 0) + 1;
  }
  return res;
}
const syncOutcome = {};
async function syncBurst(s, till, c) {
  await sleep(((c.at_s || 10) + rnd(0, c.spread_s || 60)) * 1000);
  const t = performance.now();
  await postOps('sync', till, buildOps(s, till, Math.ceil((c.ops || 30) / 4)));
  await call('sync', 'GET /pos/floor (after sync)', 'GET', '/pos/floor', till.staff_token);
  await call('sync', 'GET /pos/orders (after sync)', 'GET', '/pos/orders', till.staff_token);
  drain.push(performance.now() - t);
}
const drain = [];
async function hubStore(s, c) {
  const hub = s.tills[0];
  let carry = 0;
  await sleep(rnd(0, c.batch_s || 30) * 1000);
  while (running()) {
    carry += ((c.orders_per_min || 2) * (c.batch_s || 30)) / 60;
    const n = Math.floor(carry); carry -= n;
    if (n > 0) await postOps('hub', hub, buildOps(s, hub, n));
    await sleep((c.batch_s || 30) * 1000);
  }
}


// probe: ONE client, sequential, the same requests on the same tenants at every profile (S -> M -> L latency growth)
async function probe(c) {
  const s = posStores.filter((x) => x.grp === 1).sort((a, b) => b.pos_per_day - a.pos_per_day)[0];
  const m = mktStores.filter((x) => x.grp === 1).sort((a, b) => b.mkt_per_day - a.mkt_per_day)[0];
  const till = s.tills[0], cust = T.customers[0];
  const to = ymd(Date.now()), from = ymd(Date.now() - 30 * 86400000);
  for (let i = 0; i < (c.reps || 15); i++) {
    const o = await call('probe', 'POST /pos/orders', 'POST', '/pos/orders', till.staff_token, { channel: 'pos_takeaway', items: clean(items(s, 3)) });
    const uuid = o.data?.uuid; let v = o.data?.version;
    const list = [
      ['GET /pos/floor', '/pos/floor', till.staff_token], ['GET /pos/orders/:id', `/pos/orders/${uuid}`, till.staff_token],
      ['GET /pos/orders', '/pos/orders', till.staff_token], ['GET /staff/kitchen/tickets', '/staff/kitchen/tickets', s.kds],
      ['GET /pos/display/state', '/pos/display/state', s.display], ['GET /staff/orders', '/staff/orders', s.owner],
      ['GET /staff/orders?status=new', '/staff/orders?status=new', s.owner], ['GET /notifications (owner)', '/notifications', s.owner],
      ['GET /owner/analytics?period=month', '/owner/analytics?period=month', s.owner],
      ['GET /owner/reports/sales', `/owner/reports/sales?from=${from}&to=${to}&group_by=day`, s.owner],
      ['GET /owner/reports/top-products', `/owner/reports/top-products?from=${from}&to=${to}`, s.owner],
      ['GET /stores?geo', `/stores?lat=${m.lat}&lng=${m.lng}`, cust], ['GET /catalog?geo', `/catalog?lat=${m.lat}&lng=${m.lng}`, cust],
      ['GET /catalog?store_id', `/catalog?store_id=${m.store_id}`, cust], ['GET /orders', '/orders', cust], ['GET /notifications', '/notifications', cust],
      ['GET /pos/sync/status', '/pos/sync/status', till.device_token],
    ];
    for (const [label, path, tok] of list) await call('probe', label, 'GET', path, tok);
    let r = await call('probe', 'POST /pos/orders/:id/send', 'POST', `/pos/orders/${uuid}/send`, till.staff_token, { version: v }); v = r.data?.version ?? v;
    r = await call('probe', 'POST /pos/orders/:id/bills', 'POST', `/pos/orders/${uuid}/bills`, till.staff_token, { version: v, mode: 'single' });
    const bill = r.data?.bills?.[0];
    if (bill) {
      r = await call('probe', 'POST /pos/bills/:id/payments', 'POST', `/pos/bills/${bill.uuid}/payments`, till.staff_token, { tenders: [{ tender: 'cash', amount: bill.total, tendered_amount: bill.total }] });
      await call('probe', 'POST /pos/orders/:id/close', 'POST', `/pos/orders/${uuid}/close`, till.staff_token, { version: r.data?.order?.version ?? v });
    }
  }
}

// ---------------------------------------------------------------- e) waves A1-A3: cost + stock sweep, owner screens, nightly reports
const stockStores = posStores.filter((x) => x.stock_mode);
const BACKEND = process.env.BACKEND || new URL('../../backend', import.meta.url).pathname;
const SQL_DIR = new URL('./sql', import.meta.url).pathname;
const JOBS_LOG = `${process.env.SCALE_WORK || new URL('.', import.meta.url).pathname.replace(/\/$/, '')}/logs/reports-jobs.jsonl`;
// stdout + stderr of a command, whatever its exit code
const run = (cmd) => new Promise((res) => exec(cmd, { maxBuffer: 1 << 24 }, (e, out, err) => res(`${out || ''}${err || ''}`.trim())));
// The `reports` worker's own lines (php/rt/reports-worker.php): one per job, with wall ms, statements, SQL ms and the
// wait for the store's stock ledger lock
function jobsSince(epochMs, name) {
  if (!fs.existsSync(JOBS_LOG)) return [];
  return fs.readFileSync(JOBS_LOG, 'utf8').split('\n').filter(Boolean).map((l) => { try { return JSON.parse(l); } catch { return null; } })
    .filter((j) => j && j.start_ms >= epochMs && (!name || j.job === name));
}
const dist = (arr) => { const a = arr.slice().sort((x, y) => x - y); return a.length ? { n: a.length, sum: +a.reduce((p, q) => p + q, 0).toFixed(1), p50: +pct(a, 50).toFixed(1), p95: +pct(a, 95).toFixed(1), p99: +pct(a, 99).toFixed(1), max: +a[a.length - 1].toFixed(1) } : { n: 0 }; };
const jobStats = (jobs) => ({ jobs: jobs.length, by_status: jobs.reduce((a, j) => ((a[j.status] = (a[j.status] || 0) + 1), a), {}), wall_ms: dist(jobs.map((j) => j.wall_ms)), stmts: dist(jobs.map((j) => j.stmts)),
  sql_ms: dist(jobs.map((j) => j.sql_ms)), lock_wait_ms: dist(jobs.map((j) => j.lock_ms)), lock_calls: jobs.reduce((a, j) => a + j.lock_calls, 0), lock_wait_max_ms: jobs.reduce((a, j) => Math.max(a, j.lock_max_ms), 0),
  telegram: jobs.reduce((a, j) => a + (j.telegram || 0), 0) });
// pg_stat_activity every `everyMs` over ONE psql session (the 5 s sampler misses a lock wait of milliseconds):
// backends waiting for a lock, for an advisory lock (the ledger lock), the longest such wait, busy backends of the reports worker
function fastSampler(everyMs) {
  const p = spawn('sudo', ['-n', '-u', 'postgres', 'psql', '-p', String(process.env.DB_PORT || 5432), '-X', '-At', '-d', DB], { stdio: ['pipe', 'pipe', 'ignore'] });
  const rows = []; let buf = '';
  p.stdout.on('data', (d) => { buf += d; let i; while ((i = buf.indexOf('\n')) >= 0) { const f = buf.slice(0, i).split('|').map(Number); buf = buf.slice(i + 1); if (f.length === 5 && !f.some(Number.isNaN)) rows.push([now(), ...f]); } });
  const q = `select count(*) filter (where wait_event_type='Lock'), count(*) filter (where wait_event_type='Lock' and wait_event='advisory'), coalesce(round(1000*max(extract(epoch from clock_timestamp()-state_change)) filter (where wait_event_type='Lock')),0), count(*) filter (where usename='scale_rep' and state<>'idle'), count(*) filter (where state='active') from pg_stat_activity where datname='${DB}' and pid<>pg_backend_pid();\n`;
  const t = setInterval(() => { try { p.stdin.write(q); } catch {} }, everyMs);
  return { rows, stop() { clearInterval(t); try { p.stdin.end('\\q\n'); } catch {} },
    summary() { return { every_ms: everyMs, samples: rows.length, lock_wait_samples: rows.filter((r) => r[1] > 0).length, advisory_wait_samples: rows.filter((r) => r[2] > 0).length, max_lock_wait_ms: rows.reduce((a, r) => Math.max(a, r[3]), 0),
      reports_busy_samples: rows.filter((r) => r[4] > 0).length, max_active: rows.reduce((a, r) => Math.max(a, r[5]), 0) }; } };
}

// e1) the scheduler's `costing:sweep` (routes/console.php: every five minutes; --catch-up at 04:17): the command queues one
// App\Jobs\CostSoldLines per store that has a recipe on the `sweep` queue (wave S; it was `reports`), the kit's sweep worker runs them
const sweepRuns = [];
async function sweepLoop(c) {
  // a backlog: the swept stores' cost rows of the last days go (their ledger rows stay: a line that has movements is never deducted twice)
  if (c.backlog_days) c.backlog_rows = +(await psql(`with d as (delete from order_item_costs c using scale_stores s where s.store_id = c.store_id and c.sold_at >= now() - interval '${+c.backlog_days} days' returning 1) select count(*) from d`));
  const times = c.at_s || Array.from({ length: Math.ceil(DURATION / 1000 / (c.every_s || 300)) + 1 }, (_, i) => (c.first_s ?? (c.every_s || 300) / 2) + i * (c.every_s || 300)).filter((t) => t < DURATION / 1000 - 5);
  for (const at of times) {
    await sleep(Math.max(0, S0 + at * 1000 - now()));
    if (!running()) break;
    const t = now(), wallStart = Date.now();
    const out = await run(`cd ${BACKEND} && php artisan costing:sweep${c.catch_up ? ' --catch-up' : ''}`);
    const cmdMs = now() - t;
    const queued = +(out.match(/(\d+) store\(s\) queued/)?.[1] ?? 0);
    let jobs = [];
    for (let i = 0; i < 4 * (c.wait_s || 280); i++) { jobs = jobsSince(wallStart, 'CostSoldLines'); if (jobs.length >= queued) break; await sleep(250); }
    const end = jobs.length ? Math.max(...jobs.map((j) => j.start_ms + j.wall_ms)) - wallStart + t : now();
    sweepRuns.push({ at_s: +((t - S0) / 1000).toFixed(1), from: t, to: end, wallStart, command: out.split('\n').pop(), command_ms: Math.round(cmdMs), queued, drained_ms: Math.round(end - t), jobs });
  }
}
// the other taker of a store's ledger lock: the owner types a stock-in (a real POST, one priced line) while the sweep runs
async function stockClerk(s, c) {
  await sleep(rnd(0, c.receipts_s) * 1000);
  while (running()) {
    const kg = (1 + Math.floor(Math.random() * 20)) / 2;
    await call('stock', 'POST /owner/stock/receipts', 'POST', '/owner/stock/receipts', s.owner, { branch_id: s.branch_id, confirm: true, note: 'scale', lines: [{ ingredient_id: pick(s.ingredients), quantity: String(kg), unit: 'kg', amount: String(Math.round(kg * 20000)) }] });
    await sleep(rnd(0.7, 1.3) * c.receipts_s * 1000);
  }
}

// e2) the owner in the web panel: Foyda hisoboti, Tannarx jadvali, Ombor (Qoldiq, Harakatlar, Kirim, Chiqit, Sanoq + farq)
async function ownerScreens(s, c) {
  const think = () => sleep(rnd(...(c.think_s || [6, 14])) * 1000);
  const to = ymd(Date.now()), from = ymd(Date.now() - (c.days || 30) * 86400000), week = ymd(Date.now() - 7 * 86400000), b = `branch_id=${s.branch_id}`;
  const pages = [
    ['GET /owner/reports/profit?dish 30d', `/owner/reports/profit?from=${from}&to=${to}&group_by=dish`],
    ['GET /owner/reports/profit?day 30d', `/owner/reports/profit?from=${from}&to=${to}&group_by=day`],
    ['GET /owner/reports/profit?category 7d', `/owner/reports/profit?from=${week}&to=${to}&group_by=category`],
    ['GET /owner/costing/menu', '/owner/costing/menu'],
    ['GET /owner/stock/balances', `/owner/stock/balances?${b}`],
    ['GET /owner/stock/balances?low=1', `/owner/stock/balances?${b}&low=1`],
    ['GET /owner/stock/movements', `/owner/stock/movements?${b}`],
    ['GET /owner/stock/movements?from 7d', `/owner/stock/movements?${b}&from=${week}&to=${to}&kind=sale`],
    ['GET /owner/stock/waste 30d', `/owner/stock/waste?${b}&from=${from}&to=${to}`],
    ['GET /owner/stock/no-recipe 30d', `/owner/stock/no-recipe?${b}&from=${from}&to=${to}`],
    ...(s.stock_mode === 'full' ? [
      ['GET /owner/stock/movements?ingredient', `/owner/stock/movements?${b}&ingredient_id=${s.ingredients?.[0]}`],
      ['GET /owner/stock/receipts', `/owner/stock/receipts?${b}`], ['GET /owner/stock/writeoffs', `/owner/stock/writeoffs?${b}`],
      ['GET /owner/stock/counts', `/owner/stock/counts?${b}`], ...(s.count_uuid ? [['GET /owner/stock/counts/:id/variance', `/owner/stock/counts/${s.count_uuid}/variance`]] : []),
    ] : []),
  ];
  await sleep(rnd(0, (c.think_s || [6, 14])[1]) * 1000);
  let k = Math.floor(Math.random() * pages.length);
  while (running()) { const [label, path] = pages[k++ % pages.length]; await call('owner', label, 'GET', path, s.owner); await think(); }
}

// e3) the night's owner reports: sql/nightly.sql makes every generated store due, `reports:dispatch-daily` (the
// scheduler's every-minute command) writes the run rows and queues App\Jobs\SendOwnerDailyReport on the `reports` queue
// (5 a second), the kit's reports worker sends them into its Telegram sink (report, then profit and stock messages)
let nightlyOut;
async function nightly(c) {
  const due = +(await run(`sudo -n -u postgres psql -p ${process.env.DB_PORT || 5432} -X -q -v ON_ERROR_STOP=1 -d ${DB} -v profit=${c.profit === false ? 0 : 1} < ${SQL_DIR}/nightly.sql`)).split('\n').pop();
  const t = now(), wallStart = Date.now();
  const out = await run(`cd ${BACKEND} && php artisan reports:dispatch-daily`);
  const dispatchMs = now() - t;
  const queued = +(out.match(/(\d+) daily report\(s\) queued/)?.[1] ?? 0);
  let jobs = [], pending = queued;
  for (let i = 0; i < (c.timeout_s || 900); i++) {
    await sleep(1000);
    jobs = jobsSince(wallStart, 'SendOwnerDailyReport');
    pending = +(await psql(`select count(*) from owner_report_runs r join scale_stores s using (store_id) where r.status='pending'`));
    if (pending === 0 && jobs.length >= queued) break;
  }
  const end = jobs.length ? Math.max(...jobs.map((j) => j.start_ms + j.wall_ms)) - wallStart + t : now();
  const kindOf = Object.fromEntries(T.stores.map((s) => [s.store_id, s.stock_mode || (s.kind === 'market' ? 'market' : 'pos_no_recipe')]));
  const by = {}; for (const j of jobs) (by[kindOf[j.store_id] || 'other'] ||= []).push(j);
  nightlyOut = { due, command: out.split('\n').pop(), dispatch_ms: Math.round(dispatchMs), queued, pending_left: pending, total_s: +((end - t) / 1000).toFixed(1),
    runs: Object.fromEntries((await psql(`select r.status, count(*) from owner_report_runs r join scale_stores s using (store_id) group by 1`)).split('\n').filter(Boolean).map((l) => l.split('|')).map(([k, v]) => [k, +v])),
    all: jobStats(jobs), by_store_kind: Object.fromEntries(Object.entries(by).map(([k, v]) => [k, jobStats(v)])) };
}

// Redis (the kit's instance, env.sh SCALE_REDIS_PORT): commands processed, network bytes, per-command counts
async function redisStats() {
  const out = await sh(`redis-cli -p ${process.env.SCALE_REDIS_PORT || 16379} info all`);
  const v = (k) => +(out.match(new RegExp(`^${k}:(\\d+)`, 'm'))?.[1] || 0);
  const by = {};
  for (const m of out.matchAll(/^cmdstat_([a-z|]+):calls=(\d+)/gm)) by[m[1]] = +m[2];
  return { cmds: v('total_commands_processed'), in: v('total_net_input_bytes'), out: v('total_net_output_bytes'), by };
}

// probe304: ONE client, sequential: for every polled GET, `reps` full reads (no If-None-Match: 200) then `reps`
// conditional reads of the same URL (304 while nothing changes), each batch measured on its own: statements
// (pg_stat_statements calls), PHP-FPM / Postgres / PgBouncer / Redis CPU ms per request (from /proc; the two psql reads per
// batch add their own Postgres time, about 1 ms per request at 40 reps) and p50 latency.
let probe304Out;
async function probe304(c) {
  const reps = c.reps || 40;
  const s = posStores.filter((x) => x.grp === 1).sort((a, b) => b.pos_per_day - a.pos_per_day)[0];
  const m = mktStores.filter((x) => x.grp === 1).sort((a, b) => b.mkt_per_day - a.mkt_per_day)[0];
  const till = s.tills[0], cust = T.customers[0];
  const o = await call('probe', 'POST /pos/orders', 'POST', '/pos/orders', till.staff_token, { channel: 'pos_takeaway', items: clean(items(s, 3)) });
  const loc = `lat=${m.lat}&lng=${m.lng}`;
  const list = [
    ['GET /pos/floor', '/pos/floor', till.staff_token], ['GET /pos/orders/:id', `/pos/orders/${o.data?.uuid}`, till.staff_token],
    ['GET /staff/kitchen/tickets', '/staff/kitchen/tickets', s.kds], ['GET /pos/display/state', '/pos/display/state', s.display],
    ['GET /staff/orders', '/staff/orders', s.owner], ['GET /staff/orders?status=new', '/staff/orders?status=new', s.owner],
    ['GET /staff/orders?scope=active', '/staff/orders?scope=active', s.owner], ['GET /staff/orders/:id', `/staff/orders/${o.data?.uuid}`, s.owner],
    ['GET /notifications (owner)', '/notifications', s.owner], ['GET /notifications', '/notifications', cust], ['GET /orders?scope=active', '/orders?scope=active', cust],
    ['GET /stores?geo&page', `/stores?${loc}&page=1&per_page=10`, cust], ['GET /catalog?geo&view=cards', `/catalog?${loc}&view=cards&limit=50`, cust],
    ['GET /catalog?store_id', `/catalog?store_id=${m.store_uuid}`, cust], ['GET /catalog/availability', `/catalog/availability?store_id=${m.store_id}`, cust],
  ];
  const calls = async () => +(await psql(`select sum(calls) from pg_stat_statements where dbid=(select oid from pg_database where datname='${DB}') and query not like '%pg_stat%'`));
  probe304Out = {};
  for (const [label, path, tok] of list) {
    const cc = { etags: new Map(), uncond: true };
    const row = {};
    for (const mode of ['200', '304']) {
      cc.uncond = mode === '200';
      await call('probe', label, 'GET', path, tok, undefined, undefined, cc); // warm (and the ETag for the 304 batch)
      await sleep(1000);
      const p0 = await calls(), c0 = await cpuSnap(); const lat = [], st = {}; let bytes = 0;
      // market-pool paths share nginx's per-client 5 r/s + 20 burst: those go at ~4 r/s (the gap is idle time, not CPU);
      // the owner's board reads too (Laravel's `api` limiter: 300 per minute per user, and the owner reads 5 of them in a row)
      const gap = /^\/(stores|catalog|orders|notifications|staff\/orders)/.test(path) ? 250 : 0;
      for (let k = 0; k < reps; k++) { if (gap) await sleep(gap); const t = performance.now(); const r = await call('probe', `${label} [${mode}]`, 'GET', path, tok, undefined, undefined, cc); lat.push(performance.now() - t); st[r.status] = (st[r.status] || 0) + 1; bytes += r.bytes || 0; }
      const c1 = await cpuSnap(), p1 = await calls();
      lat.sort((a, b) => a - b);
      row[mode] = { status: st, stmts: +((p1 - p0) / reps).toFixed(1), php_ms: +(((c1.php - c0.php) * 10) / reps).toFixed(1), pg_ms: +(((c1.postgres - c0.postgres) * 10) / reps).toFixed(1), pgb_ms: +(((c1.pgbouncer - c0.pgbouncer) * 10) / reps).toFixed(2), redis_ms: +(((c1.redis - c0.redis) * 10) / reps).toFixed(2), p50: +pct(lat, 50).toFixed(1), body_bytes: Math.round(bytes / reps) };
    }
    probe304Out[label] = row;
  }
}

// f) Phase 7, K3-L: the couriers' positions (POST /courier/locations) at more than nginx lets through, and the customers who
// follow them (GET /orders/{uuid}/tracking), against the till and the checkout. Absolute times of a shared machine say little,
// so the load goes on and off in short rounds: each pair has one round with it and one without, close together and in
// alternating order, and the pairs are compared, not the runs. The first settle_s of a round are not counted (what the round
// before left in the queues; nginx's burst of the first second is).
const G = { rps: 60, phones: 1800, watchers: 100, poll_s: 15, checkout_rps: 2, rounds: 4, round_s: 8, gap_s: 1, settle_s: 1, ...(cfg.geo || {}) };
let geoSetup = null, geoOut = null;
const geoWindows = []; // {on, pair, from, to}: ms, as samples
async function geoPrepare() {
  const store = T.stores.find((s) => s.kind === 'market').store_id;
  const out = await new Promise((res, rej) => execFile('php', [`${process.env.SC}/php/geo/setup.php`, G.phones, G.watchers, store].map(String), { maxBuffer: 1 << 24 }, (e, o, err) => (e ? rej(new Error(`php/geo/setup.php: ${err.slice(0, 600)}`)) : res(o))));
  geoSetup = JSON.parse(out);
  // The watched couriers spread evenly among the others, as they come in the day
  const step = Math.max(1, Math.floor(G.phones / G.watchers)), others = geoSetup.phones.slice(G.watchers);
  geoSetup.order = [];
  for (let w = 0, o = 0; w < G.watchers || o < others.length;) {
    if (w < G.watchers) geoSetup.order.push(w++);
    for (let k = 1; k < step && o < others.length; k++) geoSetup.order.push(G.watchers + o++);
    if (w >= G.watchers) while (o < others.length) geoSetup.order.push(G.watchers + o++);
  }
}
const addressOf = (net, i) => `100.${net}.${(i >> 8) & 255}.${(i & 255) + 1}`;
const geoReplies = {}; // status -> count; for a 200 also what it carried
async function sendBatch(i, k) {
  // The phone's bytes (courier/android .../track/IngestCodec.kt): 30 s of the way, a point every 10 s, no Idempotency-Key
  const at = Date.now(), iso = (ms) => new Date(ms).toISOString();
  const points = [20, 10, 0].map((ago, n) => `{"t":"${iso(at - ago * 1000)}","lat":${(geoSetup.lat + 0.005 + (k * 3 + n) * 0.0004).toFixed(6)},"lng":${(geoSetup.lng + (i % 100) * 0.0001).toFixed(6)},"acc":12.0,"spd":4.4,"hdg":271,"bat":64}`);
  const s = performance.now();
  let status = 0, data = null;
  try {
    const res = await fetch(`${BASE}/courier/locations`, { method: 'POST', signal: AbortSignal.timeout(15000), body: `{"points":[${points}],"sent_at":"${iso(at)}"}`,
      headers: { Authorization: 'Bearer ' + geoSetup.phones[i], Accept: 'application/json', 'Content-Type': 'application/json', 'X-Forwarded-For': addressOf(66, i) } });
    status = res.status;
    const json = await res.json().catch(() => null);
    data = json?.data ?? null;
    // nginx's own refusal has no `reason`: PHP was not asked
    const kind = status === 200 ? `200 accepted=${data?.accepted > 0 ? 'yes' : 'no'}` : `${status} ${data?.reason || (json?.data ? 'php' : 'nginx')}`;
    geoReplies[kind] = (geoReplies[kind] || 0) + 1;
  } catch (e) { status = -1; geoReplies[`-1 ${e.name}`] = (geoReplies[`-1 ${e.name}`] || 0) + 1; }
  samples.push([now(), 'POST /courier/locations', performance.now() - s, status, 'geo', 0, 0]);
  return data;
}
/** fn(n) `rate` times a second until `end` (ms, as now()), whatever the answers take: an open stream. */
async function stream(rate, end, fn) {
  const start = now(), flying = [];
  for (let n = 0; now() < end; n++) {
    const due = start + (n * 1000) / rate;
    if (due > now()) await sleep(due - now());
    if (now() < end) flying.push(fn(n));
  }
  await Promise.all(flying);
}
async function geoRounds() {
  const states = {}, tags = geoSetup.watched.map(() => ({ etags: new Map(), uncond: false }));
  let phone = 0, watcher = 0;
  const watch = async (w) => {
    const r = await call('geo', 'GET /orders/:id/tracking', 'GET', `/orders/${geoSetup.watched[w].order}/tracking`, geoSetup.watched[w].token, undefined, addressOf(65, w), tags[w]);
    const state = r.data?.state || `status ${r.status}`;
    states[state] = (states[state] || 0) + 1;
    return r;
  };
  let checkout = true, buyer = 0;
  const orders = (async () => {
    while (checkout) {
      const s = pick(mktStores), c = buyer++ % T.customers.length;
      call('checkout', 'POST /orders', 'POST', '/orders', T.customers[c], { store_id: s.store_id, type: 'pickup', branch_id: s.branch_id, payment_method: 'cash', items: clean(items(s, 2)) }, addressOf(64, c));
      await sleep(1000 / G.checkout_rps);
    }
  })();
  // The tills and the workers warm up; every watched courier is somewhere before the first round, as in the middle of a day
  await stream(20, now() + (G.watchers / 20) * 1000, (n) => sendBatch(n % G.watchers, 0));
  await sleep(1000);
  for (let pair = 0; pair < G.rounds; pair++) {
    for (const on of pair % 2 ? [true, false] : [false, true]) {
      const from = now(), to = from + G.round_s * 1000;
      if (on) await Promise.all([stream(G.rps, to, () => { const p = phone++; return sendBatch(geoSetup.order[p % geoSetup.order.length], Math.floor(p / geoSetup.order.length)); }), stream(G.watchers / G.poll_s, to, () => watch(watcher++ % G.watchers))]);
      else await sleep(to - now());
      geoWindows.push({ on, pair, from: from + G.settle_s * 1000, to, start: from });
      await sleep(G.gap_s * 1000);
    }
  }
  checkout = false; await orders;
  // The operator's brake: every answer tells the phone to send less often, and the page to ask less often
  const artisan = (line) => sh(`cd ${process.env.BACKEND} && php artisan ${line}`);
  // next_poll_s of a page just opened, and of one that asks with the tag of its last answer
  const look = async (n) => ({ upload_s: (await sendBatch(geoSetup.order.at(-n), 0))?.upload_s ?? null, next_poll_s: (tags[1].etags.clear(), (await watch(1)).data?.next_poll_s ?? null), next_poll_s_with_a_tag: (await watch(0)).data?.next_poll_s ?? null });
  tags[0].etags.clear();
  const pressure = { before: await look(1) };
  await artisan('courier:geo-pressure 60 --minutes=2'); pressure.at_60 = await look(2);
  await artisan('courier:geo-pressure 300 --minutes=2'); pressure.at_300 = await look(3);
  await artisan('courier:geo-pressure off'); pressure.off = await look(4);
  geoOut = { states, pressure };
}
function geoReport() {
  const inside = (w) => (x) => x[0] - x[2] >= w.from && x[0] - x[2] < w.to; // by when it was sent
  const of = { till: (x) => x[4] === 'pos', checkout: (x) => x[4] === 'checkout' };
  const r1 = (v) => (v === null || v === undefined ? null : +v.toFixed(1)), mid = (l) => pct(l.slice().sort((a, b) => a - b), 50);
  const lat = (keep, windows) => windows.flatMap((w) => scen.filter((x) => keep(x) && inside(w)(x)).map((x) => x[2])).sort((a, b) => a - b);
  const seconds = (on) => geoWindows.filter((w) => w.on === on).reduce((a, w) => a + (w.to - w.from) / 1000, 0);
  const compare = {};
  for (const [name, keep] of Object.entries(of)) {
    const side = (on) => lat(keep, geoWindows.filter((w) => w.on === on)), a = side(false), b = side(true);
    const pairs = Array.from({ length: G.rounds }, (_, p) => {
      const [off, on] = [false, true].map((on) => lat(keep, geoWindows.filter((w) => w.pair === p && w.on === on)));
      return { n: [off.length, on.length], p50: [r1(pct(off, 50)), r1(pct(on, 50))], p95: [r1(pct(off, 95)), r1(pct(on, 95))] };
    });
    const change = (k) => pairs.map((p) => (p[k][0] ? +((100 * p[k][1]) / p[k][0] - 100).toFixed(0) : null)).filter((v) => v !== null);
    // How much the rounds WITHOUT the load differ among themselves: a change smaller than that says nothing
    const quiet = (k) => pairs.map((p) => p[k][0]).filter((v) => v !== null);
    const spread = (l) => (l.length ? +((100 * (Math.max(...l) - Math.min(...l))) / mid(l)).toFixed(0) : null);
    compare[name] = { n: { without: a.length, with: b.length }, p50: { without: r1(pct(a, 50)), with: r1(pct(b, 50)) }, p95: { without: r1(pct(a, 95)), with: r1(pct(b, 95)) },
      change_pct: { p50: { median: mid(change('p50')), pairs: change('p50') }, p95: { median: mid(change('p95')), pairs: change('p95') } },
      spread_of_quiet_rounds_pct: { p50: spread(quiet('p50')), p95: spread(quiet('p95')) }, errors: scen.filter((x) => keep(x) && (x[3] >= 500 || x[3] < 0)).length };
  }
  // Both servers' own books of the route: what nginx answered, and what reached PHP
  const logs = `${process.env.SCALE_WORK}/logs`, tail = (f, from) => (fs.existsSync(f) ? fs.readFileSync(f).subarray(from).toString().split('\n').filter((l) => l.includes('/courier/locations')) : []);
  const fpm = tail(`${logs}/php-fpm-access.log`, geoLogs.fpm).map((l) => l.match(/" (\d+) ([\d.]+) ms(?: cpu=([\d.]+))?/)).filter(Boolean).map((m) => ({ st: m[1], ms: +m[2], cpu: ((+m[3] || 0) * +m[2]) / 100 }));
  const ngx = {}; for (const l of tail(`${logs}/nginx-access.log`, geoLogs.ngx)) { const st = l.match(/" (\d{3}) /)?.[1]; ngx[st] = (ngx[st] || 0) + 1; }
  const wallMs = fpm.map((x) => x.ms).sort((a, b) => a - b), whole = geoWindows.filter((w) => w.on).reduce((a, w) => a + (w.to - w.start) / 1000, 0);
  const sent = scen.filter((x) => x[1] === 'POST /courier/locations');
  // After nginx's burst of 50 is spent: the last half of each round
  const late = geoWindows.filter((w) => w.on).map((w) => { const from = (w.start + w.to) / 2; const l = sent.filter((x) => x[0] - x[2] >= from && x[0] - x[2] < w.to); return { rps: l.length / ((w.to - from) / 1000), ok: l.filter((x) => x[3] === 200).length / ((w.to - from) / 1000) }; });
  const workers = +(process.env.FPM_GEO_CHILDREN || 2), byStatus = {}; for (const x of fpm) byStatus[x.st] = (byStatus[x.st] || 0) + 1;
  return { cfg: G, seconds: { with: seconds(true), without: seconds(false) }, compare,
    locations: { sent: sent.length, replies: geoReplies, sent_per_s: r1(late.reduce((a, l) => a + l.rps, 0) / late.length), passed_per_s: r1(late.reduce((a, l) => a + l.ok, 0) / late.length), passed_per_s_rounds: late.map((l) => r1(l.ok)) },
    nginx: ngx, php: { requests: fpm.length, by_status: byStatus, cpu_ms_mean: r1(fpm.reduce((a, x) => a + x.cpu, 0) / Math.max(1, fpm.length)), wall_ms_p50: r1(pct(wallMs, 50)), wall_ms_p95: r1(pct(wallMs, 95)), workers, busy_pct: r1((100 * wallMs.reduce((a, b) => a + b, 0)) / 1000 / (whole * workers)) },
    tracking: { states: geoOut.states }, pressure: geoOut.pressure };
}
const sizeOf = (f) => { try { return fs.statSync(`${process.env.SCALE_WORK}/logs/${f}`).size; } catch { return 0; } };
const geoLogs = { fpm: 0, ngx: 0 };

// ---------------------------------------------------------------- main
if (cfg.geo) await geoPrepare();
// Postgres CPU of the real-time processes' backends (role scale_rt, RT=1): by backend pid from pg_stat_activity
async function rtPgTicks(role = 'scale_rt') {
  // role '*': every backend of THIS database (the pooler's server connections live for the whole run), so the figure
  // stays clean when another database of the same cluster is busy (cpu_s.postgres counts every postgres process of the box)
  const pids = (await psql(`select pid from pg_stat_activity where ${role === '*' ? `datname='${DB}' and pid<>pg_backend_pid()` : `usename='${role}'`}`)).split('\n').filter(Boolean);
  const out = {};
  for (const pid of pids) try { const st = fs.readFileSync(`/proc/${pid}/stat`, 'utf8'); const f = st.slice(st.lastIndexOf(')') + 2).split(' '); out[pid] = +f[11] + +f[12]; } catch {}
  return out;
}
const rtPg0 = await rtPgTicks(); const repPg0 = await rtPgTicks('scale_rep'); const dbPg0 = await rtPgTicks('*');
const cpu0 = await cpuSnap(); const db0 = (await psql(dbStatSql)).split('|').map(Number);
const lunchStores = take(cfg.lunch?.stores, posStores), pollStores = take(cfg.poll?.stores, posStores);
const needShift = new Set([...(cfg.lunch ? lunchStores : []), ...(cfg.sync || cfg.hub ? posStores : []), ...(cfg.probe || cfg.probe304 ? [posStores.filter((x) => x.grp === 1).sort((a, b) => b.pos_per_day - a.pos_per_day)[0]] : [])]);
if (args.pgss) await psql('select pg_stat_statements_reset()');
// open a shift on every till that takes money (real API path), 6 at a time; not counted in the scenario stats window
const setup = [...needShift].flatMap((s) => s.tills);
for (let i = 0; i < setup.length; i += 6) await Promise.all(setup.slice(i, i + 6).map(ensureShift));
// M2 screens: register them, open their sockets (cfg.client.refresh = 'ws') during setup, outside the stats window
if (cfg.poll && cfg.client?.cond) pollStores.forEach((s) => (cfg.client.rules === 'paced' ? pollStoreM2b : pollStoreM2)(s, cfg.poll));
if (cfg.client?.refresh === 'ws') for (let i = 0; i < devs.length; i += 10) await Promise.all(devs.slice(i, i + 10).map(openSocket));
const rtSetup = { ...rt };
const redis0 = await redisStats();
const setupMs = now();
samples.length = 0; for (const k of Object.keys(errors)) if (k.startsWith('POST /pos/shifts') || k.startsWith('GET /pos/shifts')) delete errors[k];
geoLogs.fpm = sizeOf('php-fpm-access.log'); geoLogs.ngx = sizeOf('nginx-access.log');
const shift0 = now(); S0 = shift0;
const jobs = [sampleActivity()];
if (cfg.lunch) lunchStores.forEach((s) => s.tills.forEach((t, i) => jobs.push(lunchTill(s, t, i, cfg.lunch))));
if (cfg.poll && !cfg.client?.cond) pollStores.forEach((s) => jobs.push(...pollStore(s, cfg.poll)));
if (cfg.poll && cfg.client?.cond) devs.forEach((d) => jobs.push(d.start()));
if (cfg.reports) take(cfg.reports.owners, posStores.concat(mktStores)).forEach((s) => jobs.push(owner(s, cfg.reports)));
if (cfg.market) take(cfg.market.customers, T.customers).forEach((tok, i) => jobs.push((cfg.market.mode === 'm2' ? customerM2 : customer)(tok, i, cfg.market)));
if (cfg.probe304) jobs.push(probe304(cfg.probe304).then(() => { S0 = -1e15; }));
if (cfg.sync) take(cfg.sync.tills, posStores.flatMap((s) => s.tills.map((t) => [s, t]))).forEach(([s, t]) => jobs.push(syncBurst(s, t, cfg.sync)));
if (cfg.hub) take(cfg.hub.stores, posStores).forEach((s) => jobs.push(hubStore(s, cfg.hub)));
if (cfg.probe) jobs.push(probe(cfg.probe).then(() => { S0 = -1e15; }));
// waves A1-A3
const fast = cfg.sweep || cfg.owner || cfg.nightly ? fastSampler(cfg.sample_ms || 200) : null;
if (cfg.sweep) jobs.push(sweepLoop(cfg.sweep));
if (cfg.sweep?.receipts_s) stockStores.filter((x) => x.stock_mode === 'full' && x.ingredients?.length).forEach((x) => jobs.push(stockClerk(x, cfg.sweep)));
if (cfg.owner) take(cfg.owner.stores, stockStores).forEach((x) => jobs.push(ownerScreens(x, cfg.owner)));
if (cfg.nightly) jobs.push(nightly(cfg.nightly).then(() => { S0 = -1e15; }));
if (cfg.geo) jobs.push(geoRounds().then(() => { S0 = -1e15; }));
await Promise.all(jobs);
fast?.stop();
const wall = (now() - shift0) / 1000;
const redis1 = await redisStats();
const rtPg1 = await rtPgTicks();
const rtPgS = Object.entries(rtPg1).reduce((a, [pid, t]) => a + t - (rtPg0[pid] || 0), 0) / 100;
const repPg1 = await rtPgTicks('scale_rep');
const dbPg1 = await rtPgTicks('*');
const dbPgS = Object.entries(dbPg1).reduce((a, [pid, t]) => a + t - (dbPg0[pid] || 0), 0) / 100;
const repPgS = Object.entries(repPg1).reduce((a, [pid, t]) => a + t - (repPg0[pid] || 0), 0) / 100;
for (const d of devs) try { d.ws?.close(); } catch {}
const cpu1 = await cpuSnap(); const db1 = (await psql(dbStatSql)).split('|').map(Number);
const hz = 100;
const scen = samples.filter((x) => x[0] >= shift0);
const res = {
  label: args.label || '', cfg, wall_s: +wall.toFixed(1), setup_s: +(setupMs / 1000).toFixed(1),
  requests: scen.length, rps: +(scen.length / wall).toFixed(2),
  endpoints: summarize(scen, wall),
  by_group: Object.fromEntries(['pos', 'poll', 'report', 'mkt', 'sync', 'hub', 'rt', 'owner', 'stock', 'geo', 'checkout'].map((g) => [g, scen.filter((x) => x[4] === g).length]).filter(([, n]) => n)),
  errors, retry_after: retryAfter, sync_outcomes: syncOutcome,
  sync_drain_ms: drain.length ? { n: drain.length, p50: pct(drain.sort((a, b) => a - b), 50), p95: pct(drain, 95), max: drain[drain.length - 1] } : undefined,
  cpu_s: Object.fromEntries(Object.keys(cpu1).map((k) => [k, +((cpu1[k] - cpu0[k]) / hz).toFixed(2)])),
  postgres_rt_s: rtPgS, postgres_reports_s: repPgS, postgres_db_s: dbPgS,
  redis: { commands: redis1.cmds - redis0.cmds, cmd_per_s: +((redis1.cmds - redis0.cmds) / wall).toFixed(1), net_in: redis1.in - redis0.in, net_out: redis1.out - redis0.out, top: Object.fromEntries(Object.entries(redis1.by).map(([k, v]) => [k, v - (redis0.by[k] || 0)]).filter(([, v]) => v > 0).sort((a, b) => b[1] - a[1]).slice(0, 12)) },
  realtime: cfg.client ? { rules: cfg.client.rules || 'm2', till: cfg.client.rules === 'paced' ? cfg.client.till || 'alt' : undefined, event_names: eventNames, setup: rtSetup, run: Object.fromEntries(Object.entries(rt).map(([k, v]) => [k, v - (rtSetup[k] || 0)])), reads_by_kind: cfg.client.rules === 'paced' ? readsByKind : undefined, screens: devs.length } : undefined,
  probe304: probe304Out,
  db: Object.fromEntries(['xacts', 'tup_ins', 'tup_upd', 'tup_del', 'tup_returned', 'tup_fetched', 'blks_hit', 'blks_read'].map((k, i) => [k, db1[i] - db0[i]])),
  activity: activity.length ? { samples: activity.length, max_conn: Math.max(...activity.map((a) => a[1])), max_active: Math.max(...activity.map((a) => a[2])), lock_wait_samples: activity.filter((a) => a[3] > 0).length, max_idle_in_tx: Math.max(...activity.map((a) => a[4])) } : undefined,
};
// waves A1-A3: the sweeps of the run, and the till's writes while a sweep was running against the rest of the run
if (fast) res.db_fast = fast.summary();
if (cfg.sweep) {
  const inSweep = (x) => sweepRuns.some((r) => x[0] >= r.from && x[0] <= r.to);
  const pos = scen.filter((x) => x[4] === 'pos');
  const part = (list) => ({ secs: null, all: dist(list.map((x) => x[2])), endpoints: Object.fromEntries(['POST /pos/orders', 'POST /pos/orders/:id/rounds', 'POST /pos/orders/:id/send', 'POST /pos/orders/:id/bills', 'POST /pos/bills/:id/payments', 'POST /pos/orders/:id/close'].map((l) => [l, dist(list.filter((x) => x[1] === l).map((x) => x[2]))])) });
  const all = sweepRuns.flatMap((r) => r.jobs);
  const since = sweepRuns.length ? new Date(Math.min(...sweepRuns.map((r) => r.wallStart)) - 1000).toISOString().slice(0, 19).replace('T', ' ') : null;
  res.sweep = {
    backlog_rows: cfg.sweep.backlog_rows ?? null,
    runs: sweepRuns.map(({ jobs: j, from, to, wallStart, ...r }) => ({ ...r, ...jobStats(j) })),
    per_store: jobStats(all), sweep_seconds: +(sweepRuns.reduce((a, r) => a + r.to - r.from, 0) / 1000).toFixed(1),
    slowest: all.slice().sort((a, b) => b.wall_ms - a.wall_ms).slice(0, 5).map(({ store_id, wall_ms, stmts, sql_ms, lock_ms }) => ({ store_id, wall_ms, stmts, sql_ms, lock_ms })),
    written: since ? { cost_rows: +(await psql(`select count(*) from order_item_costs where computed_at >= '${since}'`)), stock_movements: +(await psql(`select count(*) from stock_movements where posted_at >= '${since}' and source_type='order_item'`)) } : null,
    till_during_sweep: part(pos.filter(inSweep)), till_no_sweep: part(pos.filter((x) => !inSweep(x))),
  };
}
if (cfg.nightly) res.nightly = nightlyOut;
if (cfg.geo) res.geo = geoReport();
// spike phases (market window) for the POS endpoints
if (cfg.market?.start_s !== undefined) {
  const a = shift0 + cfg.market.start_s * 1000, b = shift0 + (cfg.market.end_s || DURATION / 1000) * 1000;
  const ph = { before: scen.filter((x) => x[0] < a), during: scen.filter((x) => x[0] >= a && x[0] < b), after: scen.filter((x) => x[0] >= b) };
  res.phases = {};
  for (const [k, list] of Object.entries(ph)) {
    const secs = Math.max(1, ((k === 'before' ? a - shift0 : k === 'during' ? b - a : shift0 + wall * 1000 - b)) / 1000);
    const pos = list.filter((x) => x[4] === 'pos' || x[4] === 'poll');
    const lat = pos.map((x) => x[2]).sort((p, q) => p - q);
    const mkt = list.filter((x) => x[4] === 'mkt'), mst = {};
    for (const x of mkt) mst[x[3]] = (mst[x[3]] || 0) + 1;
    const mlat = mkt.filter((x) => x[3] >= 200 && x[3] < 300).map((x) => x[2]).sort((p, q) => p - q);
    res.phases[k] = { secs: +secs.toFixed(0), total_rps: +(list.length / secs).toFixed(1), till_n: lat.length, till_p50: pct(lat, 50), till_p95: pct(lat, 95), till_p99: pct(lat, 99), endpoints: summarize(pos, secs),
      mkt_status: mst, mkt_ok_p50: pct(mlat, 50), mkt_ok_p95: pct(mlat, 95) };
  }
}
if (args.pgss) {
  const q = (order) => `select round(total_exec_time::numeric,1) total_ms, calls, round(mean_exec_time::numeric,3) mean_ms, round(100*shared_blks_hit::numeric/nullif(shared_blks_hit+shared_blks_read,0),1) hit_pct, rows, left(regexp_replace(query, '\\s+', ' ', 'g'), 400) q from pg_stat_statements where dbid=(select oid from pg_database where datname='${DB}') and query not like '%pg_stat%' order by ${order} desc limit 25`;
  fs.writeFileSync(args.out.replace(/\.json$/, '.pgss.txt'), `== by total time\n${await psql(q('total_exec_time'))}\n\n== by mean time (calls>=5)\n${await psql(q('mean_exec_time').replace('order by', 'and calls>=5 order by'))}\n\n== totals\n${await psql(`select sum(calls), round(sum(total_exec_time)::numeric) from pg_stat_statements where dbid=(select oid from pg_database where datname='${DB}')`)}\n`);
  res.pgss_calls_total = +(await psql(`select sum(calls) from pg_stat_statements where dbid=(select oid from pg_database where datname='${DB}') and query not like '%pg_stat%'`));
  // RT=1: the queue worker / Reverb / heartbeat connect as their own role (server.sh: scale_rt, direct as in compose),
  // so the web requests' statements are split from the broadcast jobs'
  res.pgss_by_role = Object.fromEntries((await psql(`select r.rolname, sum(calls), round(sum(total_exec_time)::numeric) from pg_stat_statements s join pg_roles r on r.oid=s.userid where dbid=(select oid from pg_database where datname='${DB}') and query not like '%pg_stat%' group by 1`)).split('\n').filter(Boolean).map((l) => { const [r, c, t] = l.split('|'); return [r, { calls: +c, ms: +t }]; }));
  const rtCalls = (res.pgss_by_role.scale_rt?.calls || 0) + (res.pgss_by_role.scale_rep?.calls || 0);
  res.statements_per_request = +((res.pgss_calls_total - rtCalls) / Math.max(1, res.requests)).toFixed(1);
  fs.appendFileSync(args.out.replace(/\.json$/, '.pgss.txt'), `\n== by role (scale_rt = queue worker, Reverb, heartbeat)\n${JSON.stringify(res.pgss_by_role)}\n\n== scale_rt (broadcast jobs) top statements\n${await psql(`select round(total_exec_time::numeric,1) total_ms, calls, round(mean_exec_time::numeric,3) mean_ms, left(regexp_replace(query, '\\s+', ' ', 'g'), 300) q from pg_stat_statements where userid=(select oid from pg_roles where rolname='scale_rt') and dbid=(select oid from pg_database where datname='${DB}') order by calls desc limit 12`)}\n\n== scale_rep (reports worker: cost + stock sweep, nightly owner reports) top statements by total time\n${await psql(`select round(total_exec_time::numeric,1) total_ms, calls, round(mean_exec_time::numeric,3) mean_ms, round(max_exec_time::numeric,1) max_ms, rows, shared_blks_hit+shared_blks_read blks, left(regexp_replace(query, '\\s+', ' ', 'g'), 500) q from pg_stat_statements where userid=(select oid from pg_roles where rolname='scale_rep') and dbid=(select oid from pg_database where datname='${DB}') order by total_exec_time desc limit 20`)}\n`);
}
fs.writeFileSync(args.out, JSON.stringify(res, null, 1));
const brief = Object.entries(res.endpoints).map(([k, v]) => `${k.padEnd(36)} n=${String(v.n).padStart(5)} rps=${String(v.rps).padStart(6)} p50=${v.p50} p95=${v.p95} p99=${v.p99} err%=${v.err_pct}${v.sent_inm || v.status[304] ? ` 304%=${v.pct304} inm=${v.sent_inm} full=${v.sent_full} p50_200=${v.p50_200} p50_304=${v.p50_304}` : ''} kB=${Math.round(v.body_bytes / 1024)} st=${JSON.stringify(v.status)}`).join('\n');
console.log(`${res.label} wall=${res.wall_s}s req=${res.requests} rps=${res.rps} cpu php=${res.cpu_s.php}s pg=${res.cpu_s.postgres}s pgbouncer=${res.cpu_s.pgbouncer}s nginx=${res.cpu_s.nginx}s redis=${res.cpu_s.redis}s reverb=${res.cpu_s.reverb}s queue=${res.cpu_s.queue}s scheduler=${res.cpu_s.scheduler}s reports=${res.cpu_s.reports}s pg_rt=${res.postgres_rt_s}s pg_reports=${res.postgres_reports_s}s pg_this_db=${res.postgres_db_s}s xacts=${res.db.xacts} conn_max=${res.activity?.max_conn} lockwaits=${res.activity?.lock_wait_samples} stmts/req=${res.statements_per_request}\nby_group: ${JSON.stringify(res.by_group)} pgss_by_role: ${JSON.stringify(res.pgss_by_role)}\nredis: ${JSON.stringify(res.redis)}\nrealtime: ${JSON.stringify(res.realtime)}\n${brief}\nerrors: ${JSON.stringify(errors).slice(0, 1500)}\nretry_after: ${JSON.stringify(retryAfter)}\nsync: ${JSON.stringify(syncOutcome)}${res.phases ? `\nphases: ${JSON.stringify(Object.fromEntries(Object.entries(res.phases).map(([k, v]) => [k, { secs: v.secs, rps: v.total_rps, till_n: v.till_n, till_p50: v.till_p50 && +v.till_p50.toFixed(1), till_p95: v.till_p95 && +v.till_p95.toFixed(1), till_p99: v.till_p99 && +v.till_p99.toFixed(1), mkt_status: v.mkt_status, mkt_ok_p50: v.mkt_ok_p50 && +v.mkt_ok_p50.toFixed(1), mkt_ok_p95: v.mkt_ok_p95 && +v.mkt_ok_p95.toFixed(1) }])))}` : ''}${probe304Out ? `\nprobe304:\n${Object.entries(probe304Out).map(([k, v]) => `${k.padEnd(34)} ${JSON.stringify(v)}`).join('\n')}` : ''}`);
if (res.db_fast) console.log(`db_fast: ${JSON.stringify(res.db_fast)}`);
if (res.sweep) {
  const b3 = (d) => (d?.n ? `n=${d.n} p50=${d.p50} p95=${d.p95} p99=${d.p99} max=${d.max}` : 'n=0');
  console.log(`sweep: backlog_rows=${res.sweep.backlog_rows} runs=${res.sweep.runs.length} sweep_seconds=${res.sweep.sweep_seconds} written=${JSON.stringify(res.sweep.written)}\n${res.sweep.runs.map((r) => `  at ${r.at_s}s: ${r.command} | command ${r.command_ms} ms, drained in ${r.drained_ms} ms, jobs=${r.jobs} ${JSON.stringify(r.by_status)} per store wall ms ${b3(r.wall_ms)} sum=${r.wall_ms.sum}, stmts p50=${r.stmts.p50} sum=${r.stmts.sum}, sql ms sum=${r.sql_ms.sum}, ledger lock: ${r.lock_calls} takes, wait sum=${r.lock_wait_ms.sum} ms max=${r.lock_wait_max_ms} ms`).join('\n')}
  per store (all runs): wall ms ${b3(res.sweep.per_store.wall_ms)}; slowest ${JSON.stringify(res.sweep.slowest)}
  till while a sweep ran : all ${b3(res.sweep.till_during_sweep.all)} | order ${b3(res.sweep.till_during_sweep.endpoints['POST /pos/orders'])} | payment ${b3(res.sweep.till_during_sweep.endpoints['POST /pos/bills/:id/payments'])}
  till with no sweep     : all ${b3(res.sweep.till_no_sweep.all)} | order ${b3(res.sweep.till_no_sweep.endpoints['POST /pos/orders'])} | payment ${b3(res.sweep.till_no_sweep.endpoints['POST /pos/bills/:id/payments'])}`);
}
if (res.nightly) console.log(`nightly: ${JSON.stringify(res.nightly)}`);
if (res.geo) {
  const g = res.geo, side = (c) => `n=${c.n.without}/${c.n.with} p50 ${c.p50.without} -> ${c.p50.with} ms, p95 ${c.p95.without} -> ${c.p95.with} ms | change by pairs, median: p50 ${c.change_pct.p50.median} % (${c.change_pct.p50.pairs.join(', ')}), p95 ${c.change_pct.p95.median} % (${c.change_pct.p95.pairs.join(', ')}) | the quiet rounds differ by ${c.spread_of_quiet_rounds_pct.p50} % / ${c.spread_of_quiet_rounds_pct.p95} % | errors ${c.errors}`;
  console.log(`geo: ${g.cfg.rounds} pairs of ${g.cfg.round_s} s, without -> with the couriers' load
  till     : ${side(g.compare.till)}
  checkout : ${side(g.compare.checkout)}
  locations: ${g.locations.sent} sent; in the second half of a round ${g.locations.sent_per_s}/s sent, ${g.locations.passed_per_s}/s let through (${g.locations.passed_per_s_rounds.join(', ')}); ${JSON.stringify(g.locations.replies)}
  nginx    : ${JSON.stringify(g.nginx)}; PHP saw ${g.php.requests} ${JSON.stringify(g.php.by_status)}
  handler  : CPU ${g.php.cpu_ms_mean} ms on average, wall p50 ${g.php.wall_ms_p50} p95 ${g.php.wall_ms_p95} ms; ${g.php.workers} workers busy ${g.php.busy_pct} %
  tracking : ${JSON.stringify(g.tracking.states)}
  pressure : ${JSON.stringify(g.pressure)}`);
}
process.exit(0);
