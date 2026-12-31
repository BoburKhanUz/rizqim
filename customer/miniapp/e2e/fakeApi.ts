// An in-memory stand-in for the backend API (/api/v1), shaped like the real responses (see src/types).
// The browser never reaches a server: e2e/fixtures.ts routes every API request of the page into FakeApi.handle().
import { makeOrder, makeOrderItem, makeProduct, makeStore, makeUser, makeVariant } from '../src/test/factories'
import { FakeCouriers } from './fakeCouriers'
import { FakePartnerApp } from './fakePartner'
import { FakeStaff } from './fakeStaff'
import type {
  ApiUser,
  BranchSummary,
  CancelReason,
  Category,
  ModifierGroup,
  Order,
  OrderStatus,
  Product,
  Store,
  StoreListItem,
  StoreSeller,
  UserRole,
} from '../src/types'

export interface ApiCall {
  method: string
  path: string // without the /api/v1 prefix and the query string
  query: Record<string, string>
  body: Record<string, unknown> | null
  authorization: string | null
  idempotencyKey: string | null // the Idempotency-Key header of POST /orders
  status: number // what the fake answered
}

interface ApiReply {
  status: number
  body: unknown
}

// The Telegram account every test user signs in with (the app compares it with the one Telegram reports)
export const TELEGRAM_ID = '555000111'
/** The fake's own customer. */
export const CUSTOMER_ID = makeUser().id

const FINISHED: readonly OrderStatus[] = ['delivered', 'canceled', 'rejected', 'refunded']

// Reasons a member of staff may give (App\Enums\CancelReason::staffCases)
const STAFF_REASONS: readonly CancelReason[] = ['customer_request', 'no_show', 'out_of_stock', 'store_closed', 'courier_unavailable', 'other']

// A pickup order can be canceled as a no-show only in these statuses
const NO_SHOW_STATUSES: readonly OrderStatus[] = ['accepted', 'preparing', 'ready']

// Where each status can go next when staff change it by hand (POST /orders/{uuid}/status)
const NEXT_STATUSES: Partial<Record<OrderStatus, readonly OrderStatus[]>> = {
  new: ['accepted', 'rejected'],
  accepted: ['preparing', 'canceled'],
  preparing: ['ready', 'canceled'],
  ready: ['on_the_way', 'delivered', 'canceled'],
  courier_assigned: ['on_the_way'],
  on_the_way: ['delivered'],
}

const BRANCH: BranchSummary = {
  id: 1,
  store_id: 1,
  name: 'Chilonzor filiali',
  latitude: 41.2753,
  longitude: 69.2037,
  radius_km: 15,
  address: 'Chilonzor, 9-kvartal',
  phone: '+998901112233',
}

const CATEGORY: Category = {
  id: 1,
  uuid: 'c0000000-0000-4000-8000-000000000001',
  name: 'Fast food',
  slug: 'fast-food',
  parent_id: null,
  image: null,
  image_url: null,
}

// A place the geocoder knows: what GET /geocode/search lists and GET /geocode/reverse answers
export interface FakePlace {
  address: string
  lat: number
  lng: number
}

// Distance in km between two points on the globe (the backend's CreateOrderAction does the same to pick a branch)
function distanceKm(a: { lat: number; lng: number }, b: { lat: number; lng: number }): number {
  const rad = (degrees: number) => (degrees * Math.PI) / 180
  const h = Math.sin(rad(b.lat - a.lat) / 2) ** 2 + Math.cos(rad(a.lat)) * Math.cos(rad(b.lat)) * Math.sin(rad(b.lng - a.lng) / 2) ** 2
  return 2 * 6371 * Math.asin(Math.sqrt(h))
}

// The modifier groups of the "Burger" (the shape CatalogPresenter sends)
const SAUCE_GROUP: ModifierGroup = {
  id: 1,
  uuid: 'd0000000-0000-4000-8000-000000000001',
  name: 'Sous',
  min_select: 1,
  max_select: 1,
  is_required: true,
  sort_order: 0,
  modifiers: [
    { id: 1, uuid: 'e0000000-0000-4000-8000-000000000001', modifier_group_id: 1, name: 'Ketchup', price_delta: '0.00', max_quantity: 1, sort_order: 0, is_active: true },
    { id: 2, uuid: 'e0000000-0000-4000-8000-000000000002', modifier_group_id: 1, name: 'Pishloqli', price_delta: '3000.00', max_quantity: 1, sort_order: 1, is_active: true },
  ],
}
const EXTRAS_GROUP: ModifierGroup = {
  id: 2,
  uuid: 'd0000000-0000-4000-8000-000000000002',
  name: "Qo'shimchalar",
  min_select: 0,
  max_select: 2,
  is_required: false,
  sort_order: 1,
  modifiers: [
    { id: 3, uuid: 'e0000000-0000-4000-8000-000000000003', modifier_group_id: 2, name: 'Zaytun', price_delta: '2000.00', max_quantity: 1, sort_order: 0, is_active: true },
    { id: 4, uuid: 'e0000000-0000-4000-8000-000000000004', modifier_group_id: 2, name: "Go'sht", price_delta: '9000.00', max_quantity: 1, sort_order: 1, is_active: true },
  ],
}

const reply = (status: number, body: unknown): ApiReply => ({ status, body })

// Wave P: the analytics allowlist of the server (App\Domain\Analytics\AnalyticsEvent::spec): ids (true = required) and
// props (true = required) per event
const ANALYTICS_ENVELOPE_KEYS = ['session_id', 'app_version', 'platform', 'start_param', 'events']
const ANALYTICS_EVENT_KEYS = ['uid', 'name', 'at', 'store_id', 'product_id', 'category_id', 'props']
export const ANALYTICS_SPEC: Record<string, { ids: Record<string, boolean>; props: Record<string, boolean> }> = {
  app_open: { ids: {}, props: { start_kind: false, campaign_code: false } },
  store_view: { ids: { store_id: true }, props: {} },
  category_view: { ids: { store_id: true, category_id: true }, props: {} },
  product_view: { ids: { store_id: true, product_id: true }, props: {} },
  add_to_cart: { ids: { store_id: true, product_id: true }, props: { qty: false } },
  cart_view: { ids: { store_id: true }, props: { items: false, value: false } },
  checkout_start: { ids: { store_id: true }, props: { items: false, value: false, payment_method: false, order_type: false } },
  checkout_error: { ids: { store_id: true }, props: { code: true } },
  order_placed: { ids: {}, props: { order_uuid: true } },
  payment_redirect: { ids: { store_id: true }, props: {} },
  search: { ids: { store_id: false }, props: { results: false, length: false } },
  promo_banner_click: { ids: { store_id: false }, props: { promo_id: false } },
}
const UUID_RE = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i
const NIL_UUID = '00000000-0000-0000-0000-000000000000'

/** Why the real server would drop this event (null: it is taken). Value rules are checked by type only. */
function analyticsEventProblem(event: unknown): string | null {
  if (typeof event !== 'object' || event === null || Array.isArray(event)) return 'not an object'
  const e = event as Record<string, unknown>
  const extra = Object.keys(e).find((key) => !ANALYTICS_EVENT_KEYS.includes(key))
  if (extra) return `unknown key ${extra}`
  const spec = typeof e.name === 'string' ? ANALYTICS_SPEC[e.name] : undefined
  if (!spec) return `unknown name ${String(e.name)}`
  if (typeof e.uid !== 'string' || !UUID_RE.test(e.uid)) return 'uid'
  if (!Number.isInteger(e.at) || (e.at as number) <= 0) return 'at'
  for (const key of ['store_id', 'product_id', 'category_id']) {
    const value = e[key]
    if (value === undefined || value === null) {
      if (spec.ids[key]) return `${e.name}: ${key} is required`
      continue
    }
    if (!(key in spec.ids)) return `${e.name}: ${key} is not allowed`
    if (!Number.isInteger(value) || (value as number) < 1) return `${e.name}: ${key} is not an id`
  }
  const props = e.props ?? {}
  if (typeof props !== 'object' || props === null || Array.isArray(props)) return 'props'
  for (const [key, value] of Object.entries(props)) {
    if (!(key in spec.props)) return `${e.name}: prop ${key} is not allowed`
    if (typeof value !== 'string' && typeof value !== 'number') return `${e.name}: prop ${key}`
  }
  for (const [key, required] of Object.entries(spec.props)) {
    if (required && !(key in props)) return `${e.name}: prop ${key} is required`
  }
  if (JSON.stringify(props).length > 512) return 'props over 512 bytes'
  return null
}
const ok = (data: unknown, extra: Record<string, unknown> = {}): ApiReply => reply(200, { success: true, message: '', data, ...extra })
const fail = (status: number, message: string, errors?: Record<string, string[]>): ApiReply =>
  reply(status, errors ? { success: false, message, errors } : { success: false, message })

// The Telegram user id of an initData query string ('' when there is none)
function telegramIdOf(initData: unknown): string {
  if (typeof initData !== 'string') return ''
  try {
    const user = JSON.parse(new URLSearchParams(initData).get('user') ?? 'null') as { id?: number } | null
    return user?.id === undefined ? '' : String(user.id)
  } catch {
    return ''
  }
}

// The backend refuses initData older than this (backend/app/Actions/Auth/ValidateTelegramInitDataAction.php)
export const INIT_DATA_MAX_AGE_S = 600

// The auth_date (epoch seconds) of an initData query string, null when there is none
function authDateOf(initData: unknown): number | null {
  if (typeof initData !== 'string') return null
  const value = Number(new URLSearchParams(initData).get('auth_date') ?? NaN)
  return Number.isFinite(value) && value > 0 ? value : null
}

// A deterministic uuid, so a test can name an order by its first eight characters (the list shows them as "#AAAAAAAA")
export const uuidOf = (n: number): string => `e2e${String(n).padStart(5, '0')}-0000-4000-8000-${String(n).padStart(12, '0')}`

export class FakeApi {
  user: ApiUser = makeUser({ telegram_id: TELEGRAM_ID, name: 'Ali Valiyev', phone: '+998901234567' })
  readonly store: Store = makeStore({ min_order: 0, delivery_fee: 12000, address: 'Toshkent, Chilonzor' })
  /** Wave P (receipts): who sells the food, as GET /catalog?store_id= sends it (`store.seller`); null: none filled. */
  seller: StoreSeller | null = {
    legal_name: '"Lazzat Burger" MChJ',
    tin: '305123456',
    legal_address: "Toshkent sh., Chilonzor t., Bunyodkor ko'chasi 1",
    phone: '+998712001020',
    complaint_contact: '@lazzat_support',
  }
  readonly products: Product[] = [
    makeProduct({
      id: 1,
      uuid: 'a0000000-0000-4000-8000-000000000001',
      store_id: 1,
      name: 'Lavash',
      variants: [makeVariant({ id: 1, uuid: 'b0000000-0000-4000-8000-000000000001', product_id: 1, name: 'Standart', price: '25000.00', stock: 50 })],
    }),
    makeProduct({
      id: 2,
      uuid: 'a0000000-0000-4000-8000-000000000002',
      store_id: 1,
      name: 'Cola',
      variants: [makeVariant({ id: 2, uuid: 'b0000000-0000-4000-8000-000000000002', product_id: 2, name: '0.5 l', price: '8000.00', stock: 50 })],
    }),
    // A dish with a required choice (the sauce) and an optional one
    makeProduct({
      id: 3,
      uuid: 'a0000000-0000-4000-8000-000000000003',
      store_id: 1,
      name: 'Burger',
      variants: [makeVariant({ id: 3, uuid: 'b0000000-0000-4000-8000-000000000003', product_id: 3, name: 'Standart', price: '50000.00', stock: 50 })],
      modifier_groups: [SAUCE_GROUP, EXTRAS_GROUP],
    }),
    // Sold by the kilogram, in steps of 0.5 kg
    makeProduct({
      id: 4,
      uuid: 'a0000000-0000-4000-8000-000000000004',
      store_id: 1,
      name: 'Qazi',
      variants: [
        makeVariant({ id: 4, uuid: 'b0000000-0000-4000-8000-000000000004', product_id: 4, name: 'kg', price: '33333.00', unit: 'kg', quantity_step: '0.500', min_quantity: '0.500', stock: 20 }),
      ],
    }),
    // On the branch's stop-list (see stoppedVariantIds)
    makeProduct({
      id: 5,
      uuid: 'a0000000-0000-4000-8000-000000000005',
      store_id: 1,
      name: 'Osh',
      variants: [makeVariant({ id: 5, uuid: 'b0000000-0000-4000-8000-000000000005', product_id: 5, name: 'Standart', price: '35000.00', stock: 50 })],
    }),
  ]

  /** Variant ids on the branch's stop-list: GET /catalog/availability lists them, POST /orders refuses them ("tugadi"). */
  stoppedVariantIds: number[] = [5]
  /** Modifier ids on the stop-list. */
  stoppedModifierIds: number[] = []
  /** The delivery zone of the store (one zone: the branch's service area). Set zoneMinOrder to give it a minimum order. */
  zoneMinOrder = 0
  /** The promo code that POST /promo/validate takes; any other is refused. */
  promoCode: string | null = null
  /** The store prices by the kilometre (docs/ZONES.md): the quote has no zone and no time, the store says its least price. */
  distancePricing: { base_fee: number; included_km: number; per_km_fee: number; max_fee: number } | null = null
  /** false: the store has drawn no zones yet, so GET /delivery/quote answers zones_not_configured. */
  zonesConfigured = true
  /** P6-34: the times GET /stores/{store}/branches/{branch}/pickup-slots offers; null: the branch takes no orders for later. */
  pickupSlots: { min_lead_minutes: number; slot_minutes: number; slots: Array<{ at: string; time: string; business_date: string }> } | null = null

  orders: Order[] = [] // newest first, like the API lists them

  /** The staff side: the order board (GET /staff/orders), stop-list, batches, branches, staff accounts (e2e/fakeStaff.ts). */
  readonly staff = new FakeStaff({
    orders: () => this.orders,
    user: () => this.user,
    products: () => this.products,
    modifierGroups: () => [SAUCE_GROUP, EXTRAS_GROUP],
    changeStatus: (order, body) => this.changeStatus(order, body),
  })

  /** Phase 7: the courier app's side (/dispatch/*, the customer's code), off until a test switches it on (e2e/fakeCouriers.ts). */
  readonly couriers = new FakeCouriers()

  /** Phase 8 (H1-W): the partner app's alerts (/staff/alerts*), off until a test switches it on (e2e/fakePartner.ts). */
  readonly partner = new FakePartnerApp(() => this.orders)

  /** What GET /geocode/search finds: the places whose address contains the query (case-insensitive). */
  places: FakePlace[] = []
  /** What GET /geocode/reverse answers for any point; null = "no address there" (404), like the real endpoint. */
  reverseAddress: string | null = 'Bunyodkor ko\'chasi, 12-uy'
  /** The geocoding provider is down: both endpoints answer 503, as the real ones do. */
  geocoderDown = false

  /** What GET /orders/{uuid}/tracking answers: a store that does not follow its couriers. */
  tracking: Record<string, unknown> = { state: 'unavailable', courier: null, position: null, eta_minutes: null, next_poll_s: 60 }

  calls: ApiCall[] = []
  /** Wave P: the analytics batches the app posted (POST /analytics/events) and the fake took (202), oldest first. */
  analyticsBatches: Array<Record<string, unknown>> = []
  /** Events of those batches the real server would drop (off its allowlist), with why. */
  analyticsDropped: Array<{ event: unknown; problem: string }> = []
  /** Calls that matched no endpoint of the fake: a test fails when the app starts using one it does not know. */
  unhandled: string[] = []

  private validTokens = new Set<string>()
  /** Tokens of other accounts (addSession): a request carrying one is answered as that account. */
  private sessions = new Map<string, ApiUser>()
  /** Set to make POST /auth/telegram answer with this status (a 500, a 429) instead of signing in; null signs in. */
  loginFailureStatus: number | null = null
  /**
   * The server's clock (epoch ms). Like the backend (ValidateTelegramInitDataAction), POST /auth/telegram refuses with a
   * 401 initData without an auth_date or with one more than INIT_DATA_MAX_AGE_S older than this clock. Move it ahead
   * (`api.now = () => Date.now() + 11 * 60_000`) to make the launch of a page as old as that.
   */
  now: () => number = () => Date.now()
  private tokenCounter = 0
  private orderCounter = 100
  /** The Idempotency-Key of every order that was placed, oldest first. */
  readonly idempotencyKeys: Array<string | null> = []

  /** Signs in as a user of `role` (the Telegram account is the same, the account behind it differs). */
  signInAs(role: UserRole, overrides: Partial<ApiUser> = {}): ApiUser {
    const names: Record<UserRole, string> = {
      customer: 'Ali Valiyev',
      manager: 'Bobur Menejer',
      courier: 'Jasur Kuryer',
      owner: 'Olim Egasi',
    }
    const ids: Record<UserRole, number> = { customer: 1, manager: 2, courier: 3, owner: 4 }
    this.user = makeUser({
      id: ids[role],
      telegram_id: TELEGRAM_ID,
      name: names[role],
      phone: '+998901234567',
      role,
      store_id: role === 'customer' ? null : 1,
      branch_id: role === 'manager' || role === 'courier' ? 1 : null,
      ...overrides,
    })
    return this.user
  }

  /** Adds an order of the current customer (or, for staff, of this store) to the fake database. */
  addOrder(overrides: Partial<Order> = {}): Order {
    const n = ++this.orderCounter
    const order = makeOrder({
      id: n,
      uuid: uuidOf(n),
      short_code: `E${n}`,
      store_id: 1,
      user_id: this.user.role === 'customer' ? this.user.id : 99,
      status: 'new',
      payment_status: 'pending',
      payment_method: 'cash',
      order_type: 'pickup',
      type: 'pickup',
      branch_id: 1,
      items: [makeOrderItem({ id: n, order_id: n, product_name: 'Lavash', variant_name: 'Standart' })],
      created_at: new Date(Date.now() - n * 60_000).toISOString(),
      updated_at: new Date(Date.now() - n * 60_000).toISOString(),
      ...overrides,
    })
    this.orders.push(order)
    this.orders.sort((a, b) => b.created_at.localeCompare(a.created_at) || b.id - a.id)
    return order
  }

  /** A valid token of another account (say, the previous Telegram user of the device): its requests are answered as `user`. */
  addSession(token: string, user: ApiUser): void {
    this.validTokens.add(token)
    this.sessions.set(token, user)
  }

  /** Telegram accounts other than the default one: a sign-in with the initData of `user.telegram_id` is answered as `user`. */
  private accounts = new Map<string, ApiUser>()

  /** Another Telegram account that can sign in on this device (its initData names `user.telegram_id`). */
  addAccount(user: ApiUser): ApiUser {
    this.accounts.set(String(user.telegram_id), user)
    return user
  }

  /** Makes every token issued so far invalid, like an expired or pruned one. */
  expireTokens(): void {
    this.validTokens.clear()
  }

  /** The recorded calls to `method path`, oldest first. */
  callsTo(method: string, path: string | RegExp): ApiCall[] {
    return this.calls.filter((call) => call.method === method && (typeof path === 'string' ? call.path === path : path.test(call.path)))
  }

  handle(method: string, path: string, query: Record<string, string>, body: Record<string, unknown> | null, authorization: string | null, idempotencyKey: string | null = null): ApiReply {
    const call: ApiCall = { method, path, query, body, authorization, idempotencyKey, status: 0 }
    this.calls.push(call)
    const other = this.sessions.get(authorization?.replace(/^Bearer /, '') ?? '')
    const own = this.user
    if (other) this.user = other
    try {
      const result = this.route(method, path, query, body, authorization, idempotencyKey)
      call.status = result.status
      return result
    } finally {
      this.user = own
    }
  }

  /** The SMS code that proves a number in the Mini App's phone prompt; null: the server asks for no proof. */
  phoneCode: string | null = null

  /** Wave M2: what GET /realtime says. Real-time is off in these tests (no Reverb key in the build, none here). */
  realtimeStatus: Record<string, unknown> = {
    status: 'off',
    live: false,
    heartbeat_seconds: 30,
    silence_seconds: 90,
    poll_seconds: { live: 60, fallback: 15 },
    reverb: null,
  }

  /** Wave M2: what the store list and the store's menu say about taking orders now (open, not locked, reachable). */
  acceptingOrders = true

  /** Round X2: more branches of the store, beside the Chilonzor one (the store list and the store's menu carry them). */
  extraBranches: BranchSummary[] = []
  /**
   * Round X2: true = GET /stores and the feed, asked with `lat` and `lng`, hold the store only for a point within the
   * delivery radius of one of its branches, as the real lists do. false (the default): the store is listed everywhere.
   */
  listByDeliveryRadius = false
  /**
   * Round X2: how far the delivery zone reaches from the Chilonzor branch, when it is not the branch's own radius. The
   * real server routes a store with zones by its zones, whatever the radius the store lists are narrowed by.
   */
  zoneRadiusKm: number | null = null
  /** Wave X7: whether GET /area-demand offers "tell me when a store opens here". */
  areaDemandAvailable = false
  private areaDemandRequested = false

  private branches(): BranchSummary[] {
    return [BRANCH, ...this.extraBranches]
  }

  /** Whether a list narrowed to the point holds the store (always, unless listByDeliveryRadius is on). */
  private listedAt(query: Record<string, string>): boolean {
    const lat = Number(query.lat)
    const lng = Number(query.lng)
    if (!this.listByDeliveryRadius || query.lat === undefined || query.lng === undefined || !Number.isFinite(lat) || !Number.isFinite(lng)) return true
    return this.branches().some((branch) => distanceKm({ lat, lng }, { lat: Number(branch.latitude), lng: Number(branch.longitude) }) <= branch.radius_km)
  }

  private route(method: string, path: string, query: Record<string, string>, body: Record<string, unknown> | null, authorization: string | null, idempotencyKey: string | null): ApiReply {
    if (method === 'POST' && path === '/auth/telegram') return this.login(body)
    // Public: no token (GET /api/v1/realtime)
    if (method === 'GET' && path === '/realtime') return ok(this.realtimeStatus)

    const token = authorization?.replace(/^Bearer /, '') ?? ''
    if (!this.validTokens.has(token)) return fail(401, 'Unauthenticated.')

    // C1-W5: the installed app is off (no sign-in by phone to offer)
    if (method === 'GET' && path === '/app/config') return ok({ enabled: false })

    if (method === 'GET' && path === '/user') {
      return ok({ user: this.user, store: this.userStore(), sms_verification_required: this.phoneCode !== null })
    }
    if (this.phoneCode !== null && method === 'POST' && path === '/phone/send-code') return { status: 200, body: { success: true, message: '', code: null } }
    if (this.phoneCode !== null && method === 'POST' && path === '/phone/verify-code') {
      return body?.code === this.phoneCode ? { status: 200, body: { success: true, message: '' } } : fail(422, 'Kod xato yoki eskirgan.')
    }
    if (method === 'GET' && path === '/stores') return this.stores(query)
    if (method === 'GET' && path === '/catalog') return this.catalog(query)
    if (method === 'GET' && path === '/couriers') return ok([])
    // Wave X7: "tell me when a store opens here" for a pin (GET asks, POST requests, DELETE takes it back)
    if (path === '/area-demand' && (method === 'GET' || method === 'POST' || method === 'DELETE')) {
      if (method !== 'GET') this.areaDemandRequested = method === 'POST'
      return ok({ available: this.areaDemandAvailable, requested: this.areaDemandRequested })
    }
    // The profile's region / district pickers: none set up
    if (method === 'GET' && path === '/locations') return ok({ regions: [], districts: [] })
    // The customer's own complaints: none
    if (method === 'GET' && path === '/complaints') return ok([])
    // The unread badge of the home screen's bell: no notifications
    if (method === 'GET' && path === '/notifications') return ok({ items: [], unread_count: 0, pagination: { current_page: 1, last_page: 1, per_page: 20, total: 0 } })
    if (method === 'POST' && path === '/notifications/read') return ok(null)
    if (method === 'GET' && path === '/geocode/search') return this.geocodeSearch(query)
    if (method === 'GET' && path === '/geocode/reverse') return this.geocodeReverse(query)
    if (method === 'GET' && path === '/orders') return this.listOrders(query)
    // Phase 7 (K3); e2e/order-tracking.spec.ts answers it itself, with the ETag
    if (method === 'GET' && /^\/orders\/[^/]+\/tracking$/.test(path)) return ok(this.tracking)
    if (method === 'GET' && path === '/catalog/availability') return this.availabilityReply(query)
    if (method === 'GET' && path === '/delivery/quote') return this.deliveryQuote(query)
    if (method === 'GET' && /^\/stores\/[^/]+\/branches\/[^/]+\/pickup-slots$/.test(path)) {
      return ok(this.pickupSlots ? { enabled: true, ...this.pickupSlots } : { enabled: false, min_lead_minutes: 0, slot_minutes: 15, slots: [] })
    }
    if (method === 'POST' && path === '/orders') return this.placeOrder(body ?? {}, idempotencyKey)
    // The cart's total preview: priced by the code that places the order, nothing written
    if (method === 'POST' && path === '/orders/preview') return this.placeOrder(body ?? {}, null, true)
    if (method === 'POST' && path === '/promo/validate') {
      return this.promoCode !== null && body?.code === this.promoCode
        ? ok({ code: this.promoCode, type: 'percentage', amount: 10 })
        : reply(422, { success: false, message: "Bunday promo-kod yo'q." })
    }
    if (method === 'POST' && path === '/analytics/events') return this.analyticsEvents(body)

    const courierReply = this.couriers.answer(method, path, query, body, idempotencyKey, this.user)
    if (courierReply) return courierReply
    const partnerReply = this.partner.answer(method, path, query, this.user)
    if (partnerReply) return partnerReply
    const staffReply = this.staff.handle(method, path, query, body)
    if (staffReply) return staffReply

    const orderAction = /^\/orders\/([^/]+)\/(cancel|status|complete)$/.exec(path)
    if (method === 'POST' && orderAction) {
      const order = this.orders.find((o) => o.uuid === orderAction[1])
      if (!order) return fail(404, 'Buyurtma topilmadi.')
      if (orderAction[2] === 'cancel') return this.cancelByCustomer(order, body ?? {})
      if (orderAction[2] === 'status') return this.changeStatus(order, body ?? {})
      return this.couriers.refuseCode(order, this.user, body?.code) ?? this.complete(order)
    }

    this.unhandled.push(`${method} ${path}`)
    return fail(404, `E2E fake API: no endpoint for ${method} ${path}`)
  }

  // POST /auth/telegram
  private login(body: Record<string, unknown> | null): ApiReply {
    const authDate = authDateOf(body?.initData)
    if (authDate === null || this.now() / 1000 - authDate > INIT_DATA_MAX_AGE_S) return fail(401, 'Invalid Telegram authentication data.')
    if (this.loginFailureStatus !== null) return fail(this.loginFailureStatus, 'Server Error')
    const token = `token-${++this.tokenCounter}`
    this.validTokens.add(token)
    // The account of the Telegram user the initData names (the default user unless another account was added)
    const account = this.accounts.get(telegramIdOf(body?.initData))
    if (account) this.sessions.set(token, account)
    return ok({ token, user: account ?? this.user, store: this.userStore(), sms_verification_required: this.phoneCode !== null })
  }

  private userStore(): Store | null {
    return { ...this.store, branches: [] }
  }

  private storeListItem(): StoreListItem {
    const { id, uuid, name, address, logo, logo_url, banner, banner_url, description, is_open, is_premium, review_count } = this.store
    const { payment_settings, status, open_time, close_time, min_order_amount, min_order, delivery_fee, is_order_locked } = this.store
    return {
      id, uuid, name, address, logo, logo_url, banner, banner_url, description, is_open, is_premium, review_count,
      payment_settings, status, open_time, close_time, min_order_amount, min_order, delivery_fee, is_order_locked,
      branches: this.branches(),
      ...this.feeFrom(),
    }
  }

  // GET /stores: the old list (every store), or one page of it with `meta` (wave M2); for=checkout as before
  private stores(query: Record<string, string>): ApiReply {
    const item = { ...this.storeListItem(), ...(query.for === 'checkout' ? {} : { accepting_orders: this.acceptingOrders }) }
    // Wave X7: fulfilment=pickup: the store whatever its delivery radius, with the distance to its nearest branch
    if (query.fulfilment === 'pickup') {
      const point = { lat: Number(query.lat), lng: Number(query.lng) }
      if (!Number.isFinite(point.lat) || !Number.isFinite(point.lng)) return fail(422, 'The given data was invalid.', { lat: ['The lat field is required.'] })
      const nearest = this.branches()
        .map((branch) => ({ id: branch.id, km: distanceKm(point, { lat: Number(branch.latitude), lng: Number(branch.longitude) }) }))
        .sort((a, b) => a.km - b.km)[0]
      const takesPickup = this.store.payment_settings?.pickup_enabled !== false && this.acceptingOrders
      return ok(takesPickup && nearest.km <= (Number(query.radius_km) || 50) ? [{ ...item, accepting_orders: true, min_distance: nearest.km, pickup_branch_id: nearest.id }] : [])
    }
    const all = this.listedAt(query) ? [item] : []
    if (query.page === undefined && query.per_page === undefined) return ok(all)
    const page = Number(query.page) || 1
    const perPage = Number(query.per_page) || 20
    return ok(all.slice((page - 1) * perPage, page * perPage), { meta: { page, per_page: perPage, total: all.length, last_page: Math.max(1, Math.ceil(all.length / perPage)) } })
  }

  // The light card of a product (wave M2, CatalogFeed::card): the one plain variant when there is nothing to choose
  private cardOf(product: Product) {
    const variants = product.variants ?? []
    const needsOptions = variants.length > 1 || (product.modifier_groups ?? []).some((group) => group.modifiers.length > 0) || variants.some((v) => v.unit === 'kg' || v.unit === 'l') || Boolean(product.combo)
    const priced = variants.filter((v) => Number(v.price) > 0).sort((a, b) => Number(a.price) - Number(b.price))
    const variant = !needsOptions && variants.length === 1 ? variants[0] : null
    const { id, uuid, name, address, logo_url } = this.store
    return {
      id: product.id,
      uuid: product.uuid,
      store_id: product.store_id,
      category_id: product.category_id,
      name: product.name,
      description: product.description,
      image_url: product.image_url,
      image_thumb_urls: null,
      batch_tracked: Boolean(product.batch_tracked),
      price: priced[0] ? String(priced[0].price) : null,
      unit: priced[0] ? (priced[0].unit ?? 'piece') : null,
      needs_options: needsOptions,
      variant: variant ? { id: variant.id, uuid: variant.uuid, name: variant.name, price: variant.price, unit: variant.unit ?? 'piece', stock: variant.stock } : null,
      store: { id, uuid, name, address, logo_url, accepting_orders: this.acceptingOrders },
    }
  }

  // GET /catalog (the global feed, full products or view=cards) and GET /catalog?store_id=... (one store, by uuid or id)
  private catalog(query: Record<string, string>): ApiReply {
    if (!query.store_id) {
      // Narrowed to a point nobody delivers to: an empty feed
      if (!this.listedAt(query)) return ok({ categories: [], products: [], promos: [], highlight_product: null })
      if (query.view === 'cards') {
        const cards = this.products.map((product) => this.cardOf(product)).slice(0, Number(query.limit) || 20)
        return ok({ categories: [CATEGORY], products: cards, promos: [], highlight_product: null })
      }
      const products = this.products.map((product) => ({ ...product, store: this.store }))
      return ok({ categories: [CATEGORY], products, promos: [], highlight_product: null })
    }
    if (query.store_id !== this.store.uuid && query.store_id !== String(this.store.id)) return fail(404, 'Restoran topilmadi.')
    return ok({
      store: { ...this.store, branches: this.branches(), ratings: [], ...this.feeFrom(), accepting_orders: this.acceptingOrders, seller: this.seller },
      categories: [CATEGORY],
      products: this.products,
      availability: this.availabilityBranches(),
    })
  }

  // What GET /orders shows the signed-in user: a customer their own orders, staff the orders of their store
  // (a courier only the ones assigned to them).
  private visibleOrders(): Order[] {
    const { role, id } = this.user
    const own = this.orders.filter((order) => {
      if (role === 'customer') return order.user_id === id
      if (role === 'courier') return order.courier_id === id
      return order.store_id === this.user.store_id
    })
    // Staff get the customer (and courier) with the order, customers only the items
    return role === 'customer' ? own : own.map((order) => ({ ...order, user: order.user ?? this.customerOf(order) }))
  }

  private customerOf(order: Order): ApiUser {
    return makeUser({ id: order.user_id, name: 'Mijoz Test', phone: '+998909998877', role: 'customer' })
  }

  // GET /geocode/search?q=
  private geocodeSearch(query: Record<string, string>): ApiReply {
    if (this.geocoderDown) return reply(503, { success: false, message: 'Manzil qidirish xizmati hozir ishlamayapti.', data: [] })
    const q = (query.q ?? '').trim().toLowerCase()
    if (q.length < 3) return fail(422, 'The given data was invalid.', { q: ['The q field must be at least 3 characters.'] })
    return ok(this.places.filter((place) => place.address.toLowerCase().includes(q)))
  }

  // GET /geocode/reverse?lat=&lng=
  private geocodeReverse(query: Record<string, string>): ApiReply {
    if (this.geocoderDown) return reply(503, { success: false, message: 'Manzil qidirish xizmati hozir ishlamayapti.', data: [] })
    const lat = Number(query.lat)
    const lng = Number(query.lng)
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return fail(422, 'The given data was invalid.', { lat: ['The lat field is required.'] })
    if (this.reverseAddress === null) return fail(404, "Bu nuqta uchun manzil topilmadi. Manzilni qo'lda kiriting.")
    return ok({ address: this.reverseAddress, lat, lng })
  }

  // GET /orders?scope=active | history
  private listOrders(query: Record<string, string>): ApiReply {
    const visible = this.visibleOrders()
    if (query.scope === 'active') {
      return ok(visible.filter((order) => !FINISHED.includes(order.status)), { meta: { truncated: false } })
    }
    if (query.scope === 'history') {
      // The cursor is opaque to the app: here, the offset of the page
      const finished = visible.filter((order) => FINISHED.includes(order.status))
      const perPage = Number(query.per_page) || 20
      const offset = Number(query.cursor) || 0
      const end = offset + perPage
      return ok(finished.slice(offset, end), { meta: { next_cursor: end < finished.length ? String(end) : null, per_page: perPage } })
    }
    return ok(visible)
  }

  // The branch's availability, shaped like MenuAvailability::forStore
  private availabilityBranches() {
    return this.branches().map((branch) => ({
      branch_id: branch.id,
      stopped: { products: [], variants: this.stoppedVariantIds, modifiers: this.stoppedModifierIds },
      sold_out: { variants: [] },
      stop_list: [],
      batches: [],
    }))
  }

  // GET /catalog/availability?store_id=
  private availabilityReply(query: Record<string, string>): ApiReply {
    if (query.store_id !== this.store.uuid && query.store_id !== String(this.store.id)) return fail(404, 'Store not found.')
    return ok({ store_id: this.store.id, branches: this.availabilityBranches(), generated_at: new Date().toISOString() })
  }

  /** The zone covers the branch's service area; a point outside it is "outside_zone". */
  private zoneCovers(lat: number, lng: number): boolean {
    return distanceKm({ lat, lng }, { lat: Number(BRANCH.latitude), lng: Number(BRANCH.longitude) }) <= (this.zoneRadiusKm ?? BRANCH.radius_km)
  }

  private feeFrom() {
    return this.distancePricing ? { delivery_fee_from: this.distancePricing.base_fee.toFixed(2) } : {}
  }

  /** The road is taken as 1.3 of the straight line, the fee rounded to 500 so'm (DistanceFee) */
  private byDistance(lat: number, lng: number): { km: number; fee: number } | null {
    const numbers = this.distancePricing
    if (!numbers) return null
    const km = Math.round(distanceKm({ lat, lng }, { lat: Number(BRANCH.latitude), lng: Number(BRANCH.longitude) }) * 1.3 * 10) / 10
    const fee = Math.round((numbers.base_fee + numbers.per_km_fee * Math.max(0, km - numbers.included_km)) / 500) * 500
    return { km, fee: Math.min(fee, numbers.max_fee) }
  }

  // GET /delivery/quote?store=&lat=&lng=&subtotal= (docs/ZONES.md)
  private deliveryQuote(query: Record<string, string>): ApiReply {
    if (query.store !== this.store.uuid && query.store !== String(this.store.id)) return fail(404, "Restoran topilmadi.")
    const lat = Number(query.lat)
    const lng = Number(query.lng)
    if (!Number.isFinite(lat) || !Number.isFinite(lng)) return fail(422, 'The given data was invalid.', { lat: ['The lat field is required.'] })
    if (!this.zonesConfigured) return reply(422, { success: false, message: "Bu restoran uchun yetkazib berish hududlari hali sozlanmagan.", data: { reason: 'zones_not_configured' } })
    if (!this.zoneCovers(lat, lng)) return reply(422, { success: false, message: 'Manzil yetkazib berish hududidan tashqarida.', data: { reason: 'outside_zone' } })

    const subtotal = query.subtotal === undefined ? null : Number(query.subtotal)
    const byDistance = this.byDistance(lat, lng)
    const fee = byDistance?.fee ?? this.store.delivery_fee
    return ok({
      zone: byDistance ? null : { id: 7, name: 'Markaz', delivery_price: fee.toFixed(2), min_order_amount: this.zoneMinOrder.toFixed(2), free_delivery_from: null, eta_minutes: 40 },
      branch: { id: BRANCH.id, name: BRANCH.name, distance_km: 1.2 },
      delivery_price: fee.toFixed(2),
      min_order_amount: this.zoneMinOrder.toFixed(2),
      free_delivery_applies: false,
      meets_min_order: subtotal === null ? null : subtotal >= this.zoneMinOrder,
      eta: byDistance ? null : { minutes: 40 },
      ...(byDistance ? { pricing: 'distance', distance_km: byDistance.km } : {}),
    })
  }

  // Wave P: POST /analytics/events as the real endpoint takes it (EventController, EventIngestor): a malformed envelope
  // (no or a nil session_id, no platform, an unknown top-level field, a start_param that is not a string of at most 512,
  // not 1-50 events) is 422; an event off the allowlist (AnalyticsEvent::spec: an unknown name or key, a missing required
  // id or prop, a wrong type) is dropped and counted in `dropped`, kept in analyticsDropped for the spec to see.
  private analyticsEvents(body: Record<string, unknown> | null): ApiReply {
    const events = body?.events
    if (
      !body ||
      Object.keys(body).some((key) => !ANALYTICS_ENVELOPE_KEYS.includes(key)) ||
      typeof body.session_id !== 'string' ||
      !UUID_RE.test(body.session_id) ||
      body.session_id === NIL_UUID ||
      body.platform === undefined ||
      body.platform === null ||
      (body.start_param !== undefined && body.start_param !== null && (typeof body.start_param !== 'string' || body.start_param.length > 512)) ||
      !Array.isArray(events) ||
      events.length < 1 ||
      events.length > 50
    ) {
      return reply(422, { success: false, message: 'The given data was invalid.', data: { reason: 'validation' } })
    }
    let accepted = 0
    for (const event of events as unknown[]) {
      const problem = analyticsEventProblem(event)
      if (problem) this.analyticsDropped.push({ event, problem })
      else accepted++
    }
    this.analyticsBatches.push(body)
    return reply(202, { success: true, message: '', data: { accepted, dropped: events.length - accepted } })
  }

  // POST /orders, and with `preview` POST /orders/preview: the same checks and prices up to the total, then nothing is
  // placed (a cart below the zone's minimum is still priced, with meets_min_order false)
  private placeOrder(body: Record<string, unknown>, idempotencyKey: string | null, preview = false): ApiReply {
    type Line = { variant_id: string; quantity: number; modifiers?: Array<{ id: string; quantity?: number } | string>; combo?: Array<{ option_id: string; quantity?: number }> }
    const lines = Array.isArray(body.items) ? (body.items as Line[]) : []
    const items: Order['items'] = []

    for (const [index, line] of lines.entries()) {
      const variant = this.products.flatMap((product) => product.variants).find((v) => v.uuid === line.variant_id)
      const product = this.products.find((p) => p.id === variant?.product_id)
      if (!variant || !product) return fail(400, 'Product variant not found or unavailable.')
      const name = `${product.name}${variant.name ? ` (${variant.name})` : ''}`

      if (this.stoppedVariantIds.includes(variant.id)) {
        return fail(422, 'The given data was invalid.', { items: [`Uzr, '${name}' bu filialda hozir sotilmaydi (tugadi). Savatdan olib tashlang.`] })
      }

      // Pieces are whole; a weighed item moves in its step and is at least its minimum
      const measured = variant.unit === 'kg' || variant.unit === 'l'
      const step = Number(variant.quantity_step ?? 0.1)
      if (!measured && !Number.isInteger(line.quantity)) {
        return fail(422, 'The given data was invalid.', { [`items.${index}.quantity`]: [`'${name}' dona bilan sotiladi: miqdor butun son bo'lishi kerak.`] })
      }
      if (measured && (line.quantity < Number(variant.min_quantity ?? step) || Math.abs(Math.round(line.quantity / step) * step - line.quantity) > 1e-9)) {
        return fail(422, 'The given data was invalid.', { [`items.${index}.quantity`]: [`'${name}' miqdori ${step} kg qadam bilan bo'lishi kerak.`] })
      }

      // The modifiers: belonging, stop-list, and the group rules (the backend's OrderLineBuilder)
      const chosen = (line.modifiers ?? []).map((choice) => (typeof choice === 'string' ? { id: choice, quantity: 1 } : { id: choice.id, quantity: choice.quantity ?? 1 }))
      const groups = product.modifier_groups ?? []
      const snapshot: NonNullable<Order['items']>[number]['modifiers'] = []
      let modifiersTotal = 0
      for (const choice of chosen) {
        const group = groups.find((g) => g.modifiers.some((m) => m.uuid === choice.id))
        const modifier = group?.modifiers.find((m) => m.uuid === choice.id)
        if (!group || !modifier) return fail(422, 'The given data was invalid.', { [`items.${index}.modifiers`]: [`Tanlangan qo'shimcha '${name}' taomiga tegishli emas yoki hozir sotilmaydi. Savatdan olib tashlang.`] })
        if (this.stoppedModifierIds.includes(modifier.id)) {
          return fail(422, 'The given data was invalid.', { [`items.${index}.modifiers`]: [`Uzr, '${modifier.name}' bu filialda hozir sotilmaydi. Boshqasini tanlang.`] })
        }
        modifiersTotal += Number(modifier.price_delta) * choice.quantity
        snapshot?.push({ id: modifier.id, uuid: modifier.uuid, group_id: group.id, group_name: group.name, name: modifier.name, price_delta: modifier.price_delta, quantity: choice.quantity, total: (Number(modifier.price_delta) * choice.quantity).toFixed(2) })
      }
      for (const group of groups) {
        const count = chosen.filter((choice) => group.modifiers.some((m) => m.uuid === choice.id)).reduce((sum, choice) => sum + choice.quantity, 0)
        const min = group.is_required ? Math.max(1, group.min_select) : group.min_select
        if (count < min) return fail(422, 'The given data was invalid.', { [`items.${index}.modifiers`]: [`'${name}': '${group.name}' tanlovi majburiy.`] })
        if (group.max_select !== null && count > group.max_select) {
          return fail(422, 'The given data was invalid.', { [`items.${index}.modifiers`]: [`'${name}': '${group.name}' guruhidan ko'pi bilan ${group.max_select} ta tanlash mumkin.`] })
        }
      }

      // P6-31: a combo's picks (the backend's Combos::resolve): the options belong to the product, each slot within its
      // limits, a slot left alone takes its default; the deltas join the price like a modifier
      const comboParts: NonNullable<Order['items']>[number]['combo_parts'] = []
      if (product.combo) {
        const picks = (line.combo ?? []).map((pick) => ({ id: pick.option_id, quantity: pick.quantity ?? 1 }))
        for (const slot of product.combo.slots) {
          let chosenHere = picks.flatMap((pick) => (slot.options.some((option) => option.uuid === pick.id) ? Array(pick.quantity).fill(pick.id) : []))
          if (chosenHere.length === 0 && slot.min_picks > 0) chosenHere = slot.options.filter((option) => option.is_default).map((option) => option.uuid)
          if (chosenHere.length < slot.min_picks) return reply(422, { success: false, message: `'${slot.name}' tanlanmagan.`, data: { reason: 'combo_slot_required' } })
          if (chosenHere.length > Math.max(1, slot.max_picks)) return reply(422, { success: false, message: `'${slot.name}' dan ko'p tanlandi.`, data: { reason: 'combo_slot_limit' } })
          for (const uuid of chosenHere) {
            const option = slot.options.find((candidate) => candidate.uuid === uuid)!
            modifiersTotal += Number(option.price_delta)
            comboParts.push({ slot_name: slot.name, name: option.name, variant_name: option.variant_name, quantity: option.quantity, label: option.receipt_label })
          }
        }
        if (picks.some((pick) => !product.combo!.slots.some((slot) => slot.options.some((option) => option.uuid === pick.id)))) {
          return reply(422, { success: false, message: 'Kombo tanlovi noto\'g\'ri.', data: { reason: 'combo_option_invalid' } })
        }
      }

      // price × quantity + modifiers × (pieces ? quantity : 1), rounded once, half up, to whole so'm (docs/MENU.md)
      const exact = Number(variant.price) * line.quantity + modifiersTotal * (measured ? 1 : line.quantity)
      const total = Math.floor(exact + 0.5)
      items.push(makeOrderItem({
        id: index + 1,
        product_variant_id: variant.id,
        product_name: product.name,
        variant_name: variant.name,
        quantity: line.quantity,
        unit: variant.unit ?? 'piece',
        unit_price: variant.price,
        modifiers: snapshot,
        ...(comboParts.length > 0 ? { combo_parts: comboParts } : {}),
        modifiers_total: modifiersTotal.toFixed(2),
        total_price: total.toFixed(2),
      }))
    }
    if (items.length === 0) return fail(422, 'The given data was invalid.', { items: ['Savat bo\'sh.'] })

    const isDelivery = body.type === 'delivery'
    // A pickup names one of the store's branches (CreateOrderAction); how far the customer lives is not asked
    if (!isDelivery && !this.branches().some((branch) => branch.id === body.branch_id)) {
      return fail(400, 'Tanlangan filial ushbu restoranga tegishli emas yoki hozir ishlamayapti.')
    }
    // A delivery order is priced by the zone that covers the point, and refused (422 data.reason) when none does
    if (isDelivery && typeof body.latitude === 'number' && typeof body.longitude === 'number') {
      if (!this.zoneCovers(body.latitude, body.longitude)) {
        // A store without zones keeps the old radius rule (a 400 with the message)
        if (!this.zonesConfigured) return fail(400, 'Uzr, siz kiritgan manzil ushbu restoranning yetkazib berish hududidan tashqarida joylashgan.')
        return reply(422, { success: false, message: 'Manzil yetkazib berish hududidan tashqarida.', data: { reason: 'outside_zone' } })
      }
    }
    const subtotal = items.reduce((sum, item) => sum + Number(item.total_price), 0)
    const belowMinimum = isDelivery && this.zonesConfigured && subtotal < this.zoneMinOrder
    if (belowMinimum && !preview) {
      return reply(422, { success: false, message: `Bu hududda eng kam buyurtma summasi: ${this.zoneMinOrder.toLocaleString('en-US').replaceAll(',', ' ')} so'm.`, data: { reason: 'below_minimum_order', min_order_amount: this.zoneMinOrder.toFixed(2), subtotal: subtotal.toFixed(2) } })
    }
    const byDistance = typeof body.latitude === 'number' && typeof body.longitude === 'number' ? this.byDistance(body.latitude, body.longitude) : null
    const deliveryPrice = isDelivery ? (byDistance?.fee ?? this.store.delivery_fee) : 0
    const total = (subtotal + deliveryPrice).toFixed(2)
    if (preview) {
      return ok({
        subtotal: subtotal.toFixed(2),
        discount: '0.00',
        delivery_price: deliveryPrice.toFixed(2),
        packaging_amount: '0.00',
        packaging_lines: [],
        total,
        branch_id: typeof body.branch_id === 'number' ? body.branch_id : BRANCH.id,
        min_order_amount: (isDelivery && this.zonesConfigured ? this.zoneMinOrder : 0).toFixed(2),
        meets_min_order: !belowMinimum,
      })
    }
    // The total the customer confirmed must be the one the order is placed at
    if (body.expected_total !== undefined && body.expected_total !== null && Number(body.expected_total) !== Number(total)) {
      return reply(422, { success: false, message: "Buyurtma summasi o'zgardi.", code: 'total_changed', data: { reason: 'total_changed', total } })
    }
    const address = typeof body.address === 'string' ? body.address : null
    this.idempotencyKeys.push(idempotencyKey)
    const order = this.addOrder({
      user_id: this.user.id,
      status: 'new',
      payment_status: 'pending',
      payment_method: body.payment_method === 'cash' ? 'cash' : 'click',
      order_type: isDelivery ? 'delivery' : 'pickup',
      type: isDelivery ? 'delivery' : 'pickup',
      branch_id: typeof body.branch_id === 'number' ? body.branch_id : null,
      subtotal: subtotal.toFixed(2),
      delivery_price: deliveryPrice.toFixed(2),
      total_price: total,
      address,
      shipping_address: isDelivery ? { address, latitude: Number(body.latitude), longitude: Number(body.longitude) } : null,
      notes: typeof body.notes === 'string' ? body.notes : null,
      pickup_at: typeof body.pickup_at === 'string' ? body.pickup_at : null,
      items,
      // Wave P (receipts): the seller as it was when the order was placed; no receipt yet
      seller: this.seller,
      receipts: [],
      created_at: new Date().toISOString(), // the newest of all
    })
    return reply(201, { success: true, message: 'Order created successfully.', data: { order_uuid: order.uuid, order_number: order.short_code, status: order.status, payment_url: null } })
  }

  private touch(order: Order, status: OrderStatus, patch: Partial<Order> = {}): void {
    Object.assign(order, patch, { status, updated_at: new Date().toISOString() })
  }

  // POST /orders/{uuid}/cancel: the customer's own order, only while new and unpaid, or when the order says so (can_cancel)
  private cancelByCustomer(order: Order, body: Record<string, unknown>): ApiReply {
    if (order.user_id !== this.user.id) return fail(403, 'Faqat o\'zingizning buyurtmangizni bekor qila olasiz.')
    if (body.reason !== undefined && body.reason !== 'customer_request') {
      return fail(422, 'The given data was invalid.', { reason: ['Bekor qilish sababi noto\'g\'ri.'] })
    }
    if (!(order.can_cancel ?? (order.status === 'new' && order.payment_status !== 'paid' && order.payment_status !== 'refunded'))) {
      return fail(422, 'Buyurtmani endi bekor qilib bo\'lmaydi.')
    }
    this.touch(order, 'canceled', { ...(order.can_cancel === undefined ? {} : { can_cancel: false }), cancel_reason: 'customer_request', cancel_note: typeof body.note === 'string' ? body.note : null })
    return ok(order)
  }

  // POST /orders/{uuid}/status: staff move the order along, or cancel / reject it with a reason
  private changeStatus(order: Order, body: Record<string, unknown>): ApiReply {
    const next = body.status as OrderStatus
    // CourierDeliveryTracker::refuseUnconfirmed: this route takes no code, and the order's own courier needs one
    if (next === 'delivered' && this.couriers.refuseCode(order, this.user, undefined)) {
      return { status: 409, body: { success: false, message: "Kodni ilova yoki Mini App'da kiriting.", data: { reason: 'confirmation_required' } } }
    }
    // With the courier app an order can be cancelled after the hand-over too
    const withCourier = this.couriers.on && next === 'canceled' && ['courier_assigned', 'on_the_way'].includes(order.status)
    if (!withCourier && !NEXT_STATUSES[order.status]?.includes(next)) {
      return fail(422, `Buyurtmani "${order.status}" holatidan "${String(next)}" holatiga o'tkazib bo'lmaydi.`)
    }
    if (next === 'canceled' || next === 'rejected') {
      const reason = body.reason as CancelReason | undefined
      if (!reason || !STAFF_REASONS.includes(reason)) {
        return fail(422, 'The given data was invalid.', { reason: ['Bekor qilish sababini tanlang.'] })
      }
      if (reason === 'no_show' && !(order.order_type === 'pickup' && NO_SHOW_STATUSES.includes(order.status))) {
        return fail(422, 'The given data was invalid.', { reason: ['Bu sabab faqat olib ketiladigan buyurtma uchun.'] })
      }
      this.touch(order, next, { cancel_reason: reason, cancel_note: typeof body.note === 'string' ? body.note : null })
    } else {
      // K2: 409 `cash_limit` until the courier has paid in
      const refused = next === 'on_the_way' || next === 'delivered' ? this.couriers.movedByOrder(order.uuid, next) : null
      if (refused) return refused
      this.touch(order, next)
    }
    return ok(order)
  }

  // POST /orders/{uuid}/complete: the courier hands the order over
  private complete(order: Order): ApiReply {
    if (order.status !== 'on_the_way' && order.status !== 'delivery') return fail(422, 'Buyurtma yo\'lda emas.')
    this.couriers.movedByOrder(order.uuid, 'delivered')
    this.touch(order, 'delivered', { payment_status: 'paid' })
    return ok(order)
  }
}
