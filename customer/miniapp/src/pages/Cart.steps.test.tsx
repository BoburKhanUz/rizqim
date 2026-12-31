import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { createMemoryRouter, RouterProvider } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { resetPressTimes } from '../hooks/pressTimes';
import type { AddressLocationValue } from '../features/address/types';
import { useSubPage } from '../lib/subPage';
import api from '../services/api';
import { useAddressStore } from '../store/useAddressStore';
import { useAuthStore } from '../store/authStore';
import { useCartStore } from '../store/cartStore';
import { useLanguageStore } from '../store/languageStore';
import { fakePreview } from '../test/checkoutPreview';
import { makeProduct, makeStore, makeUser, makeVariant } from '../test/factories';
import { failedRequest } from '../test/httpErrors';
import { openPayment } from '../test/cartSteps';
import type { StoreListItem } from '../types';
import Cart from './Cart';

// The screens the cart opens over itself: the payment, the addresses, the address on the map

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
const { post, previewPost, offline } = vi.hoisted(() => ({ post: vi.fn(), previewPost: vi.fn(), offline: { value: false } }));
vi.mock('../platform/hooks', async (importOriginal) => ({ ...(await importOriginal<typeof import('../platform/hooks')>()), useOffline: () => ({ offline: offline.value }) }));
vi.mock('../services/api', () => ({
  default: { get: vi.fn(), post: (url: string, ...rest: unknown[]) => (url === '/orders/preview' ? previewPost(url, ...rest) : post(url, ...rest)) },
}));
// The map itself has tests of its own: here a press puts the pin
vi.mock('../features/address/AddressLocationField', () => ({
  default: ({ onChange }: { onChange: (value: AddressLocationValue) => void }) => (
    <button type="button" onClick={() => onChange({ address: 'Bobur 9', lat: 41.3, lng: 69.3 })}>pin</button>
  ),
}));

const LAVASH = makeProduct({ id: 1, variants: [makeVariant({ id: 1, uuid: 'lavash', product_id: 1, price: '25000.00', stock: 50 })] });
const STORE: StoreListItem = {
  ...makeStore({ id: 1, payment_settings: { cash: { enabled: true }, click: { enabled: true } } as never }),
  branches: [{ id: 5, store_id: 1, name: 'Asosiy filial', latitude: 41.31, longitude: 69.28, radius_km: 10, address: 'Amir Temur 1', phone: null }],
};
const HOME = { id: 1, title: 'Uy', address: 'Chilonzor 12', lat: 41.27, lng: 69.21, is_default: true };
const WORK = { id: 2, title: 'Ish', address: 'Navoiy 3', lat: 41.28, lng: 69.22, is_default: false, apartment: '7' };

let zoneMinimum = '0.00';

const flush = () => act(async () => {
  await new Promise((resolve) => setTimeout(resolve, 0));
  await new Promise((resolve) => setTimeout(resolve, 0));
});

async function open(entries = ['/', '/cart']) {
  const router = createMemoryRouter([{ path: '/', element: <p>home</p> }, { path: '/cart', element: <Cart /> }], { initialEntries: entries });
  render(
    <QueryClientProvider client={new QueryClient()}>
      <RouterProvider router={router} />
      <MainButtonHost />
    </QueryClientProvider>,
  );
  await flush();
  return router;
}
const where = (router: Awaited<ReturnType<typeof open>>) => router.state.location.pathname + router.state.location.search;
const mainButton = () => within(screen.getByTestId('main-button')).getByRole('button');
const press = async (element: HTMLElement) => {
  fireEvent.click(element);
  await flush();
};
const addressRow = () => within(screen.getByRole('region', { name: 'Yetkazib berish manzili' })).getAllByRole('button')[0];

beforeEach(() => {
  zoneMinimum = '0.00';
  offline.value = false;
  useLanguageStore.setState({ language: 'uz' });
  vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
  useAuthStore.getState().setAuth('token', makeUser({ balance: '0.00' }), makeStore(), false);
  useCartStore.setState({
    items: [{ id: '1-lavash', productId: 1, variantId: 'lavash', storeId: '1', name: 'Lavash (Standart)', price: 25000, quantity: 1 }],
    storeName: 'Evos', storeAddress: 'Asosiy filial', checkoutAttempt: null,
  });
  useAddressStore.setState({ addresses: [HOME, WORK], selectedAddressId: 1 });
  post.mockReset().mockResolvedValue({ data: { success: true, data: { order_number: 'A100' } } });
  previewPost.mockReset().mockImplementation(fakePreview({ products: () => [LAVASH], deliveryPrice: () => 10000 }));
  vi.mocked(api.get).mockImplementation((url) => {
    if (url === '/stores') return Promise.resolve({ data: { success: true, data: [STORE] } });
    if (url.startsWith('/catalog/availability')) return Promise.resolve({ data: { success: true, data: { store_id: 1, branches: [] } } });
    if (url.startsWith('/catalog')) return Promise.resolve({ data: { success: true, data: { products: [LAVASH] } } });
    if (url === '/delivery/quote') {
      return Promise.resolve({ data: { success: true, data: {
        zone: { id: 7, name: 'Markaz', delivery_price: '10000.00', min_order_amount: '0.00', free_delivery_from: null, eta_minutes: 40 },
        branch: { id: 5, name: 'Asosiy filial', distance_km: 1.2 },
        delivery_price: '10000.00', min_order_amount: zoneMinimum, free_delivery_applies: false, meets_min_order: zoneMinimum === '0.00', eta: { minutes: 40 },
      } } });
    }
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
});

describe('Cart: the payment', () => {
  it('opens over the cart, hides the tabs, and "Tayyor" leads back with what was chosen; it never places the order', async () => {
    const router = await open();
    expect(useSubPage.getState().open).toBeNull();

    await press(screen.getByRole('button', { name: /^Click/ }));
    expect(where(router)).toBe('/cart?step=payment');
    expect(screen.getByRole('heading', { name: "To'lov" })).toBeInTheDocument();
    expect(useSubPage.getState().open).toBe('step');
    expect(screen.getByTestId('checkout-total')).toHaveTextContent("35 000 so'm");

    fireEvent.click(screen.getByRole('radio', { name: /naqd/i }));
    expect(mainButton()).toHaveTextContent(/^Tayyor$/);
    await press(mainButton());

    expect(where(router)).toBe('/cart');
    expect(useSubPage.getState().open).toBeNull();
    // The second tap of a double one lands on "Buyurtma berish", which stands there now
    expect(mainButton()).toHaveTextContent(/^Buyurtma berish/);
    await press(mainButton());
    expect(post).not.toHaveBeenCalled();

    resetPressTimes(); // a moment later
    await press(mainButton());
    expect(post.mock.calls[0][1]).toMatchObject({ payment_method: 'cash' });
  });

  describe('a promo code that was typed and not applied', () => {
    const field = () => screen.getByRole('textbox', { name: 'Promo-kod' });
    const type = (code: string) => fireEvent.change(field(), { target: { value: code } });
    const validations = () => post.mock.calls.filter(([url]) => url === '/promo/validate');
    const answer = (validate: () => Promise<unknown>) =>
      post.mockImplementation((url: string) => (url === '/promo/validate' ? validate() : Promise.resolve({ data: { success: true, data: { order_number: 'A100' } } })));

    it('is applied by "Tayyor", which then leads back; the order goes with it', async () => {
      answer(() => Promise.resolve({ data: { success: true, data: { code: 'LAVASH', type: 'percentage', amount: 10 } } }));
      const router = await open();
      await openPayment();
      type('lavash');
      await press(mainButton());

      expect(validations()).toHaveLength(1);
      expect(validations()[0][1]).toMatchObject({ code: 'LAVASH' });
      expect(where(router)).toBe('/cart');
      resetPressTimes();
      await waitFor(() => expect(mainButton()).toBeEnabled());
      await press(mainButton());
      expect(post.mock.lastCall?.[1]).toMatchObject({ promo_code: 'LAVASH' });
    });

    it('refused, it is said and nothing is left; with the field empty one may leave', async () => {
      answer(() => Promise.reject(failedRequest(422, { success: false, message: 'Bunday promo-kod yo\'q' }, '/promo/validate')));
      const router = await open();
      await openPayment();
      type('XATO');
      await press(mainButton());
      expect(screen.getByRole('alert')).toHaveTextContent("Bunday promo-kod yo'q");
      expect(where(router)).toBe('/cart?step=payment');

      type('');
      await press(mainButton());
      expect(where(router)).toBe('/cart');
      expect(validations()).toHaveLength(1);
    });

    it('still being asked about when the person goes back by themselves: they are not taken one more step back', async () => {
      let say: (value: unknown) => void = () => {};
      answer(() => new Promise((resolve) => { say = resolve; }));
      const router = await open();
      await openPayment();
      type('LAVASH');
      await press(mainButton());
      expect(mainButton()).toBeDisabled();
      await act(() => router.navigate(-1));
      // The order waits for the answer too, and shows that it does
      expect(mainButton()).toHaveTextContent(/^Buyurtma berish/);
      expect(mainButton()).toHaveAttribute('aria-busy', 'true');
      expect(mainButton()).toBeDisabled();
      await act(async () => say({ data: { success: true, data: { code: 'LAVASH', type: 'percentage', amount: 10 } } }));
      await flush();
      expect(where(router)).toBe('/cart');
      await waitFor(() => expect(mainButton()).toBeEnabled());
    });

    it.each([
      ['uz', "Promo-kodni tekshirib bo'lmadi. Internetni tekshirib, qayta urinib ko'ring."],
      ['ru', 'Не удалось проверить промокод. Проверьте интернет и попробуйте ещё раз.'],
      ['en', 'The promo code could not be checked. Check your connection and try again.'],
    ] as const)('without an answer it does not say that the code is bad, and can be tried again (%s)', async (language, words) => {
      answer(() => Promise.reject(failedRequest(undefined, undefined, '/promo/validate')));
      const router = await open();
      await openPayment();
      type('LAVASH');
      act(() => useLanguageStore.setState({ language }));
      await press(mainButton());
      expect(screen.getByRole('alert')).toHaveTextContent(words);
      expect(where(router)).toBe('/cart?step=payment');

      answer(() => Promise.resolve({ data: { success: true, data: { code: 'LAVASH', type: 'percentage', amount: 10 } } }));
      await press(mainButton());
      expect(where(router)).toBe('/cart');
      expect(validations()).toHaveLength(2);
    });
  });

  it('takes the back of the browser, the phone and Telegram as "back to the cart"', async () => {
    const router = await open();
    await press(screen.getByRole('button', { name: /^Click/ }));
    await act(() => router.navigate(-1));

    expect(where(router)).toBe('/cart');
    expect(screen.getByRole('heading', { name: 'Savat' })).toBeInTheDocument();
  });

  it('opened by its own address it still leads to the cart, and with an empty cart there is no payment', async () => {
    const router = await open(['/cart?step=payment']);
    await press(mainButton());
    expect(where(router)).toBe('/cart');

    useCartStore.setState({ items: [] });
    await act(() => router.navigate('/cart?step=payment'));
    await waitFor(() => expect(where(router)).toBe('/cart'));
    expect(screen.getByRole('heading', { name: "Savat bo'sh" })).toBeInTheDocument();
  });
});

describe('Cart: the address', () => {
  it('lists the saved ones; a press on one takes it and leads back', async () => {
    const router = await open();
    await press(addressRow());
    expect(where(router)).toBe('/cart?step=address');
    expect(screen.getByRole('radio', { name: /Chilonzor 12/ })).toBeChecked();

    await press(screen.getByRole('radio', { name: /Navoiy 3/ }));
    expect(where(router)).toBe('/cart');
    expect(useAddressStore.getState().selectedAddressId).toBe(2);
    expect(screen.getByTestId('address-details')).toHaveTextContent('7-xonadon');
  });

  it('a new one is marked on the map, saved, taken, and leads all the way back to the cart', async () => {
    const router = await open();
    await press(addressRow());
    await press(mainButton()); // "Yangi manzil qo'shish"
    expect(where(router)).toBe('/cart?step=map');
    expect(mainButton()).toBeDisabled();

    await press(screen.getByRole('button', { name: 'pin' }));
    fireEvent.click(screen.getByRole('radio', { name: 'Ish' }));
    fireEvent.change(screen.getByRole('textbox', { name: /Xonadon/ }), { target: { value: '12' } });
    expect(mainButton()).toHaveTextContent('Manzilni saqlash');
    await press(mainButton());

    expect(where(router)).toBe('/cart');
    expect(router.state.historyAction).toBe('POP'); // no steps are left behind in the history
    const { addresses, selectedAddressId } = useAddressStore.getState();
    expect(addresses).toHaveLength(3);
    expect(addresses.find((address) => address.id === selectedAddressId)).toMatchObject({ title: 'Ish', address: 'Bobur 9', lat: 41.3, lng: 69.3, apartment: '12', is_default: false });
  });

  it('a saved one is changed in place', async () => {
    const router = await open();
    await press(addressRow());
    await press(screen.getByRole('button', { name: 'Manzilni tahrirlash: Ish' }));
    expect(where(router)).toBe('/cart?step=map&id=2');
    expect(screen.getByRole('radio', { name: 'Ish' })).toBeChecked();
    expect(screen.getByRole('textbox', { name: /Xonadon/ })).toHaveValue('7');

    fireEvent.change(screen.getByRole('textbox', { name: /Qavat/ }), { target: { value: '3' } });
    await press(mainButton());
    expect(where(router)).toBe('/cart');
    expect(useAddressStore.getState().addresses).toHaveLength(2);
    expect(useAddressStore.getState().addresses.find((address) => address.id === 2)).toMatchObject({ title: 'Ish', address: 'Navoiy 3', apartment: '7', floor: '3' });
    expect(useAddressStore.getState().selectedAddressId).toBe(2);
  });

  it('without any address the row leads straight to the map', async () => {
    useAddressStore.setState({ addresses: [], selectedAddressId: null });
    const router = await open();
    await press(addressRow());
    expect(where(router)).toBe('/cart?step=map');
  });
});

describe('Cart: without a connection', () => {
  it('what needs no server can be pressed, and so can "Tayyor" with a promo code, which then says why not; the order waits', async () => {
    post.mockRejectedValue(failedRequest(undefined, undefined, '/promo/validate'));
    const router = await open();
    offline.value = true;
    await press(screen.getByRole('button', { name: /^Click/ }));
    expect(mainButton()).toHaveTextContent('Tayyor');
    expect(mainButton()).toBeEnabled();
    fireEvent.change(screen.getByRole('textbox', { name: 'Promo-kod' }), { target: { value: 'LAVASH' } });
    await press(mainButton());
    expect(screen.getByRole('alert')).toHaveTextContent("Promo-kodni tekshirib bo'lmadi");
    expect(where(router)).toBe('/cart?step=payment');
    expect(mainButton()).toBeEnabled();
    fireEvent.change(screen.getByRole('textbox', { name: 'Promo-kod' }), { target: { value: '' } });
    await press(mainButton());
    expect(where(router)).toBe('/cart');
    expect(mainButton()).toBeDisabled();

    await press(addressRow());
    expect(mainButton()).toHaveTextContent("Yangi manzil qo'shish");
    await press(mainButton());
    await press(screen.getByRole('button', { name: 'pin' }));
    expect(mainButton()).toHaveTextContent('Manzilni saqlash');
    await press(mainButton());
    expect(where(router)).toBe('/cart');
    expect(useAddressStore.getState().addresses).toHaveLength(3);
  });

  it('a sold-out dish can be taken out', async () => {
    const answer = vi.mocked(api.get).getMockImplementation()!;
    const gone = makeProduct({ id: 1, variants: [makeVariant({ id: 1, uuid: 'lavash', product_id: 1, price: '25000.00', stock: 0 })] });
    vi.mocked(api.get).mockImplementation((url, ...rest) => (/^\/catalog(\?|$)/.test(url) ? Promise.resolve({ data: { success: true, data: { products: [gone] } } }) : answer(url, ...rest)));
    offline.value = true;
    await open();
    expect(mainButton()).toHaveTextContent('Tugaganini olib tashlash');
    await press(mainButton());
    expect(useCartStore.getState().items).toEqual([]);
  });
});

describe('Cart: more dishes', () => {
  const COLA = makeProduct({ id: 2, name: 'Cola', variants: [makeVariant({ id: 2, uuid: 'cola', product_id: 2, price: '8000.00', stock: 50 })] });
  const more = () => screen.getByRole('region', { name: "Yana nimadir qo'shasizmi?" });
  const isBefore = (one: HTMLElement, other: HTMLElement) => (one.compareDocumentPosition(other) & Node.DOCUMENT_POSITION_FOLLOWING) !== 0;

  beforeEach(() => {
    const answer = vi.mocked(api.get).getMockImplementation()!;
    vi.mocked(api.get).mockImplementation((url, ...rest) => (/^\/catalog(\?|$)/.test(url) ? Promise.resolve({ data: { success: true, data: { products: [LAVASH, COLA] } } }) : answer(url, ...rest)));
  });

  it('come first where they are the way on: the sum is too small', async () => {
    zoneMinimum = '30000.00';
    await open();
    expect(screen.getByText("Yana 5 000 so'm yetmayapti")).toBeInTheDocument();
    expect(isBefore(more(), addressRow())).toBe(true);
  });

  it('stand below where a delivery goes and how it is paid', async () => {
    await open();
    expect(isBefore(addressRow(), more())).toBe(true);
    expect(isBefore(screen.getByRole('button', { name: /^Click/ }), more())).toBe(true);
  });
});

describe('Cart: the note', () => {
  it('opens in its row and goes with the order', async () => {
    await open();
    const row = screen.getByRole('button', { name: /^Restoran va kuryerga izoh/ });
    expect(row).toHaveAttribute('aria-expanded', 'false');
    await press(row);
    fireEvent.change(screen.getByRole('textbox', { name: /izoh/i }), { target: { value: "Achchiq qo'shmang" } });
    await press(row);
    expect(row).toHaveTextContent("Achchiq qo'shmang");
    await press(mainButton());
    expect(JSON.stringify(post.mock.calls[0][1])).toContain("Achchiq qo'shmang");
  });
});

describe('Cart: the order is placed', () => {
  it('says what was ordered, for how much and when it comes', async () => {
    await open();
    await press(mainButton());
    expect(screen.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeInTheDocument();
    const card = screen.getByText('Evos').closest('dl')!;
    expect(card).toHaveTextContent('A100');
    expect(card).toHaveTextContent("35 000 so'm");
    expect(card).toHaveTextContent('40');
    expect(useSubPage.getState().open).toBe('end');
  });
});
