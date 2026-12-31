#!/usr/bin/env node
// links.rizqim.uz checks, Node built-ins only. Builds the site into a temporary folder and serves it with a real nginx
// (on PATH, or NGINX_BIN) using the shipped nginx.conf.
//   node tests/check.mjs        exit 1 on any failure
import { execFileSync, spawn, spawnSync } from 'node:child_process';
import { readFileSync, writeFileSync, existsSync, mkdtempSync, mkdirSync, rmSync, readdirSync, chmodSync } from 'node:fs';
import { createHash } from 'node:crypto';
import { createServer } from 'node:net';
import { tmpdir } from 'node:os';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';
import { runInNewContext } from 'node:vm';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const errors = [];
let checks = 0;
const ok = (cond, msg) => { checks++; if (!cond) errors.push(msg); };

const tmp = mkdtempSync(join(tmpdir(), 'rz-links-'));
chmodSync(tmp, 0o755); // nginx workers run as another user when the check runs as root
const FP1 = Array.from({ length: 32 }, (_, i) => (i + 16).toString(16).toUpperCase()).join(':');
const FP2 = Array.from({ length: 32 }, (_, i) => (i + 96).toString(16).toUpperCase()).join(':');
const MINIAPP = 'https://t.me/rizqimbot';

let n = 0;
function build(env) {
  const out = join(tmp, `out${++n}`);
  const clean = { ...process.env };
  for (const k of ['ANDROID_CERT_SHA256', 'ANDROID_PACKAGE', 'MINIAPP_URL', 'LINKS_TEST_MODE']) delete clean[k];
  const r = spawnSync(process.execPath, [join(ROOT, 'build.mjs'), out], { env: { ...clean, ...env }, encoding: 'utf8' });
  return { out, code: r.status, log: (r.stdout || '') + (r.stderr || '') };
}
const links = (out) => JSON.parse(readFileSync(join(out, 'site/.well-known/assetlinks.json'), 'utf8'));

// --- build rules
for (const env of [{}, { ANDROID_CERT_SHA256: '' }, { ANDROID_CERT_SHA256: ' , ' }, { LINKS_TEST_MODE: '0' }, { LINKS_TEST_MODE: 'true' }]) {
  const b = build(env);
  ok(b.code !== 0 && /ANDROID_CERT_SHA256/.test(b.log), `build must fail on an empty fingerprint: ${JSON.stringify(env)}`);
  ok(!existsSync(join(b.out, 'site')), `a failed build must write no site: ${JSON.stringify(env)}`);
}
for (const bad of ['abc', FP1.slice(3), FP1 + ':AA', `${FP1},zz`]) ok(build({ ANDROID_CERT_SHA256: bad }).code !== 0, `build must fail on fingerprint "${bad}"`);
ok(build({ ANDROID_CERT_SHA256: 'bad', LINKS_TEST_MODE: '1' }).code !== 0, 'test mode must not accept a malformed fingerprint');
ok(build({ ANDROID_CERT_SHA256: FP1, ANDROID_PACKAGE: 'uz.rizqim.app;x' }).code !== 0, 'build must reject a bad package name');
for (const bad of ['http://t.me/x', 'https://evil.example/x', 'https://t.me/x"y']) ok(build({ ANDROID_CERT_SHA256: FP1, MINIAPP_URL: bad }).code !== 0, `build must reject MINIAPP_URL ${bad}`);

const t = build({ LINKS_TEST_MODE: '1' });
ok(t.code === 0, `test-mode build failed: ${t.log}`);
if (t.code === 0) ok(Array.isArray(links(t.out)) && links(t.out).length === 0, 'test mode: assetlinks.json must associate nothing');

const real = build({ ANDROID_CERT_SHA256: `${FP1.toLowerCase()}, ${FP2}` });
ok(real.code === 0, `build failed: ${real.log}`);
if (real.code === 0) {
  const a = links(real.out);
  ok(a.length === 1 && a[0].relation.join() === 'delegate_permission/common.handle_all_urls', 'assetlinks: relation');
  ok(a[0]?.target.namespace === 'android_app' && a[0]?.target.package_name === 'uz.rizqim.app', 'assetlinks: package');
  ok(a[0]?.target.sha256_cert_fingerprints.join() === `${FP1},${FP2}`, 'assetlinks: both fingerprints, upper case');
}

const other = build({ ANDROID_CERT_SHA256: FP1, ANDROID_PACKAGE: 'uz.rizqim.other', MINIAPP_URL: 'https://t.me/other_bot' });
ok(other.code === 0 && links(other.out)[0].target.package_name === 'uz.rizqim.other'
  && readFileSync(join(other.out, 'site/p.html'), 'utf8').includes('package=uz.rizqim.other;')
  && readFileSync(join(other.out, 'site/k.html'), 'utf8').includes('package=uz.rizqim.other;'), 'ANDROID_PACKAGE must reach assetlinks, /p and /k');

// --- /k/: what its script does with the address, run here with a page of our own
const K_HREF = `intent://kod#Intent;scheme=rizqim;package=uz.rizqim.app;S.browser_fallback_url=${encodeURIComponent(MINIAPP)};end`;
let K_HASH = '';
function checkCodePage(html) {
  const script = (/<script>([^]*?)<\/script>/.exec(html) || [])[1] || '';
  ok(script !== '', 'k.html: no script');
  K_HASH = `sha256-${createHash('sha256').update(script).digest('base64')}`;
  ok(!/fetch|XMLHttp|sendBeacon|WebSocket|EventSource|import|eval|Function\(|innerHTML|document\.write|cookie|[sS]torage|location\s*=|location\.(href|assign|replace)|https?:|console/.test(script), 'k.html: the script sends and keeps nothing');

  const open = (hash, { search = '', clipboard = 'yes' } = {}) => {
    const seen = { href: K_HREF, copied: [], address: null, press: [] };
    const link = {
      getAttribute: () => seen.href, setAttribute: (k, v) => { if (k === 'href') seen.href = v; },
      addEventListener: (type, f) => { if (type === 'click') seen.press.push(f); },
    };
    const location = { hash, search, pathname: '/k/' };
    const window = {
      location, document: { getElementById: (id) => (html.includes(`id="${id}"`) ? link : null) },
      history: { replaceState: (a, b, url) => { seen.address = url; } },
      navigator: {
        yes: { clipboard: { writeText: (t) => { seen.copied.push(t); return Promise.resolve(); } } },
        refused: { clipboard: { writeText: () => Promise.reject(new Error('NotAllowedError')) } },
        throws: { clipboard: { writeText: () => { throw new Error('x'); } } },
        none: {},
      }[clipboard],
    };
    try {
      runInNewContext(script, window);
      seen.before = seen.copied.length;
      let kept = true;
      for (const f of seen.press) f({ preventDefault: () => { kept = false; } });
      seen.goes = kept; // the press must still follow the link
    } catch (e) { seen.error = String(e); }
    return seen;
  };

  const withCode = K_HREF.replace('#Intent;', '#482193#Intent;');
  for (const clipboard of ['yes', 'refused', 'throws', 'none']) {
    const s = open('#482193', { clipboard });
    ok(!s.error && s.goes, `/k/#482193, clipboard ${clipboard}: ${s.error || 'the press does not follow the link'}`);
    ok(s.href === withCode, `/k/#482193, clipboard ${clipboard}: opens "${s.href}"`);
    ok(s.address === '/k/', `/k/#482193: the address keeps "${s.address}"`);
    ok(s.before === 0 && s.copied.join() === (clipboard === 'yes' ? '482193' : ''), `/k/#482193, clipboard ${clipboard}: copied "${s.copied}"`);
  }
  for (const hash of ['', '#', '#48219', '#4821930', '#48219a', '# 482193', '#482193 ', '#482193\n', '#482193#Intent;package=evil;end', '#%34%38%32%31%39%33', '#٤٨٢١٩٣', '#code=482193', '#javascript:alert(1)', '#"><script>']) {
    const s = open(hash);
    ok(!s.error && s.href === K_HREF && s.copied.length === 0, `/k/${JSON.stringify(hash)}: opens "${s.href}", copied "${s.copied}" ${s.error || ''}`);
    ok(hash === '' || s.address === '/k/', `/k/${JSON.stringify(hash)}: the address keeps it`);
  }
  ok(open('#482193', { search: '?phone=1' }).address === '/k/', '/k/?…#482193: the address is only the path');
}

// --- static rules of the built site
if (real.code === 0) {
  const site = join(real.out, 'site');
  for (const f of readdirSync(site).filter((x) => x.endsWith('.html'))) {
    const s = readFileSync(join(site, f), 'utf8');
    const page = f === 'k.html' ? s.replace(/<script>[^]*?<\/script>/, '') : s; // its one script is checked below
    ok(!/<script|javascript:|\son[a-z]+=|\sstyle=|<style/i.test(page), `${f}: no script and no inline style`);
    ok(!/<(img|iframe|object|embed|video|audio|source|form)\b|\ssrc=|http-equiv="refresh"/i.test(s), `${f}: no extra resources or redirects`);
    for (const m of s.matchAll(/<link\b[^>]*href="([^"]+)"/g)) ok(m[1] === '/style.css', `${f}: only the local stylesheet, not ${m[1]}`);
    for (const lang of ['uz', 'ru', 'en']) ok(s.includes(`lang="${lang}"`), `${f}: ${lang} text missing`);
    ok(/[а-яё]{4}/i.test(s), `${f}: no Russian text`);
    ok(!/muvaffaqiyat|to['’‘ʻ]landi|qabul qilindi|rahmat|успеш|оплачен|оплата прошла|принят|спасибо|success|\bpaid\b|thank/i.test(s), `${f}: must not claim that the payment succeeded`);
  }
  checkCodePage(readFileSync(join(site, 'k.html'), 'utf8'));
  const css = readFileSync(join(site, 'style.css'), 'utf8');
  ok(!/url\(|@import|var\(|display:\s*(flex|grid)/.test(css), 'style.css: no requests, no features an old Android browser lacks');
}

// --- serving through nginx with the shipped configuration
const freePort = () => new Promise((res) => { const s = createServer(); s.listen(0, '127.0.0.1', () => { const { port } = s.address(); s.close(() => res(port)); }); });
let nginx;
async function serve() {
  const bin = process.env.NGINX_BIN || 'nginx';
  try { execFileSync(bin, ['-v'], { stdio: 'ignore' }); } catch { ok(false, 'nginx is required for this check (install it or set NGINX_BIN)'); return null; }
  const port = await freePort();
  const run = join(tmp, 'run');
  mkdirSync(run, { recursive: true });
  chmodSync(run, 0o777);
  const server = readFileSync(join(real.out, 'nginx.conf'), 'utf8')
    .replace('listen 8080;', `listen 127.0.0.1:${port};`)
    .replace('root /usr/share/nginx/html;', `root ${join(real.out, 'site')};`);
  writeFileSync(join(run, 'main.conf'), `daemon off; pid ${run}/pid; error_log ${run}/main-error.log info;
events {}
http {
  include /etc/nginx/mime.types; default_type application/octet-stream;
  access_log ${run}/access.log;
  client_body_temp_path ${run}/b; proxy_temp_path ${run}/pr; fastcgi_temp_path ${run}/f; uwsgi_temp_path ${run}/u; scgi_temp_path ${run}/s;
${server}
}
`);
  nginx = spawn(bin, ['-p', run, '-c', join(run, 'main.conf'), '-e', join(run, 'start-error.log')], { stdio: 'ignore' });
  const base = `http://127.0.0.1:${port}`;
  for (let i = 0; i < 50; i++) {
    try { await fetch(`${base}/healthz`); return { base, run }; } catch { await new Promise((r) => setTimeout(r, 100)); }
  }
  ok(false, 'nginx did not start: ' + (existsSync(join(run, 'start-error.log')) ? readFileSync(join(run, 'start-error.log'), 'utf8') : ''));
  return null;
}

try {
  const srv = real.code === 0 ? await serve() : null;
  if (srv) {
    const get = async (path) => { const r = await fetch(srv.base + path, { redirect: 'manual' }); return { r, body: await r.text() }; };
    const uuid = '018f3c2a-7b1d-7c44-9a10-5f2e8d9b0c11';
    const uuid2 = 'A0EEBC99-9C0B-4EF8-BB6D-6BB9BD380A11';
    const fallback = encodeURIComponent(MINIAPP);
    const intent = (id) => `intent://pay/${id}#Intent;scheme=rizqim;package=uz.rizqim.app;S.browser_fallback_url=${fallback};end`;

    const headers = (r, path, script = '') => {
      const csp = r.headers.get('content-security-policy') || '';
      ok(csp === `default-src 'none'; ${script}style-src 'self'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'`, `${path}: CSP "${csp}"`);
      ok(r.headers.get('referrer-policy') === 'no-referrer', `${path}: Referrer-Policy`);
      ok(r.headers.get('x-content-type-options') === 'nosniff', `${path}: nosniff`);
      ok(r.headers.get('cache-control') === 'no-store', `${path}: Cache-Control`);
      ok(/noindex/.test(r.headers.get('x-robots-tag') || ''), `${path}: noindex`);
      ok(!/\d/.test(r.headers.get('server') || ''), `${path}: server version`);
    };

    for (const [path, id] of [[`/p/${uuid}`, uuid], [`/p/${uuid2}`, uuid2], [`/p/${uuid}/`, uuid], [`/p/${uuid}?payment_status=2&click_trans_id=5`, uuid]]) {
      const { r, body } = await get(path);
      ok(r.status === 200 && /^text\/html; charset=utf-8/i.test(r.headers.get('content-type') || ''), `${path}: 200 html`);
      headers(r, path);
      const hrefs = [...body.matchAll(/<a\b[^>]*href="([^"]+)"/g)].map((m) => m[1]);
      ok(hrefs.join(' ') === `${intent(id)} ${MINIAPP}`, `${path}: links are "${hrefs.join(' ')}"`);
      ok(!body.includes('__ORDER__') && !body.includes('rizqim://') && !body.includes('click_trans_id'), `${path}: leftover or echoed text`);
    }

    // Back to the screen of the sign-in code: one page for everybody, the code is only in the fragment (which never comes here)
    let kod = null;
    for (const path of ['/k/', '/k', '/k/?code=135790&phone=998901234567']) {
      const { r, body } = await get(path);
      ok(r.status === 200 && /^text\/html; charset=utf-8/i.test(r.headers.get('content-type') || ''), `${path}: 200 html`);
      headers(r, path, `script-src '${K_HASH}'; `);
      ok(!r.headers.has('set-cookie'), `${path}: no cookie`);
      const hrefs = [...body.matchAll(/<a\b[^>]*href="([^"]+)"/g)].map((m) => m[1]);
      ok(hrefs.join(' ') === K_HREF, `${path}: one button, not "${hrefs.join(' ')}"`);
      for (const words of ['Kodni ilovaga yozing', 'Введите код в приложении', 'Type the code in the app', 'Ilovaga qaytish']) ok(body.includes(words), `${path}: "${words}" missing`);
      ok(!/<(input|textarea|select|button|form)\b|contenteditable/i.test(body) && !body.includes('135790'), `${path}: it takes no code and echoes nothing`);
      kod ??= body;
      ok(body === kod, `${path}: the same page for everybody`);
    }

    const plain = ['/k/123456', '/k/x', '/kk', '/x/k/', '/k.html', '/', '/p', '/p/', '/p/123', `/p/${uuid}x`, `/p/${uuid}/x`, `/x/p/${uuid}`, '/p/%22%3E%3Cscript%3E', `/s/${uuid}`, `/o/${uuid}`, '/p.html', '/index.html', '/a/b/c'];
    for (const path of plain) {
      const { r, body } = await get(path);
      ok(r.status === 200 && /^text\/html/.test(r.headers.get('content-type') || ''), `${path}: 200 html, got ${r.status}`);
      headers(r, path);
      ok(!body.includes('intent:') && !body.includes('__ORDER__') && !body.includes('<script') && body.includes(`href="${MINIAPP}"`), `${path}: must be the plain page`);
    }

    const al = await get('/.well-known/assetlinks.json');
    ok(al.r.status === 200 && al.r.headers.get('content-type') === 'application/json' && JSON.parse(al.body)[0].target.package_name === 'uz.rizqim.app', 'assetlinks.json served as JSON');
    const css = await get('/style.css');
    ok(css.r.status === 200 && /^text\/css/.test(css.r.headers.get('content-type') || ''), 'style.css served');
    ok((await get('/healthz')).r.status === 200, '/healthz');
    ok((await get('/favicon.ico')).r.status === 204, '/favicon.ico: empty');
    await get(`/p/${uuid}/missing.css`);
    await fetch(`${srv.base}/p/${uuid}`, { method: 'POST' });

    nginx.kill('SIGQUIT');
    await new Promise((r) => nginx.on('exit', r));
    nginx = null;
    ok(readFileSync(join(srv.run, 'access.log'), 'utf8') === '', 'no request may be written to the access log');
    for (const f of ['main-error.log', 'start-error.log']) {
      const p = join(srv.run, f);
      ok(!existsSync(p) || !readFileSync(p, 'utf8').toLowerCase().includes(uuid), `${f}: the order id was logged`);
    }
  }

  const docker = existsSync(join(ROOT, 'Dockerfile')) ? readFileSync(join(ROOT, 'Dockerfile'), 'utf8') : '';
  ok(/^ARG ANDROID_CERT_SHA256=?$/m.test(docker) && /^ARG LINKS_TEST_MODE=?$/m.test(docker), 'Dockerfile: fingerprint and test mode are empty by default');
  ok(/node build\.mjs/.test(docker), 'Dockerfile: the image is built by build.mjs');
} finally {
  if (nginx) nginx.kill('SIGKILL');
  rmSync(tmp, { recursive: true, force: true });
}

if (errors.length) { errors.forEach((e) => console.error('ERROR:', e)); console.error(`${errors.length} of ${checks} checks failed`); process.exit(1); }
console.log(`ok: ${checks} checks`);
