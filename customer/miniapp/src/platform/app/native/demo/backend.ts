// The backend of the sample build: the e2e tests' FakeApi (e2e/fakeApi.ts: the same prices, checks and answers as the
// Mini App's browser tests rely on), one per sample store, with what a walk through the app needs around it: several
// stores in one list, orders that move along by themselves, and memory between two openings of the app. It works in Uzbek;
// its answers are in the person's language (words.ts).
import { FakeApi, TELEGRAM_ID } from '../../../../../e2e/fakeApi';
import { makeOrderItem, makeUser } from '../../../../test/factories';
import { formatOrderCode } from '../../../../lib/format';
import type { ApiUser, Complaint, NewComplaint, Order, OrderStatus, StoreCatalog } from '../../../../types';
import { useLanguageStore, type Language } from '../../../../store/languageStore';
import { BANNERS, CATEGORIES, STORES, type SampleStore } from './catalog';
import { answerIn, sampleWords } from './words';

export const DEMO_TOKEN = 'namuna-token';
export const DEMO_IDENTITY = TELEGRAM_ID;
export const STATE_KEY = 'rizqim-namuna';

interface Reply {
  status: number;
  body: unknown;
}

interface Kept {
  orders: Order[];
  complaints: Complaint[];
  name: string;
  phone: string;
  counter: number;
  // Notifications up to this moment were seen
  readUntil: string;
}

const PHONE = '+998901234567';

const PLACES = [
  { address: "Toshkent, Chilonzor, Bunyodkor ko'chasi", lat: 41.2856, lng: 69.2034 },
  { address: 'Toshkent, Amir Temur xiyoboni', lat: 41.3111, lng: 69.2797 },
  { address: "Samarqand, Registon ko'chasi", lat: 39.6547, lng: 66.9758 },
];

// When an order gets to each step, in seconds after it was placed
const DELIVERY_STEPS: Array<[number, OrderStatus]> = [[20, 'accepted'], [60, 'preparing'], [150, 'ready'], [180, 'on_the_way'], [300, 'delivered']];
const PICKUP_STEPS: Array<[number, OrderStatus]> = [[20, 'accepted'], [60, 'preparing'], [150, 'ready'], [420, 'delivered']];
const FINISHED: readonly OrderStatus[] = ['delivered', 'canceled', 'rejected', 'refunded'];

const NEWS: Partial<Record<OrderStatus, string>> = {
  accepted: "Restoran buyurtmangizni qabul qildi",
  preparing: 'Buyurtmangiz tayyorlanmoqda',
  ready: 'Buyurtmangiz tayyor',
  on_the_way: "Kuryer yo'lga chiqdi",
  delivered: 'Buyurtma yetkazildi. Yoqimli ishtaha!',
  canceled: 'Buyurtma bekor qilindi',
};

const ok = (data: unknown, extra: Record<string, unknown> = {}): Reply => ({ status: 200, body: { success: true, message: '', data, ...extra } });
const refuse = (status: number, message: string): Reply => ({ status, body: { success: false, message } });
const dataOf = <T>(reply: Reply): T => (reply.body as { data: T }).data;
const withData = (reply: Reply, data: unknown): Reply => ({ status: reply.status, body: { ...(reply.body as object), data } });

export class DemoApi {
  private readonly shops: Array<{ sample: SampleStore; api: FakeApi }>;
  // Every order of the sample person, whichever store: what the order list and the cancel button work with
  private readonly desk: FakeApi;
  private readonly user: ApiUser;
  private readonly storage: Storage | null;
  private readonly now: () => number;
  private readonly language: () => Language;
  private kept: Kept;

  constructor(storage: Storage | null, now: () => number = () => Date.now(), language: () => Language = () => useLanguageStore.getState().language) {
    this.storage = storage;
    this.now = now;
    this.language = language;
    this.kept = this.restore();
    this.user = makeUser({ telegram_id: DEMO_IDENTITY, telegram_username: null, name: this.kept.name, phone: this.kept.phone, store_id: null, balance: '15000.00' });
    this.shops = STORES.map((sample) => ({ sample, api: this.shop(sample) }));
    this.desk = this.fake();
    this.desk.orders = this.kept.orders;
  }

  account(): ApiUser {
    return answerIn(this.language(), this.user);
  }

  handle(method: string, path: string, query: Record<string, string>, body: Record<string, unknown> | null, authorization: string | null, idempotencyKey: string | null = null): Reply {
    this.moveOrders();
    const reply = this.route(method, path, query, body, authorization, idempotencyKey);
    if (method !== 'GET') this.save();
    return { status: reply.status, body: answerIn(this.language(), reply.body) };
  }

  private route(method: string, path: string, query: Record<string, string>, body: Record<string, unknown> | null, authorization: string | null, key: string | null): Reply {
    const at = `${method} ${path}`;
    if (at === 'GET /app/config') return ok({ enabled: true, release: { state: 'ok', min_version: '0.0.0', latest: '0.0.0', url: '' }, links: {} });
    if (at === 'GET /user') return ok({ user: this.account(), store: null, sms_verification_required: false });
    if (at === 'POST /user/profile') return this.saveProfile(body ?? {});
    if (at === 'GET /stores') return this.stores(query);
    if (at === 'GET /notifications') return this.notifications();
    if (at === 'POST /notifications/read') {
      this.kept.readUntil = new Date(this.now()).toISOString();
      return ok(null);
    }
    if (at === 'GET /geocode/search') return this.places(query.q ?? '');
    if (at === 'POST /promo/validate') return refuse(422, "Namunada promokodlar yo'q.");
    if (at === 'GET /complaints') return ok(this.kept.complaints);
    if (at === 'POST /complaints') return this.complain(body as unknown as NewComplaint);
    if (method === 'POST' && /^\/stores\/[^/]+\/rate$/.test(path)) return ok(null);
    if (at === 'GET /catalog' && !query.store_id) return this.feed(query, authorization);

    const named = query.store_id ?? query.store ?? body?.store_id ?? /^\/stores\/([^/]+)\//.exec(path)?.[1];
    if (named !== undefined) {
      const shop = this.shops.find(({ sample }) => String(sample.store.id) === String(named) || sample.store.uuid === named);
      if (!shop) return refuse(404, "Restoran topilmadi.");
      const reply = shop.api.handle(method, path, query, body, authorization, key);
      if (reply.status >= 400) return reply;
      if (at === 'GET /catalog') return this.menu(shop.sample, reply);
      if (at === 'POST /orders') return this.placed(shop, reply);
      return reply;
    }
    return this.desk.handle(method, path, query, body, authorization, key);
  }

  private fake(): FakeApi {
    const api = new FakeApi();
    api.user = this.user;
    api.addSession(DEMO_TOKEN, this.user);
    api.reverseAddress = "Namuna ko'chasi, 5-uy";
    return api;
  }

  // Found by its name in any of the three languages
  private places(words: string): Reply {
    const q = words.trim().toLowerCase();
    const known = (address: string) => sampleWords().find(([uz]) => uz === address) ?? [address];
    return ok(q.length < 2 ? [] : PLACES.filter(({ address }) => known(address).some((name) => name.toLowerCase().includes(q))));
  }

  private shop(sample: SampleStore): FakeApi {
    const api = this.fake();
    Object.assign(api.store, {
      slug: `namuna-${sample.store.id}`,
      payment_settings: { cash: true, click: false, payme: false, uzum: false, paynet: false, delivery_enabled: true, pickup_enabled: true, delivery_fee: sample.store.delivery_fee },
      ...sample.store,
    });
    api.products.splice(0, api.products.length, ...sample.products);
    api.stoppedVariantIds = [];
    // The whole country: a tester in any city can order
    api.zoneRadiusKm = 20_000;
    api.zoneMinOrder = sample.store.min_order ?? 0;
    api.seller = { legal_name: `"${sample.store.name}" (namuna)`, tin: '000000000', legal_address: sample.branch.address, phone: PHONE, complaint_contact: null };
    return api;
  }

  // The one branch of the FakeApi's store, under this store's own name
  private branchesOf<T extends { branches?: unknown }>(sample: SampleStore, store: T): T {
    const branches = (store.branches as Array<Record<string, unknown>> | undefined)?.map((branch) => ({ ...branch, store_id: sample.store.id, ...sample.branch }));
    return { ...store, branches };
  }

  private stores(query: Record<string, string>): Reply {
    const { page, per_page: size, ...rest } = query;
    const list = this.shops.flatMap(({ sample, api }) =>
      dataOf<Array<{ branches?: unknown }>>(api.handle('GET', '/stores', rest, null, `Bearer ${DEMO_TOKEN}`)).map((store) => ({
        ...this.branchesOf(sample, store),
        rating: sample.store.rating,
      })),
    );
    if (page === undefined && size === undefined) return ok(list);
    const number = Number(page) || 1;
    const perPage = Number(size) || 20;
    return ok(list.slice((number - 1) * perPage, number * perPage), { meta: { page: number, per_page: perPage, total: list.length, last_page: Math.max(1, Math.ceil(list.length / perPage)) } });
  }

  private feed(query: Record<string, string>, authorization: string | null): Reply {
    const menus = this.shops.map(({ api }) => dataOf<{ products: Array<{ category_id: number }> }>(api.handle('GET', '/catalog', { view: 'cards', limit: '100' }, null, authorization)).products);
    // A dish of each store in turn, so that the first screen shows them all
    const longest = Math.max(...menus.map((cards) => cards.length));
    const mixed = Array.from({ length: longest }, (_, row) => menus.flatMap((cards) => cards.slice(row, row + 1))).flat();
    const products = query.category_id ? mixed.filter((card) => String(card.category_id) === query.category_id) : mixed;
    return ok({ categories: CATEGORIES, products, promos: query.category_id ? [] : BANNERS, highlight_product: query.category_id ? null : mixed[0] });
  }

  private menu(sample: SampleStore, reply: Reply): Reply {
    const data = dataOf<StoreCatalog>(reply);
    const used = new Set(data.products.map((product) => product.category_id));
    return withData(reply, { ...data, store: this.branchesOf(sample, data.store), categories: CATEGORIES.filter((category) => used.has(category.id)) });
  }

  // The order moves from the store's own list to the person's, under an id no other store has given
  private placed(shop: { sample: SampleStore; api: FakeApi }, reply: Reply): Reply {
    const order = shop.api.orders[0];
    shop.api.orders = [];
    const number = ++this.kept.counter;
    const at = new Date(this.now()).toISOString();
    Object.assign(order, {
      id: number,
      uuid: `0a000000-0000-4000-8000-${String(number).padStart(12, '0')}`,
      short_code: `N${number}`,
      store_id: shop.sample.store.id,
      created_at: at,
      updated_at: at,
      items: order.items?.map((item, index) => ({ ...item, id: number * 100 + index, order_id: number })),
    });
    this.desk.orders.unshift(order);
    return withData(reply, { ...dataOf<object>(reply), order_uuid: order.uuid, order_number: order.short_code });
  }

  private moveOrders(): void {
    for (const order of this.desk.orders) {
      if (FINISHED.includes(order.status)) continue;
      const placed = Date.parse(order.created_at);
      const steps = order.order_type === 'pickup' ? PICKUP_STEPS : DELIVERY_STEPS;
      const step = steps.filter(([after]) => this.now() - placed >= after * 1000).at(-1);
      if (!step || step[1] === order.status) continue;
      order.status = step[1];
      order.updated_at = new Date(placed + step[0] * 1000).toISOString();
      if (step[1] === 'delivered') order.payment_status = 'paid';
    }
  }

  private notifications(): Reply {
    const items = this.desk.orders
      .filter((order) => NEWS[order.status])
      .slice(0, 20)
      .map((order) => {
        const read = order.updated_at <= this.kept.readUntil;
        return { id: order.id, title: `Buyurtma ${formatOrderCode(order)}`, message: order.status === 'delivered' && order.order_type === 'pickup' ? 'Buyurtma topshirildi. Yoqimli ishtaha!' : NEWS[order.status], type: `telegram_customer_${order.status}`, status: 'sent', is_read: read, read_at: read ? this.kept.readUntil : null, sent_at: order.updated_at };
      });
    return ok({ items, unread_count: items.filter((item) => !item.is_read).length, pagination: { current_page: 1, last_page: 1, per_page: 20, total: items.length } });
  }

  private saveProfile(body: Record<string, unknown>): Reply {
    if (typeof body.name === 'string' && body.name.trim()) this.kept.name = this.user.name = body.name.trim();
    if (typeof body.phone === 'string' && body.phone.trim()) this.kept.phone = this.user.phone = body.phone.trim();
    return ok({ user: this.account() });
  }

  private complain(body: NewComplaint): Reply {
    const at = new Date(this.now()).toISOString();
    const complaint: Complaint = {
      id: this.kept.complaints.length + 1,
      uuid: `0c000000-0000-4000-8000-${String(this.kept.complaints.length + 1).padStart(12, '0')}`,
      order_id: Number(body.order_id),
      user_id: this.user.id,
      type: body.type,
      description: body.description,
      status: 'pending',
      reply: null,
      resolution_comment: null,
      resolved_by: null,
      created_at: at,
      updated_at: at,
      order: this.desk.orders.find((order) => order.id === Number(body.order_id)) ?? null,
    };
    this.kept.complaints.unshift(complaint);
    return ok(complaint);
  }

  // A first opening: one delivered order from yesterday, so that the history has something in it
  private fresh(): Kept {
    const yesterday = new Date(this.now() - 26 * 3600_000).toISOString();
    const past = new FakeApi().addOrder({
      id: 1,
      uuid: '0a000000-0000-4000-8000-000000000001',
      short_code: 'N1',
      store_id: 1,
      user_id: 1,
      status: 'delivered',
      payment_status: 'paid',
      order_type: 'delivery',
      type: 'delivery',
      subtotal: '60000.00',
      delivery_price: '12000.00',
      total_price: '72000.00',
      address: "Namuna ko'chasi, 5-uy",
      items: [
        makeOrderItem({ id: 11, order_id: 1, product_variant_id: 1011, product_name: "To'y oshi", variant_name: 'Porsiya', unit_price: '38000.00', total_price: '38000.00' }),
        makeOrderItem({ id: 12, order_id: 1, product_variant_id: 1030, product_name: "Go'shtli somsa", variant_name: 'Standart', quantity: 2, unit_price: '11000.00', total_price: '22000.00' }),
      ],
      created_at: yesterday,
      updated_at: yesterday,
    });
    return { orders: [past], complaints: [], name: 'Namuna Mijoz', phone: PHONE, counter: 1, readUntil: yesterday };
  }

  private restore(): Kept {
    const start = this.fresh();
    try {
      const kept = JSON.parse(this.storage?.getItem(STATE_KEY) ?? 'null') as Kept | null;
      return kept && Array.isArray(kept.orders) && Array.isArray(kept.complaints) ? { ...start, ...kept } : start;
    } catch {
      return start;
    }
  }

  private save(): void {
    this.kept.orders = this.desk.orders;
    try {
      this.storage?.setItem(STATE_KEY, JSON.stringify(this.kept));
    } catch {
      // No room: the sample lives until the app is closed
    }
  }
}
