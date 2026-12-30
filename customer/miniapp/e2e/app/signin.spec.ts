import type { Page } from '@playwright/test'
import { FAKE_NATIVE_KEY } from './fakeNative'
import { answer, daysAgo, expect, fixtureBody, INSTALL_ID, test, type SessionServer } from './sessionServer'

// C1-W2: signing in with the installed app, and what stands before the app for somebody who is signed in. The answers are the
// frozen fixtures; the native half (which alone knows the refresh token) runs outside the page (./sessionServer.ts).

const VERIFY = '/auth/phone/verify'
const APPROVAL = '/auth/phone/approval'
const DECLINE = '/auth/phone/approval/decline'
const CLAIM = '/auth/phone/claim'

const home = (page: Page) => page.getByRole('navigation')
const heading = (page: Page, name: string) => page.getByRole('heading', { name })
const button = (page: Page, name: string) => page.getByRole('button', { name, exact: true })

async function askForCode(page: Page) {
  await page.goto('/')
  await page.getByLabel('Your phone number').fill('901234567')
  await button(page, 'Get a code').click()
  await expect(heading(page, 'Enter the code')).toBeVisible()
}

async function enterCode(page: Page) {
  await askForCode(page)
  await page.getByLabel('SMS code').fill('123456')
}

/** Everything the page keeps on the device. */
const kept = (page: Page) => page.evaluate(() => JSON.stringify([{ ...localStorage }, { ...sessionStorage }]))

/** The page's whole JavaScript memory, as text. */
async function heap(page: Page): Promise<string> {
  const cdp = await page.context().newCDPSession(page)
  const chunks: string[] = []
  cdp.on('HeapProfiler.addHeapSnapshotChunk', ({ chunk }) => chunks.push(chunk))
  await cdp.send('HeapProfiler.takeHeapSnapshot', { reportProgress: false })
  return chunks.join('')
}

async function expectNoRefreshToken(page: Page, session: SessionServer) {
  expect(session.refreshTokens.length).toBeGreaterThan(0)
  const memory = await heap(page)
  // The search works: the access token, which the page may know, is found
  expect(memory).toContain('access-of-session-')
  expect(memory).not.toContain('must-stay-native')
  expect(memory).not.toContain(INSTALL_ID)
  expect(await kept(page)).not.toMatch(/must-stay-native|access-of-session/)
}

test.describe('signing in', () => {
  test('200: number, code, home; no refresh token anywhere in the page', async ({ page, session }) => {
    session.reply(VERIFY, session.signedIn('verify.200.known'))
    await enterCode(page)
    await expect(home(page)).toBeVisible()
    expect(session.sentTo('/auth/phone/send-code')).toEqual([{ path: '/auth/phone/send-code', body: { phone: '+998901234567', client: 'customer_mobile' }, native: false }])
    expect(session.sentTo(VERIFY)[0]).toMatchObject({ native: true, body: { phone: '+998901234567', code: '123456', device: { type: 'customer_mobile' } } })
    // The consent sentence was on the sign-in screen: not a second time inside
    await expect(page.getByTestId('consent-notice')).toHaveCount(0)
    await expectNoRefreshToken(page, session)

    // The app opened again: still signed in
    await page.reload()
    await expect(home(page)).toBeVisible()
  })

  test('a new account is asked for a name, once', async ({ page, session }) => {
    session.reply(VERIFY, session.signedIn('verify.200.new'))
    await enterCode(page)
    await expect(heading(page, 'What is your name?')).toBeVisible()
    // Closed at that question: it is still there when the app opens again
    await page.reload()
    await expect(heading(page, 'What is your name?')).toBeVisible()
    await page.getByLabel('Name').fill('  Laylo ')
    await button(page, 'Save').click()
    await expect(home(page)).toBeVisible()
    expect(session.sentTo('/user/profile')[0].body).toEqual({ name: 'Laylo' })
    await page.reload()
    await expect(home(page)).toBeVisible()
  })

  test('the code read from the SMS fills itself in; the field also offers the keyboard\'s own', async ({ page, session }) => {
    session.reply(VERIFY, session.signedIn('verify.200.known'))
    await askForCode(page)
    const field = page.getByLabel('SMS code')
    await expect(field).toHaveAttribute('autocomplete', 'one-time-code')
    await expect(field).toHaveAttribute('inputmode', 'numeric')
    await page.evaluate((key) => (window as unknown as Record<string, { session: { __sms(code: string): void } }>)[key].session.__sms('654321'), FAKE_NATIVE_KEY)
    await expect(home(page)).toBeVisible()
    expect(session.sentTo(VERIFY)[0].body).toMatchObject({ code: '654321' })
  })

  test('422: a wrong code keeps the screen, says what to do, and the next one works', async ({ page, session }) => {
    session.reply(VERIFY, answer('verify.422.code'), session.signedIn('verify.200.known'))
    await enterCode(page)
    await expect(page.getByRole('alert')).toHaveText('The code is wrong or too old. Check it or get a new one.')
    await expect(page.getByLabel('SMS code')).toBeFocused()
    await page.getByLabel('SMS code').fill('111222')
    await expect(home(page)).toBeVisible()
    expect(session.sentTo(VERIFY)).toHaveLength(2)
  })
})

test.describe('Telegram approval', () => {
  test('202: only the number is shown; approved: "is it yours" with month and year only; mine signs in', async ({ page, session }) => {
    session.reply(VERIFY, answer('verify.202.approval_required'))
    session.reply(APPROVAL, answer('approval.200.pending'), answer('approval.200.approved'))
    session.reply(CLAIM, session.signedIn('claim.200.mine'))
    await enterCode(page)
    await expect(heading(page, 'Confirm in Telegram')).toBeVisible()
    await expect(page.getByText('47', { exact: true })).toBeVisible()
    // Nothing of the account behind the number
    expect(await page.locator('body').innerHTML()).not.toMatch(/2026|March|Aziz|approval-token/)

    await expect(heading(page, 'This number has an account')).toBeVisible({ timeout: 10_000 })
    await expect(page.getByText('It was opened in March 2026. Is it yours?')).toBeVisible()
    // (an icon names the year of the SVG namespace)
    const dom = (await page.locator('body').innerHTML()).replaceAll('www.w3.org/2000/svg', '')
    expect(dom).not.toMatch(/Aziz|claim-token|90 ?123|keshbek|balance/)
    expect(dom.match(/\d{4}/g)).toEqual(['2026'])

    await button(page, 'Yes, it is mine').click()
    await expect(home(page)).toBeVisible()
    expect(session.sentTo(CLAIM)[0].body).toEqual({ claim_token: '<claim-token>', answer: 'mine' })
  })

  test('"I can\'t open Telegram" is there at once and opens a new account', async ({ page, session }) => {
    session.reply(VERIFY, answer('verify.202.approval_required'))
    session.reply(APPROVAL, answer('approval.200.pending'))
    session.reply(DECLINE, session.signedIn('decline.200'))
    await enterCode(page)
    await button(page, "I can't open Telegram").click()
    await expect(page.getByRole('alertdialog')).toContainText('Your old orders and cashback will not be in it')
    await button(page, 'Open a new account').click()
    // A new account: the name, then home
    await expect(heading(page, 'What is your name?')).toBeVisible()
    await button(page, 'Skip').click()
    await expect(home(page)).toBeVisible()
    expect(session.sentTo(DECLINE)[0].body).toEqual({ approval_token: '<approval-token>' })
  })

  for (const [name, text] of [
    ['approval.410.expired', 'The time to confirm in Telegram ran out. Get a new code.'],
    ['approval.410.denied', 'The sign-in was refused in Telegram.'],
  ] as const) {
    test(`${name}: back to the number with the reason`, async ({ page, session }) => {
      session.reply(VERIFY, answer('verify.202.approval_required'))
      session.reply(APPROVAL, answer(name))
      await enterCode(page)
      await expect(page.getByText('47', { exact: true })).toBeVisible()
      await expect(page.getByRole('alert')).toContainText(text, { timeout: 10_000 })
      await expect(page.getByLabel('Your phone number')).toHaveValue('90 123 45 67')
    })
  }
})

test.describe('whose account', () => {
  test('not mine: a new account', async ({ page, session }) => {
    session.reply(VERIFY, answer('verify.202.existing_account'))
    session.reply(CLAIM, session.signedIn('claim.200.not_mine'))
    await enterCode(page)
    await button(page, 'No, not mine').click()
    await button(page, 'Open a new account').click()
    await expect(heading(page, 'What is your name?')).toBeVisible()
    expect(session.sentTo(CLAIM)[0].body).toEqual({ claim_token: '<claim-token>', answer: 'not_mine' })
  })

  test('410: the answer came too late', async ({ page, session }) => {
    session.reply(VERIFY, answer('verify.202.existing_account'))
    session.reply(CLAIM, answer('claim.410.expired'))
    await enterCode(page)
    await button(page, 'Yes, it is mine').click()
    await expect(page.getByRole('alert')).toHaveText('The time to answer ran out. Get a new code.')
  })

  test('429 new_account_limit: when it works again and what to do now', async ({ page, session }) => {
    session.reply(VERIFY, answer('verify.202.existing_account'))
    session.reply(CLAIM, answer('claim.429.new_account_limit'), session.signedIn('claim.200.mine'))
    await enterCode(page)
    await button(page, 'No, not mine').click()
    await button(page, 'Open a new account').click()
    await expect(page.getByRole('alert')).toContainText('You can open another in 28 days. For now, use your old account or write to support.')
    await button(page, 'Yes, it is mine').click()
    await expect(home(page)).toBeVisible()
  })

  test('409: several accounts, told apart by the month only', async ({ page, session }) => {
    session.reply(VERIFY, answer('verify.409.account_selection_required'))
    session.reply('/auth/phone/select-account', answer('select-account.422.selection_invalid'))
    await enterCode(page)
    await expect(button(page, 'Opened in March 2026')).toBeVisible()
    expect(await page.locator('body').innerHTML()).not.toMatch(/Zm9vYmFyYmF6cXV4MTIzNA|selection-token/)
    await button(page, 'Opened in November 2025').click()
    expect(session.sentTo('/auth/phone/select-account')[0].body).toEqual({ selection_token: '<selection-token>', ref: 'Zm9vYmFyYmF6cXV4MTIzNA' })
    await expect(page.getByRole('alert')).toHaveText('The time to choose ran out. Get a new code.')
  })
})

test.describe('refused', () => {
  test('429: says how long to wait', async ({ page, session }) => {
    session.reply('/auth/phone/send-code', { status: 429, headers: { 'retry-after': '600' }, body: { success: false, message: 'Too Many Attempts.', data: null } })
    await page.goto('/')
    await page.getByLabel('Your phone number').fill('901234567')
    await button(page, 'Get a code').click()
    await expect(page.getByRole('alert')).toHaveText('Too many tries. Try again in 10 min.')
  })

  test('no connection: says so, and the same button works when it is back', async ({ page, session }) => {
    session.reply('/auth/phone/send-code', 'offline', answer('send-code.200'))
    await page.goto('/')
    await page.getByLabel('Your phone number').fill('901234567')
    await button(page, 'Get a code').click()
    await expect(page.getByRole('alert')).toHaveText('No internet. Check your connection and try again.')
    await button(page, 'Get a code').click()
    await expect(heading(page, 'Enter the code')).toBeVisible()
  })

  for (const [name, title] of [
    ['verify.403.customer_app_off', 'The app is not open yet'],
    ['verify.403.platform_account', 'This number is a service account'],
  ] as const) {
    test(name, async ({ page, session }) => {
      session.reply(VERIFY, answer(name))
      await enterCode(page)
      await expect(heading(page, title)).toBeVisible()
      await expect(button(page, "I can't sign in")).toBeVisible()
    })
  }

  test('the app is off (app/config): no code is sent for nothing', async ({ page, session }) => {
    const off = fixtureBody('app-config.ok')
    session.reply('/app/config', { status: 200, body: { ...off, data: { ...off.data, enabled: false } } })
    await page.goto('/')
    await page.getByLabel('Your phone number').fill('901234567')
    await button(page, 'Get a code').click()
    await expect(heading(page, 'The app is not open yet')).toBeVisible()
    expect(session.sentTo('/auth/phone/send-code')).toEqual([])
  })
})

test('"I can\'t sign in" is on every step', async ({ page, session, native }) => {
  session.reply(VERIFY, answer('verify.202.approval_required'))
  session.reply(APPROVAL, answer('approval.200.pending'), answer('approval.200.approved'))
  const help = button(page, "I can't sign in")
  await page.goto('/')
  await expect(help).toBeVisible()
  await page.getByLabel('Your phone number').fill('901234567')
  await button(page, 'Get a code').click()
  await expect(heading(page, 'Enter the code')).toBeVisible()
  await expect(help).toBeVisible()
  await page.getByLabel('SMS code').fill('123456')
  await expect(heading(page, 'Confirm in Telegram')).toBeVisible()
  await expect(help).toBeVisible()
  await expect(heading(page, 'This number has an account')).toBeVisible({ timeout: 10_000 })
  await help.click()
  await button(page, 'Write to support').click()
  expect(await native.callsTo('openExternal')).toEqual([{ method: 'openExternal', args: ['https://t.me/rizqim_bot'] }])
})

test.describe('the session', () => {
  test('two 401 at once: one refresh, and both requests are answered', async ({ page, api, session }) => {
    session.hold()
    await page.goto('/')
    await expect(home(page)).toBeVisible()
    await page.waitForLoadState('networkidle')
    session.expireTokens()
    const before = api.calls.length
    // The page asks for the person and the sign-in notice at once, both with the token that has just ended
    await page.goto('/orders')
    await expect(home(page)).toBeVisible()
    await page.waitForLoadState('networkidle')
    const refused = api.calls.slice(before).filter((call) => call.status === 401).map((call) => call.path)
    expect(refused.length + session.refused.length).toBeGreaterThanOrEqual(2)
    // Every one of them was sent again with the new token, and answered
    for (const path of refused) {
      await expect.poll(() => Math.floor((api.calls.slice(before).filter((call) => call.path === path).at(-1)?.status ?? 0) / 100), { message: path }).toBe(2)
    }
    for (const path of session.refused) expect(session.sentTo(path).length).toBeGreaterThan(0)
    expect(session.sentTo('/auth/refresh')).toHaveLength(1)
    expect(session.sentTo('/auth/refresh')[0]).toMatchObject({ native: true, body: { device_uuid: session.device } })
    expect(session.device).not.toBe(INSTALL_ID)
    await expectNoRefreshToken(page, session)
  })

  test('the refresh is refused: the sign-in screen, and the phone keeps nothing but the cart, until another person comes', async ({ page, session }) => {
    const user = session.hold()
    await page.addInitScript((id) => {
      if (!sessionStorage.getItem('seeded')) {
        sessionStorage.setItem('seeded', '1')
        localStorage.setItem(`cart-storage:${id}`, '{"state":{"items":[],"storeName":"Evos"},"version":0}')
        localStorage.setItem(`address-storage:${id}`, '{"state":{},"version":0}')
      }
    }, user.id)
    await page.goto('/')
    await expect(home(page)).toBeVisible()
    // A request this page still sends would be refused here, and its last word lost with the page
    await page.waitForLoadState('networkidle')
    session.reply('/auth/refresh', { status: 401, body: { success: false, message: '', data: { reason: 'refresh_expired' } } })
    session.expireTokens()
    await page.goto('/orders')
    await expect(page.getByText('Your sign-in has expired. Sign in again.')).toBeVisible()
    await expect.poll(() => session.holds()).toEqual({ session: false, values: [] })
    const keysOf = () => page.evaluate((id) => Object.keys(localStorage).filter((key) => key.endsWith(`:${id}`)), user.id)
    expect(await keysOf()).toEqual([`cart-storage:${user.id}`])

    session.reply(VERIFY, session.signedIn('verify.200.known', { id: 2002, name: 'Next' }))
    await page.getByLabel('Your phone number').fill('907654321')
    await button(page, 'Get a code').click()
    await page.getByLabel('SMS code').fill('123456')
    await expect(home(page)).toBeVisible()
    expect(await keysOf()).toEqual([])
  })

  test('no connection while renewing is not a sign-out', async ({ page, session }) => {
    session.hold({}, 0)
    session.reply('/auth/refresh', 'offline')
    await page.goto('/')
    await expect(home(page)).toBeVisible()
    expect(session.holds().session).toBe(true)
  })

  test('a request refused again with the new token fails by itself: nobody is signed out for it', async ({ page, session }) => {
    session.hold()
    // On the way to the server something answers for it, without the server's reason
    session.reply('/me/sign-in-notice', { status: 401, body: { message: 'Login to the network' } })
    await page.goto('/')
    await expect(home(page)).toBeVisible()
    await expect.poll(() => session.sentTo('/me/sign-in-notice').length).toBe(2)
    await page.goto('/orders')
    await expect(home(page)).toBeVisible()
    await page.waitForLoadState('networkidle')
    expect(session.sentTo('/auth/logout')).toEqual([])
    expect(session.holds().session).toBe(true)
    // One renewal a page: the second page knows nothing of the first one's
    expect(session.sentTo('/auth/refresh').length).toBeLessThanOrEqual(2)
  })

  test('a sign-out the phone cannot write down is said on the sign-in screen', async ({ page, session }) => {
    session.hold({ phone_verified_at: daysAgo(181) })
    session.signOutHolds = false
    await page.goto('/')
    await button(page, 'Sign out').click()
    await expect(page.getByTestId('app-sign-in-gate').getByRole('status')).toContainText('Your phone could not save that you signed out')
  })

  test('after a sign-out the next person finds no cart; the refresh token is told to the server', async ({ page, session }) => {
    const line = { id: 'l1', productId: 1, variantId: 1, storeId: 'x', branchId: 1, name: 'Somebody else\'s lavash', price: 30000, quantity: 1, modifiers: [] }
    const first = session.hold({ phone_verified_at: daysAgo(181) })
    await page.addInitScript(({ id, item }) => {
      if (!sessionStorage.getItem('seeded')) {
        sessionStorage.setItem('seeded', '1')
        localStorage.setItem(`cart-storage:${id}`, JSON.stringify({ state: { items: [item], storeName: 'Evos', storeAddress: '', specialInstructions: '' }, version: 0 }))
      }
    }, { id: first.id, item: line })
    await page.goto('/')
    await button(page, 'Sign out').click()
    await expect(page.getByTestId('app-sign-in-gate')).toBeVisible()
    await expect.poll(() => session.sentTo('/auth/logout').length).toBe(1)
    expect(session.sentTo('/auth/logout')[0].body).toEqual({ refresh_token: session.refreshTokens[0] })
    expect(await kept(page)).not.toContain('lavash')

    session.reply(VERIFY, session.signedIn('verify.200.known', { id: 2002, name: 'Next' }))
    await page.getByLabel('Your phone number').fill('907654321')
    await button(page, 'Get a code').click()
    await page.getByLabel('SMS code').fill('123456')
    await expect(home(page)).toBeVisible()
    await page.goto('/cart')
    await expect(home(page)).toBeVisible()
    await expect(page.getByText('lavash')).toHaveCount(0)
  })
})

test.describe('before the app', () => {
  test('a deletion that is pending: the date, and one tap takes it back', async ({ page, session }) => {
    session.hold()
    session.deletion = { state: 'pending', execute_after: '2027-01-29T10:00:00Z' }
    await page.goto('/')
    await expect(heading(page, 'Your account will be deleted')).toBeVisible()
    await expect(page.getByText('Jan 29', { exact: false })).toBeVisible()
    await button(page, 'Cancel deletion').click()
    await expect(home(page)).toBeVisible()
    expect(session.sentTo('/me/deletion/cancel')).toHaveLength(1)
  })

  test('a deletion on hold says what it waits for', async ({ page, session }) => {
    session.hold()
    session.deletion = { state: 'held', held_reason: 'refund_due' }
    await page.goto('/')
    await expect(page.getByText('Deletion is on hold: you are owed a refund.', { exact: false })).toBeVisible()
  })

  // K2: a former courier who owes a store is told until when it can hold the account
  test("a courier's debt is said with the day the account goes anyway", async ({ page, session }) => {
    session.hold()
    session.deletion = { state: 'held', held_reason: 'courier_debt', execute_after: '2027-01-29T10:00:00Z' }
    await page.goto('/')
    await expect(page.getByText('you owe money to the restaurant you worked for as a courier', { exact: false })).toContainText('Jan 29')
  })

  test('outdated: update, or follow the orders; ordering stays closed', async ({ page, session, native }) => {
    session.hold()
    session.reply('/app/config', answer('app-config.outdated', 200))
    await page.goto('/')
    await expect(heading(page, 'Update the app')).toBeVisible()
    await button(page, 'Update').click()
    expect((await native.callsTo('openExternal'))[0].args).toEqual(['https://play.google.com/store/apps/details?id=uz.rizqim.app'])
    await button(page, 'My orders').click()
    await expect(home(page)).toBeVisible()
    await expect(page).toHaveURL(/\/orders$/)
    await home(page).getByRole('link').first().click()
    await expect(heading(page, 'Update the app')).toBeVisible()
  })

  test('outdated before signing in', async ({ page, session }) => {
    session.reply('/app/config', answer('app-config.outdated', 200))
    await page.goto('/')
    await page.getByLabel('Your phone number').fill('901234567')
    await button(page, 'Get a code').click()
    await expect(heading(page, 'Update the app')).toBeVisible()
    expect(session.sentTo('/auth/phone/send-code')).toEqual([])
  })

  test('a sign-in from a new phone: "not me" signs this phone out too and says why', async ({ page, session }) => {
    session.hold()
    session.reply('/me/sign-in-notice', answer('sign-in-notice.200.notice'))
    await page.goto('/')
    const window = page.getByRole('alertdialog', { name: 'New phone signed in' })
    await expect(window).toContainText('Pixel 8')
    await button(page, 'No, not me').click()
    await expect(page.getByText('We signed your account out on every phone, this one too. Sign in again.')).toBeVisible()
    expect(session.sentTo('/me/sign-in-notice/answer')[0].body).toEqual({ answer: 'not_me' })
    expect(session.holds().session).toBe(false)
  })

  test('"it was me" closes the window; an answer given elsewhere closes it too', async ({ page, session }) => {
    session.hold()
    session.reply('/me/sign-in-notice', answer('sign-in-notice.200.notice'), answer('sign-in-notice.200.none'))
    session.reply('/me/sign-in-notice/answer', answer('sign-in-notice-answer.409'))
    await page.goto('/')
    await button(page, 'Yes, it was me').click()
    await expect(page.getByRole('alertdialog')).toHaveCount(0)
    await expect(home(page)).toBeVisible()
  })

  test('a proof of 151 days: offered, and "later" holds after a restart', async ({ page, session }) => {
    session.hold({ phone_verified_at: daysAgo(151) })
    await page.goto('/')
    await expect(page.getByRole('dialog', { name: 'Confirm your number' })).toBeVisible()
    await button(page, 'Later').click()
    await expect(page.getByRole('dialog')).toHaveCount(0)
    await page.reload()
    await expect(home(page)).toBeVisible()
    await page.waitForLoadState('networkidle')
    await expect(page.getByRole('dialog')).toHaveCount(0)
  })

  test('a proof of 181 days: nothing else until the number is proved', async ({ page, session }) => {
    const user = session.hold({ phone_verified_at: daysAgo(181) })
    await page.goto('/')
    await expect(heading(page, 'Confirm your number')).toBeVisible()
    await expect(home(page)).toHaveCount(0)
    await expect(button(page, "I can't sign in")).toBeVisible()
    await button(page, 'Get a code').click()
    // From here the server knows the proof as new
    user.phone_verified_at = new Date().toISOString()
    await page.getByLabel('SMS code').fill('123456')
    await expect(home(page)).toBeVisible()
    expect(session.sentTo('/phone/verify-code')[0].body).toEqual({ phone: '+998901234567', code: '123456' })
  })
})

// The type sizes are px tokens (packages/ts/ui/src/styles.css): the shell's text zoom of 130% is played by scaling them
async function largeText(page: Page) {
  await page.addInitScript(() => {
    document.addEventListener('DOMContentLoaded', () => {
      const root = document.documentElement
      const css = getComputedStyle(root)
      for (const name of ['caption', 'footnote', 'body', 'headline', 'title', 'display']) {
        const size = parseFloat(css.getPropertyValue(`--text-${name}`))
        if (size) root.style.setProperty(`--text-${name}`, `${size * 1.3}px`)
      }
    })
  })
}

/** Nothing sticks out sideways, every control is a finger wide, and `main` is on the screen without scrolling. */
async function expectFits(page: Page, main: string) {
  const problems = await page.evaluate(() => {
    const found: string[] = []
    const width = document.documentElement.clientWidth
    if (document.documentElement.scrollWidth > width) found.push(`the page is ${document.documentElement.scrollWidth}px wide`)
    for (const element of document.querySelectorAll<HTMLElement>('main button, main input, main h1, main p, [role=alertdialog] button, [role=dialog] button')) {
      const box = element.getBoundingClientRect()
      if (box.width <= 1 || box.height <= 1) continue // for screen readers only
      const name = `${element.tagName} "${(element.textContent || element.getAttribute('aria-label') || '').trim().slice(0, 40)}"`
      if (box.left < 0 || box.right > width + 0.5) found.push(`${name} sticks out: ${box.left}..${box.right}`)
      if (element.scrollWidth > element.clientWidth + 1 && element.tagName !== 'INPUT') found.push(`${name} is cut`)
      if (element.tagName === 'BUTTON' && box.height < 43.5) found.push(`${name} is ${box.height}px tall`)
    }
    return found
  })
  expect(problems).toEqual([])
  await expect(button(page, main)).toBeInViewport({ ratio: 1 })
}

for (const { locale, texts } of [
  { locale: 'uz-UZ', texts: { phone: 'Telefon raqamingiz', send: 'Kod olish', code: 'SMS kod', go: 'Davom etish', noTelegram: "Telegram'ga kira olmayman", mine: 'Ha, meniki', help: 'Kira olmayapman' } },
  { locale: 'ru-RU', texts: { phone: 'Ваш номер телефона', send: 'Получить код', code: 'Код из SMS', go: 'Продолжить', noTelegram: 'Не могу войти в Telegram', mine: 'Да, мой', help: 'Не могу войти' } },
  { locale: 'en-US', texts: { phone: 'Your phone number', send: 'Get a code', code: 'SMS code', go: 'Continue', noTelegram: "I can't open Telegram", mine: 'Yes, it is mine', help: "I can't sign in" } },
]) {
  test.describe(`360x640 with 130% text, ${locale}`, () => {
    test.use({ locale, viewport: { width: 360, height: 640 } })

    test('every step fits, and with the keyboard open the field and its button are both there', async ({ page, session }) => {
      await largeText(page)
      session.reply(VERIFY, answer('verify.202.approval_required'))
      session.reply(APPROVAL, answer('approval.200.pending'), answer('approval.200.pending'), answer('approval.200.approved'))
      await page.goto('/')
      await expect(page.getByLabel(texts.phone)).toBeVisible()
      expect(await page.evaluate(() => getComputedStyle(document.querySelector('h1')!).fontSize)).toBe('26px')
      await expectFits(page, texts.send)
      // The keyboard takes the lower part (adjustResize): what is left of 640 is about 340
      await page.setViewportSize({ width: 360, height: 340 })
      await page.getByLabel(texts.phone).fill('901234567')
      await page.getByLabel(texts.phone).scrollIntoViewIfNeeded()
      await button(page, texts.send).scrollIntoViewIfNeeded()
      await expect(button(page, texts.send)).toBeInViewport({ ratio: 1 })
      await expect(page.getByLabel(texts.phone)).toBeInViewport({ ratio: 1 })
      await button(page, texts.send).click()
      await expect(page.getByLabel(texts.code)).toBeFocused()
      await button(page, texts.go).scrollIntoViewIfNeeded()
      await expect(button(page, texts.go)).toBeInViewport({ ratio: 1 })
      await expect(page.getByLabel(texts.code)).toBeInViewport({ ratio: 1 })
      await page.setViewportSize({ width: 360, height: 640 })
      await expectFits(page, texts.go)

      await page.getByLabel(texts.code).fill('123456')
      await expect(button(page, texts.noTelegram)).toBeVisible()
      await expectFits(page, texts.noTelegram)
      await expect(button(page, texts.mine)).toBeVisible({ timeout: 15_000 })
      await expectFits(page, texts.mine)
      await expect(button(page, texts.help)).toBeInViewport({ ratio: 1 })
    })
  })
}

test('a screen reader starts each new step from its title, and the page says its language', async ({ page, session }) => {
  session.reply(VERIFY, answer('verify.202.existing_account'))
  await enterCode(page)
  await expect(heading(page, 'This number has an account')).toBeFocused()
  await expect(page.locator('html')).toHaveAttribute('lang', 'en')
})

test('the system back goes one step back', async ({ page, session, native }) => {
  session.reply(VERIFY, answer('verify.202.existing_account'))
  await enterCode(page)
  await expect(heading(page, 'This number has an account')).toBeVisible()
  await native.back()
  await expect(page.getByLabel('Your phone number')).toBeVisible()
})
