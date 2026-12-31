import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { DialogHost } from '../components/ui/DialogHost';
import { resetPressTimes } from '../hooks/pressTimes';
import { waits } from '../lib/checkoutAttempt';
import { useDialogQueue } from '../lib/dialogs';
import { useSubPage } from '../lib/subPage';
import { platform } from '../platform';
import api from '../services/api';
import { useAddressStore } from '../store/useAddressStore';
import { useAuthStore } from '../store/authStore';
import { useCartStore } from '../store/cartStore';
import { useLanguageStore } from '../store/languageStore';
import { failedRequest } from '../test/httpErrors';
import { fakePreview } from '../test/checkoutPreview';
import { makeProduct, makeStore, makeUser, makeVariant } from '../test/factories';
import Cart from './Cart';
import placed from '../../../../packages/api-spec/fixtures/customer/attempts.200.placed.json';
import inProgress from '../../../../packages/api-spec/fixtures/customer/attempts.200.in_progress.json';
import notFound from '../../../../packages/api-spec/fixtures/customer/attempts.404.json';
import notBuilt from '../../../../packages/api-spec/fixtures/customer/error.501.json';
import abandoned from '../../../../packages/api-spec/fixtures/customer/order.409.attempt_abandoned.json';
import deletionPending from '../../../../packages/api-spec/fixtures/customer/write.409.deletion_pending.json';

// The cart when the answer to POST /orders is lost, late or found again (docs/PHASE9_PLAN.md 3.3)

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
const { post, previewPost } = vi.hoisted(() => ({ post: vi.fn(), previewPost: vi.fn() }));
vi.mock('../services/api', () => ({
  default: { get: vi.fn(), post: (url: string, ...rest: unknown[]) => (url === '/orders/preview' ? previewPost(url, ...rest) : post(url, ...rest)) },
}));
const get = vi.mocked(api.get);

const LAVASH = makeProduct({ id: 1, variants: [makeVariant({ id: 1, uuid: 'lavash', product_id: 1, price: '25000.00', stock: 50 })] });
const BRANCH = { id: 5, store_id: 1, name: 'Asosiy filial', latitude: 41.31, longitude: 69.28, radius_km: 10, address: 'Amir Temur 1', phone: null };
const STORE = { ...makeStore({ id: 1, payment_settings: { cash: { enabled: true } }, delivery_fee: 10000 }), branches: [BRANCH] };
const QUOTE = {
  zone: { id: 7, name: 'Markaz', delivery_price: '10000.00', min_order_amount: '0.00', free_delivery_from: null, eta_minutes: 40 },
  branch: { id: 5, name: 'Asosiy filial', distance_km: 1.2 },
  delivery_price: '10000.00', min_order_amount: '0.00', free_delivery_applies: false, meets_min_order: true, eta: { minutes: 40 },
};

let attempts: () => Promise<unknown>;
const lost = () => Promise.reject(failedRequest(undefined, undefined, '/orders'));
const refuse = (status: number, body: unknown) => () => Promise.reject(failedRequest(status, body, '/x'));
const asked = () => get.mock.calls.filter(([url]) => url.startsWith('/checkout/attempts/')).length;

function serve() {
  get.mockImplementation((url) => {
    if (url === '/stores') return Promise.resolve({ data: { success: true, data: [STORE] } });
    if (url.startsWith('/catalog/availability')) return Promise.resolve({ data: { success: true, data: { store_id: 1, branches: [] } } });
    if (url.startsWith('/catalog')) return Promise.resolve({ data: { success: true, data: { products: [LAVASH] } } });
    if (url === '/delivery/quote') return Promise.resolve({ data: { success: true, data: QUOTE } });
    if (url.startsWith('/checkout/attempts/')) return attempts();
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
}

const turn = () => act(async () => {
  await new Promise((resolve) => setTimeout(resolve, 0));
  await new Promise((resolve) => setTimeout(resolve, 0));
});
const settle = async () => {
  await act(async () => { await new Promise((resolve) => setTimeout(resolve, 600)); });
  await turn();
};

const Where = () => {
  const { pathname, search } = useLocation();
  return <p data-testid="where">{pathname + search}</p>;
};

async function openCart(at = '/cart') {
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter initialEntries={[at]}>
        <Routes>
          <Route path="/cart" element={<Cart />} />
          <Route path="/orders" element={<p>orders page</p>} />
        </Routes>
        <Where />
        <MainButtonHost />
        <DialogHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await turn();
}
const orderButton = () => screen.getByRole('button', { name: /^Buyurtma berish/ });
const press = async () => {
  resetPressTimes(); // each a press of its own, not the second tap of a double one
  fireEvent.click(orderButton());
  await turn();
};
const lastAlert = () => useDialogQueue.getState().queue.at(-1)?.message;
const keys = () => post.mock.calls.filter(([url]) => url === '/orders').map((call) => (call[2] as { headers: Record<string, string> }).headers['Idempotency-Key']);
const CONFIRMED = { name: 'Buyurtma qabul qilindi!' };

beforeEach(() => {
  waits.poll = 0;
  waits.tries = 3;
  vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
  useDialogQueue.setState({ queue: [] });
  useAuthStore.getState().setAuth('token', makeUser({ balance: '0.00' }), makeStore(), false);
  useCartStore.setState({
    items: [{ id: '1-lavash', productId: 1, variantId: 'lavash', storeId: '1', name: 'Lavash (Standart)', price: 25000, quantity: 1 }],
    storeName: 'Evos', storeAddress: 'Asosiy filial', checkoutAttempt: null,
  });
  useAddressStore.setState({ addresses: [{ id: 1, title: 'Uy', address: 'Chilonzor 12', lat: 41.27, lng: 69.21, is_default: true }], selectedAddressId: 1 });
  attempts = refuse(404, notFound);
  serve();
  post.mockReset().mockResolvedValue({ data: { success: true, data: { order_number: 'A100' } } });
  previewPost.mockReset().mockImplementation(fakePreview({ products: () => [LAVASH], deliveryPrice: () => 10000 }));
});

describe('Cart: the answer to an order', () => {
  it('was lost: the order is found and shown, nothing is sent twice', async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } });
    await press();

    expect(screen.getByRole('heading', CONFIRMED)).toBeInTheDocument();
    expect(screen.getByText('#A-1042')).toBeInTheDocument();
    expect(keys()).toHaveLength(1);
    expect(useCartStore.getState().items).toEqual([]);
  });

  it('was lost and the app closed: on opening the cart again the order is shown, with no new key', async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    cleanup();
    useDialogQueue.setState({ queue: [] });

    attempts = () => Promise.resolve({ data: placed });
    await openCart();
    expect(screen.getByRole('heading', { name: "To'lov kutilmoqda" })).toBeInTheDocument();
    expect(screen.getByText('#A-1042')).toBeInTheDocument();
    expect(keys()).toHaveLength(1);
    expect(useCartStore.getState().items).toEqual([]);
  });

  it('is found while the payment is open and the cart holds something else: the order is shown in the cart’s place', async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    cleanup();
    useDialogQueue.setState({ queue: [] });
    useCartStore.setState({ items: useCartStore.getState().items.map((item) => ({ ...item, quantity: 3 })) });

    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } });
    await openCart('/cart?step=payment');
    expect(screen.getByRole('heading', CONFIRMED)).toBeInTheDocument();
    expect(screen.getByTestId('where')).toHaveTextContent(/^\/cart$/);
    expect(useSubPage.getState().open).toBe('end');
    expect(useCartStore.getState().items).toHaveLength(1);
  });

  it('never came because the request did not arrive: says so, the cart stays, a fresh key goes', async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    cleanup();
    useDialogQueue.setState({ queue: [] });

    attempts = refuse(404, notFound);
    await openCart();
    expect(screen.getByTestId('checkout-attempt')).toHaveTextContent('Buyurtma yuborilmagan');
    expect(useCartStore.getState().items).toHaveLength(1);
    await press();
    expect(keys()).toHaveLength(2);
    // "Not placed" killed the first key (docs/PHASE9_PLAN.md 3.3)
    expect(keys()[1]).not.toBe(keys()[0]);
  });

  it('says that the key is dead: nothing was sent, and the next press works', async () => {
    await openCart();
    post.mockImplementationOnce(refuse(409, abandoned));
    await press();
    expect(screen.getByTestId('checkout-attempt')).toHaveTextContent('Buyurtma yuborilmagan');
    await press();
    expect(screen.getByRole('heading', CONFIRMED)).toBeInTheDocument();
    expect(new Set(keys()).size).toBe(2);
  });

  it.each(['delivered', 'canceled'])('was lost and the order is over by now (%s): it is not shown as just placed', async (status) => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    useDialogQueue.setState({ queue: [] });
    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null, status } } });
    await press();
    expect(screen.getByText('orders page')).toBeInTheDocument();
    expect(lastAlert()).toContain('yopilgan');
    expect(keys()).toHaveLength(1);
    expect(useCartStore.getState().items).toHaveLength(1);
  });

  it('comes after the cart was left: the next visit shows the order', async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    cleanup();
    useDialogQueue.setState({ queue: [] });

    let answer = () => {};
    attempts = () => new Promise((resolve) => { answer = () => resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } }); });
    await openCart();
    cleanup();
    answer();
    await turn();
    expect(useCartStore.getState().items).toHaveLength(1);
    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } });
    await openCart();
    expect(screen.getByText('#A-1042')).toBeInTheDocument();
  });

  it('is still being worked on: waits, and locks the cart meanwhile', async () => {
    await openCart();
    waits.poll = 30;
    post.mockImplementationOnce(refuse(409, { message: 'x' }));
    let done = false;
    attempts = () => Promise.resolve({ data: done ? { ...placed, data: { ...placed.data, payment_url: null } } : inProgress });
    await press();
    expect(screen.getByTestId('checkout-attempt')).toHaveTextContent('tekshiryapmiz');
    resetPressTimes(); // not the second tap of a double one: the cart itself is locked
    fireEvent.click(orderButton());
    done = true;
    await act(async () => { await new Promise((resolve) => setTimeout(resolve, 80)); });
    expect(screen.getByRole('heading', CONFIRMED)).toBeInTheDocument();
    expect(keys()).toHaveLength(1);
  });

  it('is asked for again when the app comes back to the front', async () => {
    let back = () => {};
    vi.spyOn(platform, 'lifecycle').mockReturnValue({ onActivated: (listener) => ((back = listener), () => {}), onBackground: () => () => {}, onForeground: () => () => {} });
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } });
    act(() => back());
    await turn();
    expect(screen.getByRole('heading', CONFIRMED)).toBeInTheDocument();
    expect(keys()).toHaveLength(1);
  });

  it('nothing is asked when no order is open', async () => {
    await openCart();
    await press();
    expect(screen.getByRole('heading', CONFIRMED)).toBeInTheDocument();
    expect(asked()).toBe(0);
  });
});

describe('Cart: another order while one is open', () => {
  const change = async () => {
    act(() => useCartStore.getState().updateQuantity('1-lavash', 2));
    await settle();
  };
  const loseOne = async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    useDialogQueue.setState({ queue: [] });
    await change();
  };

  it('shows the order that was made, keeps the changed cart and sends nothing', async () => {
    await loseOne();
    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } });
    await press();
    expect(keys()).toHaveLength(1);
    expect(screen.getByText('#A-1042')).toBeInTheDocument();
    expect(lastAlert()).toContain('Oldingi buyurtmangiz qabul qilingan');
    expect(useCartStore.getState().items[0].quantity).toBe(2);
  });

  it('only the address was changed: the order is shown, and that it is as it was first sent', async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    useDialogQueue.setState({ queue: [] });
    act(() => useAddressStore.setState({ addresses: [{ id: 1, title: 'Uy', address: 'Chilonzor 14', lat: 41.27, lng: 69.21, is_default: true }] }));
    await settle();
    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } });
    await press();
    expect(keys()).toHaveLength(1);
    expect(screen.getByText('#A-1042')).toBeInTheDocument();
    expect(lastAlert()).toContain('birinchi yuborganingizdek');
  });

  it('found when the app comes back, after the dishes were changed: says so, too', async () => {
    let back = () => {};
    vi.spyOn(platform, 'lifecycle').mockReturnValue({ onActivated: (listener) => ((back = listener), () => {}), onBackground: () => () => {}, onForeground: () => () => {} });
    await loseOne();
    attempts = () => Promise.resolve({ data: { ...placed, data: { ...placed.data, payment_url: null } } });
    act(() => back());
    await turn();
    expect(screen.getByText('#A-1042')).toBeInTheDocument();
    expect(lastAlert()).toContain('Oldingi buyurtmangiz qabul qilingan');
    expect(useCartStore.getState().items[0].quantity).toBe(2);
  });

  it('nobody can say anything, twice: the person may order anew, after a warning', async () => {
    await openCart();
    post.mockImplementationOnce(lost);
    attempts = lost;
    await press();
    useDialogQueue.setState({ queue: [] });
    await change();
    expect(screen.queryByRole('button', { name: 'Baribir yangisini berish' })).not.toBeInTheDocument();
    await press();
    fireEvent.click(screen.getByRole('button', { name: 'Baribir yangisini berish' }));
    await turn();
    expect(keys()).toHaveLength(1);
    fireEvent.click(screen.getByRole('button', { name: 'Yangisini berish' }));
    await turn();
    expect(screen.getByTestId('checkout-attempt')).toHaveTextContent('');
    await press();
    expect(keys()).toHaveLength(2);
    expect(keys()[1]).not.toBe(keys()[0]);
    expect(screen.getByRole('heading', CONFIRMED)).toBeInTheDocument();
  });

  it('is not sent without a connection to ask first', async () => {
    await loseOne();
    await press();
    expect(keys()).toHaveLength(1);
    expect(screen.getByTestId('checkout-attempt')).toHaveTextContent("noma'lum");
  });

  it('a server that cannot tell: only the person may start a new one', async () => {
    await loseOne();
    attempts = refuse(501, notBuilt);
    await press();
    expect(keys()).toHaveLength(1);
    fireEvent.click(screen.getByRole('button', { name: 'Buyurtmalarim' }));
    await turn();
    expect(screen.getByText('orders page')).toBeInTheDocument();
    expect(keys()).toHaveLength(1);
  });

  it('... and then it goes with a key of its own', async () => {
    await loseOne();
    attempts = refuse(501, notBuilt);
    await press();
    fireEvent.click(screen.getByRole('button', { name: 'Yangisini berish' }));
    await turn();
    expect(keys()).toHaveLength(2);
    expect(keys()[1]).not.toBe(keys()[0]);
  });
});

describe('Cart: what stops an order', () => {
  it('an outdated app: nothing is sent, and it says why', async () => {
    vi.spyOn(platform, 'update').mockResolvedValue('outdated');
    await openCart();
    await press();
    expect(keys()).toHaveLength(0);
    expect(screen.getByTestId('checkout-attempt')).toHaveTextContent('Ilova eskirgan');
    expect(useCartStore.getState().items).toHaveLength(1);
  });

  it('Telegram is never outdated', async () => {
    expect(await platform.update()).toBe('ok');
  });

  it('an account that waits for its deletion hears that, not "in progress"', async () => {
    await openCart();
    post.mockImplementationOnce(refuse(409, deletionPending));
    await press();
    expect(lastAlert()).toContain("o'chirishni bekor qiling");
  });
});

describe('Cart: one language at a time', () => {
  it.each([
    ['ru', 'Сейчас не принимает заказы'],
    ['en', 'Not taking orders now'],
  ] as const)('a store that takes no orders now (%s)', async (language, said) => {
    useLanguageStore.setState({ language });
    const read = get.getMockImplementation() as (url: string) => Promise<unknown>;
    get.mockImplementation((url) => (url.startsWith('/catalog?') || url === '/catalog' ? Promise.resolve({ data: { success: true, data: { store: { ...STORE, accepting_orders: false }, products: [LAVASH] } } }) : url === '/stores' ? Promise.resolve({ data: { success: true, data: [{ ...STORE, accepting_orders: false }] } }) : read(url)));
    await openCart();
    await settle();
    useLanguageStore.setState({ language: 'uz' });
    useLanguageStore.setState({ language });
    await turn();
    expect(document.body.textContent).toContain(said);
    expect(document.body.textContent).not.toContain('Hozir buyurtma qabul qilmayapti');
    useLanguageStore.setState({ language: 'uz' });
  });
});
