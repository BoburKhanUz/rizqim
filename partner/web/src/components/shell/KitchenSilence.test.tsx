import { screen, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { KitchenSilence } from './KitchenSilence';

vi.mock('next/navigation', () => ({ useRouter: () => ({ refresh: vi.fn() }) }));

const PATH = 'GET /api/v1/pos/kitchen-tickets/silent';
const since = '2026-10-22T13:00:00.000000Z';
const answer = (names: string[]) => () =>
  json({ success: true, message: 'ok', data: { silent: names.length > 0, branches: names.map((name, i) => ({ id: i + 1, name, since })) } });

const asked = (calls: Request[]) => new URL(calls.find((call) => call.url.includes('/kitchen-tickets/silent'))!.url);

afterEach(() => vi.unstubAllGlobals());

describe('kitchen tickets nobody prints', () => {
  it('says so in one line, for the branch asked about', async () => {
    const { calls } = mockFetch({ [PATH]: answer(['Chilonzor']) });
    renderPage(<KitchenSilence branchId={3} />);
    expect(await screen.findByRole('status')).toHaveTextContent(/^Oshxona cheki chiqmayapti: kassani tekshiring$/);
    expect(asked(calls).searchParams.get('branch_id')).toBe('3');
  });

  it('names the branches to a person who sees several, in their language', async () => {
    const { calls } = mockFetch({ [PATH]: answer(['Chilonzor', 'Yunusobod']) });
    renderPage(<KitchenSilence showBranch />, 'ru');
    expect(await screen.findByRole('status')).toHaveTextContent('Chilonzor, Yunusobod: Марки не печатаются: проверьте кассу');
    expect(asked(calls).search).toBe('');
  });

  it('is silent while all is well and when an older server does not know it', async () => {
    for (const handler of [answer([]), () => json({ success: false, message: 'Not found' }, 404)]) {
      const { fetchMock } = mockFetch({ [PATH]: handler });
      const page = renderPage(<KitchenSilence />);
      await waitFor(() => expect(fetchMock).toHaveBeenCalled());
      expect(screen.queryByRole('status')).not.toBeInTheDocument();
      page.unmount();
    }
  });
});
