import { createJSONStorage } from 'zustand/middleware';
import { afterAll, afterEach, beforeAll, describe, expect, it, vi } from 'vitest';
import { failedRequest } from '../test/httpErrors';
import { OrderKeys, type Claim, type Reply } from '../test/orderKeys';
import type { PlacedOrder, SendResult } from './checkoutAttempt';

// One person, one or more windows with the same cart, a network that loses, delays and doubles, and the server's own
// rules (test/orderKeys.ts), in random order. Whatever happens:
//   - there is never an order the person did not ask for: at most one that they have not been told of yet, and one more
//     for each time they chose to order anew knowingly;
//   - an order they are told of exists, and the cart is emptied only by the order of what was in it;
//   - once the network works, a few presses end with an order.
// The window here does with the answers what pages/Cart.tsx does. A failure names its seed: run that one alone.

// The windows load their modules anew each time: the person's storage without Telegram's SDK
vi.mock('./userStorage', () => ({ userPersistStorage: () => createJSONStorage(() => localStorage) }));

const SEEDS = 300;
const STEPS = 28;

// mulberry32: the same seed plays the same story
function dice(seed: number) {
  let a = seed;
  const next = () => {
    a = (a + 0x6d2b79f5) | 0;
    let t = Math.imul(a ^ (a >>> 15), 1 | a);
    t = (t + Math.imul(t ^ (t >>> 7), 61 | t)) ^ t;
    return ((t ^ (t >>> 14)) >>> 0) / 4294967296;
  };
  return { chance: (p: number) => next() < p, upTo: (n: number) => Math.floor(next() * n), of: <T,>(list: readonly T[]): T => list[Math.floor(next() * list.length)] };
}

const sleep = (ms: number) => new Promise<void>((resolve) => setTimeout(resolve, ms));

/** The modules of one window, with a memory of their own. Loading them is slow: they are used again in the next story. */
interface Modules {
  attempt: typeof import('./checkoutAttempt');
  cart: typeof import('../store/cartStore')['useCartStore'];
  /** Whose they are now */
  window: Window | null;
  world: World | null;
}
const loaded: Modules[] = [];

async function load(): Promise<Modules> {
  const modules = { window: null, world: null } as unknown as Modules;
  vi.resetModules();
  vi.doMock('../store/authStore', () => ({
    useAuthStore: {
      getState: () => {
        if (modules.world) modules.world.caller = modules.window; // read right before the lock is asked for: whose request it is
        return { user: { id: 1 } };
      },
    },
  }));
  vi.doMock('../services/api', () => ({ default: { get: (url: string) => modules.world?.lookup(modules.window as Window, url.split('/').pop() as string) } }));
  modules.cart = (await import('../store/cartStore')).useCartStore;
  modules.attempt = await import('./checkoutAttempt');
  loaded.push(modules);
  return modules;
}

interface Window extends Pick<Modules, 'attempt' | 'cart'> {
  id: number;
  alive: boolean;
  /** What waits for ever in a window that is closed (ended when the story is over) */
  waiting: Array<(reason: unknown) => void>;
  address: string;
  /** The Cart page: a press at work, and an order on the screen */
  ordering: boolean;
  looking: boolean;
  mayLeave: boolean;
}

interface Order {
  uuid: string;
  items: string;
  status: string;
}

const OVER = ['delivered', 'canceled'];

class World {
  readonly random: ReturnType<typeof dice>;
  readonly log: string[] = [];
  readonly orders: Order[] = [];
  readonly told = new Set<string>();
  knowingly = 0;
  windows: Window[] = [];
  calm = false;
  private keys = new OrderKeys();
  private lock: { window: Window | null } | null = null;
  caller: Window | null = null;
  private over = false;
  private closed: Window[] = [];
  private seenWindows = 0;
  private quantity = 1;
  /** Some servers do not have the lookup (yet): nobody ever says "not placed" */
  readonly hasLookup: boolean;

  constructor(seed: number) {
    this.random = dice(seed);
    this.hasLookup = !this.random.chance(0.15);
    // A third of the browsers has no Web Locks, some have ones that do not work
    const kind = this.random.of(['locks', 'locks', 'locks', 'none', 'broken'] as const);
    const request = async (_name: string, _options: unknown, run: (lock: object | null) => Promise<unknown>) => {
      const window = this.caller;
      if (kind === 'broken') throw new DOMException('no', 'SecurityError');
      await sleep(this.random.upTo(3));
      if (window && !window.alive) return this.never(window);
      if (this.lock) return run(null);
      const mine = (this.lock = { window });
      try {
        return await run({});
      } finally {
        await sleep(this.random.upTo(3));
        if (this.lock === mine) this.lock = null;
      }
    };
    vi.stubGlobal('navigator', { ...navigator, locks: kind === 'none' ? undefined : { request } });
    this.log.push(`locks: ${kind}, lookup: ${this.hasLookup}`);
    this.listen();
  }

  async open(): Promise<Window> {
    const modules = loaded.find(({ world }) => world === null) ?? (await load());
    const { attempt, cart } = modules;
    const window: Window = { id: ++this.seenWindows, alive: true, attempt, cart, waiting: [], address: 'Chilonzor 12', ordering: false, looking: false, mayLeave: false };
    Object.assign(modules, { window, world: this });
    // Its memory starts with what the device keeps
    const kept = localStorage.getItem('cart-storage');
    cart.setState({ items: [], checkoutAttempt: null });
    if (kept) localStorage.setItem('cart-storage', kept);
    void cart.persist.rehydrate();
    this.windows.push(window);
    this.log.push(`#${window.id} opened`);
    void this.look(window);
    return window;
  }

  /** The app is killed, the page reloaded: nothing reaches it any more. */
  close(window: Window): void {
    window.alive = false;
    this.windows = this.windows.filter((other) => other !== window);
    this.closed.push(window);
    if (this.lock?.window === window) this.lock = null;
    this.log.push(`#${window.id} closed`);
  }

  /** A closed window hears of nothing any more. */
  private never<T>(window: Window): Promise<T> {
    return new Promise((_, reject) => {
      if (this.over) reject(failedRequest(undefined));
      else window.waiting.push(reject);
    });
  }

  /** The story is over: every window comes to rest, and its modules are free for the next one. */
  async end(): Promise<void> {
    this.over = true;
    this.windows.slice().forEach((window) => this.close(window));
    this.closed.forEach(({ waiting }) => waiting.forEach((reject) => reject(failedRequest(undefined))));
    await vi.advanceTimersByTimeAsync(400_000);
    for (const modules of loaded) if (modules.world === this) Object.assign(modules, { window: null, world: null });
  }

  /** The other windows hear of a changed cart a moment later (lib/cartTabs.ts), as the browser tells them. */
  private listen(): void {
    const write = Storage.prototype.setItem;
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation((name, value) => {
      const changed = localStorage.getItem(name) !== value;
      write.call(localStorage, name, value);
      if (changed && name.startsWith('cart-storage')) {
        void sleep(1).then(() => this.windows.forEach((window) => void window.cart.persist.rehydrate()));
      }
    });
  }

  fill(window: Window): void {
    window.cart.setState({ items: [{ id: 'v', productId: 1, variantId: 'v', storeId: '1', name: 'Lavash', price: 25_000, quantity: ++this.quantity }], storeName: 'Evos' });
    this.log.push(`#${window.id} cart: ${this.quantity}`);
  }

  private items = (window: Window) => window.cart.getState().items.map(({ variantId, quantity }) => ({ variant_id: variantId, quantity }));
  private body = (window: Window) => ({ store_id: 1, items: this.items(window), type: 'delivery', address: window.address });

  // ---- the network and the server

  private answer(window: Window, reply: Reply, url: string): Promise<{ data: never }> {
    if (!window.alive) return this.never(window);
    return reply.status < 300 ? Promise.resolve({ data: reply.body as never }) : Promise.reject(failedRequest(reply.status, reply.body as never, url));
  }

  async lookup(window: Window, key: string): Promise<{ data: never }> {
    const { random } = this;
    if (this.over) return this.never(window);
    await sleep(random.upTo(this.calm ? 200 : 9_000));
    if (!this.calm && random.chance(0.15)) return this.answer(window, { status: random.of([429, 500, 503]), body: { message: 'x' } }, 'lookup');
    if (!this.calm && random.chance(0.2)) return window.alive ? Promise.reject(failedRequest(undefined, undefined, 'lookup')) : this.never(window);
    const reply = this.hasLookup ? this.keys.lookup(key) : { status: random.of([403, 404, 501]), body: { success: false, message: 'x', data: [] } };
    await sleep(random.upTo(this.calm ? 200 : 9_000));
    // It did its work on the server, the client never hears of it
    if (!this.calm && random.chance(0.15)) return window.alive ? Promise.reject(failedRequest(undefined, undefined, 'lookup')) : this.never(window);
    this.log.push(`#${window.id} lookup ${key.slice(0, 4)}: ${reply.status} ${JSON.stringify((reply.body as { data?: { state?: string } }).data?.state ?? '')}`);
    return this.answer(window, reply, 'lookup');
  }

  private write(items: string) {
    const uuid = `order-${this.orders.length + 1}`;
    const order: Order = { uuid, items, status: 'new' };
    this.orders.push(order);
    this.log.push(`== ${uuid}: ${items}`);
    return {
      reply: { status: 201, body: { success: true, message: '', data: { order_uuid: uuid, order_number: uuid, status: 'new' } } },
      now: () => ({ order_uuid: uuid, order_number: uuid, status: order.status }),
    };
  }

  private async serve(key: string, body: { items: unknown }): Promise<Reply> {
    const { random } = this;
    const claim = this.keys.arrive(key, body);
    if (!('until' in claim)) return claim;
    if (!this.calm && random.chance(0.08)) return new Promise<Reply>(() => {}); // the server died at work: the key stays locked
    await sleep(this.calm ? 50 : random.of([20, 500, 4_000, 58_000, 75_000]));
    if (!this.calm && random.chance(0.12)) {
      this.keys.release(claim as Claim);
      return { status: random.of([422, 422, 500, 403]), body: { success: false, message: 'x', data: { reason: 'x' } } };
    }
    return this.keys.place(claim as Claim, () => this.write(JSON.stringify(body.items)));
  }

  private async send(window: Window, key: string, body: { items: unknown }): Promise<{ success?: boolean; data?: PlacedOrder }> {
    const { random } = this;
    this.log.push(`#${window.id} POST ${key.slice(0, 4)} ${JSON.stringify(body.items)}`);
    const fate = this.calm ? 'answered' : random.of(['answered', 'answered', 'cut', 'late', 'lost', 'throttled'] as const);
    if (fate === 'throttled') return (await this.answer(window, { status: 429, body: { message: 'x' } }, '/orders')).data;
    const work = fate === 'lost' ? new Promise<Reply>(() => {}) : sleep(fate === 'late' ? 1_000 * random.upTo(200) : random.upTo(3_000)).then(() => this.serve(key, body));
    if (fate !== 'answered') {
      await sleep(random.upTo(20_000));
      return window.alive ? Promise.reject(failedRequest(undefined, undefined, '/orders')) : this.never(window);
    }
    const reply = await work;
    return (await this.answer(window, reply, '/orders')).data;
  }

  // ---- the Cart page

  private tell(window: Window, order: PlacedOrder, emptied: boolean, how: string): void {
    const uuid = String(order.order_uuid);
    const real = this.orders.find((one) => one.uuid === uuid);
    this.log.push(`#${window.id} told of ${uuid} (${how})`);
    if (!real) throw new Error(`told of an order that is not there: ${uuid}`);
    this.told.add(uuid);
    if (OVER.includes(String(order.status)) || !emptied) return;
    if (real.items !== JSON.stringify(this.items(window))) throw new Error(`the cart was emptied by the order of something else: ${uuid}`);
    window.cart.getState().clearCart();
  }

  async look(window: Window): Promise<void> {
    if (window.ordering || window.looking) return;
    window.looking = true;
    const outcome = await window.attempt.recoverAttempt(() => this.items(window), () => {}, { busy: () => window.ordering || !window.alive, body: () => this.body(window) });
    if (!window.alive) return;
    window.looking = false;
    if (outcome) this.log.push(`#${window.id} look: ${outcome.kind}`);
    if (outcome?.kind === 'earlier') this.tell(window, outcome.order, outcome.sameItems, 'found');
    else if (outcome) window.mayLeave = window.attempt.mayLeaveAttempt();
  }

  async press(window: Window): Promise<SendResult['kind'] | null> {
    if (window.ordering || window.cart.getState().items.length === 0) return null;
    window.ordering = true;
    await sleep(this.random.upTo(5)); // the check of the app's version
    if (!window.alive) return this.never(window);
    const body = this.body(window);
    const before = new Set(this.told);
    const result = await window.attempt.sendOrder({
      body,
      post: (key) => this.send(window, key, body),
      mayStartNew: async () => {
        await sleep(this.random.upTo(8_000));
        if (!window.alive) return this.never(window);
        const anew = this.calm || this.random.chance(0.5);
        if (anew) this.knowingly++;
        return anew;
      },
      onWaiting: () => {},
    });
    if (!window.alive) return null;
    window.ordering = false;
    this.log.push(`#${window.id} press: ${result.kind}`);
    if (result.kind === 'placed' || result.kind === 'earlier') {
      if (before.has(String(result.order.order_uuid))) throw new Error('a press was answered with an order the person knew of already');
      const same = JSON.stringify(body.items) === JSON.stringify(this.items(window));
      this.tell(window, result.order, same && (result.kind === 'placed' || result.sameItems), result.kind);
    } else window.mayLeave = window.attempt.mayLeaveAttempt();
    return result.kind;
  }

  async leave(window: Window): Promise<void> {
    if (window.ordering || !window.mayLeave || !window.attempt.mayLeaveAttempt()) return;
    window.mayLeave = false;
    this.knowingly++;
    const left = await window.attempt.leaveAttempt();
    this.log.push(`#${window.id} left the attempt: ${left}`);
  }

  check(): void {
    expect(this.orders.length, 'orders nobody asked for').toBeLessThanOrEqual(this.told.size + this.knowingly + 1);
  }

  // ---- the story

  async play(): Promise<void> {
    const { random } = this;
    this.fill(await this.open());
    for (let step = 0; step < STEPS; step++) {
      if (this.windows.length === 0) await this.open();
      const window = random.of(this.windows);
      const act = random.of(['press', 'press', 'press', 'press', 'look', 'change', 'address', 'restart', 'tab', 'close', 'leave', 'over'] as const);
      if (act === 'press') this.run(this.press(window));
      else if (act === 'look') this.run(this.look(window));
      else if (act === 'leave') this.run(this.leave(window));
      // The page is locked while it sends
      else if (act === 'change' && !window.ordering) this.fill(window);
      else if (act === 'address' && !window.ordering) window.address = random.of(['Chilonzor 12', 'Yunusobod 4']);
      else if (act === 'restart') {
        this.close(window);
        await this.open();
      } else if (act === 'tab' && this.windows.length < 3) await this.open();
      else if (act === 'close' && this.windows.length > 1) this.close(window);
      else if (act === 'over' && this.orders.length > 0) random.of(this.orders).status = random.of(OVER);
      await vi.advanceTimersByTimeAsync(random.of([0, 3, 200, 4_000, 15_000, 60_000]));
      this.stop();
      this.check();
    }

    // The network works again, and whatever was on its way has arrived or never will
    this.calm = true;
    await vi.advanceTimersByTimeAsync(400_000);
    this.stop();
    this.check();
    const window = this.windows[0] ?? (await this.open());
    await vi.advanceTimersByTimeAsync(5_000);
    if (window.cart.getState().items.length === 0) this.fill(window);
    let kind: string | null = null;
    for (let tries = 0; tries < 3 && kind !== 'placed' && kind !== 'earlier'; tries++) {
      const pressed = this.press(window).then((value) => (kind = value));
      this.run(pressed);
      await vi.advanceTimersByTimeAsync(90_000);
      this.stop();
    }
    expect(kind, 'stuck: the presses of a person with a working network end with no order').toMatch(/^(placed|earlier)$/);
    expect(this.orders.length, 'orders nobody asked for').toBeLessThanOrEqual(this.told.size + this.knowingly);
  }

  private failure: unknown;
  private run(work: Promise<unknown>): void {
    work.catch((error: unknown) => (this.failure ??= error));
  }
  private stop(): void {
    if (this.failure) throw this.failure;
  }
}

describe('checkout attempts, at random', () => {
  beforeAll(() => {
    vi.useFakeTimers();
  });
  afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
  });
  afterAll(() => vi.useRealTimers());

  let played = { orders: 0, knowingly: 0 };
  it.each(Array.from({ length: 10 }, (_, part) => part))('part %s: no order the person did not ask for, no cart emptied for nothing, never stuck', async (part) => {
    for (let seed = part * (SEEDS / 10) + 1; seed <= (part + 1) * (SEEDS / 10); seed++) {
      localStorage.clear();
      vi.restoreAllMocks();
      const world = new World(seed);
      try {
        await world.play();
      } catch (error) {
        throw new Error(`seed ${seed}\n${world.log.join('\n')}`, { cause: error });
      }
      await world.end();
      played = { orders: played.orders + world.orders.length, knowingly: played.knowingly + world.knowingly };
      vi.clearAllTimers();
    }
  });

  it('the stories were worth telling', () => {
    expect(played.orders).toBeGreaterThan(SEEDS * 2);
    expect(played.knowingly).toBeGreaterThan(0);
  });
});
