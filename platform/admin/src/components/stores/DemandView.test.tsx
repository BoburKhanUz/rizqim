import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import { DemandView } from './DemandView';

// Wave X7: Ovqatxonalar → Talab. Where customers wait for a store: open "Do'kon ochilsa xabar bering" requests by
// region and district (counts only), the biggest first, with the total and the last 30 days.

const demand = {
  total: 6,
  last_30_days: 4,
  rows: [
    { region: 'Andijon viloyati', district: 'Andijon tumani', open: 3, last_30_days: 2 },
    { region: null, district: null, open: 2, last_30_days: 1 },
    { region: 'Andijon viloyati', district: 'Asaka tumani', open: 1, last_30_days: 1 },
  ],
};

describe('DemandView', () => {
  it('shows the totals and the areas in the order the server gave', async () => {
    const { callsTo } = mockFetch({ 'GET /auth/me': () => json(meBody()), 'GET /store-demand': () => ok(demand) });
    renderPage(<DemandView />);

    const table = await screen.findByRole('table', { name: "Ochiq so'rovlar hudud bo'yicha" });
    const rows = within(table).getAllByRole('row').slice(1).map((row) => within(row).getAllByRole('cell').map((cell) => cell.textContent));
    expect(rows).toEqual([
      ['Andijon viloyati', 'Andijon tumani', '3', '2'],
      ["Noma'lum", "Noma'lum", '2', '1'],
      ['Andijon viloyati', 'Asaka tumani', '1', '1'],
    ]);
    expect(screen.getByText("Jami ochiq so'rov").parentElement).toHaveTextContent('6');
    expect(screen.getByText('Oxirgi 30 kunda').parentElement).toHaveTextContent('4');
    expect(screen.getByRole('link', { name: 'Talab' })).toHaveAttribute('aria-current', 'page');
    expect(callsTo('GET', '/store-demand')).toHaveLength(1);
  });

  it('says so when nobody waits', async () => {
    mockFetch({ 'GET /auth/me': () => json(meBody()), 'GET /store-demand': () => ok({ total: 0, last_30_days: 0, rows: [] }) });
    renderPage(<DemandView />);
    expect(await screen.findByText("Ochiq so'rov yo'q")).toBeInTheDocument();
    expect(screen.queryByRole('table')).not.toBeInTheDocument();
  });

  it('offers a retry when the list did not load', async () => {
    let fail = true;
    mockFetch({
      'GET /auth/me': () => json(meBody()),
      'GET /store-demand': () => (fail ? refusal(500, 'Server xatosi') : ok(demand)),
    });
    renderPage(<DemandView />);
    expect(await screen.findByText('Talab yuklanmadi')).toBeInTheDocument();
    fail = false;
    await userEvent.setup().click(screen.getByRole('button', { name: 'Qayta urinish' }));
    expect(await screen.findByRole('table', { name: "Ochiq so'rovlar hudud bo'yicha" })).toBeInTheDocument();
  });

  it('is closed to a member without the stores permission and asks nothing', async () => {
    const { callsTo } = mockFetch({ 'GET /auth/me': () => json(meBody({ permissions: ['admin.today.view'] })) });
    renderPage(<DemandView />);
    expect(await screen.findByText("Bu amal uchun ruxsatingiz yo'q.")).toBeInTheDocument();
    expect(callsTo('GET', '/store-demand')).toHaveLength(0);
  });
});
