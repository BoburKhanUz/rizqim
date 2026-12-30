import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import type { TillSyncError } from '@rizqim/staff';
import { setSession } from '@/lib/session/client';
import { API, json, mockFetch, renderPage } from '@/test/helpers';
import { AuthProvider } from '../AuthProvider';
import { makeBranch } from '../management/testSupport';
import { ok, ownerAnswer, signIn } from '../pos/testSupport';
import { BranchScopeProvider, BranchSwitcher } from '../shell/BranchScope';
import { SyncErrorsView } from './SyncErrorsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => setSession(null));

const error = (over: Partial<TillSyncError> = {}): TillSyncError => ({
  op_id: 'op-1',
  seq: 4,
  type: 'bill.pay',
  type_label: "To'lov olindi",
  status: 'conflict',
  reason: 'payment_unallocated',
  message: "To'lov (45 000 so'm) schyotga yozilmadi.",
  sig_status: null,
  staff_continued: false,
  staff: null,
  device: { uuid: 'dev-1', name: 'Kassa 1' },
  origin_device: null,
  occurred_at: '2026-10-22T12:30:00+05:00',
  received_at: '2026-10-22T13:00:00+05:00',
  applied_at: null,
  clock_skew_seconds: null,
  order: { uuid: 'o1', local_number: 'A-17', short_code: 'B101', table_ref: '5', status: 'served' },
  payload: {},
  refs: {},
  unallocated_payments: [payment()],
  resolved_at: null,
  resolved_by: null,
  resolution: null,
  resolution_note: null,
  ...over,
});

function payment(over: Partial<TillSyncError['unallocated_payments'][number]> = {}): TillSyncError['unallocated_payments'][number] {
  return { uuid: 'p1', tender: 'cash', amount: '45000.00', status: 'paid', allocated: false, bill_uuid: null, shift_uuid: null, late_sync: true, remainder: false, order_uuid: 'o1', order_status: 'served', order_closed: false, ...over };
}

const page = (errors: TillSyncError[], current = 1, last = 1, total = errors.length) => ok({ errors, meta: { current_page: current, last_page: last, per_page: 50, total } });

const base = (answer: () => Response | Promise<Response>, keys?: string[]) =>
  mockFetch({
    'GET /api/v1/me/permissions': () => ownerAnswer(keys),
    'GET /api/v1/owner/branches': () => ok([makeBranch(), makeBranch({ id: 2, name: 'Yunusobod' })]),
    'GET /api/v1/pos/sync/errors': answer,
    'POST /api/session/refresh': () => json({ access_token: 'token', expires_at: new Date(Date.now() + 900_000).toISOString(), user: { id: 7, name: 'Aziz', role: 'owner' } }),
  });

const requests = (calls: Request[]) => calls.filter((call) => new URL(call.url).pathname === '/api/v1/pos/sync/errors');

describe('SyncErrorsView', () => {
  it('shows the time, till, operation, order, reason, the money outside a bill and that it is settled at the till', async () => {
    base(() => page([error()]));
    renderPage(<SyncErrorsView />);
    const list = await screen.findByRole('list', { name: 'Tekshiriladigan yozuvlar' });
    expect(within(list).getByText('Kassa 1')).toBeInTheDocument();
    expect(within(list).getByText("To'lov olindi")).toBeInTheDocument();
    expect(within(list).getByText('A-17')).toBeInTheDocument();
    expect(within(list).getByText('Stol: 5')).toBeInTheDocument();
    expect(within(list).getByText("Pul olindi, lekin schyotga yozilmadi")).toBeInTheDocument();
    expect(within(list).getByText("To'lov (45 000 so'm) schyotga yozilmadi.")).toBeInTheDocument();
    expect(list.querySelector('time')).toHaveAttribute('dateTime', '2026-10-22T12:30:00+05:00');
    const money = within(list).getByRole('list', { name: 'Schyotdan tashqari pul' });
    expect(money).toHaveTextContent("Naqd · 45 000 so'm");
    expect(within(money).getByText("Schyotga qo'yilmagan")).toBeInTheDocument();
    expect(within(money).getByText('Kech kelgan: keyingi smenani kutmoqda')).toBeInTheDocument();
    expect(within(list).getByText('Kassada hal qilinadi')).toBeInTheDocument();
  });

  it('has no button that settles anything, and only reads', async () => {
    const { calls } = base(() => page([error()]));
    renderPage(<SyncErrorsView />);
    const list = await screen.findByRole('list', { name: 'Tekshiriladigan yozuvlar' });
    expect(within(list).queryByRole('button')).not.toBeInTheDocument();
    expect(calls.every((call) => call.method === 'GET')).toBe(true);
  });

  it("falls back to the server's words and the operation's label for codes it does not know", async () => {
    base(() => page([error({ type: 'new.kind', type_label: 'Yangi amal', status: 'rejected', reason: 'brand_new', message: null, order: null, device: null, unallocated_payments: [] })]));
    renderPage(<SyncErrorsView />);
    const list = await screen.findByRole('list', { name: 'Tekshiriladigan yozuvlar' });
    expect(within(list).getByText('Yangi amal')).toBeInTheDocument();
    expect(within(list).getByText('brand_new')).toBeInTheDocument();
    expect(within(list).getByText("Yozilmadi")).toBeInTheDocument();
    expect(within(list).queryByRole('list')).not.toBeInTheDocument();
  });

  it('pages, and starts from the first page of another branch', async () => {
    const user = userEvent.setup();
    const { calls } = base(() => page([error()], 1, 2, 60));
    renderPage(
      <AuthProvider apiBaseUrl={API}>
        <BranchScopeProvider>
          <BranchSwitcher />
          <SyncErrorsView />
        </BranchScopeProvider>
      </AuthProvider>,
    );
    await user.click(await screen.findByRole('button', { name: 'Keyingi' }));
    await waitFor(() => expect(new URL(requests(calls).at(-1)!.url).searchParams.get('page')).toBe('2'));
    await user.selectOptions(await screen.findByLabelText('Filial'), '2');
    await waitFor(() => {
      const params = new URL(requests(calls).at(-1)!.url).searchParams;
      expect(Object.fromEntries(params)).toEqual({ branch_id: '2', page: '1' });
    });
  });

  it('has an empty state', async () => {
    base(() => page([]));
    renderPage(<SyncErrorsView />);
    expect(await screen.findByText("Tekshiriladigan yozuv yo'q")).toBeInTheDocument();
  });

  it('shows loading, then the server error with a retry', async () => {
    let fail = true;
    const user = userEvent.setup();
    base(() => (fail ? json({ success: false, message: 'Server xatosi' }, 500) : page([error()])));
    renderPage(<SyncErrorsView />);
    expect(screen.getByRole('status')).toHaveAttribute('aria-busy', 'true');
    expect(await screen.findByText('Server xatosi')).toBeInTheDocument();
    fail = false;
    await user.click(screen.getByRole('button', { name: 'Qayta urinish' }));
    expect(await screen.findByText('Kassada hal qilinadi')).toBeInTheDocument();
  });

  it('asks nothing without orders.view', async () => {
    const { calls } = base(() => page([]), ['reports.view']);
    renderPage(<SyncErrorsView />);
    expect(await screen.findByText(/buyurtmalarni ko'rish ruxsati kerak/)).toBeInTheDocument();
    expect(requests(calls)).toHaveLength(0);
  });
});
