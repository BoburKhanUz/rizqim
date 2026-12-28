import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import type { CourierIssue } from '@rizqim/staff';
import { describe, expect, it, vi } from 'vitest';
import { courierFixture } from '@/test/courierFixtures';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { CouriersView } from '../CouriersView';

const D = '/api/v1/dispatch';
const ok = (data: unknown) => json({ success: true, message: 'OK', data });
const ISSUES = courierFixture('dispatch.issues.cash').response.data.issues as CourierIssue[];

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/couriers' }));

function show(issues: unknown[], permissions = ['orders.cancel', 'courier_cash.manage'], extra: Parameters<typeof mockFetch>[0] = {}) {
  const net = mockFetch({
    'GET /api/v1/me/permissions': () => ok({ role: 'manager', store_id: 1, branch_id: 2, branch_scoped: true, permissions, device_uuid: null }),
    [`GET ${D}/issues`]: () => ok({ issues, next_cursor: null }),
    [`GET ${D}/cash`]: () => json(courierFixture('dispatch.cash').response),
    ...extra,
  });
  renderPage(<CouriersView />);
  return net;
}
const openIssues = async () => {
  const tab = await screen.findByRole('tab', { name: 'Muammolar' });
  await userEvent.click(tab);
};

describe('issues about money', () => {
  it('shows a reason, a decision and a resolved decision it does not know without falling over', async () => {
    show([
      { ...ISSUES[0], reason: 'something_new', decisions: ['dismiss', 'brand_new'] },
      { ...ISSUES[1], uuid: 'b', reason: 'toString', decisions: ['brand_new'], order_code: 'ESKI01', resolved_at: '2027-01-15T12:00:00Z', decision: 'brand_new' },
    ], ['orders.cancel']);
    expect(await screen.findAllByText('Kuryer ishida kelishmovchilik')).toHaveLength(2);
    const actions = screen.getByRole('group', { name: 'K7M2QX: qaror' });
    // What a decision would do is not known here: it is not offered
    expect(within(actions).getAllByRole('button').map((button) => button.textContent)).toEqual(["Hech narsa o'zgartirmaslik"]);
    expect(screen.getByText(/^Boshqa qaror\. /)).toBeInTheDocument();
  });

  it('offers the decisions of the three money reasons, and leaves the ones about cash to who may take them', async () => {
    const { calls } = show(ISSUES, ['orders.cancel', 'courier_cash.manage'], { [`POST ${D}/issues/${ISSUES[1]!.uuid}/resolve`]: () => ok({ ...ISSUES[1], resolved_at: '2027-01-15T12:00:00Z', decision: 'cash_settled' }) });
    await openIssues();
    const labels = () => screen.getAllByRole('group', { name: 'K7M2QX: qaror' }).map((group) => within(group).queryAllByRole('button').map((button) => button.textContent));
    await screen.findAllByRole('group', { name: 'K7M2QX: qaror' });
    expect(labels()).toEqual([["Hech narsa o'zgartirmaslik"], ["Pul kuryerda: hisobiga yozish", 'Kuryer pulni bergan'], ["Hech narsa o'zgartirmaslik", "Pul kuryerda: hisobiga yozish"]]);
    await userEvent.click(screen.getByRole('button', { name: 'Kuryer pulni bergan' }));
    await userEvent.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: 'Kuryer pulni bergan' }));
    expect(await screen.findByText('K7M2QX: hal qilindi.')).toBeInTheDocument();
    expect(await calls.find((call) => call.url.endsWith('/resolve'))!.json()).toEqual({ decision: 'cash_settled' });
  });

  it('without courier_cash.manage says who decides about the cash', async () => {
    show(ISSUES, ['orders.cancel']);
    expect(await screen.findAllByText('Pul haqidagi qarorni kuryerlar puliga ruxsati bor xodim beradi.')).toHaveLength(2);
    expect(screen.queryByRole('button', { name: "Pul kuryerda: hisobiga yozish" })).not.toBeInTheDocument();
  });
});
