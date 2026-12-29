// The order page's own code on the real server (K3-I): customer/miniapp/src/services/orderTracking.ts, loaded as the page's
// build loads it, with the page's API client and session. One JSON question a line on stdin, one JSON answer a line on stdout.
//
//   node order_page.mjs <customer/miniapp> <the API: http://.../api/v1>
//   {"token", "order", "after": true?}   after: the page still has the last answer about this order, and asks with its tag
//   -> {"tracking": {...} | null, "wire": {"status", "tag"}, "failed": "..." | null}   wire: what really went over the line
import { createRequire } from 'node:module';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import { mkdtempSync, rmSync } from 'node:fs';
import { createInterface } from 'node:readline';
import { pathToFileURL } from 'node:url';

// Stdout is the answers alone: what the page writes to its console goes to stderr
console.log = console.info = console.error;
const [miniapp, api] = process.argv.slice(2);
const require = createRequire(join(miniapp, 'package.json'));
const load = (name) => import(pathToFileURL(require.resolve(name)));
const { JSDOM } = await load('jsdom');
const { createServer } = await load('vite');

// A browser around the module, but the network: that is Node's own fetch, as the page's adapter asks for it
const { window } = new JSDOM('<!doctype html>', { url: new URL('/orders', api).href });
for (const name of ['window', 'document', 'localStorage', 'sessionStorage', 'location', 'history', 'navigator', 'HTMLElement', 'Element', 'Node', 'MutationObserver', 'CustomEvent', 'getComputedStyle'])
  Object.defineProperty(globalThis, name, { value: name === 'window' ? window : window[name], configurable: true, writable: true });
const ACCOUNT = '810000000';
window.localStorage.setItem('mock_telegram_id', ACCOUNT);

let wire = null;
const send = globalThis.fetch;
globalThis.fetch = async (input, init) => {
  const request = new Request(input, init);
  const tag = request.headers.get('if-none-match');
  const answer = await send(request);
  wire = { status: answer.status, tag, cache: init?.cache ?? request.cache };
  return answer;
};

process.env.VITE_API_URL = api;
const cacheDir = mkdtempSync(join(tmpdir(), 'order-page-'));
const server = await createServer({
  root: miniapp,
  configFile: join(miniapp, 'vite.config.ts'),
  mode: 'development',
  cacheDir,
  appType: 'custom',
  logLevel: 'error',
  server: { middlewareMode: true, hmr: false, ws: false, watch: null },
  optimizeDeps: { noDiscovery: true, include: [] },
});
const { fetchOrderTracking } = await server.ssrLoadModule('/src/services/orderTracking.ts');
const { useAuthStore } = await server.ssrLoadModule('/src/store/authStore.ts');

const say = (answer) => process.stdout.write(`${JSON.stringify(answer)}\n`);
const known = new Map();
say({ ready: true });
for await (const line of createInterface({ input: process.stdin })) {
  const { token, order, after } = JSON.parse(line);
  useAuthStore.setState({ token, isAuthenticated: true, user: { id: 1, telegram_id: ACCOUNT } });
  wire = null;
  try {
    const tracking = await fetchOrderTracking(order, after ? known.get(order) : undefined);
    known.set(order, tracking);
    say({ tracking, wire, failed: null });
  } catch (error) {
    say({ tracking: null, wire, failed: String(error?.message ?? error) });
  }
}
await server.close();
rmSync(cacheDir, { recursive: true, force: true });
process.exit(0);
