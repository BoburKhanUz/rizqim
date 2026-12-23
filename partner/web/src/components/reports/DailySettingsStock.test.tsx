import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { mockFetch, renderPage } from '@/test/helpers';
import { baseRoutes, ok, signIn } from '../stock/counts/fixtures';
import { DailySettingsCard } from './DailySettingsCard';
import { dailySettings } from './fixtures';

vi.mock('../shell/BranchScope', () => ({ useBranchScope: () => ({ branches: [], branchId: null }) }));

vi.mock('next/navigation', () => ({ useRouter: () => ({ push: vi.fn(), replace: vi.fn(), refresh: vi.fn() }), usePathname: () => '/reports', useSearchParams: () => new URLSearchParams() }));

signIn();

describe('DailySettingsCard, stock message', () => {
  it('saves include_low_stock', async () => {
    const { calls } = mockFetch({
      ...baseRoutes(['settings.manage']),
      'GET /api/v1/owner/reports/daily-settings': () => ok({ ...dailySettings, include_low_stock: true }),
      'PUT /api/v1/owner/reports/daily-settings': () => ok({ ...dailySettings, include_low_stock: false }),
    });
    const user = userEvent.setup();
    renderPage(<DailySettingsCard resendDate="2026-12-22" />);
    const toggle = await screen.findByRole('switch', { name: 'Ombor xabari (kam qolgan masalliqlar)' });
    expect(toggle).toBeChecked();
    await user.click(toggle);
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(calls.filter((call) => call.method === 'PUT')).toHaveLength(1));
    expect(await calls.find((call) => call.method === 'PUT')!.json()).toMatchObject({ include_low_stock: false });
  });
});
