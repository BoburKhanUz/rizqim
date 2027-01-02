import { defineConfig, type PlaywrightTestConfig } from '@playwright/test'

type WebServer = Extract<NonNullable<PlaywrightTestConfig['webServer']>, { url?: string }>

const PORT = Number(process.env.E2E_PORT) || 4173
// Wave M2: e2e/conditional.spec.ts serves the fake API over real HTTP here (the preview server proxies /api to it), so
// the browser's HTTP cache takes part; every other spec answers the API inside the page (page.route) and never gets here
export const E2E_API_PORT = Number(process.env.E2E_API_PORT) || PORT + 1000
const BASE_URL = `http://127.0.0.1:${PORT}`
// The installed app's build (vite build --mode app) is served next to the Telegram build, for the `app` project
export const E2E_APP_PORT = Number(process.env.E2E_APP_PORT) || PORT + 2000
const APP_URL = `http://127.0.0.1:${E2E_APP_PORT}`
// ...and RIZQIM Agents (vite build --mode agents), for the `agents` project
const AGENTS_PORT = Number(process.env.E2E_AGENTS_PORT) || PORT + 3000
const AGENTS_URL = `http://127.0.0.1:${AGENTS_PORT}`
// The API's origin in the app's test build. Nothing listens there: every call is answered inside the page
export const E2E_APP_API_ORIGIN = 'http://api.app.test'
// Specs of the Mini App that run in the installed app too
const SHARED = [
  'marketplace.spec.ts', 'menu.spec.ts', 'combo-pickup.spec.ts', 'look.spec.ts', 'order-tracking.spec.ts',
  'address-map.spec.ts', 'customer-history.spec.ts', 'customer-cancel.spec.ts', 'customer-receipts.spec.ts', 'slow-orders.spec.ts', 'out-of-area-pickup.spec.ts',
  'large-text.spec.ts', 'keyboard-orders.spec.ts', 'cart-button.spec.ts', 'second-tap.spec.ts',
  'bottom-press.spec.ts',
]
const isCI = Boolean(process.env.CI)

// Browser end-to-end tests of the Mini App against the production build, with the whole API mocked in the browser
// (e2e/fixtures.ts): no backend, database or Telegram is needed.
//
// Three projects, one source (src/platform):
//   chromium  the Telegram build, opened inside a (fake) Telegram launch: every spec in e2e/ but e2e/app/ and e2e/agents/
//   app       the installed app's build, opened in a plain browser with a fake native bridge (e2e/app/fakeNative.ts):
//             e2e/app/ and the shop's specs, which hold in both (SHARED; e2e/fixtures.ts opens the build it runs in)
//   agents    RIZQIM Agents' build at /agents/ (e2e/agents/). `--project agents` still builds the others: E2E_ONLY=agents does not
//
// CI installs Playwright's own Chromium (`npx playwright install --with-deps chromium`). Where only another Chromium
// build is around, point PW_CHROMIUM_PATH at its binary (e.g. /opt/pw-browsers/chromium-1194/chrome-linux/chrome).
export default defineConfig({
  testDir: 'e2e',
  fullyParallel: true,
  forbidOnly: isCI,
  retries: isCI ? 1 : 0,
  reporter: isCI ? [['list'], ['html', { open: 'never' }]] : 'list',
  outputDir: 'test-results',
  use: {
    baseURL: BASE_URL,
    trace: 'on-first-retry',
    // The app formats amounts and dates with the browser's locale: pin it so the texts the specs read do not depend on the runner
    locale: 'en-US',
    timezoneId: 'Asia/Tashkent',
    // Telegram Mini App sized viewport
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
    launchOptions: {
      executablePath: process.env.PW_CHROMIUM_PATH || undefined,
    },
  },
  projects: [
    { name: 'chromium', testIgnore: ['app/**', 'agents/**'], use: { browserName: 'chromium' } },
    { name: 'app', testMatch: ['app/**/*.spec.ts', ...SHARED], use: { browserName: 'chromium', baseURL: APP_URL } },
    { name: 'agents', testMatch: 'agents/**/*.spec.ts', use: { browserName: 'chromium', baseURL: AGENTS_URL } },
  ],
  webServer: ([
    {
      command: `npm run build && npm run preview -- --host 127.0.0.1 --port ${PORT} --strictPort`,
      url: BASE_URL,
      reuseExistingServer: false,
      timeout: 240_000,
      env: {
        // The page calls /api/v1 on its own origin, where every request is answered by the mock
        VITE_API_URL: '/api/v1',
        // Real-time off: the screens just poll
        VITE_REVERB_APP_KEY: '',
        VITE_SENTRY_DSN: '',
        VITE_APP_DEBUG: '',
        // Wave P: the analytics client is on in the e2e build (the fake API takes its batches): e2e/analytics.spec.ts
        VITE_ANALYTICS_ENABLED: 'true',
        VITE_SENTRY_RELEASE: 'abc1234e2e',
        API_PROXY_TARGET: `http://127.0.0.1:${E2E_API_PORT}`,
      },
    },
    {
      // Types are checked by the first server's `npm run build` (tsc -b covers both builds)
      command: `npx vite build --mode app && npx vite preview --mode app --host 127.0.0.1 --port ${E2E_APP_PORT} --strictPort`,
      url: APP_URL,
      reuseExistingServer: false,
      timeout: 240_000,
      env: {
        // The app is not on the API's origin: the fake answers for this one in the page (e2e/app/fixtures.ts), so the
        // page's Content-Security-Policy is exercised as in the package
        VITE_API_URL: `${E2E_APP_API_ORIGIN}/api/v1`,
        VITE_REVERB_APP_KEY: '',
        VITE_SENTRY_DSN: '',
        VITE_APP_DEBUG: '',
        VITE_ANALYTICS_ENABLED: 'true',
        VITE_SENTRY_RELEASE: 'abc1234e2e',
        // The page takes its native side from the test (src/platform/app/native.ts). Such a build goes to dist-app-e2e
        // and a release build is refused the flag (vite.config.ts, scripts/check-bundles.mjs)
        VITE_FAKE_NATIVE: 'true',
      },
    },
    {
      command: `npx vite build --mode agents && npx vite preview --mode agents --host 127.0.0.1 --port ${AGENTS_PORT} --strictPort`,
      url: `${AGENTS_URL}/agents/`,
      reuseExistingServer: false,
      timeout: 240_000,
      env: { VITE_API_URL: '/api/v1' },
    },
  ] as WebServer[]).filter(({ url }) => process.env.E2E_ONLY !== 'agents' || url === `${AGENTS_URL}/agents/`),
})
