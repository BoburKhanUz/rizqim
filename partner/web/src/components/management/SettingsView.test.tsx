import { act, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { makeBranch, makeDevice, ok, permissions, refusal, signIn } from './testSupport';
import { SettingsView } from './SettingsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => {
  setSession(null);
  vi.useRealTimers();
});

const SETTINGS = {
  id: 1,
  name: 'Osh markazi',
  timezone: 'Asia/Tashkent',
  logo: 'store_assets/logo.png',
  logo_url: 'http://x/storage/store_assets/logo.png',
  banner: null,
  banner_url: null,
  description: 'Eng yaxshi osh',
  phone: '+998712000000',
  address: 'Amir Temur 1',
  location_url: 'https://yandex.com/maps/?pt=69.27,41.31',
  is_open: true,
  min_order_amount: 30000,
  payment_settings: {
    delivery_fee: 12000,
    delivery_enabled: true,
    pickup_enabled: false,
    working_hours: { open: '09:00', close: '23:00' },
    cash: { enabled: true },
    click: { enabled: true },
    payme: { enabled: false },
    uzum: { enabled: false, available: false },
    paynet: { enabled: false, available: false },
  },
  payment_account_type: 'platform_account',
  status: 'active',
  is_order_locked: false,
  allowed_methods: ['cash', 'click', 'payme'],
  telegram: { group_link: 'https://t.me/rizqim_bot?start=store_abc', group_linked: false },
};

const base = (over: Parameters<typeof mockFetch>[0] = {}, keys?: string[]) =>
  mockFetch({
    'GET /api/v1/me/permissions': () => permissions(keys),
    'GET /api/v1/owner/settings': () => ok(SETTINGS),
    'GET /api/v1/owner/branches': () => ok([makeBranch(), makeBranch({ id: 2, name: 'Yunusobod' })]),
    ...over,
  });

describe('SettingsView: the store tab', () => {
  it('takes a delivery fee in whole so\'m only, and sends an old one with tiyin back as it is', async () => {
    const { calls } = base({
      'GET /api/v1/owner/settings': () => ok({ ...SETTINGS, payment_settings: { ...SETTINGS.payment_settings, delivery_fee: 12000.5 } }),
      'POST /api/v1/owner/settings': () => ok(null),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    const fee = await screen.findByLabelText('Yetkazish narxi');
    await typing.clear(fee);
    await typing.type(fee, '15000.50');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(screen.getByText("Summani tiyinsiz, butun so'mda yozing (masalan 15000).")).toBeInTheDocument();
    expect(calls.some((call) => call.method === 'POST')).toBe(false);

    await typing.clear(fee);
    await typing.type(fee, '12000.5');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(calls.some((call) => call.method === 'POST')).toBe(true));
    expect((await calls.find((call) => call.method === 'POST')!.json()).payment_settings.delivery_fee).toBe(12000.5);
  });

  it('shows the stored values and saves the name and timezone together with the stored logo and the other values', async () => {
    const { calls } = base({ 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);

    expect(await screen.findByLabelText("Restoran nomi")).toHaveValue('Osh markazi');
    expect(screen.getByLabelText('Vaqt mintaqasi')).toHaveValue('Asia/Tashkent');
    expect(screen.getByLabelText("Restoran telefoni")).toHaveValue('71 200 00 00');
    expect(screen.getByLabelText('Yetkazish narxi')).toHaveValue('12000');
    expect(screen.getByLabelText('Ochilish vaqti')).toHaveValue('09:00');
    expect(screen.getByRole('checkbox', { name: /^Olib ketish/ })).not.toBeChecked();

    await typing.clear(screen.getByLabelText("Restoran nomi"));
    await typing.type(screen.getByLabelText("Restoran nomi"), 'Yangi nom');
    await typing.clear(screen.getByLabelText('Vaqt mintaqasi'));
    await typing.type(screen.getByLabelText('Vaqt mintaqasi'), 'Asia/Samarkand');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Sozlamalar saqlandi.');
    const body = await calls.find((call) => call.method === 'POST')!.json();
    expect(body).toEqual({
      name: 'Yangi nom',
      timezone: 'Asia/Samarkand',
      phone: '+998712000000',
      logo: 'store_assets/logo.png',
      banner: null,
      description: 'Eng yaxshi osh',
      address: 'Amir Temur 1',
      location_url: 'https://yandex.com/maps/?pt=69.27,41.31',
      is_open: true,
      min_order_amount: 30000,
      payment_settings: {
        delivery_fee: 12000,
        delivery_enabled: true,
        pickup_enabled: false,
        working_hours: { open: '09:00', close: '23:00' },
        cash: { enabled: true },
        click: { enabled: true },
        payme: { enabled: false },
        uzum: { enabled: false },
        paynet: { enabled: false },
        paylov: { enabled: false },
      },
    });
  });

  it('asks who delivers in one choice where the server says it, instead of the switch', async () => {
    const own = { ...SETTINGS, payment_settings: { ...SETTINGS.payment_settings, delivery_by: 'store' } };
    const { calls } = base({ 'GET /api/v1/owner/settings': () => ok(own), 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    const choice = await screen.findByRole('group', { name: 'Kim yetkazadi' });
    expect(within(choice).getAllByRole('radio')).toHaveLength(2);
    expect(within(choice).getByRole('radio', { name: /^O'zim yetkazaman/ })).toBeChecked();
    expect(screen.queryByRole('checkbox', { name: /^Yetkazib berish/ })).not.toBeInTheDocument();

    await typing.click(within(choice).getByRole('radio', { name: /^Faqat olib ketish/ }));
    expect(screen.getByRole('checkbox', { name: /^Olib ketish/ })).toBeChecked();
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByRole('status')).toHaveTextContent('Sozlamalar saqlandi.');
    expect((await calls.find((call) => call.method === 'POST')!.json()).payment_settings).toMatchObject({ delivery_by: 'none', delivery_enabled: false, pickup_enabled: true });
  });

  it("offers RIZQIM's couriers only where the server does, with what it means", async () => {
    const own = { ...SETTINGS, payment_settings: { ...SETTINGS.payment_settings, delivery_by: 'store', delivery_by_options: ['store', 'rizqim', 'none'] } };
    const { calls } = base({ 'GET /api/v1/owner/settings': () => ok(own), 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    const choice = await screen.findByRole('group', { name: 'Kim yetkazadi' });
    expect(within(choice).getAllByRole('radio')).toHaveLength(3);
    const rizqim = within(choice).getByRole('radio', { name: /^RIZQIM yetkazadi.*naqd bo'lsa, o'zingiz yetkazasiz va yetkazish haqi sizda qoladi\.$/ });

    await typing.click(rizqim);
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByRole('status')).toHaveTextContent('Sozlamalar saqlandi.');
    expect((await calls.find((call) => call.method === 'POST')!.json()).payment_settings).toMatchObject({ delivery_by: 'rizqim', delivery_enabled: true });
  });

  it('toggles payment methods, keeps the not-yet-available ones off and shows the server refusal of a timezone', async () => {
    const { calls } = base({ 'POST /api/v1/owner/settings': () => refusal('Xato', 422, { errors: { timezone: ["Vaqt mintaqasi noto'g'ri (masalan Asia/Tashkent)."] } }) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await screen.findByLabelText("Restoran nomi");

    expect(screen.getByRole('checkbox', { name: 'Uzum Bank' })).toBeDisabled();
    expect(screen.getByRole('checkbox', { name: 'Paynet' })).toBeDisabled();
    expect(screen.getAllByText('Tez orada')).toHaveLength(2);
    await typing.click(screen.getByRole('checkbox', { name: 'Payme' }));
    await typing.click(screen.getByRole('checkbox', { name: 'Click' }));
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByText("Vaqt mintaqasi noto'g'ri (masalan Asia/Tashkent).")).toBeInTheDocument();
    const body = (await calls.find((call) => call.method === 'POST')!.json()) as { payment_settings: Record<string, unknown> };
    expect(body.payment_settings).toMatchObject({ payme: { enabled: true }, click: { enabled: false }, uzum: { enabled: false }, paynet: { enabled: false } });
  });

  it("P4-32: says when RIZQIM switched a provider off, and shows the store's Telegram group link", async () => {
    base({ 'GET /api/v1/owner/settings': () => ok({ ...SETTINGS, payment_settings: { ...SETTINGS.payment_settings, payme: { enabled: false, available: false, unavailable_reason: 'switched_off' } } }) });
    renderPage(<SettingsView />);
    await screen.findByLabelText("Restoran nomi");
    expect(screen.getByRole('checkbox', { name: 'Payme' })).toBeDisabled();
    expect(screen.getByText("RIZQIM vaqtincha o'chirgan")).toBeInTheDocument();
    expect(screen.getAllByText('Tez orada')).toHaveLength(2);
    expect(screen.getByText('Guruh ulanmagan')).toBeInTheDocument();
    expect(screen.getByLabelText('Guruhni ulash havolasi')).toHaveValue('https://t.me/rizqim_bot?start=store_abc');
    expect(screen.getByRole('link', { name: 'Telegramda ochish' })).toHaveAttribute('href', 'https://t.me/rizqim_bot?start=store_abc');
  });

  it('P4-32: a store on its own account enters its merchant keys; the stored secret is never shown and an empty one is kept', async () => {
    const own = {
      ...SETTINGS,
      payment_account_type: 'own_account',
      payment_settings: { ...SETTINGS.payment_settings, click: { enabled: true, service_id: '111', merchant_id: '222', has_secret_key: true }, payme: { enabled: true, has_secret_key: false } },
    };
    const { calls } = base({ 'GET /api/v1/owner/settings': () => ok(own), 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    expect(await screen.findByLabelText('Click Service ID')).toHaveValue('111');
    expect(screen.getByLabelText('Click maxfiy kaliti')).toHaveValue('');
    expect(screen.getByText('Saqlangan. Almashtirish uchun yangisini yozing.')).toBeInTheDocument();
    await typing.type(screen.getByLabelText('Payme Merchant ID'), 'pm-1');
    await typing.type(screen.getByLabelText('Payme maxfiy kaliti'), 'secret-pm');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await screen.findByRole('status');
    const body = (await calls.find((call) => call.method === 'POST')!.json()) as { payment_settings: Record<string, unknown> };
    expect(body.payment_settings.click).toEqual({ enabled: true, service_id: '111', merchant_id: '222' });
    expect(body.payment_settings.payme).toEqual({ enabled: true, merchant_id: 'pm-1', secret_key: 'secret-pm' });
  });

  // Wave P: the store's own Paylov account (POST /owner/settings payment_settings.paylov: seven keys, six of them secret)
  const PAYLOV_STORED = { enabled: true, merchant_id: 'mrc-7f2c', has_consumer_key: true, has_consumer_secret: true, has_username: true, has_password: false, has_callback_login: true, has_callback_password: false };
  const ownPaylov = (paylov: Record<string, unknown> = PAYLOV_STORED, extra: Record<string, unknown> = {}) => ({
    ...SETTINGS,
    payment_account_type: 'own_account',
    allowed_methods: ['cash', 'click', 'payme', 'paylov'],
    payment_settings: { ...SETTINGS.payment_settings, paylov },
    ...extra,
  });
  const PAYLOV_SECRETS = ['Paylov Consumer key', 'Paylov Consumer secret', 'Paylov API login (username)', 'Paylov API paroli (password)', 'Webhook login (callback login)', 'Webhook paroli (callback password)'];

  it('Wave P: a store on its own account enters its Paylov keys; secrets are never shown, the stored ones are kept, the webhook URL is said', async () => {
    const { calls } = base({ 'GET /api/v1/owner/settings': () => ok(ownPaylov()), 'POST /api/v1/owner/settings': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    const card = (await screen.findByRole('heading', { name: "Paylov: o'z hisobingiz kalitlari" })).closest('div')!;
    expect(screen.getByRole('checkbox', { name: 'Paylov' })).toBeChecked();
    expect(within(card).getByLabelText('Paylov Merchant ID')).toHaveValue('mrc-7f2c');
    for (const label of PAYLOV_SECRETS) {
      const input = within(card).getByLabelText(label);
      expect(input, label).toHaveAttribute('type', 'password');
      expect(input, label).toHaveValue('');
    }
    expect(within(card).getAllByText('Saqlangan. Almashtirish uchun yangisini yozing.')).toHaveLength(4);
    expect(within(card).getAllByText('Hali kiritilmagan.')).toHaveLength(2);
    expect(within(card).getByText('https://api.rizqim.uz/api/v1/payments/paylov/webhook')).toBeInTheDocument();
    expect(within(card).getByText(/Callback URL va Cancel webhook URL/)).toBeInTheDocument();

    await typing.type(within(card).getByLabelText('Paylov API paroli (password)'), 'Api-Parol-1!');
    await typing.type(within(card).getByLabelText('Webhook paroli (callback password)'), 'uzun-tasodifiy-parol-123');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await screen.findByRole('status');
    const body = (await calls.find((call) => call.method === 'POST')!.json()) as { payment_settings: Record<string, unknown> };
    expect(body.payment_settings.paylov).toEqual({ enabled: true, merchant_id: 'mrc-7f2c', password: 'Api-Parol-1!', callback_password: 'uzun-tasodifiy-parol-123' });
  });

  it('Wave P: a Paylov webhook password shorter than 16 characters is refused before saving, and the server refusal is shown under it', async () => {
    const { calls } = base({
      'GET /api/v1/owner/settings': () => ok(ownPaylov()),
      'POST /api/v1/owner/settings': () => refusal('Xato', 422, { errors: { 'payment_settings.paylov.callback_password': ["Paylov webhook paroli kamida 16 belgidan iborat bo'lishi kerak."] } }),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    const field = await screen.findByLabelText('Webhook paroli (callback password)');
    await typing.type(field, 'qisqa');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText("Paylov webhook paroli kamida 16 belgidan iborat bo'lishi kerak.")).toBeInTheDocument();
    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(0);

    // Long enough here, refused by the server all the same: its sentence under the field
    await typing.clear(field);
    await typing.type(field, 'x'.repeat(16));
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(calls.filter((call) => call.method === 'POST')).toHaveLength(1));
    expect(await screen.findByText("Paylov webhook paroli kamida 16 belgidan iborat bo'lishi kerak.")).toBeInTheDocument();
  });

  // Owner decision 1: a store may not save RIZQIM's own provider credentials as its own (422 platform_credential, the field
  // names in data.fields); the panel says so under each field, in its own language, never echoing a value
  const platformRefusal = (fields: string[]) =>
    refusal('Xato', 422, {
      code: 'platform_credential',
      errors: Object.fromEntries(fields.map((field) => [field, ['Bu RIZQIM platformasining kaliti.']])),
      data: { reason: 'platform_credential', fields },
    });

  it("decision 1: a credential that is RIZQIM's own is refused under its field, for Payme, Click and Paylov", async () => {
    const own = {
      ...ownPaylov(),
      payment_settings: { ...ownPaylov().payment_settings, click: { enabled: true, service_id: '111', merchant_id: '222', has_secret_key: true }, payme: { enabled: true, has_secret_key: false } },
    };
    const { calls } = base({
      'GET /api/v1/owner/settings': () => ok(own),
      'POST /api/v1/owner/settings': () =>
        platformRefusal(['payment_settings.payme.secret_key', 'payment_settings.click.service_id', 'payment_settings.paylov.consumer_secret']),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.type(await screen.findByLabelText('Payme maxfiy kaliti'), 'platformaniki');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(calls.filter((call) => call.method === 'POST')).toHaveLength(1));

    const text = "Bu RIZQIM platformasining kaliti: o'z hisobingiz uchun uni kiritib bo'lmaydi, mijozlar puli platforma hisobiga tushib qoladi. {{name}} kabinetingizdagi o'z kalitingizni kiriting.";
    for (const [label, name] of [['Payme maxfiy kaliti', 'Payme'], ['Click Service ID', 'Click'], ['Paylov Consumer secret', 'Paylov']] as const) {
      const input = screen.getByLabelText(label);
      expect(input, label).toHaveAttribute('aria-invalid', 'true');
      expect(input, label).toHaveAccessibleDescription(text.replace('{{name}}', name));
    }
    // Never the server's generic sentence as a form error, never the typed value
    expect(screen.queryByText('Bu RIZQIM platformasining kaliti.')).not.toBeInTheDocument();
    expect(screen.queryByText(/platformaniki/)).not.toBeInTheDocument();
  });

  it('decision 1: the refusal is said in the panel language', async () => {
    base({
      'GET /api/v1/owner/settings': () => ok({ ...SETTINGS, payment_account_type: 'own_account', payment_settings: { ...SETTINGS.payment_settings, payme: { enabled: true, has_secret_key: false } } }),
      'POST /api/v1/owner/settings': () => platformRefusal(['payment_settings.payme.merchant_id']),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />, 'ru');
    await typing.click(await screen.findByRole('button', { name: 'Сохранить' }));
    expect(await screen.findByText('Это ключ самой платформы RIZQIM: его нельзя указать для своего счёта, иначе деньги клиентов придут на счёт платформы. Введите свой ключ из кабинета Payme.')).toBeInTheDocument();
  });

  // Review: a refused field this form renders no input for (Click's merchant_user_id, a provider not shown) is said above the
  // button, never lost
  it('says a refused field with no input of its own above the button', async () => {
    const own = { ...ownPaylov(), payment_settings: { ...ownPaylov().payment_settings, click: { enabled: true, service_id: '111', merchant_id: '222', has_secret_key: true } } };
    base({
      'GET /api/v1/owner/settings': () => ok(own),
      'POST /api/v1/owner/settings': () => refusal('Xato', 422, { errors: { 'payment_settings.click.service_id': ['Service ID xato.'], 'payment_settings.click.merchant_user_id': ["Bu identifikatorda bo'sh joy bo'lishi mumkin emas."] }, data: { reason: 'validation' } }),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.click(await screen.findByRole('button', { name: 'Saqlash' }));
    // The shown field under its input, the other one above the button
    await waitFor(() => expect(screen.getByLabelText('Click Service ID')).toHaveAccessibleDescription('Service ID xato.'));
    expect(screen.getByText("Bu identifikatorda bo'sh joy bo'lishi mumkin emas.")).toBeInTheDocument();
  });

  it("says RIZQIM's own credential for a field with no input above the button, in the panel's language", async () => {
    base({
      'GET /api/v1/owner/settings': () => ok(ownPaylov()),
      'POST /api/v1/owner/settings': () =>
        refusal('Xato', 422, { code: 'platform_credential', errors: { 'payment_settings.click.merchant_user_id': ['x'] }, data: { reason: 'platform_credential', fields: ['payment_settings.click.merchant_user_id'] } }),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />, 'en');
    await typing.click(await screen.findByRole('button', { name: 'Save' }));
    expect(await screen.findByText("This is RIZQIM's own platform key: it cannot be entered for your own account, or your customers' money would reach the platform's account. Enter your own key from your Click cabinet.")).toBeInTheDocument();
  });

  // Review: after 5 refusals in 24 h the store changes no credential for a while (429 platform_credential_limited)
  it.each([
    ['uz', 'Saqlash', "To'lov kalitlarini kiritishga urinishlar juda ko'p bo'ldi. Kalitlarni keyinroq (24 soat ichida) qayta kiriting; boshqa sozlamalarni hozir ham saqlash mumkin."],
    ['ru', 'Сохранить', 'Слишком много попыток ввести платёжные ключи. Введите ключи позже (в течение 24 часов); остальные настройки можно сохранить и сейчас.'],
    ['en', 'Save', 'Too many attempts to enter payment keys. Enter the keys again later (within 24 hours); other settings can still be saved now.'],
  ] as const)('says the credential limit in %s', async (locale, button, text) => {
    base({
      'GET /api/v1/owner/settings': () => ok(ownPaylov()),
      'POST /api/v1/owner/settings': () => refusal('Juda kop', 429, { code: 'platform_credential_limited', data: { reason: 'platform_credential_limited', retry_after: 80000 } }),
    });
    const typing = userEvent.setup();
    renderPage(<SettingsView />, locale);
    await typing.click(await screen.findByRole('button', { name: button }));
    expect(await screen.findByText(text)).toBeInTheDocument();
    expect(screen.queryByText('Juda kop')).not.toBeInTheDocument();
  });

  it('Wave P: no Paylov keys for a store on the platform account, nor while RIZQIM has Paylov switched off', async () => {
    base({ 'GET /api/v1/owner/settings': () => ok({ ...ownPaylov(), payment_account_type: 'platform_account' }) });
    const { unmount } = renderPage(<SettingsView />);
    expect(await screen.findByRole('checkbox', { name: 'Paylov' })).toBeChecked();
    expect(screen.queryByLabelText('Paylov Merchant ID')).not.toBeInTheDocument();
    unmount();

    base({ 'GET /api/v1/owner/settings': () => ok(ownPaylov({ enabled: false, available: false, unavailable_reason: 'switched_off' })) });
    renderPage(<SettingsView />);
    expect(await screen.findByRole('checkbox', { name: 'Paylov' })).toBeDisabled();
    expect(screen.queryByLabelText('Paylov Merchant ID')).not.toBeInTheDocument();
    expect(screen.queryByText(/paylov\/webhook/)).not.toBeInTheDocument();
  });

  it('checks the name and the numbers before saving', async () => {
    const { calls } = base();
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.clear(await screen.findByLabelText("Restoran nomi"));
    await typing.clear(screen.getByLabelText('Eng kam buyurtma'));
    await typing.type(screen.getByLabelText('Eng kam buyurtma'), 'ko\'p');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(screen.getByText("Restoran nomini kiriting.")).toBeInTheDocument();
    expect(screen.getByText('Son kiriting (masalan, 12000).')).toBeInTheDocument();
    expect(calls.some((call) => call.method === 'POST')).toBe(false);
  });

  it('shows the error with a retry when the settings do not load', async () => {
    base({ 'GET /api/v1/owner/settings': () => refusal('Ruxsat etilmagan', 403) });
    renderPage(<SettingsView />);
    expect(await screen.findByRole('alert')).toHaveTextContent('Ruxsat etilmagan');
    expect(screen.getByRole('button', { name: 'Qayta urinish' })).toBeInTheDocument();
  });

  it('shows only the tabs the permissions open', async () => {
    base({ 'GET /api/v1/owner/devices': () => ok([]) }, ['devices.view']);
    renderPage(<SettingsView />);
    await waitFor(() => expect(screen.queryByRole('tab', { name: "Restoran" })).not.toBeInTheDocument());
    expect(screen.getByRole('tab', { name: 'Qurilmalar' })).toHaveAttribute('aria-selected', 'true');
  });
});

describe('SettingsView: service charge and place fee', () => {
  const FEES = {
    channels: ['telegram', 'mobile', 'pos_hall', 'pos_takeaway', 'aggregator'],
    settings: [
      { branch_id: null, service_charge_percent: '10.00', service_charge_channels: null, place_fee_amount: '5000.00', place_fee_mode: 'per_person', place_fee_channels: ['pos_hall', 'pos_takeaway'] },
      { branch_id: 2, service_charge_percent: '5.00', service_charge_channels: ['pos_hall'], place_fee_amount: '0.00', place_fee_mode: 'per_table', place_fee_channels: null },
    ],
  };

  it("shows the store's values, never offers Telegram, and saves the store's row", async () => {
    const { calls } = base({ 'GET /api/v1/owner/service-fees': () => ok(FEES), 'PUT /api/v1/owner/service-fees': () => ok(FEES.settings[0]) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.click(await screen.findByRole('tab', { name: 'Xizmat haqi' }));

    expect(await screen.findByLabelText('Foiz')).toHaveValue('10');
    expect(screen.getByLabelText('Miqdori')).toHaveValue('5000');
    expect(screen.getByLabelText('Hisoblash')).toHaveValue('per_person');
    expect(screen.queryByRole('checkbox', { name: 'Telegram' })).not.toBeInTheDocument();
    // A null channel list is the hall only
    const charge = within(screen.getByText('Xizmat haqi', { selector: 'h2' }).closest('section') as HTMLElement);
    expect(charge.getByRole('checkbox', { name: 'Zal (kassa)' })).toBeChecked();
    expect(charge.getByRole('checkbox', { name: 'Olib ketish (kassa)' })).not.toBeChecked();

    await typing.clear(screen.getByLabelText('Foiz'));
    await typing.type(screen.getByLabelText('Foiz'), '12,5');
    await typing.click(charge.getByRole('checkbox', { name: 'Olib ketish (kassa)' }));
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));

    expect(await screen.findByRole('status')).toHaveTextContent('Xizmat haqi saqlandi.');
    expect(await calls.find((call) => call.method === 'PUT')!.json()).toEqual({
      branch_id: null,
      service_charge_percent: 12.5,
      service_charge_channels: ['pos_hall', 'pos_takeaway'],
      place_fee_amount: 5000,
      place_fee_mode: 'per_person',
      place_fee_channels: ['pos_hall', 'pos_takeaway'],
    });
  });

  it("starts a branch without its own row from the store's values and says so; a branch with a row shows its own", async () => {
    const { calls } = base({ 'GET /api/v1/owner/service-fees': () => ok(FEES), 'PUT /api/v1/owner/service-fees': () => ok(FEES.settings[0]) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.click(await screen.findByRole('tab', { name: 'Xizmat haqi' }));
    await screen.findByLabelText('Foiz');

    await typing.selectOptions(screen.getByLabelText('Qaysi uchun'), 'Markaz');
    expect(screen.getByText(/Bu filial uchun alohida sozlama yo'q/)).toBeInTheDocument();
    expect(screen.getByLabelText('Foiz')).toHaveValue('10');

    await typing.selectOptions(screen.getByLabelText('Qaysi uchun'), 'Yunusobod');
    expect(screen.queryByText(/alohida sozlama yo'q/)).not.toBeInTheDocument();
    expect(screen.getByLabelText('Foiz')).toHaveValue('5');
    expect(screen.getByLabelText('Hisoblash')).toHaveValue('per_table');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    await screen.findByRole('status');
    expect(((await calls.find((call) => call.method === 'PUT')!.json()) as { branch_id: number }).branch_id).toBe(2);
  });

  it("does not mistake a hall's own row for the branch's: a branch with only a hall row still starts from the store's values", async () => {
    const withHall = { ...FEES, settings: [{ ...FEES.settings[0]! }, { hall_id: 7, ...FEES.settings[1]!, branch_id: 1, service_charge_percent: '15.00' }, FEES.settings[1]!] };
    base({ 'GET /api/v1/owner/service-fees': () => ok(withHall), 'PUT /api/v1/owner/service-fees': () => ok(FEES.settings[0]) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.click(await screen.findByRole('tab', { name: 'Xizmat haqi' }));
    await screen.findByLabelText('Foiz');

    await typing.selectOptions(screen.getByLabelText('Qaysi uchun'), 'Markaz');
    expect(screen.getByText(/Bu filial uchun alohida sozlama yo'q/)).toBeInTheDocument();
    expect(screen.getByLabelText('Foiz')).toHaveValue('10');
  });

  it("shows the server's refusal of a percent", async () => {
    base({ 'GET /api/v1/owner/service-fees': () => ok(FEES), 'PUT /api/v1/owner/service-fees': () => refusal('Xato', 422, { errors: { service_charge_percent: ['Foiz 30 dan oshmasin.'] } }) });
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.click(await screen.findByRole('tab', { name: 'Xizmat haqi' }));
    await typing.clear(await screen.findByLabelText('Foiz'));
    await typing.type(screen.getByLabelText('Foiz'), '45');
    await typing.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Foiz 30 dan oshmasin.')).toBeInTheDocument();
  });
});

describe('SettingsView: devices', () => {
  const open = async () => {
    const typing = userEvent.setup();
    renderPage(<SettingsView />);
    await typing.click(await screen.findByRole('tab', { name: 'Qurilmalar' }));
    return typing;
  };

  it('lists the terminals with their branch and state, and asks for the removed ones only when told', async () => {
    const { calls } = base({
      'GET /api/v1/owner/devices': (request) =>
        ok(
          new URL(request.url).searchParams.get('include_revoked') === '1'
            ? [makeDevice(), makeDevice({ uuid: 'dev-2', name: 'Eski kassa', revoked_at: '2026-10-01T10:00:00+05:00' })]
            : [makeDevice()],
        ),
    });
    const typing = await open();
    const card = within((await screen.findByRole('heading', { name: 'Kassa 1' })).closest('li') as HTMLElement);
    expect(card.getByText('Kassa (POS) · windows · v1.2.0')).toBeInTheDocument();
    expect(card.getByText('Kassir Ali (Kassir) · Markaz')).toBeInTheDocument();
    expect(card.getByText('Faol')).toBeInTheDocument();
    expect(screen.queryByText('Eski kassa')).not.toBeInTheDocument();

    await typing.click(screen.getByRole('checkbox', { name: "O'chirilganlarni ham ko'rsatish" }));
    const old = within((await screen.findByRole('heading', { name: 'Eski kassa' })).closest('li') as HTMLElement);
    expect(old.getByText("O'chirilgan")).toBeInTheDocument();
    expect(old.queryByRole('button')).not.toBeInTheDocument();
    expect(calls.filter((call) => call.url.includes('/owner/devices')).map((call) => new URL(call.url).searchParams.get('include_revoked'))).toEqual(['0', '1']);
  });

  it('renames and revokes a device', async () => {
    const { calls } = base({
      'GET /api/v1/owner/devices': () => ok([makeDevice()]),
      'PATCH /api/v1/owner/devices/dev-1': () => ok(makeDevice({ name: 'Kassa 2' })),
      'POST /api/v1/owner/devices/dev-1/revoke': () => ok(makeDevice({ revoked_at: '2026-10-21T10:00:00+05:00' })),
    });
    const typing = await open();
    await typing.click(await screen.findByRole('button', { name: 'Kassa 1: nomini o\'zgartirish' }));
    let dialog = within(await screen.findByRole('dialog'));
    await typing.clear(dialog.getByLabelText('Nomi'));
    await typing.type(dialog.getByLabelText('Nomi'), 'Kassa 2');
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(await calls.find((call) => call.method === 'PATCH')!.json()).toEqual({ name: 'Kassa 2' });

    await typing.click(screen.getByRole('button', { name: "Kassa 1: o'chirish" }));
    dialog = within(await screen.findByRole('alertdialog'));
    expect(calls.some((call) => call.url.endsWith('/revoke'))).toBe(false);
    await typing.click(dialog.getByRole('button', { name: "O'chirish" }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    expect(screen.getByRole('status')).toHaveTextContent("Kassa 1 o'chirildi.");
  });

  it('asks a second time before removing a till with unsent operations, then resends with confirm_pending', async () => {
    const { calls } = base({
      'GET /api/v1/owner/devices': () => ok([makeDevice()]),
      'POST /api/v1/owner/devices/dev-1/revoke': async (request) => {
        const text = await request.clone().text();
        const body = (text ? JSON.parse(text) : {}) as { confirm_pending?: boolean };
        return body.confirm_pending
          ? ok(makeDevice({ revoked_at: '2026-10-21T10:00:00+05:00' }))
          : json({ success: false, message: 'Kassada 3 ta yuborilmagan yozuv bor.', data: { reason: 'pending_ops', pending_ops: 3, oldest_op_at: '2026-10-21T08:00:00+05:00' } }, 409);
      },
    });
    const typing = await open();
    await typing.click(await screen.findByRole('button', { name: "Kassa 1: o'chirish" }));
    let dialog = within(await screen.findByRole('alertdialog'));
    await typing.click(dialog.getByRole('button', { name: "O'chirish" }));
    expect(await dialog.findByText(/Kassada 3 ta yuborilmagan yozuv bor\./)).toBeInTheDocument();
    expect(dialog.getByText(/Yuborilmagan yozuvlar: 3 ta/)).toBeInTheDocument();
    expect(screen.queryByText("Kassa 1 o'chirildi.")).not.toBeInTheDocument();

    dialog = within(screen.getByRole('alertdialog'));
    await typing.click(dialog.getByRole('button', { name: 'Baribir uzish' }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    const revokes = calls.filter((call) => call.url.endsWith('/revoke'));
    expect(revokes).toHaveLength(2);
    expect(await revokes[1]!.json()).toEqual({ confirm_pending: true });
    expect(screen.getByRole('status')).toHaveTextContent("Kassa 1 o'chirildi.");
  });

  it('hides the buttons from a person who may only view the devices', async () => {
    base({ 'GET /api/v1/owner/devices': () => ok([makeDevice()]) }, ['devices.view']);
    renderPage(<SettingsView />);
    await screen.findByRole('heading', { name: 'Kassa 1' });
    expect(screen.queryByRole('button', { name: 'Ulash kodini yaratish' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /o'chirish/ })).not.toBeInTheDocument();
  });

  it('creates a pairing code and shows it big with the time it stops working, counting down', async () => {
    vi.useFakeTimers({ shouldAdvanceTime: true, now: new Date('2026-10-21T10:00:00+05:00') });
    const expires = new Date('2026-10-21T10:00:05+05:00').toISOString();
    const { calls } = base({
      'GET /api/v1/owner/devices': () => ok([]),
      'POST /api/v1/owner/devices/pairing-codes': () => ok({ code: 'ABCD-EFGH', expires_at: expires, type: 'kds', branch_id: 1 }, 201),
    });
    const typing = userEvent.setup({ advanceTimers: vi.advanceTimersByTime });
    await (async () => {
      renderPage(<SettingsView />);
      await typing.click(await screen.findByRole('tab', { name: 'Qurilmalar' }));
    })();
    await typing.click(await screen.findByRole('button', { name: 'Ulash kodini yaratish' }));
    const form = within(await screen.findByRole('dialog'));
    await typing.selectOptions(form.getByLabelText('Turi'), 'kds');
    await typing.selectOptions(form.getByLabelText('Filial'), 'Markaz');
    await typing.type(form.getByLabelText('Nomi'), 'Oshxona');
    await typing.click(form.getByRole('button', { name: 'Kod yaratish' }));

    expect(await screen.findByTestId('pairing-code')).toHaveTextContent('ABCD-EFGH');
    expect(await calls.find((call) => call.method === 'POST')!.json()).toEqual({ type: 'kds', branch_id: 1, name: 'Oshxona' });
    expect(screen.getByRole('timer')).toHaveTextContent(/\(0:0\d qoldi\)/);
    expect(screen.getByText('Kodni Oshxona ekrani ilovasida kiriting.')).toBeInTheDocument();

    // It runs out
    await act(async () => {
      await vi.advanceTimersByTimeAsync(6000);
    });
    expect(await screen.findByText('Kodning muddati tugadi.')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Yangi kod' })).toBeInTheDocument();
    await typing.click(screen.getByRole('button', { name: 'Yangi kod' }));
    expect(await screen.findByRole('button', { name: 'Kod yaratish' })).toBeInTheDocument();
  });

  it('pairs a free customer display: the branch is required, and the code says which app takes it', async () => {
    const expires = new Date(Date.now() + 10 * 60_000).toISOString();
    const { calls } = base({
      'GET /api/v1/owner/devices': () => ok([]),
      'POST /api/v1/owner/devices/pairing-codes': () => ok({ code: 'WXYZ-2345', expires_at: expires, type: 'display', branch_id: 1 }, 201),
    });
    const typing = await open();
    await typing.click(await screen.findByRole('button', { name: 'Ulash kodini yaratish' }));
    const form = within(await screen.findByRole('dialog'));
    await typing.selectOptions(form.getByLabelText('Turi'), 'display');

    // No branch: nothing is sent, the field says why
    await typing.click(form.getByRole('button', { name: 'Kod yaratish' }));
    expect(await form.findByText('Mijoz ekrani uchun filialni tanlang.')).toBeInTheDocument();
    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(0);

    await typing.selectOptions(form.getByLabelText('Filial'), 'Markaz');
    await typing.click(form.getByRole('button', { name: 'Kod yaratish' }));
    expect(await screen.findByTestId('pairing-code')).toHaveTextContent('WXYZ-2345');
    expect(await calls.find((call) => call.method === 'POST')!.json()).toEqual({ type: 'display', branch_id: 1 });
    expect(screen.getByText('Kodni Mijoz ekrani (bepul) ilovasida kiriting.')).toBeInTheDocument();
  });

  it('lets a customer display follow one till of its branch', async () => {
    const expires = new Date(Date.now() + 10 * 60_000).toISOString();
    const tills = [
      { uuid: '11111111-1111-4111-8111-111111111111', type: 'pos', name: 'Kassa 1', branch_id: 1, revoked_at: null },
      { uuid: '22222222-2222-4222-8222-222222222222', type: 'pos', name: 'Kassa 2', branch_id: 1, revoked_at: null },
      { uuid: '33333333-3333-4333-8333-333333333333', type: 'pos', name: 'Boshqa filial kassasi', branch_id: 2, revoked_at: null },
      { uuid: '44444444-4444-4444-8444-444444444444', type: 'kds', name: 'Oshxona', branch_id: 1, revoked_at: null },
    ];
    const { calls } = base({
      'GET /api/v1/owner/devices': () => ok(tills),
      'POST /api/v1/owner/devices/pairing-codes': () => ok({ code: 'WXYZ-2345', expires_at: expires, type: 'display', branch_id: 1 }, 201),
    });
    const typing = await open();
    await typing.click(await screen.findByRole('button', { name: 'Ulash kodini yaratish' }));
    const form = within(await screen.findByRole('dialog'));
    await typing.selectOptions(form.getByLabelText('Turi'), 'display');
    await typing.selectOptions(form.getByLabelText('Filial'), 'Markaz');

    const till = form.getByLabelText('Qaysi kassaning ekrani');
    expect(within(till).getAllByRole('option').map((option) => option.textContent)).toEqual(['Filialning oxirgi cheki', 'Kassa 1', 'Kassa 2']);
    await typing.selectOptions(till, 'Kassa 2');
    await typing.click(form.getByRole('button', { name: 'Kod yaratish' }));
    await screen.findByTestId('pairing-code');
    expect(await calls.find((call) => call.method === 'POST')!.json()).toEqual({ type: 'display', branch_id: 1, till_uuid: '22222222-2222-4222-8222-222222222222' });
  });

  it("shows the server's refusal when the code cannot be created", async () => {
    base({ 'GET /api/v1/owner/devices': () => ok([]), 'POST /api/v1/owner/devices/pairing-codes': () => refusal('Xato', 422, { errors: { branch_id: ['Filial topilmadi.'] } }) });
    const typing = await open();
    await typing.click(await screen.findByRole('button', { name: 'Ulash kodini yaratish' }));
    const form = within(await screen.findByRole('dialog'));
    await typing.click(form.getByRole('button', { name: 'Kod yaratish' }));
    expect(await form.findByText('Filial topilmadi.')).toBeInTheDocument();
  });
});
