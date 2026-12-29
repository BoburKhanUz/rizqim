import { fireEvent, screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { StoreEarnings } from '@rizqim/staff';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setPerson } from '@/lib/session/client';
import { courierFixture } from '@/test/courierFixtures';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { CouriersView } from '../CouriersView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/couriers' }));

const D = '/api/v1/dispatch';
const answer = (name: string) => () => {
  const fixture = courierFixture(name);
  return json(fixture.response, fixture.status);
};
const EARNED = courierFixture('dispatch.earnings').response.data as unknown as StoreEarnings;
const mark = `POST ${D}/earnings/42/paid`;

function open(routes: Parameters<typeof mockFetch>[0] = {}) {
  const net = mockFetch({
    'GET /api/v1/me/permissions': () => json({ success: true, message: 'OK', data: { role: 'manager', store_id: 1, branch_id: 2, branch_scoped: true, permissions: ['courier_cash.manage'], device_uuid: null } }),
    [`GET ${D}/cash`]: answer('dispatch.cash'),
    [`GET ${D}/earnings`]: answer('dispatch.earnings'),
    ...routes,
  });
  renderPage(<CouriersView />);
  return net;
}
const marks = (calls: Request[]) => calls.filter((call) => call.method === 'POST' && call.url.includes('/earnings/'));
const text = (element: HTMLElement) => (element.textContent ?? '').replace(/\s/g, ' ');
const ask = async () => {
  await userEvent.click(await screen.findByRole('button', { name: "Jasur Tursunov: to'landi deb belgilash" }));
  return screen.findByRole('alertdialog');
};
const yes = (dialog: HTMLElement) => userEvent.click(within(dialog).getByRole('button', { name: "Ha, to'landi" }));

beforeEach(() => vi.useFakeTimers({ now: new Date('2027-01-14T07:00:00Z'), toFake: ['Date'] }));
afterEach(() => {
  vi.useRealTimers();
  setPerson(null, null);
  localStorage.clear();
});

describe('what the couriers earned', () => {
  it('shows each courier of this month, what is settled in the cash and what is not paid', async () => {
    const { calls } = open();
    const jasur = await screen.findByTestId('earned-42');
    expect(text(jasur)).toContain("Jami: 105 000 so'm");
    expect(text(jasur)).toContain('15 ta yetkazish');
    expect(text(jasur)).toContain("Barcha kunlar bo'yicha to'lanmagan: 126 000 so'm");
    const sardor = screen.getByTestId('earned-41');
    expect(text(sardor)).toContain("Shundan 40 000 so'm yetkazish haqi");
    expect(within(sardor).queryByRole('button', { name: /to'landi deb belgilash/ })).not.toBeInTheDocument();
    expect(text(screen.getByTestId('earned-43'))).toContain('Hozir ishlamaydi');
    const read = calls.find((call) => call.url.includes('/earnings'))!;
    expect(new URL(read.url).search).toBe('?from=2027-01-01&to=2027-01-14');
    expect(screen.getByText(/pul kassadan yozilmaydi/)).toBeInTheDocument();
  });

  it('lists a courier without pay and says why, and that no pay is set now', async () => {
    const fixture = courierFixture('dispatch.earnings').response;
    open({ [`GET ${D}/earnings`]: () => json({ ...fixture, data: { ...EARNED, pay_mode: 'none' } }) });
    const otabek = await screen.findByTestId('earned-44');
    expect(text(otabek)).toContain("Jami: 0 so'm");
    expect(text(otabek)).toContain("2 ta yetkazishga haq yozilmagan: o'sha paytda haq belgilanmagan");
    expect(text(otabek)).toContain("Yana 6 ta buyurtma kuryer ilovasi o'chiq paytda yetkazilgan");
    expect(text(screen.getByTestId('earned-42'))).not.toContain('haq yozilmagan');
    expect(screen.getByText(/Hozir yetkazish uchun haq belgilanmagan/)).toBeInTheDocument();
  });

  it('marks the days as paid with the sum that was seen, and a lost answer is sent again with the same key', async () => {
    let lost = true;
    const { calls } = open({
      [mark]: () => {
        if (!lost) return answer('dispatch.earnings_paid')();
        lost = false;
        throw new TypeError('Failed to fetch');
      },
    });
    const dialog = await ask();
    expect(text(dialog)).toContain("Jasur Tursunovga 105 000 so'm to'landimi?");
    expect(text(dialog)).toContain('kassadan pul yozilmaydi');
    await yes(dialog);
    await within(dialog).findByRole('alert');
    await yes(dialog);
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    const [first, second] = marks(calls);
    expect(await first!.json()).toEqual({ from: EARNED.from, to: EARNED.to, amount: '105000.00' });
    expect(second!.headers.get('Idempotency-Key')).toBe(first!.headers.get('Idempotency-Key'));
    expect(marks(calls)).toHaveLength(2);
  });

  it('says why a mark was refused', async () => {
    open({ [mark]: answer('dispatch.earnings_paid.409.already_paid') });
    const dialog = await ask();
    await yes(dialog);
    expect(await within(dialog).findByRole('alert')).toHaveTextContent("Bu kunlar haqi allaqachon to'langan deb belgilangan.");
  });

  it('undoes a mistaken mark with a reason, and says that no till changes', async () => {
    const { calls } = open({ [`POST ${D}/earnings/41/unpaid`]: answer('dispatch.earnings_unpaid') });
    const sardor = await screen.findByTestId('earned-41');
    expect(text(sardor)).toContain("To'landi belgisi: 35 000 so'm");
    expect(text(sardor)).toContain('Dilnoza Karimova');
    await userEvent.click(within(sardor).getByRole('button', { name: /belgini bekor qilish/ }));
    const dialog = await screen.findByRole('alertdialog');
    expect(text(dialog)).toContain('kassa o\'zgarmaydi');
    const undo = within(dialog).getByRole('button', { name: 'Ha, bekor qilish' });
    await userEvent.click(undo);
    expect(within(dialog).getByText('Sababni yozing')).toBeInTheDocument();
    expect(marks(calls)).toHaveLength(0);
    await userEvent.type(within(dialog).getByLabelText('Sabab'), "Boshqa kuryer o'rniga belgilangan");
    await userEvent.click(undo);
    await waitFor(() => expect(screen.queryByRole('alertdialog')).not.toBeInTheDocument());
    expect(await marks(calls)[0]!.json()).toEqual({ paid_at: '2027-01-14T06:30:00.000000Z', amount: '35000.00', reason: "Boshqa kuryer o'rniga belgilangan" });
    expect(screen.getByText(/belgi bekor qilindi, 35\s000 so'm yana to'lanmagan/)).toBeInTheDocument();
  });

  it('says that a mark is undone already', async () => {
    open({ [`POST ${D}/earnings/41/unpaid`]: answer('dispatch.earnings_unpaid.409.not_paid') });
    await userEvent.click(within(await screen.findByTestId('earned-41')).getByRole('button', { name: /belgini bekor qilish/ }));
    const dialog = await screen.findByRole('alertdialog');
    await userEvent.type(within(dialog).getByLabelText('Sabab'), 'Adashib');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Ha, bekor qilish' }));
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('Bu belgi allaqachon bekor qilingan.');
  });

  it('asks the server nothing for days it refuses', async () => {
    const { calls } = open();
    await screen.findByTestId('earned-42');
    const before = calls.length;
    fireEvent.change(screen.getByLabelText('Boshlanishi'), { target: { value: '2026-01-01' } });
    expect(await screen.findByText(/ko'pi bilan 90 kun/)).toBeInTheDocument();
    expect(calls).toHaveLength(before);
  });

  it('is not there on a server from before it', async () => {
    open({ [`GET ${D}/earnings`]: () => json({ message: 'Not Found' }, 404) });
    await screen.findByTestId('cash-42');
    await waitFor(() => expect(screen.queryByText('Kuryerlar haqi')).not.toBeInTheDocument());
  });
});
