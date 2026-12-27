import { defineConfig } from '@playwright/test'

// The test page and the real Mini App bundle in Chromium, at the origin of the shell (https://localhost, served from
// web/ by request interception), against the real fixture server. One worker: the tests share the server's port.
export const SERVER_PORT = Number(process.env.SPIKE_TEST_PORT) || 18787

export default defineConfig({
  testDir: 'tests/e2e',
  testMatch: '*.spec.mjs',
  workers: 1,
  fullyParallel: false,
  forbidOnly: Boolean(process.env.CI),
  reporter: 'list',
  outputDir: 'test-results',
  timeout: 120_000,
  globalSetup: './tests/e2e/globalSetup.mjs',
  use: {
    trace: 'off',
    locale: 'en-US',
    timezoneId: 'Asia/Tashkent',
    viewport: { width: 390, height: 844 },
    deviceScaleFactor: 2,
    isMobile: true,
    hasTouch: true,
    launchOptions: { executablePath: process.env.PW_CHROMIUM_PATH || undefined },
  },
  projects: [{ name: 'chromium', use: { browserName: 'chromium' } }],
})
