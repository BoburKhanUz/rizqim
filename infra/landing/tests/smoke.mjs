#!/usr/bin/env node
// Browser smoke test (Playwright is NOT a dependency of this folder: it reuses the one in partner/web, or PLAYWRIGHT_REQUIRE_FROM).
//   node infra/landing/tests/smoke.mjs        (Chromium: PW_CHROMIUM_PATH if set, else Playwright's own)
// Serves infra/landing/site with tests/serve.mjs, mocks /api/v1 and checks both pages at 375 and 1440 px, the language
// switch, the two-step form and its states (field errors, sending, success, server 422, 429, network error + retry).
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';
import assert from 'node:assert/strict';
import { start } from './serve.mjs';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..', '..');
const require = createRequire(process.env.PLAYWRIGHT_REQUIRE_FROM || join(root, 'partner/web/package.json'));
const { chromium } = require('playwright');

const srv = await start(0);
const base = `http://127.0.0.1:${srv.address().port}`;
const browser = await chromium.launch({ executablePath: process.env.PW_CHROMIUM_PATH || undefined });
let passed = 0;
const ok = (name) => { passed++; console.log('ok -', name); };
const REGIONS = { success: true, data: { regions: [{ id: 1, name: 'Toshkent shahri', is_active: true }, { id: 2, name: 'Samarqand', is_active: true }, { id: 9, name: 'Yopiq', is_active: false }], districts: [] } };

async function newPage(width, mock = {}) {
  const ctx = await browser.newContext({ viewport: { width, height: 900 } });
  const page = await ctx.newPage();
  const problems = [];
  page.on('pageerror', (e) => problems.push(e.message));
  page.on('console', (m) => m.type() === 'error' && !/Failed to load resource/.test(m.text()) && problems.push(m.text()));
  const posts = [];
  await page.route('**/api/v1/locations', (r) => (mock.locations ? mock.locations(r) : r.fulfill({ json: REGIONS })));
  await page.route('**/api/v1/store-applications', (r) => { posts.push(JSON.parse(r.request().postData() || '{}')); return mock.apply ? mock.apply(r, posts.length) : r.fulfill({ status: 201, json: { success: true, data: { received: true } } }); });
  return { ctx, page, problems, posts };
}

// 1. both pages, both widths
for (const width of [360, 768, 1440]) {
  for (const path of ['/', '/hamkor', '/maxfiylik', '/shartlar', '/hisobni-ochirish', '/no-such-page']) {
    const { ctx, page, problems } = await newPage(width);
    const resp = await page.goto(base + path);
    assert.equal(resp.status(), path === '/no-such-page' ? 404 : 200, path);
    await page.waitForSelector('html[data-ready]');
    const over = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(over <= 0, `${path} @${width}: horizontal overflow ${over}px`);
    assert.equal(await page.locator('h1').count(), 1, `${path}: one h1`);
    assert.deepEqual(problems, [], `${path}: console/page errors`);
    await ctx.close();
  }
  ok(`pages render without overflow or errors at ${width}px`);
}

// 2. language switch (landing) and persistence
{
  const { ctx, page } = await newPage(1440);
  await page.goto(base + '/');
  await page.waitForSelector('html[data-ready]');
  assert.equal(await page.locator('html').getAttribute('lang'), 'uz');
  assert.match(await page.locator('h1').innerText(), /Sevimli taomlaringiz/);
  await page.locator('.hdr-actions [data-lang="ru"]').click();
  assert.equal(await page.locator('html').getAttribute('lang'), 'ru');
  assert.match(await page.locator('h1').innerText(), /Любимые блюда/);
  assert.match(await page.title(), /Rizqim: заказ/);
  await page.goto(base + '/hamkor');
  await page.waitForSelector('html[data-ready]');
  assert.match(await page.locator('h1').innerText(), /Станьте партнёром/);
  // FAQ: answers come from the dictionary, prices in them from site.config.js
  await page.locator('[data-faq="commission"] summary').click();
  assert.match(await page.locator('[data-faq-ans="commission"]').innerText(), /^10% от полной суммы/);
  await page.locator('[data-faq="fiscal"] summary').click();
  assert.match(await page.locator('[data-faq-ans="fiscal"]').innerText(), /^Скоро/);
  // prices: a real table, the same numbers in both languages
  const cells = (row) => page.locator('.plans tbody tr').nth(row).locator('td').allInnerTexts();
  assert.deepEqual((await cells(0)).map((x) => x.replace(/\s/g, ' ')), ['149 000', '249 000', '449 000']);
  assert.deepEqual(await cells(3), ['—', '1', '1']);
  assert.equal(await page.locator('.plans thead th').count(), 3);
  await page.locator('.hdr-actions [data-lang="uz"]').click();
  assert.match(await page.locator('h1').innerText(), /hamkor bo'ling/);
  await ctx.close();
  ok('language switch uz/ru, persistence, FAQ answers, price table');
}

// 3. mobile menu
{
  const { ctx, page } = await newPage(375);
  await page.goto(base + '/');
  await page.waitForSelector('html[data-ready]');
  assert.equal(await page.locator('#mobileNav').isVisible(), false);
  await page.locator('#menuBtn').click();
  assert.equal(await page.locator('#menuBtn').getAttribute('aria-expanded'), 'true');
  assert.equal(await page.locator('#mobileNav').isVisible(), true);
  await ctx.close();
  ok('mobile menu opens');
}

// 4. form
async function step1(page, name = 'Akmal Karimov', phone = '901234567') {
  await page.goto(base + '/hamkor');
  await page.waitForSelector('html[data-ready]');
  await page.fill('#f-owner_name', name);
  await page.fill('#f-phone', phone);
  await page.click('#nextBtn');
}
async function step2(page) {
  await page.fill('#f-name', 'Osh Markazi');
  await page.selectOption('#f-format', 'teahouse');
  await page.selectOption('#f-region', '2');
  await page.fill('#f-tin', '123456789');
  await page.check('#f-consent');
}
{
  const { ctx, page } = await newPage(1440);
  await page.goto(base + '/hamkor');
  await page.waitForSelector('html[data-ready]');
  // field errors on step 1
  await page.fill('#f-phone', '90 123 45');
  await page.click('#nextBtn');
  assert.match(await page.locator('#e-owner_name').innerText(), /Ismingizni kiriting/);
  assert.match(await page.locator('#e-phone').innerText(), /noto'g'ri/);
  assert.equal(await page.locator('#f-phone').getAttribute('aria-invalid'), 'true');
  // phone mask
  await page.fill('#f-phone', '');
  await page.type('#f-phone', '901234567');
  assert.equal(await page.inputValue('#f-phone'), '+998 90 123 45 67');
  // 998 prefix is stripped only after a leading + or when more than 9 digits are present (pasted number)
  for (const [raw, want] of [['+998901234567', '+998 90 123 45 67'], ['998901234567', '+998 90 123 45 67'], ['998123456', '+998 99 812 34 56'], ['99 812 34 56', '+998 99 812 34 56']]) {
    await page.fill('#f-phone', raw);
    await page.dispatchEvent('#f-phone', 'input');
    assert.equal(await page.inputValue('#f-phone'), want, `phone mask for ${raw}`);
  }
  await page.fill('#f-phone', '');
  await page.type('#f-phone', '901234567');
  // empty contacts config: no sample contact or empty footer block is visible
  assert.equal(await page.locator('.contacts').isVisible(), false);
  assert.equal(await page.locator('.social').isVisible(), false);
  assert.equal(await page.locator('a[href^="tel:"]').count(), 0);
  await page.fill('#f-owner_name', 'Akmal Karimov');
  await page.click('#nextBtn');
  assert.equal(await page.locator('#f-name').isVisible(), true);
  // regions come from the API and skip inactive ones (the request is async: wait until it has filled the select)
  await page.waitForFunction(() => document.querySelectorAll('#f-region option').length > 1);
  assert.deepEqual(await page.locator('#f-region option').allInnerTexts(), ['Tanlang', 'Toshkent shahri', 'Samarqand']);
  assert.equal(await page.locator('#f-format option').count(), 9);
  // step 2 errors incl. consent
  await page.click('#submitBtn');
  assert.match(await page.locator('#e-name').innerText(), /Joy nomini/);
  assert.match(await page.locator('#e-region').innerText(), /Viloyat/);
  assert.match(await page.locator('#e-consent').innerText(), /rozilik/);
  await ctx.close();
  ok('form: step 1/2 field errors, phone mask, regions from API');
}
{
  const { ctx, page, posts } = await newPage(375);
  await step1(page);
  await step2(page);
  await page.fill('#f-comment', 'Salom');
  await page.click('#submitBtn');
  await page.waitForSelector('#successArea:not([hidden])');
  assert.match(await page.locator('#successArea').innerText(), /Arizangiz qabul qilindi/);
  assert.equal(await page.locator('#formArea').isHidden(), true);
  assert.deepEqual(posts[0], { name: 'Osh Markazi', format: 'teahouse', owner_name: 'Akmal Karimov', phone: '+998901234567', source: 'website', website: '', region_id: 2, tin: '123456789', comment: 'Salom' });
  await ctx.close();
  ok('form: success screen and exact payload (source=website, honeypot empty, +998 phone)');
}
{
  let release;
  const gate = new Promise((r) => { release = r; });
  const { ctx, page } = await newPage(1440, { apply: async (r) => { await gate; return r.fulfill({ status: 201, json: { success: true } }); } });
  await step1(page); await step2(page);
  await page.click('#submitBtn');
  await page.waitForSelector('#submitBtn[disabled]');
  assert.match(await page.locator('#submitLabel').innerText(), /yuborilmoqda/);
  assert.equal(await page.locator('#submitBtn .spinner').count(), 1);
  release();
  await page.waitForSelector('#successArea:not([hidden])');
  await ctx.close();
  ok('form: sending state disables the button with a spinner');
}
{
  const { ctx, page } = await newPage(1440, { apply: (r) => r.fulfill({ status: 422, json: { success: false, message: 'x', errors: { phone: ["Telefon raqami +998 XX XXX XX XX ko'rinishida bo'lsin."], name: ['Nom noto\'g\'ri'] } } }) });
  await step1(page); await step2(page);
  await page.click('#submitBtn');
  await page.waitForSelector('#e-name:not(:empty)');
  assert.match(await page.locator('#e-name').innerText(), /Nom noto'g'ri/);
  assert.match(await page.locator('#e-phone').innerText(), /ko'rinishida/);
  assert.equal(await page.locator('#f-phone').isVisible(), true, 'goes back to step 1 for a step 1 field');
  await ctx.close();
  ok('form: server 422 messages shown per field');
}
{
  const { ctx, page } = await newPage(1440, { apply: (r) => r.fulfill({ status: 429, json: { message: 'Too many' } }) });
  await step1(page); await step2(page);
  await page.click('#submitBtn');
  await page.waitForSelector('#banner:not([hidden])');
  assert.match(await page.locator('#banner').innerText(), /Keyinroq qayta urinib ko'ring/);
  await ctx.close();
  ok('form: 429 shows "Keyinroq qayta urinib ko\'ring"');
}
{
  const { ctx, page, posts } = await newPage(375, { apply: (r, n) => (n === 1 ? r.abort('failed') : r.fulfill({ status: 201, json: { success: true } })) });
  await step1(page); await step2(page);
  await page.click('#submitBtn');
  await page.waitForSelector('#retryBtn');
  assert.match(await page.locator('#banner').innerText(), /Yuborib bo'lmadi/);
  await page.click('#retryBtn');
  await page.waitForSelector('#successArea:not([hidden])');
  assert.equal(posts.length, 2);
  await ctx.close();
  ok('form: network error with retry, then success');
}
{
  const { ctx, page, posts } = await newPage(1440, { locations: (r) => r.abort('failed') });
  await step1(page);
  await page.waitForSelector('#f-city:visible');
  await page.fill('#f-name', 'Kafe'); await page.fill('#f-city', 'Nukus'); await page.check('#f-consent');
  await page.click('#submitBtn');
  await page.waitForSelector('#successArea:not([hidden])');
  assert.equal(posts[0].city, 'Nukus'); assert.equal(posts[0].region_id, undefined);
  await ctx.close();
  ok('form: free-text city when /locations is unavailable');
}
// 5. self-hosted fonts (Latin and Cyrillic faces) load from /fonts, nothing from other origins
{
  const { ctx, page } = await newPage(1440);
  const hosts = new Set();
  page.on('request', (r) => hosts.add(new URL(r.url()).host));
  await page.goto(base + '/');
  await page.waitForSelector('html[data-ready]');
  await page.evaluate(() => document.fonts.ready);
  const fam = await page.evaluate(() => getComputedStyle(document.querySelector('h1')).fontFamily);
  assert.match(fam, /Rizqim Sans/);
  assert.equal(await page.evaluate(() => document.fonts.check('800 40px "Rizqim Sans"', 'Rizqim')), true, 'latin face loaded');
  await page.locator('.hdr-actions [data-lang="ru"]').click();
  await page.evaluate(() => document.fonts.load('800 40px "Rizqim Sans"', 'Любимые'));
  assert.equal(await page.evaluate(() => [...document.fonts].some((f) => f.family.includes('Rizqim Sans') && f.status === 'loaded' && /U\+0?400/i.test(f.unicodeRange))), true, 'cyrillic face loaded');
  assert.deepEqual([...hosts], [new URL(base).host], 'only same-origin requests');
  await ctx.close();
  ok('fonts: self-hosted Latin + Cyrillic faces, same origin only');
}

// 6. photo slots: the owner's files replace the SVG drawings when enabled in config (fixed aspect box, 1x/2x srcset);
//    a disabled slot keeps the drawing; a missing file falls back to the drawing
{
  const { ctx, page } = await newPage(1440);
  await page.route('**/site.config.js', async (r) => { const res = await r.fetch(); r.fulfill({ response: res, body: (await res.text()) + "\nwindow.RZ_SITE.photos['scooter'] = false; window.RZ_SITE.photos['pos-devices'] = true;\n" }); });
  await page.route('**/img/photos/pos-devices*', (r) => r.fulfill({ status: 404, body: '' }));
  await page.goto(base + '/');
  await page.waitForSelector('html[data-ready]');
  const sf = page.locator('img[data-photo="storefront"]');
  await sf.scrollIntoViewIfNeeded();
  await page.waitForFunction(() => { const i = document.querySelector('img[data-photo="storefront"]'); return i.complete && i.naturalWidth > 0; });
  assert.match(await sf.getAttribute('src'), /\/img\/photos\/storefront\.webp$/);
  assert.match(await sf.getAttribute('srcset'), /storefront-1x\.webp 1x, \/img\/photos\/storefront\.webp 2x/);
  const box = await sf.boundingBox();
  assert.ok(Math.abs(box.width / box.height - 300 / 230) < 0.02, 'photo keeps the slot aspect ratio');
  assert.match(await page.locator('img[data-photo="scooter"]').getAttribute('src'), /\/img\/scooter\.svg$/);
  await page.locator('#restaurants').scrollIntoViewIfNeeded();
  await page.waitForFunction(() => [...document.querySelectorAll('img[data-photo="pos-devices"]')].every((i) => /pos\.svg$/.test(i.getAttribute('src')) && !i.hasAttribute('srcset')));
  await ctx.close();
  ok('photo slots: owner files replace drawings, disabled slot keeps the SVG, missing file falls back');
}

// 7. visit beacon and campaign links (docs/ANALYTICS_PLAN.md 4.2): off by default (no beacon at all); on, one beacon per page
//    load with the normalised utm_*, the referrer's host only and the language; utm_campaign = a code rewrites the bot
//    links to ?start=c_<code>, utm_* follow same-site links and the application body; nothing in cookies or storage
async function withVisits(page, on) {
  await page.route('**/site.config.js', async (r) => { const res = await r.fetch(); r.fulfill({ response: res, body: (await res.text()) + `\nwindow.RZ_SITE.visits = ${on};\n` }); });
}
{
  const { ctx, page } = await newPage(1440);
  const beacons = [];
  await page.route('**/api/v1/landing/visits', (r) => { beacons.push(r.request()); return r.fulfill({ status: 204 }); });
  await page.goto(base + '/?utm_campaign=R7_abc12');
  await page.waitForSelector('html[data-ready]');
  await page.waitForTimeout(300);
  assert.equal(beacons.length, 0, 'visits: false (the default) sends no beacon at all');
  // the bot links still get the campaign code (no collection)
  assert.equal(await page.locator('a[data-cfg-href="botUrl"]').first().getAttribute('href'), 'https://t.me/rizqimbot?start=c_r7_abc12');
  await ctx.close();
  ok('visits: false sends no beacon; bot links still carry ?start=c_<code>');
}
{
  const { ctx, page, posts } = await newPage(1440);
  await withVisits(page, true);
  const beacons = [];
  await page.route('**/api/v1/landing/visits', (r) => { beacons.push({ method: r.request().method(), body: JSON.parse(r.request().postData() || '{}') }); return r.fulfill({ status: 204 }); });
  await page.goto(base + '/?utm_source=Instagram&utm_medium=campaign&utm_campaign=R7_abc12&junk=1', { referer: 'https://www.google.com/search?q=secret' });
  await page.waitForSelector('html[data-ready]');
  await page.waitForFunction(() => document.documentElement.getAttribute('data-ready') === '1');
  await page.waitForTimeout(300);
  assert.equal(beacons.length, 1, 'one beacon per page load');
  assert.deepEqual(beacons[0], { method: 'POST', body: { path: '/', lang: 'uz', utm_source: 'instagram', utm_medium: 'campaign', utm_campaign: 'r7_abc12', ref: 'www.google.com' } });
  await page.locator('.hdr-actions [data-lang="ru"]').click();
  await page.waitForTimeout(200);
  assert.equal(beacons.length, 1, 'switching language is not another visit');
  // bot buttons: every one of them, also after a language switch re-applied the config
  const bots = await page.locator('a[data-cfg-href="botUrl"]').evaluateAll((els) => els.map((e) => e.getAttribute('href')));
  assert.ok(bots.length >= 3);
  for (const h of bots) assert.equal(h, 'https://t.me/rizqimbot?start=c_r7_abc12');
  // same-site links keep the campaign; in-page anchors of the same page are left alone
  const hamkor = await page.locator('.hdr-actions a[href^="/hamkor"]').first().getAttribute('href');
  assert.equal(hamkor, '/hamkor?utm_source=instagram&utm_medium=campaign&utm_campaign=r7_abc12');
  assert.equal(await page.locator('.nav a').first().getAttribute('href'), '/#how');
  assert.match(await page.locator('.legal-links a').first().getAttribute('href'), /^\/maxfiylik\?utm_campaign=r7_abc12|^\/maxfiylik\?utm_source/);
  // the campaign survives to the application form, and nothing is stored in the browser
  await page.goto(base + '/hamkor?utm_source=instagram&utm_medium=campaign&utm_campaign=r7_abc12');
  await page.waitForSelector('html[data-ready]');
  await page.fill('#f-owner_name', 'Akmal Karimov');
  await page.fill('#f-phone', '901234567');
  await page.click('#nextBtn');
  await step2(page);
  await page.click('#submitBtn');
  await page.waitForSelector('#successArea:not([hidden])');
  assert.deepEqual([posts[0].utm_source, posts[0].utm_medium, posts[0].utm_campaign], ['instagram', 'campaign', 'r7_abc12']);
  assert.equal((await ctx.cookies()).length, 0, 'no cookie');
  const stored = await page.evaluate(() => Object.keys(localStorage).concat(Object.keys(sessionStorage)));
  assert.ok(stored.every((k) => k === 'rz_lang'), 'only the existing language choice is stored: ' + stored.join());
  await ctx.close();
  ok('visits: one beacon with normalised utm_*, referrer host only; bot links, same-site links and the application carry the campaign; no cookie or storage');
}
{
  const { ctx, page, posts } = await newPage(1440);
  await withVisits(page, true);
  const beacons = [];
  await page.route('**/api/v1/landing/visits', (r) => { beacons.push(JSON.parse(r.request().postData() || '{}')); return r.fulfill({ status: 500 }); });
  await page.goto(base + '/hamkor?utm_campaign=ab');
  await page.waitForSelector('html[data-ready]');
  await page.waitForTimeout(300);
  assert.equal(beacons.length, 1);
  assert.equal(beacons[0].path, '/hamkor');
  assert.equal(await page.locator('a[data-cfg-href="botUrl"]').first().getAttribute('href'), 'https://t.me/rizqimbot', 'a code under 3 characters is no campaign');
  // a failing beacon does not break the form
  await page.fill('#f-owner_name', 'Akmal Karimov'); await page.fill('#f-phone', '901234567'); await page.click('#nextBtn');
  await step2(page); await page.click('#submitBtn');
  await page.waitForSelector('#successArea:not([hidden])');
  assert.equal(posts[0].utm_campaign, 'ab');
  await ctx.close();
  ok('visits: a failing beacon is harmless; a short code does not rewrite the bot links');
}

// 7. the row of POS screens: tabs move only the row, the current tab follows the scroll; without JS the same links work
for (const width of [390, 1440]) {
  const { ctx, page } = await newPage(width);
  await page.goto(base + '/');
  await page.waitForSelector('html[data-ready]');
  await page.locator('.tabs').scrollIntoViewIfNeeded();
  const y = await page.evaluate(() => scrollY);
  const names = ['till', 'waiter', 'kitchen', 'board', 'panel'];
  for (const n of ['kitchen', 'panel', 'till']) {
    await page.evaluate((h) => document.querySelector(`.tabs a[href="${h}"]`).click(), '#s-' + n);
    await page.waitForFunction((h) => document.querySelector('.tabs [aria-current]').getAttribute('href') === h, '#s-' + n);
    assert.equal(await page.locator('.tabs [aria-current]').count(), 1);
    assert.equal(await page.evaluate(() => document.activeElement.id), 's-' + n);
  }
  assert.equal(await page.evaluate(() => scrollY), y, 'the page keeps its place');
  assert.deepEqual(await page.locator('.slide').evaluateAll((l) => l.map((s) => s.id)), names.map((n) => 's-' + n));
  await page.waitForFunction(() => { const i = document.querySelector('#s-till img'); return i.complete && i.naturalWidth > 0; });
  assert.match(await page.locator('#s-till img').evaluate((i) => i.currentSrc), width < 900 ? /till-m/ : /till(-1x)?\.webp$/);
  await ctx.close();
}
{
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, javaScriptEnabled: false });
  const page = await ctx.newPage();
  await page.goto(base + '/#s-board');
  assert.match(await page.locator('.plans').innerText(), /149\s000/, 'prices are in the HTML itself');
  await page.setViewportSize({ width: 390, height: 844 });
  assert.equal(await page.locator('#menuBtn').isVisible(), false, 'no dead menu button without JS');
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.goto(base + '/#s-board');
  assert.match(await page.locator('#t-board').textContent(), /Mijoz raqamini/);
  await page.locator('#t-board').waitFor({ state: 'visible' });
  let box; // the row scrolls smoothly: give it a moment
  for (let i = 0; i < 30 && !(box && box.x > 0 && box.x < 1440); i++) { await page.waitForTimeout(100); box = await page.locator('#t-board').boundingBox(); }
  assert.ok(box.x > 0 && box.x < 1440, 'the anchor scrolls the row without JS: x=' + box.x);
  await ctx.close();
  ok('POS screens: tabs, current mark, focus, mobile crops; anchors work without JS');
}

// 8. values of site.config.js: a changed price, an answer and the phone appear by themselves; prices: null hides all of them
{
  const { ctx, page } = await newPage(360);
  let extra = "S.phone = '+998 00 000 00 00'; S.phoneHref = 'tel:+998000000000'; S.prices.plans.start.month = 987654; S.prices.commission = 7; S.faq.time = { uz: 'SINOV-5', ru: 'ТЕСТ-5' };";
  await page.route('**/site.config.js', async (r) => { const res = await r.fetch(); r.fulfill({ response: res, body: (await res.text()) + '\nvar S = window.RZ_SITE; ' + extra }); });
  for (const path of ['/', '/hamkor']) {
    await page.goto(base + path + '?lang=uz');
    await page.waitForSelector('html[data-ready]');
    assert.equal(await page.locator('.plans [data-price="plans.start.month"]').innerText(), '987\u00a0654');
    assert.match(await page.locator('.price-big').innerText(), /^7%/);
    assert.match(await page.locator('[data-faq-ans="commission"]').textContent(), /7%/);
    assert.equal(await page.locator('[data-faq-ans="time"]').textContent(), 'SINOV-5');
    assert.ok(await page.locator('a[href="tel:+998000000000"]').count() > 0);
    const over = await page.evaluate(() => { const t = document.querySelector('.plans'); return [t.getBoundingClientRect().right - innerWidth, ...[...t.querySelectorAll('td,th')].map((c) => c.scrollWidth - c.clientWidth)]; });
    assert.ok(over.every((x) => x <= 1), 'the table fits 360px: ' + over);
    await page.evaluate(() => window.RZ.setLang('ru'));
    assert.equal(await page.locator('[data-faq-ans="time"]').textContent(), 'ТЕСТ-5');
  }
  extra = 'S.prices = null;';
  for (const path of ['/', '/hamkor']) {
    await page.goto(base + path);
    await page.waitForSelector('html[data-ready]');
    assert.equal(await page.locator('[data-needs-prices]:visible').count(), 0);
    assert.ok(await page.locator('#faq details:visible').count() > 4);
  }
  await ctx.close();
  ok('site.config.js: prices, answers and phone fill the pages in both languages; prices: null hides everything about them');
}

await browser.close();
srv.close();
console.log(`${passed} groups passed`);
