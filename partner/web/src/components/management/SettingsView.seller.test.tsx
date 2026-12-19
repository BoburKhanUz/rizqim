import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { mockFetch, renderPage } from '@/test/helpers';
import { makeBranch, ok, permissions, refusal, signIn } from './testSupport';
import { SettingsView } from './SettingsView';

// Wave P (receipts): the seller's details customers see before ordering (consumer law art. 28-1). The owner fills the
// legal address and the complaint contact; the legal name and the STIR are shown as RIZQIM and the fiscal settings hold them.

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => setSession(null));

const SETTINGS = {
  id: 1,
  name: 'Osh markazi',
  timezone: 'Asia/Tashkent',
  logo: null,
  logo_url: null,
  banner: null,
  banner_url: null,
  description: null,
  phone: null,
  address: 'Amir Temur 1',
  location_url: null,
  is_open: true,
  min_order_amount: 0,
  payment_settings: { cash: { enabled: true } },
  payment_account_type: 'platform_account',
  status: 'active',
  is_order_locked: false,
  allowed_methods: ['cash'],
  tin: '305123456',
  tax_regime: 'turnover',
  legal_name: '"Osh markazi" MChJ',
  legal_address: 'Toshkent sh., Mirobod t., 7',
  complaint_contact: null,
  return_policy: null,
  default_return_policy: "Tovar sifatsiz bo'lsa, 14 kun ichida qaytarish mumkin.",
  telegram: { group_link: null, group_linked: false },
};

const base = (over: Parameters<typeof mockFetch>[0] = {}) =>
  mockFetch({
    'GET /api/v1/me/permissions': () => permissions(),
    'GET /api/v1/owner/settings': () => ok(SETTINGS),
    'GET /api/v1/owner/branches': () => ok([makeBranch()]),
    ...over,
  });

describe('SettingsView: the seller details', () => {
  it('shows the legal name and STIR as stored and saves the legal address and complaint contact', async () => {
    const { calls } = base({ 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);

    const section = await screen.findByRole('region', { name: "Sotuvchi ma'lumotlari" });
    expect(within(section).getByText('"Osh markazi" MChJ')).toBeInTheDocument();
    expect(within(section).getByText('305123456')).toBeInTheDocument();
    expect(within(section).getByLabelText('Yuridik manzil')).toHaveValue('Toshkent sh., Mirobod t., 7');
    expect(within(section).getByLabelText('Shikoyat uchun aloqa')).toHaveValue('');

    await typing.type(within(section).getByLabelText('Shikoyat uchun aloqa'), '@osh_markazi');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Sozlamalar saqlandi.');
    const body = await calls.find((call) => call.method === 'POST')!.json();
    expect(body.legal_address).toBe('Toshkent sh., Mirobod t., 7');
    expect(body.complaint_contact).toBe('@osh_markazi');
    expect(body).not.toHaveProperty('legal_name');
  });

  it('sends an emptied field as null and shows the server refusal under it', async () => {
    const { calls } = base({
      'POST /api/v1/owner/settings': () => refusal('Xato', 422, { errors: { legal_address: ["Yuridik manzil ko'pi bilan 500 belgi bo'lishi mumkin."] } }),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);

    const field = await screen.findByLabelText('Yuridik manzil');
    await typing.clear(field);
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByText("Yuridik manzil ko'pi bilan 500 belgi bo'lishi mumkin.")).toBeInTheDocument();
    const body = await calls.find((call) => call.method === 'POST')!.json();
    expect(body.legal_address).toBeNull();
  });

  it('says where the legal name comes from when RIZQIM has not set it', async () => {
    base({ 'GET /api/v1/owner/settings': () => ok({ ...SETTINGS, legal_name: null, tin: null }) });
    renderPage(<SettingsView />);

    const section = await screen.findByRole('region', { name: "Sotuvchi ma'lumotlari" });
    expect(within(section).getAllByText('Kiritilmagan')).toHaveLength(2);
  });
});

describe('SettingsView: the return policy (Wave Q1)', () => {
  const DEFAULT = "Tovar sifatsiz bo'lsa, 14 kun ichida qaytarish mumkin.";
  const LABEL = 'Qaytarish va pulni qaytarish shartlari';

  it('loads the stored text and shows the default as a hint', async () => {
    base({ 'GET /api/v1/owner/settings': () => ok({ ...SETTINGS, return_policy: '7 kun ichida almashtiramiz.' }) });
    renderPage(<SettingsView />);

    const field = await screen.findByLabelText(LABEL);
    expect(field).toHaveValue('7 kun ichida almashtiramiz.');
    expect(field).toHaveAttribute('maxlength', '2000');
    expect(screen.getByText(DEFAULT)).toBeInTheDocument();
    expect(screen.getByText(/Bo'sh qoldirsangiz/)).toBeInTheDocument();
  });

  it('shows the default as the placeholder when nothing is stored', async () => {
    base();
    renderPage(<SettingsView />);

    const field = await screen.findByLabelText(LABEL);
    expect(field).toHaveValue('');
    expect(field).toHaveAttribute('placeholder', DEFAULT);
  });

  it('saves an edited text as return_policy', async () => {
    const { calls } = base({ 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);

    await typing.type(await screen.findByLabelText(LABEL), '3 kun ichida pulni qaytaramiz.');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Sozlamalar saqlandi.');
    const body = await calls.find((call) => call.method === 'POST')!.json();
    expect(body.return_policy).toBe('3 kun ichida pulni qaytaramiz.');
  });

  it('sends an empty string when the field is cleared', async () => {
    const { calls } = base({
      'GET /api/v1/owner/settings': () => ok({ ...SETTINGS, return_policy: 'Eski shart' }),
      'POST /api/v1/owner/settings': () => ok(null),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);

    await typing.clear(await screen.findByLabelText(LABEL));
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Sozlamalar saqlandi.');
    const body = await calls.find((call) => call.method === 'POST')!.json();
    expect(body.return_policy).toBe('');
  });

  it('shows the server refusal under the field', async () => {
    base({
      'POST /api/v1/owner/settings': () => refusal('Xato', 422, { errors: { return_policy: ["Shartlar ko'pi bilan 2000 belgi bo'lishi mumkin."] } }),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);

    await typing.type(await screen.findByLabelText(LABEL), 'x');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByText("Shartlar ko'pi bilan 2000 belgi bo'lishi mumkin.")).toBeInTheDocument();
  });

  it('does not render or send the field when the server does not send it (not the owner)', async () => {
    const rest: Record<string, unknown> = { ...SETTINGS };
    for (const key of ['return_policy', 'default_return_policy', 'legal_address', 'complaint_contact']) delete rest[key];
    const { calls } = base({ 'GET /api/v1/owner/settings': () => ok(rest), 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);

    await screen.findByRole('button', { name: 'Saqlash' });
    expect(screen.queryByLabelText(LABEL)).not.toBeInTheDocument();
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await screen.findByRole('status');
    expect(await calls.find((call) => call.method === 'POST')!.json()).not.toHaveProperty('return_policy');
  });
});
