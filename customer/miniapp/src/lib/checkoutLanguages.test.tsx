import { AxiosError, type AxiosResponse } from 'axios';
import { act, render, screen } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { DeliveryQuoteNote } from '../components/catalog/DeliveryQuoteNote';
import { PickupTimePicker } from '../components/catalog/PickupTimePicker';
import type { DeliveryQuoteState } from '../hooks/useDeliveryQuote';
import api from '../services/api';
import { useLanguageStore, type Language } from '../store/languageStore';
import { describeOrderFailure, refusalMessage } from './orderErrors';

// Round X2: the checkout texts that were Uzbek only (the order refusals, the delivery quote note, the pickup time
// picker) follow the app's language: uz, ru and en.

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const speak = (language: Language) => act(() => useLanguageStore.setState({ language }));
const failure = (status: number, body: unknown): AxiosError =>
  new AxiosError('Request failed', 'ERR_BAD_REQUEST', undefined, undefined, { status, data: body, statusText: '', headers: {}, config: {} } as AxiosResponse);

afterEach(() => {
  useLanguageStore.setState({ language: 'uz' });
  vi.clearAllMocks();
});

describe('the order refusals in ru and en', () => {
  it.each([
    ['ru', 'По этому адресу доставки нет', 'Нет связи с интернетом', 'Минимальная сумма заказа в этой зоне', 'Слишком много запросов', 'Ошибка на сервере', 'Не удалось оформить заказ'],
    ['en', 'No delivery to this address', 'No internet connection', 'The minimum order in this area is', 'Too many requests', 'Something went wrong on the server', 'The order could not be placed'],
  ] as const)('%s', (language, outside, offline, minimum, tooMany, server, generic) => {
    speak(language);

    expect(describeOrderFailure(failure(422, { success: false, message: 'x', data: { reason: 'outside_zone' } })).message).toContain(outside);
    expect(describeOrderFailure(new AxiosError('Network Error')).message).toContain(offline);
    const below = describeOrderFailure(failure(422, { success: false, message: 'x', data: { reason: 'below_minimum_order', min_order_amount: '30000.00' } })).message;
    expect(below).toContain(minimum);
    expect(below).toMatch(/30[\s,]000/);
    expect(describeOrderFailure(failure(429, { message: 'Too Many Attempts.' })).message).toContain(tooMany);
    expect(describeOrderFailure(failure(500, { message: 'Server Error' })).message).toContain(server);
    expect(describeOrderFailure(failure(400, { message: 'Server Error' })).message).toContain(generic);
    // The closed branch and the menu that changed
    expect(refusalMessage('branch_closed')).not.toMatch(/filial hozir yopiq/);
    expect(describeOrderFailure(failure(404, { message: 'Variant not found or unavailable' })).message).not.toMatch(/Savatdagi/);
  });

  it("keeps the server's own sentence for a refusal it worded itself", () => {
    speak('ru');
    expect(describeOrderFailure(failure(422, { message: 'x', errors: { 'items.0': ["Uzr, 'Osh' tugadi."] } })).message).toBe("Uzr, 'Osh' tugadi.");
  });
});

describe('DeliveryQuoteNote in ru and en', () => {
  const retry = vi.fn();
  const quote = {
    zone: { id: 7, name: 'Markaz', delivery_price: '12000.00', min_order_amount: '30000.00', free_delivery_from: null, eta_minutes: 40 },
    branch: { id: 3, name: 'Markaz filial', distance_km: 0.3 },
    delivery_price: '12000.00', min_order_amount: '30000.00', free_delivery_applies: false, meets_min_order: true, eta: { minutes: 40 },
  } as never;
  const show = (state: DeliveryQuoteState) => render(<DeliveryQuoteNote quote={{ ...state, retry }} onChoosePickup={() => {}} />);

  it('ru', () => {
    speak('ru');
    const ready = show({ status: 'ready', quote });
    expect(screen.getByText(/Доставка: 12\s000/)).toBeInTheDocument();
    expect(screen.getByText(/~40 мин/)).toBeInTheDocument();
    expect(screen.getByText(/Минимальный заказ: 30\s000/)).toBeInTheDocument();
    ready.unmount();

    const refused = show({ status: 'refused', reason: 'outside_zone', message: "Bu manzilga yetkazib berilmaydi. Boshqa manzilni tanlang yoki olib ketishni tanlang." });
    expect(screen.getByText('По этому адресу не доставляют')).toBeInTheDocument();
    // The reason is said in the app's language now, whatever language the quote was asked in
    expect(screen.getByText(/По этому адресу доставки нет/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Выбрать самовывоз' })).toBeInTheDocument();
    refused.unmount();

    const failed = show({ status: 'error' });
    expect(screen.getByText(/Не удалось рассчитать стоимость доставки/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Повторить' })).toBeInTheDocument();
    failed.unmount();

    show({ status: 'loading' });
    expect(screen.getByText(/Рассчитываем стоимость доставки/)).toBeInTheDocument();
  });

  it('en', () => {
    speak('en');
    const ready = show({ status: 'ready', quote: { ...(quote as object), delivery_price: '0.00' } as never });
    expect(screen.getByText('Delivery: Free')).toBeInTheDocument();
    expect(screen.getByText(/~40 min/)).toBeInTheDocument();
    expect(screen.getByText(/Minimum order: 30,000/)).toBeInTheDocument();
    ready.unmount();

    show({ status: 'refused', reason: 'branch_closed', message: 'x' });
    expect(screen.getByText('No delivery to this address')).toBeInTheDocument();
    expect(screen.getByText(/The branch that serves this address is closed now/)).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Choose pickup' })).toBeInTheDocument();
  });

  it('priced by the kilometre', () => {
    const byKm = { ...(quote as object), zone: null, eta: null, pricing: 'distance', distance_km: 4.6 };
    for (const [language, paid, free] of [
      ['ru', /^Доставка 12\s000\sсум · примерно 4,6\sкм$/, /^Доставка бесплатно · примерно 4,6\sкм$/],
      ['en', /^Delivery 12,000\sUZS · about 4\.6\skm$/, /^Free delivery · about 4\.6\skm$/],
    ] as const) {
      speak(language);
      for (const [price, words] of [['12000.00', paid], ['0.00', free]] as const) {
        const shown = show({ status: 'ready', quote: { ...byKm, delivery_price: price } as never });
        expect(screen.getByText(words)).toBeInTheDocument();
        shown.unmount();
      }
    }
  });

  it('a store that is closed as a whole blames no address and offers no pickup', () => {
    for (const [language, words] of [['uz', /Restoran hozir yopiq/], ['ru', /Ресторан сейчас закрыт/], ['en', /The restaurant is closed now/]] as const) {
      speak(language);
      const shown = show({ status: 'refused', reason: 'branch_closed', storeClosed: true, message: 'x' });
      expect(screen.getByRole('alert')).toHaveTextContent(words);
      expect(screen.getByRole('alert')).not.toHaveTextContent(/manzil|адрес|address/i);
      expect(screen.queryByRole('button')).toBeNull();
      shown.unmount();
    }
  });

  it("keeps the server's sentence for a reason the app has no words for", () => {
    speak('en');
    show({ status: 'refused', reason: 'zones_not_configured', message: "Bu restoran uchun yetkazib berish hududlari hali sozlanmagan." });
    expect(screen.getByText("Bu restoran uchun yetkazib berish hududlari hali sozlanmagan.")).toBeInTheDocument();
  });
});

describe('PickupTimePicker in ru and en', () => {
  const slotAt = new Date();
  slotAt.setHours(23, 0, 0, 0);
  const slots = { enabled: true, min_lead_minutes: 20, slot_minutes: 15, slots: [{ at: slotAt.toISOString(), time: '18:30', business_date: slotAt.toISOString().slice(0, 10) }] };

  it.each([
    ['ru', 'Время самовывоза', 'Сейчас (как только будет готово)', 'Сегодня, 18:30', 'Самое раннее: через 20 мин.'],
    ['en', 'Pickup time', 'Now (as soon as it is ready)', 'Today, 18:30', 'Earliest: in 20 min.'],
  ] as const)('%s', async (language, label, now, slot, earliest) => {
    vi.mocked(api.get).mockResolvedValue({ data: { success: true, data: slots } });
    speak(language);
    render(<PickupTimePicker storeId={4} branchId={7} value={null} onChange={() => {}} />);
    await act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });

    expect(screen.getByRole('combobox', { name: label })).toBeInTheDocument();
    expect(screen.getByRole('option', { name: now })).toBeInTheDocument();
    expect(screen.getByRole('option', { name: slot })).toBeInTheDocument();
    expect(screen.getByText(earliest)).toBeInTheDocument();
  });
});
