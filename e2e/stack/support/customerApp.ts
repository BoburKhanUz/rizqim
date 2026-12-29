// The installed customer app (customer/mobile) in a browser, against the real server. Its page is the app's own build,
// served at https://localhost as the phone serves it from the package, so the server's CORS and socket lists are met for
// real. What the phone's native side does is played here, in the test's process, with real requests: the session plugin
// (customer/miniapp/src/platform/app/session/SessionBridge.ts) keeps the refresh token to itself. Java against the real
// server: customer/mobile/scripts/check-server.sh.
import { randomUUID } from 'node:crypto'
import { existsSync, readFileSync } from 'node:fs'
import { connect } from 'node:net'
import { extname, join, normalize } from 'node:path'
import { createServer, type Server } from 'node:tls'
import type { Page } from '@playwright/test'
import { stack } from './env'

export const APP_ORIGIN = 'https://localhost'

type Json = Record<string, unknown>

const TYPES: Record<string, string> = {
  '.html': 'text/html', '.js': 'text/javascript', '.css': 'text/css', '.json': 'application/json', '.svg': 'image/svg+xml',
  '.png': 'image/png', '.webp': 'image/webp', '.woff2': 'font/woff2', '.ico': 'image/x-icon',
}

interface Held {
  access: string
  refresh: string
  expiresAt: string
  device: string
}

export class CustomerApp {
  /** Every path the plugin asked the server for, and what it answered. */
  readonly asked: Array<{ path: string; status: number }> = []
  /** The payment pages and links the page asked the phone to open. */
  readonly opened: string[] = []
  /** Every refresh token the server gave out: none may be found in the page. */
  readonly refreshTokens: string[] = []
  private readonly installId = randomUUID()
  private held: Held | null = null
  private person: unknown = null
  private refreshing: Promise<unknown> | null = null
  private readonly values = new Map<string, string>()

  private readonly socketDoor: Server

  private constructor(readonly page: Page) {
    // A socket from an https page is wss whatever the app says: the TLS end a server has in front of Reverb
    this.socketDoor = createServer({ key: readFileSync(join(stack.tlsDir, 'tls.key')), cert: readFileSync(join(stack.tlsDir, 'tls.crt')) }, (client) => {
      const reverb = connect(stack.reverbPort, '127.0.0.1')
      for (const end of [client, reverb]) end.on('error', () => (client.destroy(), reverb.destroy()))
      client.pipe(reverb).pipe(client)
    })
    this.socketDoor.on('tlsClientError', () => undefined)
  }

  close(): void {
    this.socketDoor.close()
  }

  static async install(page: Page): Promise<CustomerApp> {
    const app = new CustomerApp(page)
    await new Promise<void>((ready) => app.socketDoor.listen(stack.reverbTlsPort, '127.0.0.1', ready))
    // Chromium guards this machine's own addresses from other pages; a phone's server is on the internet, where it does not ask
    await page.context().grantPermissions(['local-network-access'], { origin: APP_ORIGIN })
    await page.route(`${APP_ORIGIN}/**`, (route) => {
      const path = normalize(new URL(route.request().url()).pathname)
      const file = join(stack.customerAppDist, path)
      const found = path !== '/' && existsSync(file) && extname(file) !== '' ? file : join(stack.customerAppDist, 'index.html')
      return route.fulfill({ body: readFileSync(found), contentType: TYPES[extname(found)] ?? 'application/octet-stream' })
    })
    await page.exposeFunction('__plugin', (method: string, input: Json) => app.plugin(method, input))
    await page.addInitScript(() => {
      const call = (method: string, input: unknown = {}) => (window as unknown as { __plugin(method: string, input: unknown): Promise<unknown> }).__plugin(method, input)
      const active = new Set<() => void>()
      const none = () => () => undefined
      const steps = ['verify', 'selectAccount', 'approval', 'decline', 'claim', 'current', 'refresh', 'signOut', 'device']
      Object.defineProperty(window, '__rizqimNative', {
        configurable: true,
        value: {
          haptic: () => undefined,
          openExternal: (url: string) => void call('open', { url }),
          openPayment: (url: string) => void call('open', { url }),
          share: () => undefined,
          restart: () => undefined,
          onBack: none,
          toBackground: () => undefined,
          onActive: (listener: () => void) => {
            active.add(listener)
            return () => active.delete(listener)
          },
          startLink: () => undefined,
          onStartLink: none,
          keyboard: () => ({ open: false, height: 0 }),
          onKeyboard: none,
          push: { permission: () => Promise.resolve('denied'), request: () => Promise.resolve('denied'), token: () => Promise.resolve(null), onOpen: none },
          session: {
            ...Object.fromEntries(steps.map((name) => [name, (input?: unknown) => call(name, input)])),
            store: {
              get: (key: string) => call('store.get', { key }),
              set: (key: string, value: string) => call('store.set', { key, value }),
              remove: (key: string) => call('store.remove', { key }),
            },
          },
          __activate: () => active.forEach((listener) => listener()),
        },
      })
    })
    return app
  }

  /** The app comes to the front. */
  async activate(): Promise<void> {
    await this.page.evaluate(() => (window as unknown as { __rizqimNative: { __activate(): void } }).__rizqimNative.__activate())
  }

  get signedIn(): boolean {
    return this.held !== null
  }

  /** The access token the plugin holds, for a look at the server from outside the page. */
  get token(): string | null {
    return this.held?.access ?? null
  }

  private async post(path: string, body: Json): Promise<{ status: number; data: Json | null; message: string; retryAfter: number | null }> {
    const response = await fetch(`${stack.backend}/api/v1${path}`, {
      method: 'POST',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json', ...(this.held ? { Authorization: `Bearer ${this.held.access}` } : {}) },
      body: JSON.stringify(body),
    })
    this.asked.push({ path, status: response.status })
    const parsed = (await response.json().catch(() => null)) as { data?: Json | unknown[]; message?: string } | null
    const data = parsed?.data && !Array.isArray(parsed.data) ? parsed.data : null
    const wait = response.headers.get('retry-after')
    return { status: response.status, data, message: parsed?.message ?? '', retryAfter: wait ? Number(wait) : null }
  }

  private keep(data: Json): void {
    const person = (data.user as Json | undefined)?.id ?? this.person
    if (person !== this.person) this.values.clear()
    this.person = person
    const device = (data.device as Json | undefined)?.uuid ?? this.held?.device
    this.held = { access: String(data.token), refresh: String(data.refresh_token), expiresAt: String(data.token_expires_at), device: String(device) }
    this.refreshTokens.push(this.held.refresh)
  }

  private async step(path: string, body: Json) {
    const answer = await this.post(path, body)
    const data = answer.data ? { ...answer.data } : null
    if (answer.status === 200 && data?.token) this.keep(data)
    delete data?.refresh_token
    delete data?.refresh_token_expires_at
    return { ...answer, data }
  }

  private async refresh() {
    if (!this.held) return { state: 'ended', reason: null }
    const answer = await this.post('/auth/refresh', { refresh_token: this.held.refresh, device_uuid: this.held.device })
    if (answer.status === 200 && answer.data?.token) {
      this.keep(answer.data)
      return { state: 'renewed', session: { accessToken: this.held.access, accessTokenExpiresAt: this.held.expiresAt } }
    }
    const reason = answer.data?.reason
    if ((answer.status === 401 || answer.status === 403) && typeof reason === 'string') {
      this.held = null
      return { state: 'ended', reason }
    }
    return { state: 'unavailable', status: answer.status }
  }

  private async plugin(method: string, input: Json): Promise<unknown> {
    switch (method) {
      case 'open':
        return void this.opened.push(String(input.url))
      case 'verify':
        return this.step('/auth/phone/verify', { ...input, device: { type: 'customer_mobile', uuid: this.installId, name: 'E2E phone', platform: 'android', app_version: '1.0.0' } })
      case 'selectAccount':
        return this.step('/auth/phone/select-account', input)
      case 'approval':
        return this.step('/auth/phone/approval', input)
      case 'decline':
        return this.step('/auth/phone/approval/decline', input)
      case 'claim':
        return this.step('/auth/phone/claim', input)
      case 'current':
        return this.held && { accessToken: this.held.access, accessTokenExpiresAt: this.held.expiresAt }
      case 'refresh':
        return (this.refreshing ??= this.refresh().finally(() => (this.refreshing = null)))
      case 'signOut': {
        const ending = this.held
        this.values.clear()
        this.person = null
        if (!ending) return { told: true }
        const answer = await this.post('/auth/logout', { refresh_token: ending.refresh })
        this.held = null
        return { told: answer.status === 200 || (answer.status === 401 && (typeof answer.data?.reason === 'string' || answer.message === 'Unauthenticated.')) }
      }
      case 'device':
        return { sessionDevice: this.held?.device ?? null, platform: 'android', appVersion: '1.0.0' }
      case 'store.get':
        return this.values.get(String(input.key)) ?? null
      case 'store.set':
        return void this.values.set(String(input.key), String(input.value))
      case 'store.remove':
        return void this.values.delete(String(input.key))
      default:
        throw new Error(`The page called ${method}`)
    }
  }
}
