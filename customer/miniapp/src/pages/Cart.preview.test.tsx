import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, waitFor } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { useDialogQueue } from '../lib/dialogs';
import api from '../services/api';
import { useAddressStore } from '../store/useAddressStore';
import { useAuthStore } from '../store/authStore';
import { useCartStore } from '../store/cartStore';
import { useLanguageStore } from '../store/languageStore';
import { fakePreview, type PreviewBody } from '../test/checkoutPreview';
import { makeProduct, makeStore, makeUser, makeVariant } from '../test/factories';
import { failedRequest } from '../test/httpErrors';
import type { BranchSummary, StoreListItem } from '../types';
import Cart from './Cart';

// Audit au4: the cart's total is the server's (POST /orders/preview: packaging lines, the promo code with its cap, the
// delivery fee), nothing is ordered without it or before the menu has loaded, the apartment and floor go with the order,
// and an online order that is not paid yet is not called "accepted".

const { post, previewPost, openLink } = vi.hoisted(() => ({ post: vi.fn(), previewPost: vi.fn(), openLink: vi.fn() }));
vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {}, openLink } }));
vi.mock('../services/api', () => ({
  default: { get: vi.fn(), post: (url: string, ...rest: unknown[]) => (url === '/orders/preview' ? previewPost(url, ...rest) : post(url, ...rest)) },
}));
vi.mock('../lib/analytics', () => ({ track: vi.fn(), screenOf: () => 'cart', setAnalyticsStartKind: vi.fn(), setAnalyticsUser: vi.fn() }));

const get = vi.mocked(api.get);

const BRANCH: BranchSummary = { id: 5, store_id: 1, name: 'Asosiy filial', latitude: 41.31, longitude: 69.28, radius_km: 10, address: 'Amir Temur 1', phone: null };
const STORE: StoreListItem = {
  ...makeStore({ id: 1, payment_settings: { cash: { enabled: true }, click: { enabled: true } }, delivery_fee: 10000, min_order: 0 }),
  branches: [BRANCH],
};
const LAVASH = makeProduct({ id: 1, variants: [makeVariant({ id: 1, uuid: 'lavash', product_id: 1, price: '25000.00', stock: 50 })] });
const QUOTE = {
  zone: { id: 7, name: 'Markaz', delivery_price: '10000.00', min_order_amount: '0.00', free_delivery_from: null, eta_minutes: 40 },
  branch: { id: 5, name: 'Asosiy filial', distance_km: 1.2 },
  delivery_price: '10000.00',
  min_order_amount: '0.00',
  free_delivery_applies: false,
  meets_min_order: true,
  eta: { minutes: 40 },
};
const BAG = [{ name: 'Paket', quantity: 1, amount: 2000 }];

// The menu of the cart's store: a test can make it fail
let catalog: () => Promise<unknown>;

const flush = () => act(async () => {
  await new Promise((resolve) => setTimeout(resolve, 0));
  await new Promise((resolve) => setTimeout(resolve, 0));
});
const orderButton = () => screen.getByRole('button', { name: /^(Buyurtma berish|Summani hisoblab bo'lmadi|Menyuni yuklab bo'lmadi|Buyurtma berilmaydi: sababi pastda)/ }) as HTMLButtonElement;
const lastAlert = () => useDialogQueue.getState().queue.at(-1)?.message;
const lastPreview = () => previewPost.mock.calls.at(-1)?.[1] as PreviewBody;
let queryClient: QueryClient;

async function renderCart() {
  get.mockImplementation((url) => {
    if (url === '/stores') return Promise.resolve({ data: { success: true, data: [STORE] } });
    if (url.startsWith('/catalog/availability')) return Promise.resolve({ data: { success: true, data: { store_id: 1, branches: [] } } });
    if (url.startsWith('/catalog')) return catalog();
    if (url === '/delivery/quote') return Promise.resolve({ data: { success: true, data: QUOTE } });
    return Promise.reject(new Error(`unexpected GET ${url}`));
  });
  render(
    <QueryClientProvider client={queryClient}>
      <MemoryRouter>
        <Cart />
        <MainButtonHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

beforeEach(() => {
  queryClient = new QueryClient();
  vi.spyOn(window, 'scrollTo').mockImplementation(() => {});
  vi.spyOn(console, 'error').mockImplementation(() => {});
  useDialogQueue.setState({ queue: [] });
  useAuthStore.getState().setAuth('token', makeUser({ balance: '0.00' }), makeStore(), false);
  useCartStore.setState({
    items: [{ id: '1-lavash', productId: 1, variantId: 'lavash', storeId: '1', name: 'Lavash (Standart)', price: 25000, quantity: 1 }],
    storeName: 'Evos',
    storeAddress: 'Asosiy filial',
    checkoutAttempt: null,
  });
  useAddressStore.setState({
    addresses: [{ id: 1, title: 'Uy', address: 'Chilonzor 12', lat: 41.27, lng: 69.21, is_default: true, apartment: ' 45 ', floor: '3' }],
    selectedAddressId: 1,
  });
  catalog = () => Promise.resolve({ data: { success: true, data: { products: [LAVASH] } } });
  post.mockReset();
  post.mockResolvedValue({ data: { success: true, data: { order_number: 'A100' } } });
  previewPost.mockReset();
  previewPost.mockImplementation(fakePreview({ products: () => [LAVASH], deliveryPrice: () => 10000, packaging: () => BAG }));
  openLink.mockReset();
});

afterEach(() => {
  useLanguageStore.setState({ language: 'uz' });
});

describe('Cart: the total is the server\'s (F1)', () => {
  it('shows the packaging lines and the total with them, and sends that total with the order', async () => {
    await renderCart();

    expect(lastPreview()).toMatchObject({ store_id: 1, type: 'delivery', latitude: 41.27, longitude: 69.21, promo_code: null, items: [{ variant_id: 'lavash', quantity: 1 }] });
    expect(screen.getByTestId('checkout-packaging-line')).toHaveTextContent('Qadoq: Paket');
    expect(screen.getByTestId('checkout-packaging-line')).toHaveTextContent("2 000 so'm");
    // 25 000 + 10 000 delivery + 2 000 packaging: not the 35 000 the cart would have added up itself
    expect(screen.getByTestId('checkout-total')).toHaveTextContent("37 000 so'm");
    expect(orderButton()).toHaveTextContent("Buyurtma berish · 37 000 so'm");

    fireEvent.click(orderButton());
    await flush();
    expect(post).toHaveBeenCalledTimes(1);
    expect(post.mock.calls[0][0]).toBe('/orders');
    expect(post.mock.calls[0][1]).toMatchObject({ expected_total: '37000.00', type: 'delivery' });
  });

  it('checks the cashback balance against the total with the packaging', async () => {
    // Enough for the dishes and the delivery (35 000), not for the order as it is charged (37 000)
    useAuthStore.getState().setAuth('token', makeUser({ balance: '36000.00' }), makeStore(), false);
    await renderCart();

    expect(screen.getByRole('radio', { name: /keshbek/i })).toBeDisabled();
    expect(screen.getByRole('radio', { name: /keshbek/i })).toHaveTextContent('yetarli emas');
  });

  it('asks the total again after the cart changed, and lets nothing be ordered meanwhile', async () => {
    await renderCart();
    expect(orderButton()).toBeEnabled();

    fireEvent.click(screen.getByRole('button', { name: "Lavash (Standart): ko'paytirish" }));
    // The cart on screen has no total of its own until the server answered for it
    expect(orderButton()).toBeDisabled();
    expect(orderButton()).toHaveTextContent(/^Buyurtma berish$/);
    expect(screen.getByTestId('checkout-total')).toHaveTextContent('Hisoblanmoqda…');
    fireEvent.click(orderButton());
    expect(post).not.toHaveBeenCalled();

    await waitFor(() => expect(orderButton()).toHaveTextContent("Buyurtma berish · 62 000 so'm"), { timeout: 3000 });
    expect(lastPreview().items).toEqual([{ variant_id: 'lavash', quantity: 2 }]);
    expect(orderButton()).toBeEnabled();
  });

  it('offers a retry when the total cannot be asked for, and no order until it could', async () => {
    previewPost.mockRejectedValue(failedRequest(500, { message: 'Server Error' }, '/orders/preview'));
    await renderCart();
    await waitFor(() => expect(screen.getByTestId('checkout-preview-error')).toBeInTheDocument(), { timeout: 4000 });

    expect(orderButton()).toBeDisabled();
    expect(orderButton()).toHaveTextContent("Summani hisoblab bo'lmadi");
    expect(screen.getByTestId('checkout-total')).toHaveTextContent('—');
    expect(screen.getByTestId('checkout-preview-error')).toHaveTextContent("Jami summani hisoblab bo'lmadi");

    previewPost.mockImplementation(fakePreview({ products: () => [LAVASH], deliveryPrice: () => 10000, packaging: () => BAG }));
    fireEvent.click(screen.getByRole('button', { name: 'Qayta urinish' }));
    await waitFor(() => expect(orderButton()).toBeEnabled());
    expect(screen.getByTestId('checkout-total')).toHaveTextContent("37 000 so'm");
    expect(screen.queryByTestId('checkout-preview-error')).not.toBeInTheDocument();
  });

  it('shows why the server would refuse the order, and does not let it go', async () => {
    previewPost.mockRejectedValue(failedRequest(400, { success: false, message: 'Uzr, ushbu restoran hozir yopiq yoki ish vaqtidan tashqari.', data: [] }, '/orders/preview'));
    await renderCart();

    expect(screen.getByTestId('checkout-preview-refused')).toHaveTextContent('Uzr, ushbu restoran hozir yopiq');
    expect(orderButton()).toBeDisabled();
    expect(orderButton()).toHaveTextContent('Buyurtma berilmaydi: sababi pastda');
  });

  it('reads no total out of an answer that is not a preview', async () => {
    previewPost.mockResolvedValue({ data: { success: true, data: { order_number: 'A100' } } });
    await renderCart();
    await waitFor(() => expect(screen.getByTestId('checkout-preview-error')).toBeInTheDocument(), { timeout: 4000 });

    expect(orderButton()).toBeDisabled();
    expect(orderButton()).toHaveTextContent("Summani hisoblab bo'lmadi");
  });

  it('asks the total again and places nothing when the server says the total changed', async () => {
    await renderCart();
    post.mockRejectedValueOnce(failedRequest(422, { success: false, message: "Buyurtma summasi o'zgardi.", code: 'total_changed', data: { reason: 'total_changed', total: '39000.00' } }, '/orders'));
    const asked = previewPost.mock.calls.length;

    fireEvent.click(orderButton());
    await flush();

    expect(lastAlert()).toMatch(/Buyurtma summasi o'zgardi/);
    await waitFor(() => expect(previewPost.mock.calls.length).toBeGreaterThan(asked));
    expect(screen.queryByText('Buyurtma qabul qilindi!')).not.toBeInTheDocument();
  });
});

describe('Cart: the promo code (F4)', () => {
  const applyPromo = async () => {
    post.mockImplementation((url: string) =>
      url === '/promo/validate'
        ? Promise.resolve({ data: { success: true, data: { id: 1, code: 'CAP', type: 'percentage', amount: 50, discount_amount: 5000, description: '' } } })
        : Promise.resolve({ data: { success: true, data: { order_number: 'A100' } } }),
    );
    fireEvent.click(screen.getByRole('button', { name: /Promo-kod/ }));
    fireEvent.change(screen.getByRole('textbox', { name: 'Promo-kod' }), { target: { value: 'CAP' } });
    fireEvent.click(screen.getByRole('button', { name: "Qo'llash" }));
    await flush();
  };

  it('shows the server\'s discount (its cap applied), again after the cart changed', async () => {
    // 50%, at most 5 000: the server's rule, never worked out by the cart
    previewPost.mockImplementation(fakePreview({ products: () => [LAVASH], deliveryPrice: () => 10000, discount: (body) => (body.promo_code === 'CAP' ? 5000 : 0) }));
    await renderCart();
    await applyPromo();

    await waitFor(() => expect(screen.getByTestId('checkout-discount')).toHaveTextContent("- 5 000 so'm"));
    expect(lastPreview().promo_code).toBe('CAP');
    expect(orderButton()).toHaveTextContent("Buyurtma berish · 30 000 so'm");

    // Two lavash: 50% would be 25 000; the cap still holds
    fireEvent.click(screen.getByRole('button', { name: "Lavash (Standart): ko'paytirish" }));
    await waitFor(() => expect(orderButton()).toHaveTextContent("Buyurtma berish · 55 000 so'm"), { timeout: 3000 });
    expect(screen.getByTestId('checkout-discount')).toHaveTextContent("- 5 000 so'm");
  });

  it('drops a promo code the server no longer accepts for this cart, with its reason', async () => {
    const priced = fakePreview({ products: () => [LAVASH], deliveryPrice: () => 10000 });
    previewPost.mockImplementation((url: string, body: PreviewBody) =>
      body.promo_code === 'CAP'
        ? Promise.reject(failedRequest(422, { message: 'x', errors: { promo_code: ["Ushbu promo-koddan foydalanish uchun minimal buyurtma summasi 40 000 UZS bo'lishi kerak"] } }, '/orders/preview'))
        : priced(url, body),
    );
    await renderCart();
    await applyPromo();

    await waitFor(() => expect(screen.getByRole('alert')).toHaveTextContent('minimal buyurtma summasi 40 000 UZS'));
    expect(screen.queryByText('CAP faol')).not.toBeInTheDocument();
    // ...and the cart is priced again without it
    await waitFor(() => expect(orderButton()).toHaveTextContent("Buyurtma berish · 35 000 so'm"));
    expect(lastPreview().promo_code).toBeNull();
  });
});

describe('Cart: the apartment and floor (F3)', () => {
  it('shows them with the address and sends them with the order', async () => {
    await renderCart();

    expect(screen.getByTestId('address-details')).toHaveTextContent('45-xonadon, 3-qavat');
    fireEvent.click(orderButton());
    await flush();
    expect(post.mock.calls[0][1]).toMatchObject({ address: 'Chilonzor 12', apartment: '45', floor: '3' });
  });

  it('sends neither for an address without them', async () => {
    useAddressStore.setState({ addresses: [{ id: 1, title: 'Uy', address: 'Chilonzor 12', lat: 41.27, lng: 69.21, is_default: true }], selectedAddressId: 1 });
    await renderCart();

    fireEvent.click(orderButton());
    await flush();
    const body = post.mock.calls[0][1] as Record<string, unknown>;
    expect(body).not.toHaveProperty('apartment');
    expect(body).not.toHaveProperty('floor');
  });
});

describe('Cart: no order on prices that were not checked (F5)', () => {
  it('lets nothing be ordered until the menu has loaded, with a retry when it failed', async () => {
    catalog = () => Promise.reject(failedRequest(500, { message: 'Server Error' }, '/catalog'));
    await renderCart();

    expect(screen.getByTestId('cart-menu-error')).toHaveTextContent("Menyuni yuklab bo'lmadi");
    expect(orderButton()).toBeDisabled();
    expect(orderButton()).toHaveTextContent("Menyuni yuklab bo'lmadi");
    fireEvent.click(orderButton());
    expect(post).not.toHaveBeenCalled();

    catalog = () => Promise.resolve({ data: { success: true, data: { products: [LAVASH] } } });
    fireEvent.click(screen.getByRole('button', { name: 'Qayta urinish' }));
    await waitFor(() => expect(orderButton()).toBeEnabled());
    expect(screen.queryByTestId('cart-menu-error')).not.toBeInTheDocument();
  });
});

describe('Cart: an online order that is not paid yet (F2)', () => {
  const ORDER_UUID = '9b2f7c1e-3d4a-4b5c-8d6e-7f8091a2b3c4';

  it('says the payment is awaited, not that the order was accepted, and opens the payment page again', async () => {
    await renderCart();
    post.mockImplementation((url: string) =>
      url === `/orders/${ORDER_UUID}/payment-link`
        ? Promise.resolve({ data: { success: true, data: { payment_url: 'https://pay.example/again', payment_method: 'click', expires_at: null } } })
        : Promise.resolve({ data: { success: true, data: { order_number: 'A100', order_uuid: ORDER_UUID, payment_url: 'https://pay.example/1', payment_expires_at: '2026-12-26T18:30:00+05:00' } } }),
    );

    fireEvent.click(screen.getByRole('radio', { name: /click/i }));
    fireEvent.click(orderButton());
    await flush();

    expect(openLink).toHaveBeenCalledWith('https://pay.example/1');
    expect(screen.getByRole('heading', { name: "To'lov kutilmoqda" })).toBeInTheDocument();
    expect(screen.queryByText('Buyurtma qabul qilindi!')).not.toBeInTheDocument();
    expect(screen.getByTestId('order-awaiting-payment')).toHaveTextContent('gacha amalga oshiring');

    fireEvent.click(screen.getByRole('button', { name: "To'lash" }));
    await flush();
    expect(post).toHaveBeenCalledWith(`/orders/${ORDER_UUID}/payment-link`);
    expect(openLink).toHaveBeenLastCalledWith('https://pay.example/again');
  });

  it('still says a cash order was accepted', async () => {
    await renderCart();
    fireEvent.click(orderButton());
    await flush();

    expect(screen.getByRole('heading', { name: 'Buyurtma qabul qilindi!' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "To'lash" })).not.toBeInTheDocument();
  });
});

describe('Cart: the checkout in Russian and English (F7)', () => {
  it.each([
    ['ru', 'Корзина', /^Оформить заказ · /, 'Адрес доставки', 'Упаковка: Paket'],
    ['en', 'Cart', /^Place order · /, 'Delivery address', 'Packaging: Paket'],
  ] as const)('speaks %s', async (language, title, button, address, packaging) => {
    useLanguageStore.setState({ language });
    await renderCart();

    expect(screen.getByRole('heading', { name: title })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: button })).toBeEnabled();
    expect(screen.getByText(address)).toBeInTheDocument();
    expect(screen.getByTestId('checkout-packaging-line')).toHaveTextContent(packaging);
    expect(screen.queryByText('Savat')).not.toBeInTheDocument();
    expect(screen.queryByText("To'lov usuli")).not.toBeInTheDocument();
  });
});
