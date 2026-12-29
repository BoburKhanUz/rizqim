import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { ok, ownerAnswer, signIn } from '../pos/testSupport';
import type { StoreComplaint } from './api';
import { ComplaintsView } from './ComplaintsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => setSession(null));

const complaint = (over: Partial<StoreComplaint> = {}): StoreComplaint => ({
  id: 7,
  type: 'QUALITY_ISSUE',
  description: 'Osh sovuq keldi',
  status: 'pending',
  reply: null,
  resolution_comment: null,
  created_at: '2026-12-20T10:00:00+05:00',
  order: { uuid: 'o-7', short_code: 'AB12CD' },
  user: { name: 'Olim' },
  ...over,
});

const routes = (permissions: string[], list: () => StoreComplaint[]) => ({
  'GET /api/v1/me/permissions': () => ownerAnswer(permissions),
  'GET /api/v1/complaints': () => ok(list()),
});

describe('Shikoyatlar', () => {
  it('lists the waiting ones first and sends the answer', async () => {
    let listed = [complaint({ id: 9, status: 'closed', description: 'Eski gap', reply: 'Uzr', resolution_comment: 'Pul qaytarildi' }), complaint()];
    const { calls } = mockFetch({
      ...routes(['orders.view', 'orders.manage'], () => listed),
      'POST /api/v1/complaints/7/reply': () => {
        listed = [complaint({ status: 'owner_replied', reply: 'Uzr, almashtiramiz' })];
        return ok(listed[0]);
      },
    });
    renderPage(<ComplaintsView />);

    const items = within(await screen.findByRole('list', { name: 'Shikoyatlar' })).getAllByRole('listitem');
    expect(items[0]).toHaveTextContent('Osh sovuq keldi');
    expect(items[0]).toHaveTextContent('#AB12CD · Olim');
    expect(items[1]).toHaveTextContent('RIZQIM qaroriPul qaytarildi');
    const user = userEvent.setup();
    const send = await screen.findByRole('button', { name: 'Javob yuborish' });
    expect(send).toBeDisabled();
    await user.type(screen.getByLabelText('Mijozga javob'), ' Uzr, almashtiramiz ');
    await user.click(send);

    expect(await screen.findByText('Uzr, almashtiramiz')).toBeInTheDocument();
    expect(screen.getByText('Javob berilgan')).toBeInTheDocument();
    expect(await calls.find((call) => call.method === 'POST')?.json()).toEqual({ reply: 'Uzr, almashtiramiz' });
  });

  it('says why an answer was refused and shows the complaint as it is now', async () => {
    let listed = [complaint()];
    mockFetch({
      ...routes(['orders.view', 'orders.manage'], () => listed),
      'POST /api/v1/complaints/7/reply': () => {
        listed = [complaint({ status: 'in_review' })];
        return json({ success: false, message: "Bu shikoyat RIZQIM yordam xizmatiga yuborilgan: javobni endi o'zgartirib bo'lmaydi.", data: { reason: 'complaint_not_open', status: 'in_review' } }, 409);
      },
    });
    renderPage(<ComplaintsView />);
    const user = userEvent.setup();
    await user.type(await screen.findByLabelText('Mijozga javob'), 'Uzr');
    await user.click(screen.getByRole('button', { name: 'Javob yuborish' }));
    expect(await screen.findByText("RIZQIM ko'rib chiqmoqda")).toBeInTheDocument();
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Javob yuborish' })).toBeNull());
  });

  it('a manager who only sees the orders reads and is offered no answer', async () => {
    mockFetch(routes(['orders.view'], () => [complaint()]));
    renderPage(<ComplaintsView />);
    expect(await screen.findByText('Osh sovuq keldi')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Javob yuborish' })).toBeNull();
  });

  it('says when there are none', async () => {
    mockFetch(routes(['orders.view'], () => []));
    renderPage(<ComplaintsView />);
    expect(await screen.findByText("Shikoyat yo'q")).toBeInTheDocument();
  });
});
