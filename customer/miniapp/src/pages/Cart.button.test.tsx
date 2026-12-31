import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import type { DeliveryQuoteState } from '../hooks/useDeliveryQuote';
import type { CheckoutPreviewRequest, CheckoutPreviewState } from '../hooks/useCheckoutPreview';
import api from '../services/api';
import { useAddressStore } from '../store/useAddressStore';
import { useAuthStore } from '../store/authStore';
import { useCartStore } from '../store/cartStore';
import { makeProduct, makeStore, makeUser, makeVariant } from '../test/factories';
import type { BranchSummary, StoreListItem } from '../types';
import Cart from './Cart';

// What the cart's main button says, how it looks and whether it can be pressed, for each answer of the server.

const server = vi.hoisted(() => ({ quote: { status: 'off' } as unknown, preview: { status: 'off' } as unknown }));
vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
vi.mock('../lib/analytics', () => ({ track: vi.fn(), screenOf: () => 'cart', setAnalyticsStartKind: vi.fn(), setAnalyticsUser: vi.fn() }));
const retry = vi.hoisted(() => () => {});
vi.mock('../hooks/useDeliveryQuote', async (original) => ({
  ...(await original<object>()),
  useDeliveryQuote: ({ point }: { point: unknown }) => ({ ...(point ? (server.quote as object) : { status: 'off' }), retry }),
}));
vi.mock('../hooks/useCheckoutPreview', async (original) => ({
  ...(await original<object>()),
  useCheckoutPreview: (request: CheckoutPreviewRequest | null) => ({ ...(request ? (server.preview as object) : { status: 'off' }), retry }),
}));

const BRANCH: BranchSummary = { id: 5, store_id: 1, name: 'Asosiy filial', latitude: 41.31, longitude: 69.28, radius_km: 10, address: 'Amir Temur 1', phone: null };
const LAVASH = makeProduct({ id: 1, variants: [makeVariant({ id: 1, uuid: 'lavash', product_id: 1, price: '25000.00', stock: 50 })] });
const QUOTE = {
  zone: { id: 7, name: 'Markaz', delivery_price: '10000.00', min_order_amount: '10000.00', free_delivery_from: null, eta_minutes: 40 },
  branch: { id: 5, name: 'Asosiy filial', distance_km: 1.2 },
  delivery_price: '10000.00', min_order_amount: '10000.00', free_delivery_applies: false, meets_min_order: true, eta: { minutes: 40 },
};

interface Situation {
  type?: 'delivery' | 'pickup';
  quote?: DeliveryQuoteState['status'];
  preview?: CheckoutPreviewState['status'];
  // Under the minimum that counts: the zone's (30 000) for a delivery, the store's (40 000) for a pickup
  below?: boolean;
  address?: 'pin' | 'none' | 'no pin';
  storeMinimum?: number;
  menuFails?: boolean;
  promoRefused?: boolean;
  payments?: object;
  balance?: number;
}

async function show({ type = 'delivery', quote = 'ready', preview = 'ready', below = false, address = 'pin', storeMinimum, menuFails = false, promoRefused = false, payments, balance = 0 }: Situation) {
  useAuthStore.getState().setAuth('token', makeUser({ balance: `${balance}.00` }), makeStore(), false);
  const minimum = type === 'delivery' ? (below ? 30000 : 10000) : below ? 40000 : 0;
  // The store's own minimum is not the zone's: over the cart, whatever the zone says
  const store: StoreListItem = {
    ...makeStore({ id: 1, payment_settings: (payments ?? { cash: { enabled: true } }) as never, delivery_fee: 10000, min_order: storeMinimum ?? (type === 'delivery' ? 40000 : minimum) }),
    branches: [BRANCH],
  };
  server.quote = quote === 'ready' ? { status: 'ready', quote: { ...QUOTE, min_order_amount: `${minimum}.00`, meets_min_order: !below } } : { status: quote };
  server.preview = preview === 'ready'
    ? { status: 'ready', preview: { subtotal: '25000.00', discount: '0.00', delivery_price: '10000.00', packaging_amount: '0.00', packaging_lines: [], total: '35000.00', branch_id: 5, min_order_amount: `${minimum}.00`, meets_min_order: !below } }
    : preview === 'refused'
      ? { status: 'refused', refusal: { message: 'Uzr, restoran hozir yopiq.', promoMessage: promoRefused ? 'Kod eskirgan' : null, refreshMenu: false, refreshQuote: false } }
      : { status: preview };
  useAddressStore.setState(address === 'none' ? { addresses: [], selectedAddressId: null } : {
    addresses: [{ id: 1, title: 'Uy', address: 'Chilonzor 12', ...(address === 'pin' ? { lat: 41.27, lng: 69.21 } : { lat: null, lng: null }), is_default: true }] as never,
    selectedAddressId: 1,
  });
  vi.mocked(api.get).mockImplementation((url) => {
    if (url === '/stores') return Promise.resolve({ data: { success: true, data: [store] } });
    if (url.startsWith('/catalog/availability')) return Promise.resolve({ data: { success: true, data: { store_id: 1, branches: [] } } });
    if (url.startsWith('/catalog')) return menuFails ? Promise.reject(new Error('down')) : Promise.resolve({ data: { success: true, data: { products: [LAVASH] } } });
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
  const settle = () => act(async () => {
    await new Promise((resolve) => setTimeout(resolve, 0));
    await new Promise((resolve) => setTimeout(resolve, 0));
  });
  await settle();
  if (type === 'pickup') {
    act(() => screen.getByRole('button', { name: /^Olib ketish/ }).click());
    await settle();
  }
  const button = within(screen.getByTestId('main-button')).getByRole<HTMLButtonElement>('button');
  return {
    text: button.textContent!.replace(/\s/g, ' '),
    // orange: the action itself, grey: the reason it cannot be done
    colour: button.classList.contains('bg-action') ? 'orange' : 'grey',
    enabled: !button.disabled,
  };
}

beforeEach(() => {
  vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
  vi.spyOn(console, 'error').mockImplementation(() => {});
  useCartStore.setState({
    items: [{ id: '1-lavash', productId: 1, variantId: 'lavash', storeId: '1', name: 'Lavash (Standart)', price: 25000, quantity: 1 }],
    storeName: 'Evos', storeAddress: 'Asosiy filial', checkoutAttempt: null,
  });
});
afterEach(cleanup);

describe("the cart's button", () => {
  it('says nothing of the delivery quote when the order is picked up', async () => {
    expect(await show({ type: 'pickup', quote: 'error' })).toEqual({ text: "Buyurtma berish · 35 000 so'm", colour: 'orange', enabled: true });
  });

  it("names the store's minimum only where the zone cannot have another", async () => {
    const note = () => screen.queryByText('Buyurtma summasi yetmaydi');
    // The store's 40 000 is over the cart, the zone's is not known yet
    expect((await show({ quote: 'loading', preview: 'loading' })).text).toBe('Buyurtma berish');
    expect(note()).toBeNull();
    cleanup();
    expect((await show({ quote: 'error', preview: 'error' })).text).not.toMatch(/40 000/);
    expect(note()).toBeNull();
    cleanup();
    // A store without zones: its own minimum it is
    expect(await show({ quote: 'unconfigured', preview: 'loading' })).toEqual({ text: "Eng kam buyurtma: 40 000 so'm", colour: 'grey', enabled: false });
    expect(note()).toBeInTheDocument();
    cleanup();
    expect((await show({ below: true })).text).toBe("Eng kam buyurtma: 30 000 so'm");
    expect(screen.getByText(/kamida 30\s000\sso'm/)).toBeInTheDocument();
  });

  it.each<[string, Situation, string]>([
    ['the menu did not load', { menuFails: true }, "Menyuni yuklab bo'lmadi"],
    ['the server refuses the order', { preview: 'refused' }, 'Buyurtma berilmaydi: sababi pastda'],
    ['only the delivery price is missing', { quote: 'error' }, 'Yetkazish narxi hisoblanmadi'],
    ['the total is missing', { preview: 'error' }, "Summani hisoblab bo'lmadi"],
    ['the store takes no payment', { payments: { cash: { enabled: false } } }, "To'lov qabul qilinmayapti"],
    ['only cashback, and too little of it', { payments: { cash: { enabled: false } }, balance: 5000 }, 'Keshbek yetarli emas'],
  ])('gives the reason: %s', async (_, situation, text) => {
    expect(await show(situation)).toEqual({ text, colour: 'grey', enabled: false });
  });

  it('gives no reason for a promo code the server refused: the code goes, and the total is asked for again', async () => {
    expect((await show({ preview: 'refused', promoRefused: true })).text).toBe('Buyurtma berish');
  });

  it('keeps the colour of the action while the answer is on its way: +/- in the cart is not a blink', async () => {
    expect(await show({ quote: 'loading', preview: 'loading' })).toEqual({ text: 'Buyurtma berish', colour: 'orange', enabled: false });
    cleanup();
    expect(await show({ preview: 'loading' })).toEqual({ text: 'Buyurtma berish', colour: 'orange', enabled: false });
  });

  // Every state there is. A row is the first that fits; '*': whatever it is
  const ORDER = "Buyurtma berish · 35 000 so'm";
  type Row = [type: string, address: string, quote: string, preview: string, below: '*' | boolean, text: string, colour: 'orange' | 'grey', enabled: boolean];
  const TABLE: Row[] = [
    ['delivery', 'none', '*', '*', '*', 'Yetkazish manzilini tanlang', 'grey', false],
    ['delivery', 'no pin', '*', '*', '*', 'Manzilni xaritada belgilang', 'grey', false],
    ['delivery', 'pin', 'error', '*', '*', 'Yetkazish narxi hisoblanmadi', 'grey', false],
    // The preview knows the minimum before the quote does
    ['delivery', 'pin', 'loading', 'ready', true, "Eng kam buyurtma: 30 000 so'm", 'grey', false],
    ['delivery', 'pin', 'loading', 'ready', false, ORDER, 'orange', false],
    ['delivery', 'pin', 'loading', 'loading', '*', 'Buyurtma berish', 'orange', false],
    ['delivery', 'pin', 'loading', 'error', '*', "Summani hisoblab bo'lmadi", 'grey', false],
    ['delivery', 'pin', 'loading', 'refused', '*', 'Buyurtma berilmaydi: sababi pastda', 'grey', false],
    ['delivery', 'pin', 'ready', '*', true, "Eng kam buyurtma: 30 000 so'm", 'grey', false],
    ['pickup', '*', '*', '*', true, "Eng kam buyurtma: 40 000 so'm", 'grey', false],
    // Below: a delivery with its quote, and a pickup whatever the quote and the address are
    ['*', '*', '*', 'ready', false, ORDER, 'orange', true],
    ['*', '*', '*', 'loading', false, 'Buyurtma berish', 'orange', false],
    ['*', '*', '*', 'error', false, "Summani hisoblab bo'lmadi", 'grey', false],
    ['*', '*', '*', 'refused', false, 'Buyurtma berilmaydi: sababi pastda', 'grey', false],
  ];
  const TYPES = ['delivery', 'pickup'] as const;
  const ADDRESSES = ['pin', 'none', 'no pin'] as const;
  const QUOTES = ['ready', 'loading', 'error'] as const;
  const PREVIEWS = ['ready', 'loading', 'error', 'refused'] as const;
  const states = TYPES.flatMap((type) => ADDRESSES.flatMap((address) => QUOTES.flatMap((quote) => PREVIEWS.flatMap((preview) => [false, true].map((below) => ({ type, address, quote, preview, below }))))));

  it.each(states)('$type, address: $address, quote $quote, preview $preview, below the minimum: $below', async (state) => {
    const wanted = [state.type, state.address, state.quote, state.preview, state.below];
    const row = TABLE.find((cells) => wanted.every((value, column) => cells[column] === '*' || cells[column] === value))!;
    expect(await show(state)).toEqual({ text: row[5], colour: row[6], enabled: row[7] });
  });
});
