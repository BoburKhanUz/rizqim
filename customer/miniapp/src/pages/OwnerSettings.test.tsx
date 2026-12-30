import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { MainButtonHost } from '../components/ui/MainButtonHost';
import { showAlert } from '../lib/dialogs';
import { callsTo, stubStaffApi, success, type FakeCall } from '../test/staffFetch';
import type { OwnerStoreSettings, PaymentSettings } from '../types';
import OwnerSettings from './OwnerSettings';

// The owner's settings screen on a fake API. What matters here is the contract of the request it saves:
// payment_settings.delivery_enabled / pickup_enabled, plain booleans, which checkout reads back as
// `(bool) ($settings['delivery_enabled'] ?? true)` (App\Actions\Order\CreateOrderAction).

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../lib/dialogs', () => ({ showAlert: vi.fn().mockResolvedValue(undefined) }));

let calls: FakeCall[];
const posts = () => callsTo(calls, '/owner/settings', 'POST');

let client: QueryClient;

function ownerSettings(paymentSettings: PaymentSettings): OwnerStoreSettings {
  return {
    id: 1,
    name: 'Evos',
    logo: null,
    logo_url: null,
    banner: null,
    banner_url: null,
    description: null,
    address: 'Amir Temur ko\'chasi 1',
    location_url: null,
    is_open: true,
    min_order_amount: 0,
    payment_settings: paymentSettings,
    payment_account_type: 'platform_account',
    status: 'active',
    is_order_locked: false,
    allowed_methods: ['cash', 'click', 'payme', 'uzum', 'paynet'],
  };
}

async function renderSettings(paymentSettings: PaymentSettings) {
  ({ calls } = stubStaffApi((call) => (call.method === 'GET' ? success(ownerSettings(paymentSettings)) : success(null))));
  render(
    <QueryClientProvider client={client}>
      <MemoryRouter>
        <OwnerSettings />
        <MainButtonHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await screen.findByRole('button', { name: /Sozlamalarni saqlash/ });
}

const deliverySwitch = () => screen.getByRole('switch', { name: 'Yetkazib berish' });
const pickupSwitch = () => screen.getByRole('switch', { name: 'Olib ketish' });

// Saves the form and returns the `payment_settings` it sent
async function save(): Promise<Record<string, unknown>> {
  fireEvent.click(screen.getByRole('button', { name: /Sozlamalarni saqlash/ }));
  await vi.waitFor(() => expect(posts()).toHaveLength(1));
  const { body } = posts()[0]!;
  return (body as { payment_settings: Record<string, unknown> }).payment_settings;
}

beforeEach(() => {
  client = new QueryClient();
});

afterEach(() => {
  client.clear();
});

describe('OwnerSettings: delivery and pickup switches', () => {
  it('shows both on for a store that never saved them, as checkout treats a missing switch', async () => {
    await renderSettings({ cash: { enabled: true } });

    expect(deliverySwitch()).toHaveAttribute('aria-checked', 'true');
    expect(pickupSwitch()).toHaveAttribute('aria-checked', 'true');
  });

  it('shows what the store saved', async () => {
    await renderSettings({ delivery_enabled: false, pickup_enabled: true });

    expect(deliverySwitch()).toHaveAttribute('aria-checked', 'false');
    expect(pickupSwitch()).toHaveAttribute('aria-checked', 'true');
  });

  it('sends them as booleans inside payment_settings, unchanged when the owner touched nothing', async () => {
    await renderSettings({ cash: { enabled: true } });

    const sent = await save();

    expect(sent.delivery_enabled).toBe(true);
    expect(sent.pickup_enabled).toBe(true);
  });

  it('sends the switch the owner turned off as false and the other as true', async () => {
    await renderSettings({ cash: { enabled: true }, delivery_enabled: true, pickup_enabled: true });

    fireEvent.click(deliverySwitch());
    expect(deliverySwitch()).toHaveAttribute('aria-checked', 'false');
    const sent = await save();

    expect(sent.delivery_enabled).toBe(false);
    expect(sent.pickup_enabled).toBe(true);
  });

  it('sends a pickup switch the owner turned off as false', async () => {
    await renderSettings({ delivery_enabled: true, pickup_enabled: true });

    fireEvent.click(pickupSwitch());
    const sent = await save();

    expect(sent.pickup_enabled).toBe(false);
    expect(sent.delivery_enabled).toBe(true);
  });

  it('sends a switch the owner turned back on as true', async () => {
    await renderSettings({ delivery_enabled: false, pickup_enabled: false });

    fireEvent.click(deliverySwitch());
    const sent = await save();

    expect(sent.delivery_enabled).toBe(true);
    expect(sent.pickup_enabled).toBe(false);
  });
});

describe('OwnerSettings: who delivers', () => {
  const choice = () => screen.getByRole('group', { name: 'Kim yetkazadi' });

  it('is one choice in place of the switch where the server says it', async () => {
    await renderSettings({ delivery_enabled: true, pickup_enabled: false, delivery_by: 'store' });
    expect(screen.queryByRole('switch', { name: 'Yetkazib berish' })).not.toBeInTheDocument();
    expect(within(choice()).getAllByRole('button').map((one) => one.textContent)).toEqual(["O'zim yetkazaman", 'Faqat olib ketish']);
    expect(within(choice()).getByRole('button', { name: "O'zim yetkazaman" })).toHaveAttribute('aria-pressed', 'true');

    fireEvent.click(within(choice()).getByRole('button', { name: 'Faqat olib ketish' }));
    expect(pickupSwitch()).toBeChecked();
    expect(await save()).toMatchObject({ delivery_by: 'none', delivery_enabled: false, pickup_enabled: true });
  });

  it("offers RIZQIM's couriers only where the server does, with what it means", async () => {
    await renderSettings({ delivery_enabled: true, pickup_enabled: false, delivery_by: 'store', delivery_by_options: ['store', 'rizqim', 'none'] });
    expect(within(choice()).getAllByRole('button').map((one) => one.textContent)).toEqual(["O'zim yetkazaman", 'RIZQIM yetkazadi', 'Faqat olib ketish']);

    fireEvent.click(within(choice()).getByRole('button', { name: 'RIZQIM yetkazadi' }));
    expect(screen.getByText(/naqd bo'lsa, o'zingiz yetkazasiz va yetkazish haqi sizda qoladi\.$/)).toBeInTheDocument();
    expect(await save()).toMatchObject({ delivery_by: 'rizqim', delivery_enabled: true });
  });

  it('leaves the switch, and sends no such key, elsewhere', async () => {
    await renderSettings({ delivery_enabled: true });
    expect(screen.queryByRole('group', { name: 'Kim yetkazadi' })).not.toBeInTheDocument();
    expect(deliverySwitch()).toBeChecked();
    expect(await save()).not.toHaveProperty('delivery_by');
  });
});

describe('OwnerSettings: the delivery fee', () => {
  const fee = () => screen.getByLabelText("Yetkazib berish narxi (so'm)");

  it('is in whole so\'m: one with tiyin is said before it is sent', async () => {
    await renderSettings({ delivery_fee: 12000 });

    fireEvent.change(fee(), { target: { value: '15000.50' } });
    fireEvent.click(screen.getByRole('button', { name: /Sozlamalarni saqlash/ }));
    await vi.waitFor(() => expect(showAlert).toHaveBeenCalledWith("Yetkazib berish narxini tiyinsiz, butun so'mda yozing (masalan 15000)."));
    expect(posts()).toHaveLength(0);
  });

  it('is sent when it is whole', async () => {
    await renderSettings({ delivery_fee: 12000 });

    fireEvent.change(fee(), { target: { value: '15000' } });
    expect((await save()).delivery_fee).toBe(15000);
  });

  it('goes back as it is when an old one with tiyin was not touched', async () => {
    await renderSettings({ delivery_fee: 12000.5 });

    expect((await save()).delivery_fee).toBe(12000.5);
  });
});
