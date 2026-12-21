import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import type { Permissions } from '../AuthProvider';
import { StoreLinkView } from './StoreLinkView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
const access = vi.hoisted(() => ({ value: null as Permissions | null }));
vi.mock('../AuthProvider', () => ({ useAccess: () => access.value }));

beforeEach(() => {
  setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } });
  access.value = { role: 'owner', permissions: ['reports.view', 'settings.manage'], branchScoped: false, storeId: 1, branchId: null, userId: 7, timezone: 'Asia/Tashkent' };
  URL.createObjectURL = vi.fn(() => 'blob:qr');
  URL.revokeObjectURL = vi.fn();
});
afterEach(() => {
  setSession(null);
  access.value = null;
});

const ok = (data: unknown) => ({ success: true, message: 'ok', data });
const counts = { signups: 4, customers_ordered: 2, orders: 3, revenue: '150000.00' };
const campaign = { id: 5, code: 'r1_ABC', name: 'Instagram', channel: 'instagram', channel_label: 'Instagram', starts_at: null, ends_at: null, is_active: true, status: 'active', status_label: 'Faol', links: { miniapp: 'https://t.me/x', bot: null }, counts, created_at: '2026-12-01T10:00:00+05:00' };
const report = (over: Record<string, unknown> = {}) => ({
  campaign: { id: 5, code: 'r1_ABC', name: 'Instagram' },
  period: { from: '2026-11-22', to: '2026-12-21', days: 30, timezone: 'Asia/Tashkent', basis: 'created_at' },
  collecting: true,
  totals: { visits: 120, signups: 9, customers_ordered: 4, orders: 6, revenue: '300000.00' },
  series: [
    { date: '2026-12-20', visits: 50, signups: 4, orders: 2, revenue: '100000.00' },
    { date: '2026-12-21', visits: 70, signups: 5, orders: 4, revenue: '200000.00' },
  ],
  ...over,
});
const routes = (reply: () => Response) => ({
  'GET /api/v1/owner/marketing/link': () => json(ok({ links: { miniapp: 'https://t.me/x', bot: null }, counts, totals: counts, collecting: true })),
  'GET /api/v1/owner/marketing/campaigns': () => json(ok({ data: [campaign], limit: 20, total_limit: 200, collecting: true })),
  'GET /api/v1/owner/marketing/link/qr': () => new Response('<svg/>', { status: 200, headers: { 'Content-Type': 'image/svg+xml' } }),
  'GET /api/v1/owner/marketing/campaigns/5/report': reply,
});

describe('Campaign report', () => {
  it('opens the report of a campaign with its totals and days', async () => {
    const { calls } = mockFetch(routes(() => json(ok(report()))));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'Hisobot: Instagram' }));
    const panel = await screen.findByTestId('campaign-report');
    expect(await within(panel).findByText('120')).toBeInTheDocument();
    expect(within(panel).getAllByTestId('campaign-day-bar')).toHaveLength(2);
    expect(within(panel).getByText(/Toshkent kuni/)).toBeInTheDocument();
    expect(panel.querySelector('h3')).toHaveFocus();
    const url = new URL(calls.find((call) => new URL(call.url).pathname.endsWith('/5/report'))!.url);
    expect(url.searchParams.get('from')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(url.searchParams.get('to')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('is calm when collecting is off', async () => {
    mockFetch(routes(() => json(ok(report({ collecting: false, totals: { visits: 0, signups: 0, customers_ordered: 0, orders: 0, revenue: '0.00' }, series: [] })))));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'Hisobot: Instagram' }));
    const panel = await screen.findByTestId('campaign-report');
    expect(await within(panel).findByText("Statistika hali yig'ilmayapti")).toBeInTheDocument();
    expect(within(panel).queryByRole('alert')).not.toBeInTheDocument();
    expect(within(panel).queryByText('Mini App kirishlar')).not.toBeInTheDocument();
    expect(within(panel).queryByRole('definition')).not.toBeInTheDocument();
  });

  it('says so when the campaign is not found', async () => {
    mockFetch(routes(() => json({ success: false, message: 'Topilmadi', data: [] }, 404)));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'Hisobot: Instagram' }));
    expect(await screen.findByText('Bu kampaniya topilmadi.')).toBeInTheDocument();
  });
});
