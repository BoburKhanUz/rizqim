import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useCartStore } from '../store/cartStore';
import { failedRequest } from '../test/httpErrors';
import { makeUser } from '../test/factories';
import { leaveAttempt, mayLeaveAttempt, openAttempt, recoverAttempt, RECORD_NAME, sendOrder, waits, type SendOptions } from './checkoutAttempt';
import placed from '../../../../packages/api-spec/fixtures/customer/attempts.200.placed.json';
import inProgress from '../../../../packages/api-spec/fixtures/customer/attempts.200.in_progress.json';
import notFound from '../../../../packages/api-spec/fixtures/customer/attempts.404.json';
import notBuilt from '../../../../packages/api-spec/fixtures/customer/error.501.json';
import abandoned from '../../../../packages/api-spec/fixtures/customer/order.409.attempt_abandoned.json';

// One press makes one order. The server here keeps what a real one does: an order per key, whatever the client heard.

vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
const get = vi.mocked(api.get);

const BODY = { store_id: 1, items: [{ variant_id: 'v', quantity: 1 }], type: 'pickup', notes: null };
const OTHER = { ...BODY, items: [{ variant_id: 'v', quantity: 2 }] };

let orders: string[];
const lost = () => failedRequest(undefined, undefined, '/orders');
const post = vi.fn<SendOptions['post']>();
const mayStartNew = vi.fn<SendOptions['mayStartNew']>();
const onWaiting = vi.fn();
const send = (body: SendOptions['body'] = BODY) => sendOrder({ body, post, mayStartNew, onWaiting });
const ok = (key: string) => {
  if (!orders.includes(key)) orders.push(key);
  return Promise.resolve({ success: true, data: { order_number: 'A-1', order_uuid: 'u-1' } });
};
// The order is made, its answer never arrives
const cut = (key: string) => {
  void ok(key);
  return Promise.reject(lost());
};
const answers = (status: number, body: unknown) => (status < 300 ? Promise.resolve({ status, data: body }) : Promise.reject(failedRequest(status, body as never, '/checkout/attempts/x')));
// GET /checkout/attempts/{key} of a server that has it
const attemptsWork = () => get.mockImplementation((url) => (orders.includes(url.split('/').pop() ?? '') ? answers(200, placed) : answers(404, notFound)));

// The app was closed: only what is on the device is left
function killed() {
  const kept = localStorage.getItem('cart-kept');
  useCartStore.setState({ checkoutAttempt: kept ? JSON.parse(kept) : null });
}

beforeEach(() => {
  localStorage.clear();
  orders = [];
  waits.poll = 0;
  waits.tries = 3;
  useAuthStore.getState().setAuth('token', makeUser(), null, false);
  useCartStore.setState({ items: [], checkoutAttempt: null });
  get.mockReset();
  post.mockReset().mockImplementation(ok);
  mayStartNew.mockReset().mockResolvedValue(false);
  onWaiting.mockReset();
  attemptsWork();
});

describe('sendOrder', () => {
  it('places the order and closes the attempt', async () => {
    expect(await send()).toMatchObject({ kind: 'placed', order: { order_number: 'A-1' } });
    expect(orders).toHaveLength(1);
    expect(openAttempt()).toBeNull();
    expect(get).not.toHaveBeenCalled();
  });

  it('an answer lost on the way is found through the server, with no second POST', async () => {
    post.mockImplementationOnce(cut);
    expect(await send()).toMatchObject({ kind: 'placed', order: { order_number: 'A-1042', payment_url: placed.data.payment_url } });
    expect(get).toHaveBeenCalledWith(`/checkout/attempts/${orders[0]}`, expect.anything());
    expect(post).toHaveBeenCalledTimes(1);
    expect(openAttempt()).toBeNull();
  });

  // "Not placed" kills the key on the server (docs/PHASE9_PLAN.md 3.3): with it no order can be made any more
  it('a request that never arrived is said to be not sent, and the next press uses a fresh key', async () => {
    post.mockRejectedValueOnce(lost());
    expect(await send()).toMatchObject({ kind: 'notSent' });
    expect(openAttempt()).toBeNull();
    expect(await send()).toMatchObject({ kind: 'placed' });
    expect(post.mock.calls[1][0]).not.toBe(post.mock.calls[0][0]);
  });

  it('409 "attempt_abandoned": not sent, whatever was sent before, and the next press uses a fresh key', async () => {
    post.mockRejectedValueOnce(failedRequest(409, abandoned as never, '/orders'));
    expect(await send()).toEqual({ kind: 'notSent', error: undefined });
    expect(get).not.toHaveBeenCalled();
    expect(await send()).toMatchObject({ kind: 'placed' });
    expect(post.mock.calls[1][0]).not.toBe(post.mock.calls[0][0]);
  });

  it('"in progress" (409 without a reason) that ends as "not placed" is told as not sent, not as in progress', async () => {
    post.mockRejectedValueOnce(failedRequest(409, { message: 'x', data: [] }, '/orders'));
    expect(await send()).toEqual({ kind: 'notSent', error: undefined });
  });

  it.each([
    [404, { message: 'The route could not be found.' }],
    [403, { data: { reason: 'customer_app_off' } }],
    [501, notBuilt],
  ])('a server without that rule (%s) never says "not sent": the same order goes again with the same key', async (status, body) => {
    get.mockImplementation(() => answers(status, body));
    post.mockRejectedValueOnce(lost());
    expect(await send()).toMatchObject({ kind: 'failed' });
    expect(openAttempt()).not.toBeNull();
    expect(await send()).toMatchObject({ kind: 'placed' });
    expect(post.mock.calls[1][0]).toBe(post.mock.calls[0][0]);
  });

  it('asks about the open attempt before the same order goes again', async () => {
    get.mockImplementationOnce(() => Promise.reject(lost()));
    post.mockImplementationOnce(cut);
    expect(await send()).toMatchObject({ kind: 'failed' });
    expect(await send()).toMatchObject({ kind: 'placed', order: { order_number: 'A-1042' } });
    expect(post).toHaveBeenCalledTimes(1);
  });

  it('a repeat that is refused (422) kills the first request before it is forgotten: that one may still be on its way', async () => {
    get.mockImplementation(() => Promise.reject(lost()));
    post.mockRejectedValueOnce(lost());
    await send();
    post.mockRejectedValueOnce(failedRequest(422, { message: 'x' }, '/orders'));
    expect(await send()).toMatchObject({ kind: 'failed' });
    expect(openAttempt()).not.toBeNull();
    attemptsWork();
    post.mockRejectedValueOnce(failedRequest(422, { message: 'x' }, '/orders'));
    get.mockImplementationOnce(() => Promise.reject(lost()));
    expect(await send()).toMatchObject({ kind: 'notSent', error: { response: { status: 422 } } });
    expect(openAttempt()).toBeNull();
  });

  it('no answer for 45 seconds is an unknown answer', async () => {
    vi.useFakeTimers();
    try {
      post.mockImplementationOnce((key) => {
        void ok(key);
        return new Promise(() => {});
      });
      let result: unknown;
      void send().then((value) => (result = value));
      await vi.advanceTimersByTimeAsync(44_000);
      expect(result).toBeUndefined();
      await vi.advanceTimersByTimeAsync(2_000);
      expect(result).toMatchObject({ kind: 'placed', order: { order_number: 'A-1042' } });
    } finally {
      vi.useRealTimers();
    }
  });

  it('409 "in progress" waits for the first request, never sends a new key', async () => {
    post.mockImplementationOnce((key) => {
      void ok(key);
      return Promise.reject(failedRequest(409, { message: 'x' }, '/orders'));
    });
    get.mockImplementationOnce(() => answers(200, inProgress));
    expect(await send()).toMatchObject({ kind: 'placed', order: { order_number: 'A-1042' } });
    expect(onWaiting).toHaveBeenCalledTimes(1);
    expect(post).toHaveBeenCalledTimes(1);
  });

  it('gives up waiting after a while and keeps the attempt open', async () => {
    post.mockRejectedValueOnce(failedRequest(409, { message: 'x' }, '/orders'));
    get.mockImplementation(() => answers(200, inProgress));
    expect(await send()).toEqual({ kind: 'waiting' });
    expect(await send(OTHER)).toEqual({ kind: 'waiting' });
    expect(post).toHaveBeenCalledTimes(1);
  });

  it('a refusal closes the attempt: a changed order goes with a new key and no question', async () => {
    post.mockRejectedValueOnce(failedRequest(422, { message: 'x' }, '/orders'));
    expect(await send()).toMatchObject({ kind: 'refused' });
    expect(await send(OTHER)).toMatchObject({ kind: 'placed' });
    expect(get).not.toHaveBeenCalled();
    expect(post.mock.calls[1][0]).not.toBe(post.mock.calls[0][0]);
  });

  it('a refused repeat (429) says nothing about the first request, whose answer was lost', async () => {
    get.mockImplementation(() => Promise.reject(lost()));
    post.mockImplementationOnce(cut);
    await send();
    post.mockRejectedValueOnce(failedRequest(429, { message: 'x' }, '/orders'));
    expect(await send()).toMatchObject({ kind: 'failed' });
    attemptsWork();
    expect(await send(OTHER)).toMatchObject({ kind: 'earlier' });
    expect(orders).toHaveLength(1);
  });

  describe('a changed order after a lost answer', () => {
    beforeEach(async () => {
      get.mockImplementation(() => Promise.reject(lost()));
      post.mockImplementationOnce(cut);
      expect(await send()).toMatchObject({ kind: 'failed' });
      attemptsWork();
    });

    it('shows the order that was made and places no other', async () => {
      expect(await send(OTHER)).toMatchObject({ kind: 'earlier', order: { order_number: 'A-1042' }, sameItems: false });
      expect(orders).toHaveLength(1);
      expect(post).toHaveBeenCalledTimes(1);
    });

    it('sends nothing while the server cannot be asked', async () => {
      get.mockImplementation(() => Promise.reject(lost()));
      expect(await send(OTHER)).toEqual({ kind: 'unsure' });
      expect(post).toHaveBeenCalledTimes(1);
    });

    it.each([
      [501, notBuilt],
      [403, { data: { reason: 'customer_app_off' } }],
      [404, { message: 'The route could not be found.' }],
    ])('a server that cannot tell (%s) leaves it to the person', async (status, body) => {
      get.mockImplementation(() => answers(status, body));
      expect(await send(OTHER)).toEqual({ kind: 'left' });
      expect(post).toHaveBeenCalledTimes(1);
      mayStartNew.mockResolvedValue(true);
      expect(await send(OTHER)).toMatchObject({ kind: 'placed' });
      expect(orders).toHaveLength(2);
    });

    it('is not forgotten when the cart was emptied and filled again', async () => {
      useCartStore.getState().clearCart();
      expect(await send(OTHER)).toMatchObject({ kind: 'earlier' });
      expect(orders).toHaveLength(1);
    });
  });

  it('says that the order was changed since, also when the dishes are the same', async () => {
    get.mockImplementationOnce(() => Promise.reject(lost()));
    post.mockImplementationOnce(cut);
    await send();
    expect(await send({ ...BODY, payment_method: 'cash' })).toMatchObject({ kind: 'earlier', sameItems: true, changed: true });
  });

  describe('an attempt kept by a former release or for too long', () => {
    const KEY = '11111111-1111-4111-8111-111111111111';
    const kept = (more: object) => useCartStore.setState({ checkoutAttempt: { key: KEY, fingerprint: JSON.stringify(BODY), ...more } });

    it('without a time of its own: no notice, no question, a changed order just goes', async () => {
      kept({});
      expect(await recoverAttempt(() => BODY.items, onWaiting)).toBeNull();
      expect(await send(OTHER)).toMatchObject({ kind: 'placed' });
      expect(get).not.toHaveBeenCalled();
      expect(mayStartNew).not.toHaveBeenCalled();
      expect(post.mock.calls[0][0]).not.toBe(KEY);
    });

    it('... and the very same order is looked for first: it may have been made', async () => {
      kept({});
      orders = [KEY];
      expect(await send()).toMatchObject({ kind: 'placed', order: { order_number: 'A-1042' } });
      expect(post).not.toHaveBeenCalled();
    });

    it('older than the server keeps a key: the same order today is a new one', async () => {
      kept({ at: Date.now() - 23.5 * 3_600_000 });
      expect(await send()).toMatchObject({ kind: 'placed' });
      expect(post.mock.calls[0][0]).not.toBe(KEY);
    });

    it('settled: its key is not used again', async () => {
      kept({ at: Date.now(), settled: true });
      await send();
      expect(get).not.toHaveBeenCalled();
      expect(post.mock.calls[0][0]).not.toBe(KEY);
    });

    it('a repeat does not make the key younger', async () => {
      const start = Date.now();
      const clock = vi.spyOn(Date, 'now').mockReturnValue(start);
      get.mockImplementation(() => Promise.reject(lost()));
      post.mockRejectedValue(lost());
      await send();
      clock.mockReturnValue(start + 20 * 3_600_000);
      await send();
      expect(post.mock.calls[1][0]).toBe(post.mock.calls[0][0]);
      clock.mockReturnValue(start + 24 * 3_600_000);
      await send();
      expect(post.mock.calls[2][0]).not.toBe(post.mock.calls[0][0]);
      clock.mockRestore();
    });
  });

  describe('the person may give up on an attempt nobody can say anything about', () => {
    beforeEach(async () => {
      get.mockImplementation(() => Promise.reject(lost()));
      post.mockImplementationOnce(cut);
      await send();
    });

    it('after the second check that failed, not after the first', async () => {
      expect(mayLeaveAttempt()).toBe(false);
      await recoverAttempt(() => BODY.items, onWaiting);
      expect(mayLeaveAttempt()).toBe(true);
    });

    it('at once when the server itself failed (5xx), but not for "too many requests"', async () => {
      get.mockImplementation(() => answers(429, { message: 'x' }));
      expect(await send(OTHER)).toEqual({ kind: 'unsure' });
      expect(mayStartNew).not.toHaveBeenCalled();
      await leaveAttempt();
      get.mockImplementation(() => answers(503, { message: 'x' }));
      post.mockImplementationOnce(cut);
      await send();
      expect(mayLeaveAttempt()).toBe(true);
    });

    it('... and then the next press is a new order', async () => {
      expect(await leaveAttempt()).toBe(true);
      expect(openAttempt()).toBeNull();
      expect(mayLeaveAttempt()).toBe(false);
      expect(await send()).toMatchObject({ kind: 'placed' });
      expect(post.mock.calls[1][0]).not.toBe(post.mock.calls[0][0]);
      expect(orders).toHaveLength(2);
    });
  });

  it('waits longer than the server holds a key for a request at work (60 s)', async () => {
    vi.resetModules();
    const { waits: real } = await import('./checkoutAttempt');
    expect(real.poll * (real.tries - 1)).toBeGreaterThan(65_000);
  });

  describe('navigator.locks that does not work', () => {
    afterEach(() => vi.unstubAllGlobals());
    it.each([
      ['refuses', () => Promise.reject(new DOMException('no', 'SecurityError'))],
      ['throws', () => { throw new DOMException('no', 'InvalidStateError'); }],
    ])('%s: the order goes without it, once', async (_how, request) => {
      vi.stubGlobal('navigator', { ...navigator, locks: { request } });
      expect(await send()).toMatchObject({ kind: 'placed' });
      expect(post).toHaveBeenCalledTimes(1);
    });

    it('fails after the order went: it does not go twice', async () => {
      vi.stubGlobal('navigator', { ...navigator, locks: { request: async (_n: string, _o: unknown, run: (lock: unknown) => Promise<unknown>) => {
        void run({});
        throw new DOMException('stolen', 'AbortError');
      } } });
      expect(await send()).toMatchObject({ kind: 'placed' });
      expect(post).toHaveBeenCalledTimes(1);
    });
  });

  it('two tabs: the second one sends the first one\'s key', async () => {
    get.mockImplementation(() => Promise.reject(lost()));
    post.mockImplementationOnce(cut);
    await send();
    // The other tab read the cart before that press: its own memory knows of no attempt
    useCartStore.setState({ checkoutAttempt: null });
    await send();
    expect(post.mock.calls[1][0]).toBe(post.mock.calls[0][0]);
    expect(orders).toHaveLength(1);
  });

  it('two tabs pressing at once: the second one is told, and sends nothing', async () => {
    let held = false;
    vi.stubGlobal('navigator', {
      ...navigator,
      locks: {
        request: async (_name: string, _options: unknown, run: (lock: unknown) => Promise<unknown>) => {
          if (held) return run(null);
          held = true;
          return run({}).finally(() => (held = false));
        },
      },
    });
    const first = send();
    expect(await send()).toEqual({ kind: 'elsewhere' });
    expect(await first).toMatchObject({ kind: 'placed' });
    expect(orders).toHaveLength(1);
    vi.unstubAllGlobals();
  });

  it('keeps no address or note on the device beside the cart', async () => {
    get.mockImplementation(() => Promise.reject(lost()));
    post.mockRejectedValueOnce(lost());
    await send({ ...BODY, address: 'Chilonzor 12', notes: 'domofon 45' } as never);
    const record = Object.entries({ ...localStorage }).filter(([name]) => name.startsWith(RECORD_NAME));
    expect(record).toHaveLength(1);
    expect(JSON.stringify(record)).not.toMatch(/Chilonzor|domofon/);
  });
});

describe('recoverAttempt', () => {
  beforeEach(async () => {
    get.mockImplementation(() => Promise.reject(lost()));
    post.mockImplementationOnce(cut);
    await send();
    localStorage.setItem('cart-kept', JSON.stringify(useCartStore.getState().checkoutAttempt));
    killed();
    attemptsWork();
  });

  it('finds the order after the app was closed before the answer', async () => {
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toMatchObject({ kind: 'earlier', order: { order_number: 'A-1042' }, sameItems: true });
    expect(openAttempt()).toBeNull();
    expect(orders).toHaveLength(1);
  });

  it('finds it by what the native store kept, too', async () => {
    Object.keys(localStorage).filter((name) => name.startsWith(RECORD_NAME)).forEach((name) => localStorage.removeItem(name));
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toMatchObject({ kind: 'earlier' });
  });

  it('knows whether the cart is still the one that was ordered', async () => {
    expect(openAttempt()?.hasItems(BODY.items)).toBe(true);
    expect(openAttempt()?.hasItems(OTHER.items)).toBe(false);
  });

  it('404: not sent, said once', async () => {
    orders = [];
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toEqual({ kind: 'notSent' });
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toBeNull();
  });

  it('no answer: the attempt stays open', async () => {
    get.mockImplementation(() => Promise.reject(lost()));
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toEqual({ kind: 'unsure' });
    expect(openAttempt()).not.toBeNull();
  });

  it('a day later the server has forgotten the key: nothing is claimed either way', async () => {
    vi.spyOn(Date, 'now').mockReturnValue(Date.now() + 25 * 3_600_000);
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toBeNull();
  });

  it('asks nothing about a key that is not one of ours', async () => {
    localStorage.clear();
    useCartStore.setState({ checkoutAttempt: { key: 'attempt-key', fingerprint: '{}' } });
    get.mockClear();
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toBeNull();
    expect(get).not.toHaveBeenCalled();
  });

  // M2: looking for the attempt and pressing at the same moment
  describe('while a press is under way', () => {
    const gate = () => {
      let open = () => {};
      const opened = new Promise<void>((resolve) => (open = resolve));
      return { open: () => open(), opened };
    };

    it('an answer that comes meanwhile closes nothing: the press asks for itself', async () => {
      const lookup = gate();
      const sending = gate();
      get.mockReset();
      get.mockImplementationOnce(async () => {
        await lookup.opened;
        return answers(404, notFound);
      });
      get.mockImplementation(() => Promise.reject(lost()));
      const looking = recoverAttempt(() => BODY.items, onWaiting);
      post.mockImplementationOnce(async (key) => {
        await sending.opened;
        return cut(key);
      });
      const pressed = send();
      await vi.waitFor(() => expect(post).toHaveBeenCalledTimes(2));
      lookup.open();
      expect(await looking).toBeNull();
      expect(openAttempt()?.key).toBe(post.mock.calls[1][0]);
      sending.open();
      expect(await pressed).toMatchObject({ kind: 'failed' });
      expect(openAttempt()?.key).toBe(post.mock.calls[1][0]);
    });

    it('nothing is even asked, nor while the page is busy with one', async () => {
      const sending = gate();
      get.mockImplementation(() => Promise.reject(lost()));
      post.mockImplementationOnce(async (key) => {
        await sending.opened;
        return ok(key);
      });
      const pressed = send();
      await vi.waitFor(() => expect(post).toHaveBeenCalledTimes(2));
      get.mockClear();
      expect(await recoverAttempt(() => BODY.items, onWaiting)).toBeNull();
      expect(get).not.toHaveBeenCalled();
      sending.open();
      await pressed;
    });

    it('a page that is busy, or gone, by the time of the answer: the attempt stays for the next look', async () => {
      let busy = false;
      const looking = recoverAttempt(() => BODY.items, onWaiting, { busy: () => busy });
      busy = true;
      expect(await looking).toBeNull();
      expect(openAttempt()).not.toBeNull();
    });

    it('another window holds the lock: nothing is closed here', async () => {
      vi.stubGlobal('navigator', { ...navigator, locks: { request: (_n: string, _o: unknown, run: (lock: unknown) => Promise<unknown>) => run(null) } });
      expect(await recoverAttempt(() => BODY.items, onWaiting)).toBeNull();
      expect(openAttempt()).not.toBeNull();
      vi.unstubAllGlobals();
    });
  });

  it('a press right after a look is not taken for another window', async () => {
    let held = false;
    vi.stubGlobal('navigator', { ...navigator, locks: { request: async (_n: string, _o: unknown, run: (lock: unknown) => Promise<unknown>) => {
      if (held) return run(null);
      held = true;
      const result = await run({});
      await new Promise((resolve) => setTimeout(resolve, 5)); // released a little later, as in a browser
      held = false;
      return result;
    } } });
    orders = [];
    expect(await recoverAttempt(() => BODY.items, onWaiting)).toEqual({ kind: 'notSent' });
    expect(await send()).toMatchObject({ kind: 'placed' });
    vi.unstubAllGlobals();
  });
});
