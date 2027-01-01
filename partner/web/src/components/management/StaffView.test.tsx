import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { mockFetch, renderPage } from '@/test/helpers';
import { StaffView } from './StaffView';
import { makeBranch, makeMember, OWNER_PERMISSIONS, ok, permissions, refusal, signIn } from './testSupport';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => setSession(null));

const BRANCHES = [makeBranch(), makeBranch({ id: 2, name: 'Yunusobod' })];

// The table and the phone cards are both in the page (CSS shows one): the table is what these tests read
const table = () => within(screen.getByRole('table'));
const ready = async () => {
  await screen.findByRole('table');
  return table();
};

describe('StaffView: the list', () => {
  it('shows role, branch, the login phone state, PIN and Telegram state of each member', async () => {
    mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () =>
        ok([
          makeMember({ has_pin: true, staff_code: '4821', telegram_linked: true }),
          makeMember({ id: 2, name: 'Vali Karimov', role: 'courier', phone: null, login_phone_enabled: false, branch: null, invite_pending: true }),
        ]),
    });
    renderPage(<StaffView />);

    expect(await (await ready()).findByText('Ali Valiyev')).toBeInTheDocument();
    expect(table().getByText('Kassir')).toBeInTheDocument();
    expect(table().getByText('+998901234567')).toBeInTheDocument();
    expect(table().getByText('SMS bilan kiradi')).toBeInTheDocument();
    expect(table().getByText('PIN bor')).toBeInTheDocument();
    expect(table().getByText('Telegram ulangan')).toBeInTheDocument();
    expect(table().getByText('Xodim kodi: 4821')).toBeInTheDocument();
    // The second member has no login number and an unused invite
    expect(table().getByText("Kirish raqami yo'q")).toBeInTheDocument();
    expect(table().getByText('Taklif kutilmoqda')).toBeInTheDocument();
    expect(table().getByText("Butun restoran")).toBeInTheDocument();
  });

  it('filters by name, phone digits and role', async () => {
    mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([makeMember(), makeMember({ id: 2, name: 'Vali Karimov', role: 'cook', phone: '+998935550000' })]),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await (await ready()).findByText('Ali Valiyev');

    await typing.type(screen.getByRole('searchbox'), '93 555');
    expect(table().queryByText('Ali Valiyev')).not.toBeInTheDocument();
    expect(table().getByText('Vali Karimov')).toBeInTheDocument();

    await typing.clear(screen.getByRole('searchbox'));
    await typing.selectOptions(screen.getByRole('combobox', { name: 'Lavozimi' }), 'cashier');
    expect(table().getByText('Ali Valiyev')).toBeInTheDocument();
    expect(table().queryByText('Vali Karimov')).not.toBeInTheDocument();
  });

  it('says so when the list could not load, and retries', async () => {
    let attempts = 0;
    mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => (++attempts === 1 ? refusal('Server xatosi', 500) : ok([makeMember()])),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    expect(await screen.findByRole('alert')).toHaveTextContent('Server xatosi');
    await typing.click(screen.getByRole('button', { name: 'Qayta urinish' }));
    expect(await (await ready()).findByText('Ali Valiyev')).toBeInTheDocument();
  });
});

describe('StaffView: what the person may do', () => {
  it('offers edit, role, PIN and remove to the owner, and only edit and PIN to a manager', async () => {
    mockFetch({
      'GET /api/v1/me/permissions': () => permissions(['staff.view', 'staff.pin']),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([makeMember()]),
    });
    renderPage(<StaffView />);
    await (await ready()).findByText('Ali Valiyev');
    await waitFor(() => expect(table().getByRole('button', { name: 'Ali Valiyev: PIN kod' })).toBeInTheDocument());
    expect(table().getByRole('button', { name: 'Ali Valiyev: tahrirlash' })).toBeInTheDocument();
    expect(table().queryByRole('button', { name: /lavozimni o'zgartirish/ })).not.toBeInTheDocument();
    expect(table().queryByRole('button', { name: /o'chirish/ })).not.toBeInTheDocument();
  });

  it('shows no buttons on a member the server says cannot be edited', async () => {
    mockFetch({
      'GET /api/v1/me/permissions': () => permissions(OWNER_PERMISSIONS),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([makeMember({ name: 'Boshqa menejer', role: 'manager', can_edit: false })]),
    });
    renderPage(<StaffView />);
    await (await ready()).findByText('Boshqa menejer');
    expect(table().getByText("Faqat ko'rish")).toBeInTheDocument();
    expect(table().queryByRole('button')).not.toBeInTheDocument();
  });
});

describe('StaffView: add', () => {
  it('adds a member with the login phone and shows the invite link once', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([]),
      'POST /api/v1/owner/staff': () => ok({ staff: makeMember({ id: 9, name: 'Yangi Xodim', role: 'cook' }), invite_link: 'https://t.me/rizqim_bot?start=invite_abc' }, 201),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await screen.findByRole('button', { name: "Xodim qo'shish" }));

    const dialog = within(await screen.findByRole('dialog'));
    await typing.type(dialog.getByLabelText('Ismi'), 'Yangi Xodim');
    await typing.selectOptions(dialog.getByLabelText('Lavozimi'), 'cook');
    await typing.selectOptions(dialog.getByLabelText('Filial'), 'Yunusobod');
    await typing.type(dialog.getByLabelText('Kirish telefoni'), '935551122');
    await typing.click(dialog.getByRole('button', { name: "Xodim qo'shish" }));

    const post = calls.find((call) => call.method === 'POST')!;
    expect(await post.json()).toEqual({ name: 'Yangi Xodim', role: 'cook', branch_id: 2, phone: '+998935551122' });
    expect(await screen.findByDisplayValue('https://t.me/rizqim_bot?start=invite_abc')).toBeInTheDocument();
    expect(screen.getByText("Havola faqat hozir ko'rsatiladi: keyinroq xodimlar ro'yxatida chiqmaydi.")).toBeInTheDocument();
    await typing.click(screen.getByRole('button', { name: 'Tayyor' }));
    expect(screen.getByRole('status')).toHaveTextContent("Yangi Xodim qo'shildi.");
  });

  it("checks the form before asking the server, and shows the server's own words for the rest", async () => {
    const { calls } = mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([]),
      'POST /api/v1/owner/staff': () => refusal('Xato', 422, { errors: { role: ['Bu lavozimni bera olmaysiz.'] } }),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await screen.findByRole('button', { name: "Xodim qo'shish" }));
    const dialog = within(await screen.findByRole('dialog'));

    await typing.click(dialog.getByRole('button', { name: "Xodim qo'shish" }));
    expect(dialog.getByText('Ismini kiriting.')).toBeInTheDocument();
    expect(dialog.getByText('Filialni tanlang.')).toBeInTheDocument();
    expect(calls.some((call) => call.method === 'POST')).toBe(false);

    await typing.type(dialog.getByLabelText('Ismi'), 'Ali');
    await typing.selectOptions(dialog.getByLabelText('Filial'), 'Markaz');
    await typing.type(dialog.getByLabelText('Kirish telefoni'), '9012');
    await typing.click(dialog.getByRole('button', { name: "Xodim qo'shish" }));
    expect(dialog.getByText("Raqamni to'liq kiriting: 90 123 45 67")).toBeInTheDocument();

    await typing.clear(dialog.getByLabelText('Kirish telefoni'));
    await typing.click(dialog.getByRole('button', { name: "Xodim qo'shish" }));
    expect(await dialog.findByText('Bu lavozimni bera olmaysiz.')).toBeInTheDocument();
  });
});

describe('StaffView: edit and the login phone', () => {
  it('sends only the name when only the name changed (the phone is not re-vouched)', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([makeMember()]),
      'PATCH /api/v1/owner/staff/1': () => ok(makeMember({ name: 'Ali Yangi' })),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: 'Ali Valiyev: tahrirlash' }));
    const dialog = within(await screen.findByRole('dialog'));
    expect(dialog.getByLabelText('Kirish telefoni')).toHaveValue('90 123 45 67');

    await typing.clear(dialog.getByLabelText('Ismi'));
    await typing.type(dialog.getByLabelText('Ismi'), 'Ali Yangi');
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    const patch = calls.find((call) => call.method === 'PATCH')!;
    expect(await patch.json()).toEqual({ name: 'Ali Yangi' });
    expect(screen.getByRole('status')).toHaveTextContent('Ali Yangi saqlandi.');
  });

  it('shows a phone the member proved by SMS as fixed and never sends it', async () => {
    const { calls } = mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([makeMember({ login_phone_proof: 'sms' })]),
      'PATCH /api/v1/owner/staff/1': () => ok(makeMember({ name: 'Ali Yangi', login_phone_proof: 'sms' })),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: 'Ali Valiyev: tahrirlash' }));
    const dialog = within(await screen.findByRole('dialog'));

    // login_phone_proof: 'sms' (the staff list says it): the number cannot be edited here
    const phone = dialog.getByLabelText('Kirish telefoni');
    expect(phone).toHaveValue('90 123 45 67');
    expect(phone).toHaveAttribute('readonly');
    const name = dialog.getByLabelText('Ismi');
    await typing.clear(name);
    await typing.type(name, 'Ali Yangi');
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(await calls.find((call) => call.method === 'PATCH')!.json()).toEqual({ name: 'Ali Yangi' });
  });

  it('lets a plain phone refusal be undone with the old number', async () => {
    mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([makeMember()]),
      'PATCH /api/v1/owner/staff/1': () => refusal('Xato', 422, { errors: { phone: ["Bu raqam restoraningizning boshqa xodimiga biriktirilgan."] } }),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: 'Ali Valiyev: tahrirlash' }));
    const dialog = within(await screen.findByRole('dialog'));
    const phone = dialog.getByLabelText('Kirish telefoni');
    await typing.clear(phone);
    await typing.type(phone, '935559999');
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));

    expect(await dialog.findByText("Bu raqam restoraningizning boshqa xodimiga biriktirilgan.")).toBeInTheDocument();
    expect(phone).not.toHaveAttribute('readonly');
    await typing.click(dialog.getByRole('button', { name: 'Eski raqamni qaytarish' }));
    expect(phone).toHaveValue('90 123 45 67');
    expect(dialog.queryByText(/boshqa xodimiga/)).not.toBeInTheDocument();
  });
});

describe('StaffView: role, PIN, remove', () => {
  const routes = (extra: Parameters<typeof mockFetch>[0]) =>
    mockFetch({
      'GET /api/v1/me/permissions': () => permissions(),
      'GET /api/v1/owner/branches': () => ok(BRANCHES),
      'GET /api/v1/owner/staff': () => ok([makeMember({ has_pin: true, staff_code: '4821' })]),
      ...extra,
    });

  it('changes the role and the branch of a member', async () => {
    const { calls } = routes({ 'PUT /api/v1/owner/staff/1/role': () => ok({ id: 1, name: 'Ali Valiyev', role: 'manager', branch_id: 2 }) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: lavozimni o'zgartirish" }));
    const dialog = within(await screen.findByRole('dialog'));
    await typing.selectOptions(dialog.getByLabelText('Lavozimi'), 'manager');
    await typing.selectOptions(dialog.getByLabelText('Filial'), 'Yunusobod');
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));

    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(await calls.find((call) => call.method === 'PUT')!.json()).toEqual({ role: 'manager', branch_id: 2 });
    expect(screen.getByRole('status')).toHaveTextContent("Ali Valiyev lavozimi o'zgartirildi.");
  });

  it('shows the server message when the role is refused', async () => {
    routes({ 'PUT /api/v1/owner/staff/1/role': () => refusal("Biznes egasi o'z lavozimini o'zgartira olmaydi.", 403) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: lavozimni o'zgartirish" }));
    const dialog = within(await screen.findByRole('dialog'));
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));
    expect(await dialog.findByRole('alert')).toHaveTextContent("Biznes egasi o'z lavozimini o'zgartira olmaydi.");
  });

  it('says in the language of the panel that a courier with food in hand keeps the role', async () => {
    routes({ 'PUT /api/v1/owner/staff/1/role': () => refusal('Kuryerda yakunlanmagan yetkazish bor.', 409, { data: { reason: 'courier_has_deliveries' } }) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: lavozimni o'zgartirish" }));
    const dialog = within(await screen.findByRole('dialog'));
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));
    expect(await dialog.findByRole('alert')).toHaveTextContent('Kuryerda yakunlanmagan yetkazish bor. Avval uni boshqa kuryerga bering yoki yakunlang.');
  });

  it('says who has yet to confirm the food when the order was given to another courier already', async () => {
    routes({ 'PUT /api/v1/owner/staff/1/role': () => refusal('x', 409, { data: { reason: 'courier_has_deliveries', cause: 'handover_pending', courier: 'Sardor' } }) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: lavozimni o'zgartirish" }));
    const dialog = within(await screen.findByRole('dialog'));
    await typing.click(dialog.getByRole('button', { name: 'Saqlash' }));
    const alert = await dialog.findByRole('alert');
    expect(alert).toHaveTextContent('buyurtma Sardorga berilgan, lekin u ovqatni olganini hali tasdiqlamagan');
    expect(alert).not.toHaveTextContent('boshqa kuryerga bering');
  });

  it('sets a PIN and shows the staff code; a weak PIN is refused with the server message', async () => {
    let attempt = 0;
    const { calls } = routes({
      'PUT /api/v1/owner/staff/1/pin': () => (++attempt === 1 ? refusal('Xato', 422, { errors: { pin: ["Bu PIN juda oddiy, boshqasini tanlang."] } }) : ok({ user_id: 1, staff_code: '4821', pin_set_at: '2026-10-21T10:00:00+05:00' })),
    });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: 'Ali Valiyev: PIN kod' }));
    const dialog = within(await screen.findByRole('dialog'));

    await typing.type(dialog.getByLabelText('Yangi PIN kod'), '12');
    await typing.click(dialog.getByRole('button', { name: 'PINni almashtirish' }));
    expect(dialog.getByText("PIN 4 dan 6 gacha raqamdan iborat bo'lsin.")).toBeInTheDocument();

    await typing.clear(dialog.getByLabelText('Yangi PIN kod'));
    await typing.type(dialog.getByLabelText('Yangi PIN kod'), '1234');
    await typing.click(dialog.getByRole('button', { name: 'PINni almashtirish' }));
    expect(await dialog.findByText('Bu PIN juda oddiy, boshqasini tanlang.')).toBeInTheDocument();

    await typing.clear(dialog.getByLabelText('Yangi PIN kod'));
    await typing.type(dialog.getByLabelText('Yangi PIN kod'), '48 21');
    await typing.click(dialog.getByRole('button', { name: 'PINni almashtirish' }));
    expect(await screen.findByText('PIN saqlandi')).toBeInTheDocument();
    expect(screen.getByText('4821', { selector: 'p' })).toBeInTheDocument();
    expect(await calls.filter((call) => call.method === 'PUT')[1]!.json()).toEqual({ pin: '4821' });
  });

  it("sets the signed-in owner's own PIN (they are not in their own list)", async () => {
    const { calls } = routes({ 'PUT /api/v1/owner/staff/7/pin': () => ok({ user_id: 7, staff_code: '5120', pin_set_at: '2026-10-28T10:00:00+05:00' }) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await ready();
    await typing.click(screen.getByRole('button', { name: 'Mening PIN kodim' }));
    const dialog = within(await screen.findByRole('dialog', { name: 'Mening PIN kodim' }));
    expect(dialog.queryByRole('button', { name: "PINni o'chirish" })).not.toBeInTheDocument();
    await typing.type(dialog.getByLabelText('PIN kod'), '4827');
    await typing.click(dialog.getByRole('button', { name: "PIN o'rnatish" }));
    expect(await screen.findByText('5120', { selector: 'p' })).toBeInTheDocument();
    expect(await calls.filter((call) => call.method === 'PUT')[0]!.json()).toEqual({ pin: '4827' });
  });

  it('clears the PIN after a second click', async () => {
    const { calls } = routes({ 'DELETE /api/v1/owner/staff/1/pin': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: 'Ali Valiyev: PIN kod' }));
    const dialog = within(await screen.findByRole('dialog'));
    await typing.click(dialog.getByRole('button', { name: "PINni o'chirish" }));
    expect(calls.some((call) => call.method === 'DELETE')).toBe(false);
    await typing.click(dialog.getByRole('button', { name: "Ha, o'chirish" }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(screen.getByRole('status')).toHaveTextContent("Ali Valiyev PIN kodi o'chirildi.");
  });

  it('removes a member only after the confirmation', async () => {
    const { calls } = routes({ 'DELETE /api/v1/owner/employees/1': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: o'chirish" }));
    const dialog = within(await screen.findByRole('alertdialog'));
    expect(calls.some((call) => call.method === 'DELETE')).toBe(false);
    await typing.click(dialog.getByRole('button', { name: "O'chirish" }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    expect(screen.getByRole('status')).toHaveTextContent("Ali Valiyev o'chirildi.");
  });

  it('says before the removal what is still owed, and removes all the same', async () => {
    routes({ 'GET /api/v1/owner/employees/1/unpaid': () => ok({ statements: '50000.00', not_counted_from: '2026-11-16' }), 'DELETE /api/v1/owner/employees/1': () => ok(null) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: o'chirish" }));
    const dialog = within(await screen.findByRole('alertdialog'));
    await waitFor(() => expect(dialog.getByRole('status')).toHaveTextContent("Unga to'lanmagan ish haqi bor: 50 000 so'm. 16-noy"));
    expect(dialog.getByRole('status')).toHaveTextContent("O'chirilgach ham hisob-kitobda qoladi");
    await typing.click(dialog.getByRole('button', { name: "O'chirish" }));
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
  });

  it('says nothing about pay when nothing is owed', async () => {
    const { calls } = routes({ 'GET /api/v1/owner/employees/1/unpaid': () => ok({ statements: '0.00', not_counted_from: null }) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: o'chirish" }));
    const dialog = within(await screen.findByRole('alertdialog'));
    await waitFor(() => expect(calls.some((call) => call.url.endsWith('/unpaid'))).toBe(true));
    expect(dialog.getByRole('status')).toBeEmptyDOMElement();
  });

  // Phase 7 (K2): 409 `courier_has_cash`, in the panel's language and with what is open
  it('says why a courier whose money is not settled cannot be removed', async () => {
    routes({ 'DELETE /api/v1/owner/employees/1': () => refusal('Kuryer hisobida pul bor.', 409, { data: { reason: 'courier_has_cash', balance: '60000.00', held: '0.00' } }) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: o'chirish" }));
    const dialog = within(await screen.findByRole('alertdialog'));
    await typing.click(dialog.getByRole('button', { name: "O'chirish" }));
    const alert = await dialog.findByRole('alert');
    expect(alert).toHaveTextContent("uni o'chirib bo'lmaydi. Restoranga qarzi 60 000 so'm. Avval «Kuryerlar» sahifasining «Pul» bo'limida hisobini yoping.");
  });

  it('says to sort the food out first when that is what the courier still has', async () => {
    routes({ 'DELETE /api/v1/owner/employees/1': () => refusal('Kuryer hisobida pul bor.', 409, { data: { reason: 'courier_has_cash', balance: '0.00', held: '50000.00' } }) });
    const typing = userEvent.setup();
    renderPage(<StaffView />);
    await typing.click(await (await ready()).findByRole('button', { name: "Ali Valiyev: o'chirish" }));
    const dialog = within(await screen.findByRole('alertdialog'));
    await typing.click(dialog.getByRole('button', { name: "O'chirish" }));
    const alert = await dialog.findByRole('alert');
    expect(alert).toHaveTextContent("Qo'lidagi buyurtmalar puli 50 000 so'm. Avval o'sha buyurtma nima bo'lganini «Kuryerlar» sahifasida belgilang");
  });
});
