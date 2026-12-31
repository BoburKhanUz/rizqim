import { APP_API_ORIGIN, expect, test } from './fixtures'

// C1-W1: the installed app's build opens in a plain browser (no Telegram anywhere) and stops at its own gate. The
// sign-in screens behind it are C1-W2's; what is held here is the platform split itself.

test('a cold start shows the sign-in gate, not the "only in Telegram" notice', async ({ page, api, native, outsideRequests }) => {
  await page.goto('/')

  const gate = page.getByTestId('app-sign-in-gate')
  await expect(gate).toBeVisible()
  await expect(gate.getByRole('heading', { name: 'Order food from restaurants near you' })).toBeVisible()

  // The Telegram build's notice (src/platform/telegram/OnlyTelegramBlocker.tsx) is not in this build
  await expect(page.getByText('Telegram Mini App')).toHaveCount(0)
  await expect(page.getByText('Bot orqali ochish')).toHaveCount(0)

  // Nobody is signed in and nothing tries to sign in with Telegram: no API call at all behind the gate
  await page.waitForLoadState('networkidle')
  expect(api.calls).toEqual([])
  // Nothing is loaded from outside the package (Telegram's script above all)
  expect(outsideRequests).toEqual([])
  // No Telegram object in the page: neither the script tag nor the bundled SDK made one
  expect(await page.evaluate(() => 'Telegram' in window)).toBe(false)
  // The gate needs nothing from the device but to be told of its keyboard: the number is typed here
  expect((await native.calls()).map(({ method }) => method)).toEqual(['onKeyboard'])
})

test('a deep path stops at the gate too', async ({ page, api }) => {
  await page.goto('/orders')
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
  expect(api.calls).toEqual([])
})

test('the page carries its Content-Security-Policy and no outside script', async ({ page, api }) => {
  void api // the fixture fails the test if the policy refused anything the page needs
  await page.goto('/')
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()

  const policy = await page.locator('meta[http-equiv="Content-Security-Policy"]').getAttribute('content')
  expect(policy).toContain("default-src 'self'")
  expect(policy).toContain("script-src 'self'")
  expect(policy).not.toContain('unsafe-eval')
  const scripts = await page.locator('script[src]').evaluateAll((nodes) => nodes.map((node) => node.getAttribute('src')))
  expect(scripts.filter((src) => !src?.startsWith('/assets/'))).toEqual([])

})

test('the Content-Security-Policy is in force: an inline script does not run', async ({ page }) => {
  // Without the `api` fixture: it fails a test whose page was refused something, and this test asks to be refused
  await page.goto('/')
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
  const ran = await page.evaluate(() => {
    const script = document.createElement('script')
    script.textContent = 'window.__inlineRan = true'
    document.head.appendChild(script)
    return (window as unknown as { __inlineRan?: boolean }).__inlineRan === true
  })
  expect(ran).toBe(false)
})

test.describe('language', () => {
  test.use({ locale: 'ru-RU' })

  test('the gate follows the system language', async ({ page, api }) => {
    void api
    await page.goto('/')
    await expect(page.getByTestId('app-sign-in-gate').getByRole('heading', { name: 'Заказывайте еду из ресторанов рядом' })).toBeVisible()
  })
})

test.describe('a system language the app does not have', () => {
  test.use({ locale: 'kk-KZ' })

  test('falls back to Uzbek', async ({ page, api }) => {
    void api
    await page.goto('/')
    await expect(page.getByTestId('app-sign-in-gate').getByRole('heading', { name: 'Yaqin restoranlardan taom buyurtma qiling' })).toBeVisible()
  })
})

test('the fake native bridge is what the page talks to', async ({ page, api, native }) => {
  void api
  await page.goto('/')
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()

  // Played from the page's own side of the bridge: the calls are recorded and the device's events reach listeners
  const heard = await page.evaluate(() => {
    const bridge = (window as unknown as { __rizqimNative: { haptic(style: string): void; onBack(listener: () => void): () => void } }).__rizqimNative
    bridge.haptic('success')
    let backs = 0
    bridge.onBack(() => {
      backs += 1
    })
    ;(window as unknown as { __backs: () => number }).__backs = () => backs
    return true
  })
  expect(heard).toBe(true)
  expect(await native.back()).toBe(1)
  expect(await page.evaluate(() => (window as unknown as { __backs: () => number }).__backs())).toBe(1)
  expect(await native.callsTo('haptic')).toEqual([{ method: 'haptic', args: ['success'] }])
})

test('the API is on another origin: the policy lets it through and refuses every other origin', async ({ page }) => {
  // Without the `api` fixture: this test asks to be refused
  await page.route(`${APP_API_ORIGIN}/**`, (route) =>
    route.fulfill({ status: 200, contentType: 'application/json', body: '{"ok":true}', headers: { 'access-control-allow-origin': '*' } }),
  )
  await page.goto('/')
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()

  const policy = await page.locator('meta[http-equiv="Content-Security-Policy"]').getAttribute('content')
  expect(policy).toContain(`connect-src 'self' ${APP_API_ORIGIN} ${APP_API_ORIGIN.replace(/^http/, 'ws')}`)

  const result = await page.evaluate(async (api) => {
    const refused: string[] = []
    document.addEventListener('securitypolicyviolation', (event) => refused.push(`${event.effectiveDirective} ${event.blockedURI}`))
    const reach = (url: string) => fetch(url).then((response) => response.status, () => 'failed')
    const reached = { api: await reach(`${api}/api/v1/ping`), other: await reach('http://elsewhere.test/api/v1/ping') }
    // The browser reports the refusal a moment after the request fails
    for (let waited = 0; refused.length === 0 && waited < 2000; waited += 50) await new Promise((resolve) => setTimeout(resolve, 50))
    return { ...reached, refused }
  }, APP_API_ORIGIN)
  expect(result.api).toBe(200)
  expect(result.other).toBe('failed')
  expect(result.refused).toEqual(['connect-src http://elsewhere.test/api/v1/ping'])
})

test('a call to the API from the page reaches the fake backend across origins', async ({ page, api }) => {
  await page.goto('/')
  await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
  const status = await page.evaluate(
    (origin) => fetch(`${origin}/api/v1/stores`, { headers: { Authorization: 'Bearer none', 'Content-Type': 'application/json' } }).then((response) => response.status, () => 'failed'),
    APP_API_ORIGIN,
  )
  expect(status).not.toBe('failed')
  expect(api.calls.map((call) => `${call.method} ${call.path}`)).toEqual(['GET /stores'])
})
