// The sign-in of the installed app for the e2e tests: the server's answers come from the frozen fixtures
// (packages/api-spec/fixtures/customer), and the native session plugin (src/platform/app/session/SessionBridge.ts) is played
// HERE, in the test's process: like the real one it keeps the refresh token to itself, and the page gets the answers without
// it. A spec that only needs somebody signed in:
//
//   import { expect, test } from './sessionServer'
//   test('...', async ({ page, session }) => { session.hold(); await page.goto('/') })
import { readFileSync } from 'node:fs'
import { dirname, join } from 'node:path'
import { fileURLToPath } from 'node:url'
import type { Page } from '@playwright/test'
import { makeUser } from '../../src/test/factories'
import { isSessionRefused, isSignOutHeard } from '../../src/platform/app/session/SessionBridge'
import type { ApiUser } from '../../src/types'
import type { FakeApi } from '../fakeApi'
import { FAKE_NATIVE_KEY, installFakeNative } from './fakeNative'
import { APP_API_ORIGIN, expect, serveApi, test as base } from './fixtures'

export { expect }

const FIXTURES = join(dirname(fileURLToPath(import.meta.url)), '../../../../packages/api-spec/fixtures/customer')

/** What the phone calls itself in `verify`. The server gives the device another id in its answer, and knows it by that one only. */
export const INSTALL_ID = '0190a3b0-0000-7000-8000-00000000beef'
type Json = Record<string, unknown>

/** The body of a frozen answer (a fresh copy). */
export const fixtureBody = (name: string): { success: boolean; message: string; data: Json } => JSON.parse(readFileSync(join(FIXTURES, `${name}.json`), 'utf8'))

interface Reply {
  status: number
  body: Json
  headers?: Record<string, string>
}

/** `verify.202.approval_required` -> its status and body. */
export function answer(name: string, status = Number(/\.(\d{3})/.exec(name)?.[1] ?? 200)): Reply {
  return { status, body: fixtureBody(name) as unknown as Json }
}

export const daysAgo = (days: number): string => new Date(Date.now() - days * 86_400_000).toISOString()

export interface Sent {
  path: string
  body: Json
  /** Sent by the plugin (true) or by the page. */
  native: boolean
}

interface Held {
  access: string
  refresh: string
  expiresAt: string
  device: string
  /** Its person signed out and waits for a running renewal: nobody's session, only to be revoked. */
  leaving?: boolean
}

type Path = string
type Answer = Reply | ((body: Json) => Reply) | 'offline'

export class SessionServer {
  /** Every call of the sign-in and session endpoints, the plugin's and the page's, oldest first. */
  readonly sent: Sent[] = []
  /** What each path answers next: a list is used up one by one, its last entry stays. */
  private answers = new Map<Path, Answer[]>()
  private held: Held | null = null
  private refreshing: Promise<unknown> | null = null
  /** false: the phone can neither write a sign-out down nor delete what it stored (a full, broken disk). */
  signOutHolds = true
  /** The device the server named in the last pair it gave out. */
  device = ''
  /** Whose `values` they are. */
  private person: unknown = null
  private count = 0
  private readonly values = new Map<string, string>()
  /** All refresh tokens ever given out: none may be found in the page. */
  readonly refreshTokens: string[] = []
  deletion: Json | null = null
  user: ApiUser
  /** The page's requests refused for their token (401), the shop's (FakeApi) not among them. */
  readonly refused: Path[] = []
  private readonly good = new Set<string>()

  private readonly api: FakeApi

  constructor(api: FakeApi) {
    this.api = api
    this.user = this.account(fixtureBody('verify.200.known').data.user as Json)
    this.reply('/app/config', answer('app-config.ok', 200))
    this.reply('/auth/phone/send-code', answer('send-code.200'))
    this.reply('/me/sign-in-notice', answer('sign-in-notice.200.none'))
    this.reply('/me/sign-in-notice/answer', answer('sign-in-notice-answer.200'))
    this.reply('/me/deletion/cancel', () => {
      this.deletion = null
      return answer('deletion.cancel', 200)
    })
    this.reply('/phone/send-code', { status: 200, body: { success: true, message: '', code: null } })
    this.reply('/phone/verify-code', { status: 200, body: { success: true, message: '', user: this.user } })
    this.reply('/user/profile', { status: 200, body: { success: true, message: '', data: {} } })
    this.reply('/auth/logout', { status: 200, body: { success: true, message: '', data: {} } })
    this.reply('/auth/refresh', () => this.pair(this.user))
  }

  private account(user: Json): ApiUser {
    return { ...makeUser({ telegram_id: null, telegram_username: null, store_id: null }), ...(user as Partial<ApiUser>) }
  }

  /**
   * The server that sends the code through the Telegram bot: `auto` -> the bot, `sms` -> an SMS. Each code proves the number
   * only as what it is, as on the real one. `botUrl` null: the server has no address to give.
   */
  withBot({ botUrl = 'https://t.me/rizqim_bot', botCode = '482193', smsCode = '654321' }: { botUrl?: string | null; botCode?: string; smsCode?: string } = {}): void {
    this.reply('/auth/phone/send-code', (body) => {
      const sent = answer(body.channel === 'auto' ? 'send-code.200.telegram' : 'send-code.200.sms')
      if (body.channel === 'auto') Object.assign(sent.body.data as Json, { bot_url: botUrl })
      return sent
    })
    this.reply('/auth/phone/verify', (body) => (body.code === (body.channel === 'telegram' ? botCode : smsCode) ? this.signedIn('verify.200.known')() : answer('verify.422.code')))
  }

  reply(path: Path, ...answers: Answer[]): void {
    this.answers.set(path, answers)
  }

  sentTo(path: Path): Sent[] {
    return this.sent.filter((call) => call.path === path)
  }

  /** A new pair for `user`, on top of the frozen body `name`. */
  pair(user: ApiUser = this.user, name = 'verify.200.known', minutes = 15): Reply {
    const n = ++this.count
    const refresh = `refresh-of-session-${n}-must-stay-native`
    this.refreshTokens.push(refresh)
    const token = `access-of-session-${n}`
    this.user = user
    this.api.addSession(token, user)
    this.good.add(token)
    const body = fixtureBody(name)
    Object.assign(body.data, { token, refresh_token: refresh, token_expires_at: new Date(Date.now() + minutes * 60_000).toISOString(), user, deletion: this.deletion })
    this.device = String((body.data.device as Json).uuid)
    return { status: 200, body: body as unknown as Json }
  }

  /** The answer of a frozen sign-in (`verify.200.new`, `claim.200.mine`, ...) with working tokens and its own person. */
  signedIn(name: string, overrides: Partial<ApiUser> = {}): () => Reply {
    return () => this.pair({ ...this.account(fixtureBody(name).data.user as Json), ...overrides }, name)
  }

  /** Somebody is signed in already when the page opens. `minutes`: of life left in the access token. */
  hold(overrides: Partial<ApiUser> = {}, minutes = 15): ApiUser {
    const user = { ...this.user, ...overrides }
    const data = this.pair(user, 'verify.200.known', minutes).body.data as Json
    this.keep(data)
    this.values.set('person', JSON.stringify({ user, store: null, sms_verification_required: false }))
    return user
  }

  /** Every access token given out so far has run out. */
  expireTokens(): void {
    this.good.clear()
    this.api.expireTokens()
  }

  /** One of the page's small values as the phone keeps it; with `value`: written behind the page's back. */
  stored(key: string, value?: string): string | null {
    if (value !== undefined) this.values.set(key, value)
    return this.values.get(key) ?? null
  }

  /** What the plugin holds of a session: nothing after a sign-out. */
  holds(): { session: boolean; values: string[] } {
    return { session: this.held !== null && !this.held.leaving, values: [...this.values.keys()] }
  }

  private keep(data: Json): void {
    this.held = this.sessionOf(data)
    const id = (data.user as Json).id
    if (id !== this.person) this.values.clear()
    this.person = id
  }

  private sessionOf(data: Json): Held {
    return { access: String(data.token), refresh: String(data.refresh_token), expiresAt: String(data.token_expires_at), device: String((data.device as Json).uuid) }
  }

  private take(path: Path, body: Json): Reply | null {
    const list = this.answers.get(path)
    if (!list || list.length === 0) throw new Error(`SessionServer: no answer set for ${path}`)
    const next = list.length > 1 ? list.shift()! : list[0]
    if (next === 'offline') return null
    return typeof next === 'function' ? next(body) : next
  }

  private wipe(): void {
    this.held = null
    this.person = null
    this.values.clear()
  }

  private async post(path: Path, body: Json): Promise<Reply | null> {
    this.sent.push({ path, body, native: true })
    // As long as a request takes: whatever is asked for meanwhile really overlaps it
    await new Promise((resolve) => setTimeout(resolve, 40))
    // As the server does (TokenService): a refresh token sent with another device than its own ends the whole session
    if (path === '/auth/refresh' && body.device_uuid !== this.device) return { status: 401, body: { success: false, message: '', data: { reason: 'refresh_invalid' } } }
    return this.take(path, body)
  }

  private async step(path: Path, body: Json): Promise<Json> {
    const reply = await this.post(path, body)
    if (!reply) return { status: 0, data: null, message: '', retryAfter: null }
    const data = reply.body.data && !Array.isArray(reply.body.data) ? { ...(reply.body.data as Json) } : null
    if (reply.status === 200 && data?.token) this.keep(data)
    if (data) {
      delete data.refresh_token
      delete data.refresh_token_expires_at
    }
    return { status: reply.status, data, message: reply.body.message ?? '', retryAfter: reply.headers?.['retry-after'] ? Number(reply.headers['retry-after']) : null }
  }

  private async refresh(): Promise<Json> {
    const mine = this.held
    if (!mine || mine.leaving) return { state: 'ended', reason: null }
    const reply = await this.post('/auth/refresh', { refresh_token: mine.refresh, device_uuid: mine.device })
    if (reply?.status === 200) Object.assign(mine, this.sessionOf(reply.body.data as Json))
    // Signed out meanwhile (the new pair is the one to revoke), or somebody else signed in
    if (mine.leaving || this.held !== mine) return { state: 'ended', reason: null }
    if (reply?.status === 200) return { state: 'renewed', session: { accessToken: mine.access, accessTokenExpiresAt: mine.expiresAt } }
    const reason = (reply?.body.data as Json | null)?.reason
    if (reply && isSessionRefused(reply.status, reason)) {
      if (reason === 'account_erased') this.wipe()
      else this.held = null
      return { state: 'ended', reason }
    }
    return { state: 'unavailable', status: reply?.status ?? 0 }
  }

  private async signOut(): Promise<Json> {
    // Whoever is signed in now; a step on its way brings somebody else, who stays
    const ending = this.held
    this.person = null
    this.values.clear()
    if (!ending) return { told: true }
    ending.leaving = true
    await this.refreshing
    if (this.held === ending) this.wipe()
    const reply = await this.post('/auth/logout', { refresh_token: ending.refresh })
    const told = reply !== null && isSignOutHeard(reply.status, (reply.body.data as Json | null)?.reason, reply.body.message)
    return this.signOutHolds ? { told } : { told, held: false }
  }

  /** The plugin's side of SessionBridge: what the page may call. */
  async plugin(method: string, input: Json): Promise<unknown> {
    switch (method) {
      case 'verify':
        return this.step('/auth/phone/verify', { ...input, device: { type: 'customer_mobile', uuid: INSTALL_ID } })
      case 'selectAccount':
        return this.step('/auth/phone/select-account', input)
      case 'approval':
        return this.step('/auth/phone/approval', input)
      case 'decline':
        return this.step('/auth/phone/approval/decline', input)
      case 'claim':
        return this.step('/auth/phone/claim', input)
      case 'current':
        return this.held && !this.held.leaving ? { accessToken: this.held.access, accessTokenExpiresAt: this.held.expiresAt } : null
      case 'refresh':
        // One at a time, as the plugin does: a call made meanwhile gets the same outcome
        return (this.refreshing ??= this.refresh().finally(() => (this.refreshing = null)))
      case 'signOut':
        return this.signOut()
      case 'device':
        return { sessionDevice: this.held && !this.held.leaving ? this.held.device : null, platform: 'android', appVersion: '1.0.0' }
      case 'store.get':
        return this.values.get(String(input.key)) ?? null
      case 'store.set':
        return void this.values.set(String(input.key), String(input.value))
      case 'store.remove':
        return void this.values.delete(String(input.key))
      default:
        throw new Error(`SessionServer: the page called ${method}`)
    }
  }

  /** The page's own requests this server answers; null: the shop's (FakeApi). */
  page(method: string, path: string, body: Json | null, authorization: string | null): Reply | 'offline' | null {
    const key = path.replace(/^(\/me\/sign-in-notice)\/[^/]+(\/answer)$/, '$1$2')
    if (!this.answers.has(key) || method === 'OPTIONS') return null
    // Everything here but the sign-in itself and the app's settings is behind auth:sanctum
    if (key !== '/app/config' && key !== '/auth/phone/send-code' && !this.good.has((authorization ?? '').replace(/^Bearer /, ''))) {
      this.refused.push(key)
      return { status: 401, body: { success: false, message: 'Unauthenticated.', data: null } }
    }
    this.sent.push({ path: key, body: body ?? {}, native: false })
    return this.take(key, body ?? {}) ?? 'offline'
  }
}

async function install(page: Page, api: FakeApi, server: SessionServer, pageOrigin: string): Promise<void> {
  await page.exposeFunction('__rizqimPlugin', (method: string, input: Json) => server.plugin(method, input))
  // After installFakeNative: the plugin is a member of that object, as it is of the real one
  await page.addInitScript((key) => {
    const call = (method: string, input: unknown = {}) => (window as unknown as { __rizqimPlugin(method: string, input: unknown): Promise<unknown> }).__rizqimPlugin(method, input)
    const listeners = new Set<(code: string) => void>()
    const steps = Object.fromEntries(['verify', 'selectAccount', 'approval', 'decline', 'claim', 'current', 'refresh', 'signOut', 'device'].map((name) => [name, (input?: unknown) => call(name, input)]))
    ;(window as unknown as Record<string, Record<string, unknown>>)[key].session = {
      ...steps,
      store: { get: (name: string) => call('store.get', { key: name }), set: (name: string, value: string) => call('store.set', { key: name, value }), remove: (name: string) => call('store.remove', { key: name }) },
      listenForCode: (listener: (code: string) => void) => {
        listeners.add(listener)
        return () => listeners.delete(listener)
      },
      __sms: (code: string) => listeners.forEach((listener) => listener(code)),
    }
  }, FAKE_NATIVE_KEY)

  await page.route(`${APP_API_ORIGIN}/api/v1/**`, async (route) => {
    const request = route.request()
    const path = new URL(request.url()).pathname.replace(/^\/api\/v1/, '')
    // The server's CORS lets every header through (backend/config/cors.php) and shows Retry-After
    const headers = {
      'access-control-allow-origin': pageOrigin,
      'access-control-allow-headers': (await request.headerValue('access-control-request-headers')) ?? '*',
      'access-control-allow-methods': 'GET, POST, PUT, PATCH, DELETE, OPTIONS',
      'access-control-expose-headers': 'Retry-After',
    }
    if (request.method() === 'OPTIONS') return route.fulfill({ status: 204, headers })
    let body: Json | null = null
    try {
      body = request.postDataJSON() as Json | null
    } catch {
      // no body
    }
    const reply = server.page(request.method(), path, body, await request.headerValue('authorization'))
    if (reply === 'offline') return route.abort('internetdisconnected')
    if (reply) return route.fulfill({ status: reply.status, contentType: 'application/json', headers: { ...headers, ...reply.headers }, body: JSON.stringify(reply.body) })
    if (path === '/user' && server.deletion) {
      const result = api.handle('GET', '/user', {}, null, await request.headerValue('authorization'))
      const answered = result.body as { data?: Json }
      if (answered.data) answered.data = { ...answered.data, deletion: server.deletion }
      return route.fulfill({ status: result.status, contentType: 'application/json', headers, body: JSON.stringify(answered) })
    }
    return route.fallback()
  })
}

export const test = base.extend<{ session: SessionServer }>({
  session: async ({ page, api, native, baseURL }, use) => {
    void native // its init script runs first
    const server = new SessionServer(api)
    await install(page, api, server, new URL(baseURL ?? 'http://127.0.0.1').origin)
    await use(server)
  },
})

/** The installed app with the fake's customer signed in, in Uzbek: for the specs both builds share (../fixtures.ts). */
export async function openApp(page: Page, origin: string, use: (api: FakeApi) => Promise<void>): Promise<void> {
  await installFakeNative(page)
  await serveApi(page, origin, async (api) => {
    const server = new SessionServer(api)
    await install(page, api, server, origin)
    server.hold({ ...api.user, phone_verified_at: new Date().toISOString() }, 24 * 60)
    await page.addInitScript((key) => {
      if (localStorage.getItem(key) === null) localStorage.setItem(key, JSON.stringify({ state: { language: 'uz' }, version: 0 }))
    }, 'restaurant-language-store')
    await use(api)
  })
}
