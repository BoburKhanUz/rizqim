import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { rememberPickupBranch } from '../lib/pickupBranch';
import api from '../services/api';
import { useAddressStore } from '../store/useAddressStore';
import { useAuthStore } from '../store/authStore';
import { useCartStore } from '../store/cartStore';
import { useLanguageStore } from '../store/languageStore';
import { fakePreview, type PreviewBody } from '../test/checkoutPreview';
import { makeProduct, makeStore, makeUser, makeVariant } from '../test/factories';
import { failedRequest } from '../test/httpErrors';
import type { BranchSummary, StoreListItem } from '../types';
import { openPayment } from '../test/cartSteps';
import Cart from './Cart';

// Round X2: a store that does not deliver to the selected address is not in GET /stores?for=checkout (the list is
// narrowed to the stores that deliver there). The cart then takes the store (its branches and payment settings) from its
// menu, GET /catalog?store_id=: pickup only, delivery switched off with the reason, the nearest branch preselected.

const { post, previewPost } = vi.hoisted(() => ({ post: vi.fn(), previewPost: vi.fn() }));
vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({
  default: { get: vi.fn(), post: (url: string, ...rest: unknown[]) => (url === '/orders/preview' ? previewPost(url, ...rest) : post(url, ...rest)) },
}));
vi.mock('../lib/analytics', () => ({ track: vi.fn(), screenOf: () => 'cart', setAnalyticsStartKind: vi.fn(), setAnalyticsUser: vi.fn() }));

const get = vi.mocked(api.get);

// The customer's pin is in Andijon tumani (40.80, 72.30); the store has a far branch (Asaka) and a near one (Andijon)
const FAR: BranchSummary = { id: 5, store_id: 1, name: 'Asaka filiali', latitude: 40.64, longitude: 72.24, radius_km: 3, address: 'Asaka 1', phone: null };
const NEAR: BranchSummary = { id: 6, store_id: 1, name: 'Andijon filiali', latitude: 40.78, longitude: 72.34, radius_km: 2, address: 'Bobur 7', phone: null };
const SETTINGS = { cash: { enabled: true }, delivery_enabled: true, pickup_enabled: true };
const STORE: StoreListItem = { ...makeStore({ id: 1, payment_settings: SETTINGS, delivery_fee: 10000, min_order: 0 }), branches: [FAR, NEAR] };
const OTHER: StoreListItem = { ...makeStore({ id: 2, payment_settings: SETTINGS }), branches: [{ ...FAR, id: 9, store_id: 2 }] };
const LAVASH = makeProduct({ id: 1, variants: [makeVariant({ id: 1, uuid: 'lavash', product_id: 1, price: '25000.00', stock: 50 })] });

// What GET /stores?for=checkout lists, and the store of the cart's menu
let listed: StoreListItem[];
let menuStore: Record<string, unknown>;
// What GET /delivery/quote answers: the server's own delivery rule (zones, whatever the branches' radius)
let quoteReply: () => Promise<unknown>;

const QUOTE = {
  zone: { id: 7, name: 'Tuman', delivery_price: '15000.00', min_order_amount: '0.00', free_delivery_from: null, eta_minutes: 50 },
  branch: { id: 6, name: 'Andijon filiali', distance_km: 4.1 },
  delivery_price: '15000.00', min_order_amount: '0.00', free_delivery_applies: false, meets_min_order: true, eta: { minutes: 50 },
};
const quoteRefused = (reason: string) => () =>
  Promise.reject(failedRequest(422, { success: false, message: 'Manzil yetkazib berish hududidan tashqarida.', data: { reason } }, '/delivery/quote'));

const flush = () => act(async () => {
  await new Promise((resolve) => setTimeout(resolve, 0));
  await new Promise((resolve) => setTimeout(resolve, 0));
});
const orderButton = () => screen.getByRole('button', { name: /^Buyurtma berish/ }) as HTMLButtonElement;
const lastPreview = () => previewPost.mock.calls.at(-1)?.[1] as PreviewBody;
const tab = (name: RegExp) => within(screen.getByRole('group', { name: 'Buyurtma turi' })).getByRole('button', { name }) as HTMLButtonElement;

async function renderCart() {
  get.mockImplementation((url) => {
    if (url === '/stores') return Promise.resolve({ data: { success: true, data: listed } });
    if (url.startsWith('/catalog/availability')) return Promise.resolve({ data: { success: true, data: { store_id: 1, branches: [] } } });
    if (url.startsWith('/catalog')) return Promise.resolve({ data: { success: true, data: { store: menuStore, products: [LAVASH] } } });
    if (url === '/delivery/quote') return quoteReply();
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
  render(
    <QueryClientProvider client={new QueryClient()}>
      <MemoryRouter>
        <Cart />
        <MainButtonHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

beforeEach(() => {
  vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
  vi.spyOn(console, 'error').mockImplementation(() => {});
  window.sessionStorage.clear();
  useAuthStore.getState().setAuth('token', makeUser({ balance: '0.00' }), makeStore(), false);
  useCartStore.setState({
    items: [{ id: '1-lavash', productId: 1, variantId: 'lavash', storeId: '1', name: 'Lavash (Standart)', price: 25000, quantity: 1 }],
    storeName: 'Andijon kabob',
    storeAddress: 'Bobur 7',
    checkoutAttempt: null,
  });
  useAddressStore.setState({
    addresses: [{ id: 1, title: 'Uy', address: 'Andijon tumani, Oq yor', lat: 40.8, lng: 72.3, is_default: true }],
    selectedAddressId: 1,
  });
  listed = [OTHER];
  quoteReply = quoteRefused('outside_zone');
  menuStore = { ...STORE, accepting_orders: true };
  post.mockReset();
  post.mockResolvedValue({ data: { success: true, data: { order_number: 'A100' } } });
  previewPost.mockReset();
  previewPost.mockImplementation(fakePreview({ products: () => [LAVASH], deliveryPrice: () => 15000 }));
});

afterEach(() => {
  useLanguageStore.setState({ language: 'uz' });
});

describe('Cart: a store that does not deliver to the address (pickup only)', () => {
  it('asks the checkout list for the selected address', async () => {
    await renderCart();

    expect(get).toHaveBeenCalledWith('/stores', { params: { for: 'checkout', lat: 40.8, lng: 72.3 } });
  });

  it('takes the branches from the menu, picks pickup at the nearest branch and places the order', async () => {
    await renderCart();

    expect(tab(/^Yetkazib berish/)).toBeDisabled();
    expect(tab(/^Yetkazib berish/)).toHaveTextContent('Bu manzilga yetkazilmaydi');
    expect(tab(/^Olib ketish/)).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByTestId('cart-out-of-area-note')).toHaveTextContent("Bu restoran tanlangan manzilingizga yetkazib bermaydi");
    // The nearest branch to the pin, not the first of the list
    expect((screen.getByRole('combobox', { name: /filial/i }) as HTMLSelectElement).value).toBe('6');
    await waitFor(() => expect(lastPreview()).toMatchObject({ store_id: 1, type: 'pickup', branch_id: 6 }));
    await waitFor(() => expect(orderButton()).toHaveTextContent("25 000 so'm"));

    fireEvent.click(orderButton());
    await flush();
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][1]).toMatchObject({ type: 'pickup', branch_id: 6, expected_total: '25000.00' });
  });

  it('preselects the branch the pickup list named for the store (the nearest one that works)', async () => {
    rememberPickupBranch(1, 5);
    await renderCart();

    await waitFor(() => expect(lastPreview()).toMatchObject({ type: 'pickup', branch_id: 5 }));
  });

  it('keeps the branch the customer picked', async () => {
    await renderCart();
    fireEvent.change(screen.getByRole('combobox', { name: /filial/i }), { target: { value: '5' } });
    await flush();

    await waitFor(() => expect(lastPreview()).toMatchObject({ type: 'pickup', branch_id: 5 }));
  });

  // Phase 8 (H2-F)
  it('shows a branch closed at this hour as closed, still to be picked for a later time, and starts at an open one', async () => {
    menuStore = { ...menuStore, branches: [{ ...FAR, is_open: true }, { ...NEAR, is_open: false }] };
    await renderCart();

    const options = within(screen.getByRole('combobox', { name: /filial/i })).getAllByRole('option');
    expect(options.map((option) => option.textContent)).toEqual([FAR.name, `${NEAR.name} (hozir yopiq)`]);
    await waitFor(() => expect(lastPreview()).toMatchObject({ type: 'pickup', branch_id: 5 }));
    expect(screen.queryByText(/· hozir yopiq/)).toBeNull();

    fireEvent.change(screen.getByRole('combobox', { name: /filial/i }), { target: { value: '6' } });
    await flush();
    expect(screen.getByText(/· hozir yopiq/)).toBeInTheDocument();
  });

  it('offers only the payment methods of the menu\'s store', async () => {
    menuStore = { ...menuStore, payment_settings: { ...SETTINGS, cash: { enabled: false }, click: { enabled: true } } };
    await renderCart();
    await openPayment();

    expect(screen.queryByRole('radio', { name: /naqd/i })).toBeNull();
    expect(screen.getByRole('radio', { name: /click/i })).toBeInTheDocument();
  });

  it('says the reason in Russian and English', async () => {
    useLanguageStore.setState({ language: 'ru' });
    await renderCart();
    expect(screen.getByTestId('cart-out-of-area-note')).toHaveTextContent('не доставляет');

    act(() => useLanguageStore.setState({ language: 'en' }));
    expect(screen.getByTestId('cart-out-of-area-note')).toHaveTextContent('does not deliver');
  });

  it('a store without delivery zones is out of reach by the radius list alone', async () => {
    quoteReply = quoteRefused('zones_not_configured');
    await renderCart();

    await waitFor(() => expect(tab(/^Yetkazib berish/)).toBeDisabled());
    expect(tab(/^Olib ketish/)).toHaveAttribute('aria-pressed', 'true');
  });

  it('a store that delivers to the address keeps delivery', async () => {
    listed = [STORE];
    get.mockClear();
    await renderCart();

    expect(tab(/^Yetkazib berish/)).toBeEnabled();
    expect(screen.queryByTestId('cart-out-of-area-note')).toBeNull();
  });

  // The regression of the first version: the list is narrowed by the branches' radius, but a store with delivery zones
  // is routed by its zones (CreateOrderAction). Unlisted is not out of area when the server's quote says it delivers
  describe('a store with delivery zones that reach past the radius (unlisted, but the quote delivers)', () => {
    beforeEach(() => {
      quoteReply = () => Promise.resolve({ data: { success: true, data: QUOTE } });
    });

    it('keeps delivery on offer and places the order as a delivery', async () => {
      await renderCart();

      await waitFor(() => expect(lastPreview()).toMatchObject({ store_id: 1, type: 'delivery', latitude: 40.8, longitude: 72.3 }));
      expect(tab(/^Yetkazib berish/)).toBeEnabled();
      expect(tab(/^Yetkazib berish/)).toHaveAttribute('aria-pressed', 'true');
      expect(screen.queryByTestId('cart-out-of-area-note')).toBeNull();
      // 25 000 + 15 000 delivery
      await waitFor(() => expect(orderButton()).toHaveTextContent("40 000 so'm"));

      fireEvent.click(orderButton());
      await flush();
      expect(post).toHaveBeenCalledTimes(1);
      expect(post.mock.calls[0][1]).toMatchObject({ type: 'delivery', latitude: 40.8, longitude: 72.3, branch_id: null, expected_total: '40000.00' });
    });

    it('a cart opened from the pickup list starts as a pickup, with delivery still on offer', async () => {
      rememberPickupBranch(1, 6);
      await renderCart();

      await waitFor(() => expect(lastPreview()).toMatchObject({ type: 'pickup', branch_id: 6 }));
      expect(tab(/^Olib ketish/)).toHaveAttribute('aria-pressed', 'true');
      expect(tab(/^Yetkazib berish/)).toBeEnabled();
      expect(screen.queryByTestId('cart-out-of-area-note')).toBeNull();

      fireEvent.click(tab(/^Yetkazib berish/));
      await waitFor(() => expect(lastPreview()).toMatchObject({ type: 'delivery' }));
    });
  });

  describe('while the server has not answered about delivery', () => {
    it('does not take delivery away when the quote failed (the server has the last word at the order)', async () => {
      quoteReply = () => Promise.reject(failedRequest(undefined, undefined, '/delivery/quote'));
      await renderCart();

      expect(tab(/^Yetkazib berish/)).toBeEnabled();
      expect(screen.queryByTestId('cart-out-of-area-note')).toBeNull();
    });

    it('does not take delivery away while the quote is still asked', async () => {
      quoteReply = () => new Promise(() => {});
      await renderCart();

      expect(tab(/^Yetkazib berish/)).toBeEnabled();
    });
  });

  describe("the customer's own choice", () => {
    const farAndNear = () => useAddressStore.setState({
      addresses: [
        { id: 1, title: 'Uy', address: 'Andijon tumani, Oq yor', lat: 40.8, lng: 72.3, is_default: true },
        { id: 2, title: 'Ish', address: 'Bobur 9', lat: 40.781, lng: 72.341, is_default: false },
      ],
      selectedAddressId: 1,
    });
    // The list holds the store only for the near address; the quote delivers only there
    const byAddress = () => {
      const original = get.getMockImplementation()!;
      get.mockImplementation((url, config) => {
        const params = (config as { params?: Record<string, unknown> } | undefined)?.params ?? {};
        if (url === '/stores') return Promise.resolve({ data: { success: true, data: params.lat === 40.781 ? [STORE] : [OTHER] } });
        if (url === '/delivery/quote') return params.lat === 40.781 ? Promise.resolve({ data: { success: true, data: QUOTE } }) : quoteRefused('outside_zone')();
        return original(url, config);
      });
    };

    it('delivery picked by the customer comes back when the address changes to one the store delivers to', async () => {
      farAndNear();
      useAddressStore.setState({ selectedAddressId: 2 });
      listed = [STORE];
      quoteReply = () => Promise.resolve({ data: { success: true, data: QUOTE } });
      await renderCart();
      byAddress();
      await waitFor(() => expect(tab(/^Yetkazib berish/)).toBeEnabled());
      fireEvent.click(tab(/^Yetkazib berish/));

      // The far address is out of reach: the order goes on as a pickup
      act(() => useAddressStore.setState({ selectedAddressId: 1 }));
      await waitFor(() => expect(tab(/^Yetkazib berish/)).toBeDisabled());
      expect(tab(/^Olib ketish/)).toHaveAttribute('aria-pressed', 'true');

      act(() => useAddressStore.setState({ selectedAddressId: 2 }));
      await waitFor(() => expect(tab(/^Yetkazib berish/)).toHaveAttribute('aria-pressed', 'true'));
      await waitFor(() => expect(lastPreview()).toMatchObject({ type: 'delivery', latitude: 40.781 }));
    });

    it('pickup picked by the customer stays a pickup when delivery becomes possible', async () => {
      farAndNear();
      await renderCart();
      byAddress();
      await waitFor(() => expect(tab(/^Yetkazib berish/)).toBeDisabled());
      fireEvent.click(tab(/^Olib ketish/));

      act(() => useAddressStore.setState({ selectedAddressId: 2 }));
      await waitFor(() => expect(tab(/^Yetkazib berish/)).toBeEnabled());
      expect(tab(/^Olib ketish/)).toHaveAttribute('aria-pressed', 'true');
    });

    it('a cart opened from the pickup list goes back to delivery by itself once the store is listed for the address', async () => {
      farAndNear();
      rememberPickupBranch(1, 6);
      await renderCart();
      byAddress();
      expect(tab(/^Olib ketish/)).toHaveAttribute('aria-pressed', 'true');

      act(() => useAddressStore.setState({ selectedAddressId: 2 }));
      await waitFor(() => expect(tab(/^Yetkazib berish/)).toHaveAttribute('aria-pressed', 'true'));
    });
  });
});
