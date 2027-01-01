// An in-memory stand-in for the backend API, shaped like the real answers (docs/API.md, the OpenAPI spec). It serves both
// the Next server's session route handlers (sign-in, refresh, sign-out) and the browser's own calls (with the access
// token). The feature areas live in their own modules; this one has the accounts, tokens and the routing.
import { FakeBanquetPay } from './banquetpay'
import { FakeBanquetOps } from './banquetops'
import { FakeBanquets } from './banquets'
import { FakeBilling } from './billing'
import { FakeBookings } from './bookings'
import { FakeCombos } from './combos'
import { FakeCorporate } from './corporate'
import { FakeCouriers } from './couriers'
import { FakeCustomerStats } from './customerstats'
import { FakeDarkKitchen } from './darkkitchen'
import { FakeFiscal } from './fiscal'
import { FakeStoreSettings } from './storesettings'
import { FakeFloor } from './floor'
import { FakeFormat } from './format'
import { FakeHostess } from './hostess'
import { FakeKds } from './kds'
import { FakeLan } from './lan'
import { FakeMenu } from './menu'
import { FakeMenuPhoto } from './menuphoto'
import { FakeStockPhoto } from './stockphoto'
import { FakeOrders } from './orders'
import { FakePartnerApp } from './partner'
import { FakePermissions } from './permissions'
import { FakeReports } from './reports'
import { FakeShifts } from './shifts'
import { FakeTakeaway } from './takeaway'
import { FakeStaffPay } from './staffpay'
import { FakeTeam } from './team'
import { FakeTerminal } from './terminal'
import { FakeTips } from './tips'
import { FakeVouchers } from './vouchers'
import { FakeWaiter } from './waiter'
import { FakeDeliveryPricing } from './deliveryPricing'
import { FakeZones } from './zones'
import { fail, ok, unauthenticated, type FakeRequest, type RecordedCall, type Reply } from './types'

export const ROLE_LABELS: Record<string, string> = { owner: 'Biznes egasi', manager: 'Menejer', cashier: 'Kassir', waiter: 'Ofitsiant', cook: 'Oshpaz', hostess: 'Hostes', courier: 'Kuryer' }

// What the owner's role holds by default (App\Services\Auth\RolePermissions), the part the panel looks at
export const OWNER_PERMISSIONS = [
  'orders.view', 'orders.manage', 'orders.cancel', 'orders.assign_courier', 'kitchen.manage',
  'menu.view', 'menu.manage', 'stoplist.manage', 'batches.manage',
  'staff.view', 'staff.manage', 'staff.pin', 'branches.manage', 'settings.manage', 'zones.manage', 'devices.view', 'devices.manage',
  'reports.view', 'finance.view', 'finance.manage',
  // P3-37: the "Ruxsatlar" page
  'permissions.manage',
  // P4-32: the store's audit log
  'audit.view',
  // P3-23: the POS sections (halls and tables, bookings, nasiya, shifts)
  'tables.manage', 'bookings.manage', 'customer_accounts.manage', 'pos.close_shift', 'pos.refund',
  // P6-23: staff pay ("Ish haqi")
  'staff_pay.view', 'staff_pay.manage',
  // P6-22: tips (choy puli): corrections and the pool split
  'tips.manage',
  // P6-43: gift certificates (block, unblock)
  'vouchers.manage',
  // P6-51..P6-53: banquet events, packages and the payment schedule
  'banquets.manage',
]

export interface Account {
  id: number
  name: string
  role: string
  phone: string
  storeId: number
  storeName: string
  branchId: number | null
  branchName: string | null
  permissions: string[]
}

export const OWNER: Account = {
  id: 7,
  name: 'Olim Egamov',
  role: 'owner',
  phone: '+998901234567',
  storeId: 1,
  storeName: 'Lazzat Oshxona',
  branchId: null,
  branchName: null,
  permissions: OWNER_PERMISSIONS,
}

// The code the fake accepts for every phone ("sent" by SMS)
export const VALID_CODE = '123456'

const DAY_MS = 86_400_000

function formFields(form: FormData): Record<string, unknown> {
  const fields: Record<string, unknown> = {}
  for (const [name, value] of form.entries()) {
    if (typeof value !== 'string') fields[name] = `(file ${value.name})`
    else fields[name] = name === 'variants' ? (JSON.parse(value) as unknown) : value
  }
  return fields
}

export class FakeBackend {
  /** Who can sign in, by phone. More than one account on a phone is the "two stores" case (account selection). */
  accounts = new Map<string, Account[]>()
  calls: RecordedCall[] = []
  /** Requests no endpoint of the fake knows: a test fails when the page starts using one. */
  unhandled: string[] = []

  private accessTokens = new Map<string, { account: Account; expiresAt: number; deviceUuid: string }>()
  private refreshTokens = new Map<string, { account: Account; deviceUuid: string }>()
  private selectionTickets = new Map<string, Account[]>()
  private counter = 0
  // Refresh tokens are unique across tests, as real ones are (the panel's server shares the answer of a refresh of the
  // same token for a few seconds: a token of the previous test must never be "the same token")
  private readonly tokenTag = Math.random().toString(36).slice(2, 10)
  /** The SMS codes the backend was asked to send, by phone (most recent last). */
  readonly smsRequests: string[] = []
  /** Set to make the next sign-in attempt fail with this message (a server refusal in Uzbek). */
  signInRefusal: { status: number; message: string; reason?: string } | null = null

  orders: FakeOrders
  menu: FakeMenu
  // The menu entered from photos, and what GET /v1/features says
  menuPhoto: FakeMenuPhoto
  // The stock-in page, and a receipt entered from photos
  stockPhoto: FakeStockPhoto
  team: FakeTeam
  zones: FakeZones
  // One price, zones or by the kilometre: off as in every store until a test switches it on
  deliveryPricing: FakeDeliveryPricing
  reports: FakeReports
  // T4: customers, cohorts, funnel, menu conversion and the campaign report
  customerStats: FakeCustomerStats
  fiscal: FakeFiscal
  floor: FakeFloor
  shifts: FakeShifts
  bookings: FakeBookings
  permissions: FakePermissions
  billing: FakeBilling
  format: FakeFormat
  hostess: FakeHostess
  terminal: FakeTerminal
  staffPay: FakeStaffPay
  tips: FakeTips
  // The store's complaints (GET /complaints, the sidebar's number and "Shikoyatlar")
  complaints: Array<{ id: number; status: string; reply: string | null; [key: string]: unknown }> = []
  // P6-44: customer accounts with a corporate one ("Korxona hisobi")
  corporate: FakeCorporate
  // Phase 7 (K1): the courier app's staff side (/v1/dispatch/*), off as in every store until a test switches it on
  couriers: FakeCouriers
  // Phase 8 (H1-W): the partner app's alerts and its ready phones, off as in every store until a test switches it on
  partner: FakePartnerApp
  // P6-43: gift certificates ("Sertifikatlar")
  vouchers: FakeVouchers
  // P6-53: the banquet payment schedule, cancellation, rules and the "Tadbirlar" report
  banquetPay: FakeBanquetPay
  // P6-51/P6-52: the events calendar, an event, packages, extras, hall rent and banquet settings
  banquets: FakeBanquets
  // P6-54: the event's production sheet, contract, settlement; the shopping list and operations settings
  banquetOps: FakeBanquetOps
  // P6-55: brands, ingredients and their quick stop, the channel net revenue report
  darkKitchen: FakeDarkKitchen
  kds: FakeKds
  // Wave U-2: the POS hall of the waiter's phone screens (/v1/pos/floor, /v1/pos/orders)
  waiter: FakeWaiter
  combos: FakeCombos
  takeaway: FakeTakeaway
  // P6 stage B: the branch's local bridge (Kassa sozlamalari → Lokal tarmoq)
  lan: FakeLan
  // Sozlamalar → Do'kon (GET/POST /owner/settings), with the store's own Paylov keys (wave P)
  storeSettings: FakeStoreSettings

  constructor() {
    this.orders = new FakeOrders(this)
    this.menu = new FakeMenu(this)
    this.menuPhoto = new FakeMenuPhoto(this)
    this.stockPhoto = new FakeStockPhoto(this)
    this.team = new FakeTeam(this)
    this.zones = new FakeZones(this)
    this.deliveryPricing = new FakeDeliveryPricing(this)
    this.reports = new FakeReports(this)
    this.customerStats = new FakeCustomerStats(this)
    this.fiscal = new FakeFiscal(this)
    this.storeSettings = new FakeStoreSettings(this)
    this.floor = new FakeFloor(this)
    this.shifts = new FakeShifts(this)
    this.bookings = new FakeBookings(this)
    this.permissions = new FakePermissions(this)
    this.billing = new FakeBilling(this)
    this.format = new FakeFormat(this)
    this.hostess = new FakeHostess(this)
    this.terminal = new FakeTerminal(this)
    this.staffPay = new FakeStaffPay(this)
    this.tips = new FakeTips(this)
    this.corporate = new FakeCorporate(this)
    this.couriers = new FakeCouriers(this)
    this.partner = new FakePartnerApp(this)
    this.vouchers = new FakeVouchers(this)
    this.banquetPay = new FakeBanquetPay(this)
    this.banquets = new FakeBanquets(this)
    this.banquetOps = new FakeBanquetOps(this)
    this.darkKitchen = new FakeDarkKitchen(this)
    this.kds = new FakeKds(this)
    this.waiter = new FakeWaiter(this)
    this.combos = new FakeCombos(this)
    this.takeaway = new FakeTakeaway(this)
    this.lan = new FakeLan(this)
    this.accounts.set(OWNER.phone, [OWNER])
  }

  /** The account whose token signed the request (set while a request is routed). */
  account!: Account

  // --- Tokens ------------------------------------------------------------------------------------------------------

  // Like TokenService::issuePair: one live access token per user and device (a new pair ends the device's older access
  // token, so tabs that share the browser's device have to share the session). The device names its user only where the
  // backend loads it: in a refresh answer, not in a sign-in one (whose `user` is beside it).
  private issue(account: Account, deviceUuid: string, withDeviceUser: boolean) {
    const n = ++this.counter
    const token = `access-${n}`
    const refresh = `refresh-${n}-${this.tokenTag}`
    const expiresAt = Date.now() + 15 * 60_000
    for (const [other, record] of this.accessTokens) {
      if (record.account.id === account.id && record.deviceUuid === deviceUuid) this.accessTokens.delete(other)
    }
    this.accessTokens.set(token, { account, expiresAt, deviceUuid })
    this.refreshTokens.set(refresh, { account, deviceUuid })
    return {
      token,
      token_expires_at: new Date(expiresAt).toISOString(),
      refresh_token: refresh,
      refresh_token_expires_at: new Date(Date.now() + 30 * DAY_MS).toISOString(),
      device: { uuid: deviceUuid, type: 'web', name: 'Hamkor paneli', platform: 'web', user: withDeviceUser ? { id: account.id, name: account.name, role: account.role } : null },
    }
  }

  /** A refresh token a browser can start with, as if it had signed in earlier (the `rz_refresh` cookie value). */
  seedSession(account: Account = OWNER): { refreshToken: string; deviceUuid: string } {
    const deviceUuid = `00000000-0000-4000-8000-${String(++this.counter).padStart(12, '0')}`
    const { refresh_token } = this.issue(account, deviceUuid, false)
    return { refreshToken: refresh_token, deviceUuid }
  }

  /** How many refresh tokens are still live (a sign-out ends them). */
  liveRefreshTokens(): number {
    return this.refreshTokens.size
  }

  /** Makes every access token invalid (the page has to refresh). */
  expireAccessTokens(): void {
    this.accessTokens.clear()
  }

  private userPayload(account: Account) {
    return { id: account.id, name: account.name, role: account.role, phone: account.phone, store_id: account.storeId, branch_id: account.branchId }
  }

  private session(account: Account, device: Record<string, unknown>): Reply {
    const uuid = typeof device.uuid === 'string' ? device.uuid : `device-${this.counter}`
    return ok({ ...this.issue(account, uuid, false), user: this.userPayload(account), store: { id: account.storeId, name: account.storeName }, sms_verification_required: false, is_new_user: false })
  }

  // --- Auth endpoints (called by the Next route handlers) --------------------------------------------------------------

  private auth(req: FakeRequest, body: Record<string, unknown>): Reply | null {
    if (req.method !== 'POST') return null
    switch (req.path) {
      case '/v1/auth/phone/send-code':
        this.smsRequests.push(String(body.phone))
        return ok({ code: null }, {})
      case '/v1/auth/phone/verify': {
        if (this.signInRefusal) {
          const refusal = this.signInRefusal
          return fail(refusal.status, refusal.message, undefined, refusal.reason ? { reason: refusal.reason } : undefined)
        }
        if (body.code !== VALID_CODE) return fail(422, "Tasdiqlash kodi noto'g'ri.")
        const accounts = this.accounts.get(String(body.phone)) ?? []
        if (accounts.length === 0) {
          return fail(403, "Bu raqam hech qaysi restoran xodimiga biriktirilmagan. Restoran egasidan raqamingizni xodimlar ro'yxatiga kiritishni so'rang.", undefined, { reason: 'staff_account_not_found' })
        }
        if (accounts.length > 1) {
          const ticket = `sel_${++this.counter}`
          this.selectionTickets.set(ticket, accounts)
          return fail(409, 'Qaysi hisobga kirasiz?', undefined, {
            reason: 'account_selection_required',
            selection_token: ticket,
            selection_expires_in: 300,
            accounts: accounts.map((account) => ({
              user_id: account.id,
              name: account.name,
              role: account.role,
              role_label: ROLE_LABELS[account.role] ?? account.role,
              store: { id: account.storeId, name: account.storeName },
              branch: account.branchId === null ? null : { id: account.branchId, name: account.branchName },
            })),
          })
        }
        return this.session(accounts[0], (body.device as Record<string, unknown>) ?? {})
      }
      case '/v1/auth/phone/select-account': {
        const offered = this.selectionTickets.get(String(body.selection_token))
        const account = offered?.find((candidate) => candidate.id === body.user_id)
        if (!offered || !account) return fail(422, "Tanlov muddati tugagan yoki noto'g'ri. Iltimos, qaytadan kiring.", undefined, { reason: 'selection_invalid' })
        this.selectionTickets.delete(String(body.selection_token))
        return this.session(account, (body.device as Record<string, unknown>) ?? {})
      }
      case '/v1/auth/refresh': {
        const record = this.refreshTokens.get(String(body.refresh_token))
        // Single use: a spent token is refused (and signs the browser out)
        if (!record) return fail(401, 'Seans tugagan.', undefined, { reason: 'refresh_invalid' })
        this.refreshTokens.delete(String(body.refresh_token))
        return ok(this.issue(record.account, record.deviceUuid, true))
      }
    }
    return null
  }

  // --- Routing -------------------------------------------------------------------------------------------------------

  handle(req: FakeRequest): Reply {
    const json = req.body instanceof FormData || req.body === null ? null : req.body
    const reply = this.route(req, json)
    // A multipart form is recorded as its fields (the product form's `variants` as the JSON it carries)
    const recorded = req.body instanceof FormData ? formFields(req.body) : json
    this.calls.push({ method: req.method, path: req.path, query: req.query, body: recorded, status: reply.status, idempotencyKey: req.idempotencyKey })
    return reply
  }

  /** What GET /api/v1/realtime says (wave M2): live, the panel's own Reverb settings apply (REVERB_APP_KEY is set). */
  realtimeStatus: Record<string, unknown> = {
    status: 'ok',
    live: true,
    heartbeat_seconds: 30,
    silence_seconds: 90,
    poll_seconds: { live: 60, fallback: 15 },
    reverb: null,
  }

  /** Wave M2: the change token of each branch (X-Revision of a single-branch board read, `rev` of an event). */
  branchRevisions = new Map<number, number>()

  revisionOf(branchId: number): string {
    return String(this.branchRevisions.get(branchId) ?? 1000)
  }

  private route(req: FakeRequest, json: Record<string, unknown> | null): Reply {
    // Public, no token (the real one answers from the API, without the database)
    if (req.method === 'GET' && req.path === '/v1/realtime') return ok(this.realtimeStatus)

    const open = this.auth(req, json ?? {})
    if (open) return open

    const token = req.authorization?.replace(/^Bearer /, '') ?? ''
    const record = this.accessTokens.get(token)
    if (!record || record.expiresAt < Date.now()) return unauthenticated()
    this.account = record.account

    // Signing out needs a live access token (auth:sanctum) and ends the device's session: its refresh tokens too
    if (req.method === 'POST' && req.path === '/v1/auth/logout') {
      for (const [refresh, other] of this.refreshTokens) {
        if (other.account.id === record.account.id && other.deviceUuid === record.deviceUuid) this.refreshTokens.delete(refresh)
      }
      this.accessTokens.delete(token)
      return ok(null)
    }

    if (req.method === 'GET' && req.path === '/v1/me/permissions') {
      const account = record.account
      return ok({
        role: account.role,
        store_id: account.storeId,
        branch_id: account.branchId,
        branch_scoped: account.branchId !== null,
        permissions: account.permissions,
        device_uuid: null,
      })
    }

    // The signature of a private channel subscription (Laravel's /broadcasting/auth): the channels this person may join
    if (req.method === 'POST' && req.path === '/broadcasting/auth') {
      const channel = String(json?.channel_name ?? '')
      const account = record.account
      const allowed = account.branchId === null ? [`private-store.${account.storeId}`] : [`private-pos-branch.${account.branchId}`]
      // branch.{id}: the owner of the store and the branch's own manager (routes/channels.php)
      const branch = /^private-branch\.(\d+)$/.exec(channel)
      if (branch && (account.role === 'owner' || (account.role === 'manager' && account.branchId === Number(branch[1])))) allowed.push(channel)
      if (!allowed.includes(channel) && !/^private-pos-branch\.\d+$/.test(channel)) return fail(403, 'Forbidden')
      return { status: 200, body: { auth: 'e2e-key:fake-signature' } }
    }

    // Wave M2: a board read of one branch names its change token, as ConditionalGet does for a single-scope body
    if (req.method === 'GET' && /^\/v1\/staff\/orders(\/[^/]+)?$/.test(req.path)) {
      const branchId = req.query.branch_id ? Number(req.query.branch_id) : record.account.branchId
      const reply = this.orders.handle(req, json)
      if (reply && reply.status === 200 && branchId !== null && Number.isInteger(branchId)) {
        return { ...reply, headers: { ...reply.headers, 'X-Revision': this.revisionOf(branchId), 'X-Revision-Scope': `branch:${branchId}` } }
      }
      if (reply) return reply
    }

    // Every page asks whether the kitchen's tickets are printed: here they are
    if (req.method === 'GET' && req.path === '/v1/pos/kitchen-tickets/silent') return ok({ silent: false, branches: [] })
    if (req.method === 'GET' && req.path === '/v1/complaints') {
      return ok(this.complaints.filter((complaint) => !req.query.status || complaint.status === req.query.status))
    }
    const answered = /^\/v1\/complaints\/(\d+)\/reply$/.exec(req.path)
    if (req.method === 'POST' && answered) {
      const complaint = this.complaints.find((one) => one.id === Number(answered[1]))
      if (!complaint) return fail(404, 'Topilmadi')
      Object.assign(complaint, { status: 'owner_replied', reply: String(json?.reply ?? '') })
      return ok(complaint)
    }

    const dispatched = this.couriers.handleRequest(req, json)
    if (dispatched) return dispatched
    const alerted = this.partner.handleRequest(req)
    if (alerted) return alerted
    for (const area of [this.combos, this.billing, this.orders, this.menu, this.menuPhoto, this.stockPhoto, this.team, this.zones, this.deliveryPricing, this.customerStats, this.reports, this.fiscal, this.floor, this.shifts, this.bookings, this.permissions, this.format, this.hostess, this.terminal, this.staffPay, this.tips, this.kds, this.takeaway, this.lan, this.vouchers, this.corporate, this.banquetPay, this.banquetOps, this.banquets, this.darkKitchen, this.storeSettings, this.waiter]) {
      const reply = area.handle(req, json)
      if (reply) return reply
    }

    this.unhandled.push(`${req.method} ${req.path}`)
    return fail(404, `E2E fake backend: no endpoint for ${req.method} ${req.path}`)
  }

  callsTo(method: string, path: string | RegExp): RecordedCall[] {
    return this.calls.filter((call) => call.method === method && (typeof path === 'string' ? call.path === path : path.test(call.path)))
  }
}
