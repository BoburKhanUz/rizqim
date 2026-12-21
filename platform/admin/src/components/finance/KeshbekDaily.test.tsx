import { screen, within } from '@testing-library/react';
import { describe, expect, it } from 'vitest';
import { json, meBody, mockFetch, ok, renderPage } from '@/test/helpers';
import { keshbekDaily } from './fixtures';
import { KeshbekDaily, monthRange, plotPoints } from './KeshbekDaily';

const ME = { 'GET /auth/me': () => json(meBody()) };

describe('KeshbekDaily', () => {
  it('draws "Balanslar jami" with backfilled days hollow and dashed, and says so in the legend', async () => {
    const { callsTo } = mockFetch({ ...ME, 'GET /finance/reports/keshbek/daily': () => ok(keshbekDaily()) });
    renderPage(<KeshbekDaily period="2026-10" enabled />);

    const chart = await screen.findByTestId('keshbek-daily-chart');
    expect(callsTo('GET', '/finance/reports/keshbek/daily')[0]?.query.get('from')).toBe('2026-10-01');
    expect(callsTo('GET', '/finance/reports/keshbek/daily')[0]?.query.get('to')).toBe('2026-10-31');
    expect(chart.querySelectorAll('svg[role="img"] circle')).toHaveLength(4);
    expect(chart.querySelectorAll('circle[data-backfilled="true"]')).toHaveLength(2);
    // The lines touching a backfilled day are dashed (1-2, 2-3); the last one is solid
    expect(chart.querySelectorAll('polyline[data-dashed="true"]')).toHaveLength(2);
    expect(chart.querySelectorAll('polyline')).toHaveLength(3);
    expect(within(chart).getByTestId('keshbek-daily-legend-backfilled')).toHaveTextContent('Taxminiy (orqaga hisoblangan)');
    expect(screen.getByRole('img', { name: 'Balanslar jami: 4 kun' })).toBeInTheDocument();
    expect(screen.getByRole('heading', { name: 'Kunlik balanslar' })).toBeInTheDocument();
  });

  it('puts every day in a table: nulls are a dash, a backfilled day is named, a non-zero difference is red', async () => {
    mockFetch({ ...ME, 'GET /finance/reports/keshbek/daily': () => ok(keshbekDaily()) });
    renderPage(<KeshbekDaily period="2026-10" enabled />);

    const table = await screen.findByRole('table', { name: 'Kunlik jadval' });
    const rows = within(table).getAllByRole('row');
    expect(rows).toHaveLength(5);
    const first = within(rows[1]!).getAllByRole('cell');
    expect(within(rows[1]!).getByRole('rowheader')).toHaveTextContent('2026-10-01(Taxminiy (orqaga hisoblangan))');
    expect(first[0]).toHaveTextContent("50 000 so'm");
    // unexplained null and holders null: a dash, not 0
    expect(first[2]).toHaveTextContent('—');
    expect(first[3]).toHaveTextContent('—');
    expect(first[2]).not.toHaveTextContent('0');
    const measured = within(rows[3]!).getAllByRole('cell');
    expect(measured[1]).toHaveTextContent("−5 000 so'm");
    expect(measured[1]).toHaveTextContent("−25 000 so'm");
    expect(measured[3]).toHaveTextContent('2');
    // The last day moved by 1 000 without a record
    const bad = within(rows[4]!).getAllByRole('cell')[2]!;
    expect(bad).toHaveTextContent("1 000 so'm");
    expect(bad.querySelector('[data-mismatch="true"]')).not.toBeNull();
    expect(within(rows[3]!).getAllByRole('cell')[2]!.querySelector('[data-mismatch]')).toBeNull();
  });

  it('dashes the line across a missing day', async () => {
    const days = keshbekDaily().days;
    mockFetch({ ...ME, 'GET /finance/reports/keshbek/daily': () => ok(keshbekDaily({ days: [days[2]!, { ...days[3]!, date: '2026-10-06', backfilled: false }] })) });
    renderPage(<KeshbekDaily period="2026-10" enabled />);
    const chart = await screen.findByTestId('keshbek-daily-chart');
    expect(chart.querySelectorAll('polyline[data-dashed="true"]')).toHaveLength(1);
  });

  it('says calmly that there are no stored days, and shows a refusal', async () => {
    mockFetch({ ...ME, 'GET /finance/reports/keshbek/daily': () => ok(keshbekDaily({ days: [] })) });
    renderPage(<KeshbekDaily period="2026-10" enabled />);
    expect(await screen.findByText("Bu davrda saqlangan kun yo'q.")).toBeInTheDocument();
  });

  it('shows the error of a failed load', async () => {
    mockFetch({ ...ME, 'GET /finance/reports/keshbek/daily': () => json({ success: false, message: 'Server xatosi.' }, 500) });
    renderPage(<KeshbekDaily period="2026-10" enabled />);
    expect(await screen.findByRole('alert')).toHaveTextContent("Ma'lumot yuklanmadi");
  });

  it('computes the month range and keeps a flat series in the middle of the plot', () => {
    expect(monthRange('2026-02')).toEqual({ from: '2026-02-01', to: '2026-02-28' });
    expect(monthRange('2026-13')).toBeNull();
    const flat = plotPoints([{ liability: '100.00' }, { liability: '100.00' }]);
    expect(flat[0]!.y).toBe(flat[1]!.y);
    expect(plotPoints([{ liability: '1.00' }])).toHaveLength(1);
  });
});
