import { screen } from '@testing-library/react';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import Page from './page';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
vi.mock('@/components/AuthProvider', () => ({ useAccess: () => null }));
vi.mock('@/components/reports/download', () => ({ saveBlob: vi.fn() }));

beforeEach(() => {
  setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } });
  URL.createObjectURL = vi.fn(() => 'blob:qr');
  URL.revokeObjectURL = vi.fn();
});
afterEach(() => setSession(null));

describe('Marketing page', () => {
  it('hides its header on paper, so only the QR and its caption print', async () => {
    const counts = { signups: 0, customers_ordered: 0, orders: 0, revenue: '0.00' };
    mockFetch({
      'GET /api/v1/owner/marketing/link': () => json({ success: true, message: 'ok', data: { links: { miniapp: 'https://t.me/b/app?startapp=s_x', bot: null }, counts, totals: counts, collecting: true } }),
      'GET /api/v1/owner/marketing/campaigns': () => json({ success: true, message: 'ok', data: { data: [], limit: 20, total_limit: 200, collecting: true } }),
      'GET /api/v1/owner/marketing/link/qr': () => new Response('<svg/>', { status: 200, headers: { 'Content-Type': 'image/svg+xml' } }),
    });
    renderPage(<Page />);
    const heading = await screen.findByRole('heading', { level: 1, name: 'Marketing' });
    expect(heading.closest('.print\\:hidden')).not.toBeNull();
  });
});
