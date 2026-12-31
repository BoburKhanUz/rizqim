#!/usr/bin/env node
// Builds links.rizqim.uz into <out> (default ./dist): site/ and nginx.conf. Node built-ins only.
//   ANDROID_CERT_SHA256  signing certificate fingerprints, comma separated (upload key and Play app signing key)
//   ANDROID_PACKAGE      default uz.rizqim.app
//   MINIAPP_URL          default https://t.me/rizqimbot (the way on without the app)
//   LINKS_TEST_MODE=1    allows an empty fingerprint (CI, local): assetlinks.json then associates nothing
import { createHash } from 'node:crypto';
import { readFileSync, writeFileSync, mkdirSync, rmSync, copyFileSync } from 'node:fs';
import { join, dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const ROOT = dirname(fileURLToPath(import.meta.url));
const SITE = join(ROOT, 'site');
const out = resolve(process.argv[2] || join(ROOT, 'dist'));
const fail = (m) => { console.error(`links build: ${m}`); process.exit(1); };

const pkg = process.env.ANDROID_PACKAGE || 'uz.rizqim.app';
if (!/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*)+$/.test(pkg)) fail(`ANDROID_PACKAGE is not a package name: ${pkg}`);

const miniapp = process.env.MINIAPP_URL || 'https://t.me/rizqimbot';
if (!/^https:\/\/t\.me\/[A-Za-z0-9_]+(\/[A-Za-z0-9_]+)?$/.test(miniapp)) fail(`MINIAPP_URL must be a https://t.me/... link: ${miniapp}`);

const prints = (process.env.ANDROID_CERT_SHA256 || '').split(',').map((s) => s.trim().toUpperCase()).filter(Boolean);
for (const p of prints) if (!/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/.test(p)) fail(`ANDROID_CERT_SHA256: not a SHA-256 fingerprint (32 pairs, "AA:BB:..."): ${p}`);
if (!prints.length && process.env.LINKS_TEST_MODE !== '1') fail('ANDROID_CERT_SHA256 is empty. Give the signing fingerprint, or LINKS_TEST_MODE=1 for a test build.');

const vars = { PACKAGE: pkg, MINIAPP: miniapp, FALLBACK: encodeURIComponent(miniapp) };
const fill = (s) => s.replace(/\{\{(\w+)\}\}/g, (m, k) => (k in vars ? vars[k] : fail(`unknown placeholder ${m}`)));

const links = prints.length
  ? JSON.parse(readFileSync(join(SITE, 'assetlinks.template.json'), 'utf8')).map((s) => ({ ...s, target: { ...s.target, package_name: pkg, sha256_cert_fingerprints: prints } }))
  : [];

rmSync(join(out, 'site'), { recursive: true, force: true });
mkdirSync(join(out, 'site', '.well-known'), { recursive: true });
for (const f of ['index.html', 'p.html', 'k.html']) writeFileSync(join(out, 'site', f), fill(readFileSync(join(SITE, f), 'utf8')));
copyFileSync(join(SITE, 'style.css'), join(out, 'site', 'style.css'));
writeFileSync(join(out, 'site', '.well-known', 'assetlinks.json'), JSON.stringify(links, null, 2) + '\n');
// The Content-Security-Policy of /k/ allows its one script by hash (nginx.conf)
const script = /<script>([^]*?)<\/script>/.exec(readFileSync(join(out, 'site', 'k.html'), 'utf8'));
const conf = readFileSync(join(ROOT, 'nginx.conf'), 'utf8');
if (!script || conf.split('__K_SCRIPT__').length !== 2) fail('k.html has no script, or nginx.conf no place for its hash');
writeFileSync(join(out, 'nginx.conf'), conf.replace('__K_SCRIPT__', () => `sha256-${createHash('sha256').update(script[1]).digest('base64')}`));
console.log(`links build: ${out} (${prints.length ? `${prints.length} fingerprint(s)` : 'TEST MODE, no app is associated'}, ${pkg})`);
