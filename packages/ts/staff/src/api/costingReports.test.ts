import { describe, expect, it, vi } from 'vitest';
import { createStaffApi } from './client';
import { fetchCostingWhatIf, fetchProfitReport } from './costingReports';
import { StaffApiError } from './errors';

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } });

const apiAnswering = (response: Response) => {
  const fetch = vi.fn<(input: Request) => Promise<Response>>(() => Promise.resolve(response));
  return { fetch, api: createStaffApi({ baseUrl: 'http://api.test/api', fetch: fetch as never }) };
};

describe('costing reports API', () => {
  it('posts the what-if prices as strings and unwraps data', async () => {
    const { api, fetch } = apiAnswering(json({ data: { rows: [], modifiers: [] } }));
    expect(await fetchCostingWhatIf(api, [{ ingredient_id: 3, price: '110000' }])).toEqual({ rows: [], modifiers: [] });
    const request = fetch.mock.calls[0]![0];
    expect(new URL(request.url).pathname).toBe('/api/v1/owner/costing/menu/what-if');
    expect(await request.json()).toEqual({ prices: [{ ingredient_id: 3, price: '110000' }] });
  });

  it('sends the profit query and throws the refusal', async () => {
    const { api, fetch } = apiAnswering(json({ message: "Ruxsat yo'q" }, 403));
    await expect(fetchProfitReport(api, { from: '2026-12-01', to: '2026-12-02', group_by: 'day', basis: 'current' })).rejects.toBeInstanceOf(StaffApiError);
    expect(new URL(fetch.mock.calls[0]![0].url).search).toBe('?from=2026-12-01&to=2026-12-02&group_by=day&basis=current');
  });
});
