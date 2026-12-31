import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, render, screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MemoryRouter } from 'react-router-dom';
import { OrderHero } from '../features/orders/OrderHero';
import { useOrderTracking } from '../hooks/useOrderTracking';
import api from '../services/api';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder } from '../test/factories';
import { courierFixture } from '../test/fakeDispatch';
import { failedRequest } from '../test/httpErrors';
import type { Order } from '../types';
import type { TrackingMapProps } from './map/TrackingMap';
import { OrderTracking } from './OrderTracking';

// GET /orders/{uuid}/tracking on the customer's order, held against the frozen answers of the contract
// (packages/api-spec/fixtures/courier/order.tracking.*)

vi.mock('../services/api', () => ({ default: { get: vi.fn() } }));
vi.mock('../lib/telegram', () => ({ tg: {}, hapticFeedback: vi.fn() }));
// Leaflet needs a real browser (e2e/order-tracking.spec.ts)
vi.mock('./map/TrackingMap', () => ({
  default: ({ courier, address, store }: TrackingMapProps) => (
    <div data-testid="map" data-courier={`${courier.lat},${courier.lng}`} data-address={address ? `${address.lat},${address.lng}` : ''} data-store={store ? `${store.lat},${store.lng}` : ''} />
  ),
}));

const get = vi.mocked(api.get);
type Data = Record<string, unknown>;
interface Sent { headers?: Record<string, string>; fetchOptions?: { cache?: string }; adapter?: string; validateStatus?: (status: number) => boolean }
type Answer = () => Promise<unknown>;

const dataOf = (name: string): Data => structuredClone(courierFixture(`order.tracking.${name}`).response.data) as Data;
const reply = (data: unknown, etag = 'W/"a"'): Answer => () => Promise.resolve({ status: 200, data: { success: true, data }, headers: { etag } });
const same: Answer = () => Promise.resolve({ status: 304, data: '', headers: { etag: 'W/"a"' } });
const refused = (status: number, body: unknown = {}): Answer => () => Promise.reject(failedRequest(status, body, '/orders/x/tracking'));
const offline: Answer = () => Promise.reject(failedRequest(undefined));

let client: QueryClient;
let answer: Answer;
const ORDER = makeOrder({
  uuid: '5f0c7a52-8d1b-4a53-9a55-1c2f6f1a0001', status: 'on_the_way', type: 'delivery', order_type: 'delivery', store_id: 7, branch_id: 3,
  shipping_address: { address: 'Chilonzor 9', latitude: 41.29, longitude: 69.21 },
});

const asked = () => get.mock.calls.filter(([url]) => url === `/orders/${ORDER.uuid}/tracking`);
const lastSent = () => asked().at(-1)?.[1] as Sent;
const after = (seconds: number) => act(() => vi.advanceTimersByTimeAsync(seconds * 1000));
const Tracked = ({ order }: { order: Order }) => <OrderTracking order={order} view={useOrderTracking(order)} />;
// The whole card of the order, with its headline
const Card = ({ order }: { order: Order }) => <MemoryRouter><OrderHero order={order} paying={{ uuid: null, off: false, pay: () => {} }} /></MemoryRouter>;
async function show(first: Answer, order: Order = ORDER, What = Tracked) {
  const draw = (order: Order) => <QueryClientProvider client={client}><What order={order} /></QueryClientProvider>;
  answer = first;
  const view = render(draw(order));
  await after(0.1);
  return { ...view, change: async (over: Partial<Order>) => { view.rerender(draw({ ...order, ...over })); await after(0.1); } };
}
async function setHidden(hidden: boolean) {
  vi.spyOn(document, 'hidden', 'get').mockReturnValue(hidden);
  vi.spyOn(document, 'visibilityState', 'get').mockReturnValue(hidden ? 'hidden' : 'visible');
  await act(async () => { document.dispatchEvent(new Event('visibilitychange', { bubbles: true })); await vi.advanceTimersByTimeAsync(100); });
}
const words = () => screen.queryByTestId('order-tracking')?.textContent ?? null;

beforeEach(() => {
  vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'setInterval', 'clearInterval', 'Date'] });
  client = new QueryClient();
  useLanguageStore.setState({ language: 'uz' });
  get.mockReset();
  get.mockImplementation(() => answer());
});
afterEach(() => {
  client.clear();
  vi.restoreAllMocks();
  vi.useRealTimers();
});

describe('what the customer reads in each state', () => {
  it.each([
    ['waiting', 'Kuryer kutilmoqda', null],
    ['delivering', "Sardor sizga olib kelyapti", 'Taxminan 10 daqiqa'],
    ['delivering_other', 'Sardor avval boshqa mijozga boradi', 'Taxminan 25 daqiqa'],
    ['no_signal', "Kuryer bilan hozir aloqa yo'q", null],
    ['arrived', 'Sardor eshigingiz oldida', null],
    ['finished', 'Buyurtma yakunlandi', null],
    // Near another customer's door the place is kept back: the words stay, and nothing about a lost connection
    ['delivering.withheld', 'Sardor sizga olib kelyapti', 'Taxminan 10 daqiqa'],
    ['arrived.withheld', 'Sardor eshigingiz oldida', null],
  ])('%s', async (name, title, eta) => {
    await show(reply(dataOf(name)));
    expect(screen.getByRole('status')).toHaveTextContent(title);
    if (eta) expect(words()).toContain(eta);
    else expect(words()).not.toContain('Taxminan');
    // A place only where the contract gives one
    expect(screen.queryAllByTestId('map')).toHaveLength(dataOf(name).position ? 1 : 0);
  });

  it('says that the minutes are an estimate', async () => {
    await show(reply(dataOf('delivering')));
    expect(words()).toContain("Bu taxmin: yo'lda o'zgarishi mumkin.");
  });

  it('speaks Russian, and copes with a courier without a name', async () => {
    useLanguageStore.setState({ language: 'ru' });
    await show(reply({ ...dataOf('arrived'), courier: null }));
    expect(screen.getByRole('status')).toHaveTextContent('Курьер у вашей двери');
  });

  it('tells a screen reader what the map shows, once, and not again at every point', async () => {
    await show(reply(dataOf('delivering')));
    expect(words()).toMatch(/Xaritada kuryer, restoran va manzilingiz ko'rsatilgan\. Kuryer sizdan to'g'ri chiziq bo'yicha 700 metr uzoqda\./);
    expect(screen.getByRole('status')).not.toHaveTextContent(/daqiqa|metr|soniya/);
  });

  it('the headline of the order says nothing the words about the courier may contradict', async () => {
    const { change } = await show(reply(dataOf('delivering_other')), { ...ORDER, delivery_code: '4821' }, Card);
    expect(screen.getByText('4 8 2 1')).toBeInTheDocument();
    expect(screen.queryByText("Kuryeringiz yo'lda")).not.toBeInTheDocument();
    expect(screen.queryByText(/sizga olib kelinyapti/)).not.toBeInTheDocument();
    answer = reply(dataOf('unavailable'));
    await change({ status: 'delivery' });
    expect(screen.getByText("Kuryeringiz yo'lda")).toBeInTheDocument();
  });
});

describe('the map', () => {
  it("comes after the customer's code: on a small screen it would push the code below the edge", async () => {
    await show(reply(dataOf('delivering')), { ...ORDER, delivery_code: '4821' });
    expect(screen.getByText('4 8 2 1').compareDocumentPosition(screen.getByTestId('map'))).toBe(Node.DOCUMENT_POSITION_FOLLOWING);
  });

  it('shows the courier, the address and the branch the order left from, and asks nobody else for a place', async () => {
    await show(reply(dataOf('delivering')));
    const map = screen.getByTestId('map');
    expect(map).toHaveAttribute('data-courier', '41.28433,69.20518');
    expect(map).toHaveAttribute('data-address', '41.29,69.21');
    expect(map).toHaveAttribute('data-store', '41.2756,69.2034');
    await after(60);
    expect(get.mock.calls).toHaveLength(asked().length);
  });

  it('does without the store and the address when they are not known', async () => {
    await show(reply({ ...dataOf('delivering'), pickup: null }), { ...ORDER, shipping_address: null });
    expect(screen.getByTestId('map')).toHaveAttribute('data-store', '');
    expect(screen.getByTestId('map')).toHaveAttribute('data-address', '');
    expect(words()).toContain("Xaritada kuryer ko'rsatilgan.");
  });

  it('is drawn as before with a server that does not send the store yet', async () => {
    await show(reply({ ...dataOf('delivering'), pickup: undefined }));
    expect(screen.getByTestId('map')).toHaveAttribute('data-store', '');
  });
});

describe('asking', () => {
  it('asks again after next_poll_s with the tag it has, past the HTTP cache', async () => {
    await show(reply(dataOf('delivering')));
    // The browser's cache would turn a 304 into the stored answer with its old age_s
    expect(lastSent()).toMatchObject({ adapter: 'fetch', fetchOptions: { cache: 'no-store' } });
    expect(lastSent().headers).toBeUndefined();
    answer = same;
    await after(14);
    expect(asked()).toHaveLength(1);
    await after(2);
    expect(asked()).toHaveLength(2);
    expect(lastSent().headers).toEqual({ 'If-None-Match': 'W/"a"' });
    expect(lastSent().validateStatus?.(304)).toBe(true);
    expect(screen.getByTestId('map')).toBeInTheDocument();
  });

  it('asks once a minute when the server is busy', async () => {
    await show(reply(dataOf('pressure')));
    await after(58);
    expect(asked()).toHaveLength(1);
    await after(3);
    expect(asked()).toHaveLength(2);
  });

  it.each(['finished', 'unavailable'])('stops at %s', async (name) => {
    await show(reply(dataOf(name)));
    await after(600);
    await setHidden(true);
    await after(600);
    await setHidden(false);
    expect(asked()).toHaveLength(1);
  });

  it.each([
    ['unavailable', reply(dataOf('unavailable'))],
    ['a state this app does not know', reply({ ...dataOf('waiting'), state: 'teleported' })],
    ['not an answer of this route', reply([])],
    ['501', refused(501, { success: false, data: { reason: 'not_implemented' } })],
    ['404', refused(404, courierFixture('order.tracking.404.not_found').response)],
    ['403', refused(403)],
  ])('%s: no element and no further request', async (_name, first) => {
    const { container } = await show(first);
    await after(600);
    expect(container).toBeEmptyDOMElement();
    expect(asked()).toHaveLength(1);
    expect(get.mock.calls).toHaveLength(1);
  });

  it.each([
    { type: 'pickup', order_type: 'pickup' } as const,
    { status: 'preparing' } as const,
    { status: 'ready' } as const,
    { status: 'delivered' } as const,
  ])('asks nothing for %o', async (over) => {
    const { container } = await show(reply(dataOf('delivering')), { ...ORDER, ...over });
    expect(container).toBeEmptyDOMElement();
    expect(get).not.toHaveBeenCalled();
  });

  it('asks nothing while the page is hidden, and at once when it is back', async () => {
    await show(reply(dataOf('delivering')));
    await setHidden(true);
    await after(90);
    expect(asked()).toHaveLength(1);
    await setHidden(false);
    expect(asked()).toHaveLength(2);
  });

  it('asks nothing for a new status that came while the page was hidden', async () => {
    const { change } = await show(reply(dataOf('waiting')), { ...ORDER, status: 'courier_assigned' });
    await setHidden(true);
    await change({ status: 'on_the_way' });
    await after(60);
    expect(asked()).toHaveLength(1);
    await setHidden(false);
    expect(asked()).toHaveLength(2);
  });

  it('asks less often while the server does not answer', async () => {
    await show(reply(dataOf('waiting')));
    answer = refused(429);
    await after(16);
    expect(asked()).toHaveLength(2);
    await after(25);
    expect(asked()).toHaveLength(2);
    await after(10);
    expect(asked()).toHaveLength(3);
  });
});

describe('an old place is never shown', () => {
  it('counts the age on through 304s and hides the point after 120 s', async () => {
    await show(reply(dataOf('delivering')));
    answer = same;
    await after(100); // 114 s old
    expect(screen.getByTestId('map')).toBeInTheDocument();
    await after(12);
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent("Kuryer bilan hozir aloqa yo'q");
    expect(words()).not.toContain('Taxminan');
  });

  it('asks without the tag before the point grows old: a courier who stands still has a fresh time under the same tag', async () => {
    await show(reply(dataOf('delivering')));
    answer = () => (lastSent().headers ? same() : reply({ ...dataOf('delivering'), position: { ...(dataOf('delivering').position as Data), age_s: 5 } })());
    await after(200);
    expect(screen.getByTestId('map')).toBeInTheDocument();
    expect(asked().filter(([, sent]) => !(sent as Sent).headers).length).toBeLessThan(5);
  });

  it('shows the point of a phone the server slowed down for as long as the server says', async () => {
    const slowed = (over: Data) => ({ ...dataOf('delivering'), position: { ...(dataOf('delivering').position as Data), ...over } });
    await show(reply(slowed({ age_s: 0, visible_s: 300 })));
    // Every answer in full says the same place again: the next batch is minutes away
    const from = Date.now();
    answer = () => reply(slowed({ age_s: Math.round((Date.now() - from) / 1000), visible_s: 300 }))();
    await after(290);
    expect(screen.getByTestId('map')).toBeInTheDocument();
    answer = same;
    await after(16);
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent("Kuryer bilan hozir aloqa yo'q");
  });

  it('does not come and go while the server is busy: a point of a minute ago, asked for once a minute', async () => {
    const from = Date.now();
    // A batch every 60 seconds, half a minute after the page asked, one of them lost; the tag changes with every point
    const batch = () => { const last = Math.floor((Date.now() - from + 30_000) / 60_000); return last === 4 ? 3 : last; };
    const now: Answer = () => reply({ ...dataOf('pressure'), position: { ...(dataOf('pressure').position as Data), age_s: Math.round((Date.now() - from) / 1000) + 30 - batch() * 60 } }, `W/"${batch()}"`)();
    await show(now);
    answer = () => (lastSent().headers?.['If-None-Match'] === `W/"${batch()}"` ? same() : now());
    for (let s = 0; s < 420; s += 5) {
      await after(5);
      expect(screen.queryByTestId('map'), `${s} s`).toBeInTheDocument();
    }
  });

  it('one refused request of a busy server says nothing about the connection yet', async () => {
    await show(reply({ ...dataOf('waiting'), next_poll_s: 60 }));
    answer = refused(503);
    await after(150);
    expect(screen.getByRole('status')).toHaveTextContent('Kuryer kutilmoqda');
    await after(40);
    expect(screen.getByRole('status')).not.toHaveTextContent('Kuryer kutilmoqda');
  });

  it('takes two minutes for a server that does not say how long, and for a senseless number', async () => {
    for (const visible_s of [undefined, 'x', -1, 1e9]) {
      const view = await show(reply({ ...dataOf('delivering'), position: { ...(dataOf('delivering').position as Data), visible_s } }));
      answer = same;
      await after(100);
      expect(screen.getByTestId('map')).toBeInTheDocument();
      await after(12);
      expect(screen.queryByTestId('map')).not.toBeInTheDocument();
      view.unmount();
      client.clear();
    }
  });

  it('keeps "at your door" without the map when only the point is old', async () => {
    await show(reply(dataOf('arrived')));
    answer = same;
    await after(115);
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Sardor eshigingiz oldida');
  });

  it('does not show the place of before when the page comes back', async () => {
    await show(reply(dataOf('delivering')));
    await setHidden(true);
    await after(300);
    answer = () => new Promise(() => {});
    await setHidden(false);
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent('Yangilanmoqda');
  });

  it("does not blame the courier for the customer's own connection", async () => {
    await show(reply(dataOf('delivering')));
    answer = offline;
    await after(180);
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
    expect(screen.getByRole('status')).toHaveTextContent("Ma'lumot yangilanmadi");
  });
});

describe('after the delivery or with another courier', () => {
  it('has nothing of the courier from the moment the server says finished, and reads the orders again', async () => {
    const invalidate = vi.spyOn(client, 'invalidateQueries');
    await show(reply(dataOf('delivering')));
    expect(invalidate).not.toHaveBeenCalled();
    answer = reply(dataOf('finished'), 'W/"b"');
    await after(16);
    expect(words()).toBe('Buyurtma yakunlandi');
    expect(invalidate).toHaveBeenCalledWith({ queryKey: ['orders'] });
    expect(invalidate).toHaveBeenCalledTimes(1);
  });

  it('goes with the order itself, before any answer', async () => {
    const { change, container } = await show(reply(dataOf('delivering')));
    await change({ status: 'delivered' });
    expect(container).toBeEmptyDOMElement();
  });

  it('drops the courier of the status before while the new answer is on its way', async () => {
    const { change } = await show(reply(dataOf('delivering')));
    answer = () => new Promise(() => {});
    await change({ status: 'courier_assigned' });
    expect(screen.queryByText(/Sardor/)).not.toBeInTheDocument();
    expect(screen.queryByTestId('map')).not.toBeInTheDocument();
  });

  it('asks at once when the order changed under the same status', async () => {
    const { change } = await show(reply(dataOf('delivering')));
    answer = reply(dataOf('waiting'), 'W/"c"');
    await change({ updated_at: '2026-12-28T10:00:00.000000Z' });
    expect(screen.queryByText(/Sardor/)).not.toBeInTheDocument();
    expect(asked()).toHaveLength(2);
  });

  it('asks no more for such a change where nothing is followed', async () => {
    const { change } = await show(reply(dataOf('unavailable')));
    await change({ updated_at: '2026-12-28T10:00:00.000000Z' });
    expect(asked()).toHaveLength(1);
  });
});
