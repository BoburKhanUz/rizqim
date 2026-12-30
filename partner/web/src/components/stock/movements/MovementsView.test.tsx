import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { ok, signIn, stockRoutes } from '../balances/fixtures';
import { MovementsView, tooLong } from './MovementsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ push: vi.fn(), replace: vi.fn(), refresh: vi.fn() }) }));

signIn();

const movement = (id: number, over: object = {}) => ({
  id, ingredient_id: 1, ingredient_name: "Go'sht", base_unit: 'kg', kind: 'sale', quantity: '-0.150000', quantity_after: '12.350000',
  occurred_at: '2026-12-22T07:00:00Z', posted_at: '2026-12-22T07:05:00Z', source_uuid: null, note: null, source_type: 'order_item', source_id: 55, source_label: '#E101 · Osh', created_by_name: null, unit_cost: '95000.0000', amount: null, ...over,
});

const page = (rows: object[], cursor: string | null = null) => ok({ sees_money: true, movements: rows, next_cursor: cursor }, { next_cursor: cursor });

const routes = (permissions?: string[]) => ({
  ...stockRoutes(permissions),
  'GET /api/v1/owner/stock/movements': (request: Request) =>
    new URL(request.url).searchParams.get('cursor')
      ? page([movement(1, { kind: 'in', quantity: '10.000000', occurred_at: '2026-12-20T07:00:00Z', posted_at: '2026-12-22T06:00:00Z', source_type: 'receipt', source_id: 3, source_label: 'Kirim', created_by_name: 'Aziz', amount: '950000.00' })])
      : page([movement(2)], 'next'),
});

const queries = (calls: Request[]) => calls.map((call) => new URL(call.url)).filter((url) => url.pathname.endsWith('/movements')).map((url) => url.searchParams);

describe('MovementsView', () => {
  it('lists the movements of the linked ingredient and pages with the cursor', async () => {
    const { calls } = mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<MovementsView branch={2} ingredient={1} />);

    const sale = (await screen.findByText('Sotuv', { selector: 'span' })).closest('tr') as HTMLElement;
    expect(within(sale).getByText('-0,15 kg')).toBeInTheDocument();
    expect(within(sale).getByText('12,35 kg')).toBeInTheDocument();
    expect(within(sale).getByText('#E101 · Osh')).toBeInTheDocument();
    expect(within(sale).getByText('Avtomatik')).toBeInTheDocument();
    expect(queries(calls)[0]?.get('branch_id')).toBe('2');
    expect(queries(calls)[0]?.get('ingredient_id')).toBe('1');

    await user.click(screen.getByRole('button', { name: "Yana ko'rsatish" }));
    const receipt = await screen.findByRole('link', { name: 'Kirim' });
    expect(receipt).toHaveAttribute('href', '/stock/receipts');
    expect(within(receipt.closest('tr') as HTMLElement).getByText('+10 kg')).toBeInTheDocument();
    // Posted on the 22nd, happened on the 20th: under the 22nd with its own date
    expect(within(receipt.closest('tr') as HTMLElement).getByText(/20-dek/)).toBeInTheDocument();
    expect(queries(calls)[1]?.get('cursor')).toBe('next');
    expect(screen.queryByRole('button', { name: "Yana ko'rsatish" })).not.toBeInTheDocument();
  });

  it('sends the days and refuses more than 93 of them', async () => {
    const { calls } = mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<MovementsView />);
    await screen.findByText('Sotuv', { selector: 'span' });

    await user.type(screen.getByLabelText('Boshlanish sanasi'), '2026-01-01');
    await waitFor(() => expect(queries(calls).at(-1)?.get('from')).toBe('2026-01-01'));
    const sent = queries(calls).length;
    await user.type(screen.getByLabelText('Tugash sanasi'), '2026-12-01');
    expect(await screen.findByText('Davr 93 kundan oshmasin.')).toBeInTheDocument();
    expect(queries(calls)).toHaveLength(sent);
    expect(tooLong('2026-01-01', '2026-04-04')).toBe(false);
    expect(tooLong('2026-01-01', '2026-04-05')).toBe(true);
  });

  it('filters by kind', async () => {
    const { calls } = mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<MovementsView />);
    await screen.findByText('Sotuv', { selector: 'span' });

    await user.selectOptions(screen.getByLabelText('Turi'), 'in');
    await waitFor(() => expect(queries(calls).at(-1)?.get('kind')).toBe('in'));
  });

  it('names counts and write-offs and links to their pages', async () => {
    mockFetch({
      ...routes(),
      'GET /api/v1/owner/stock/movements': () =>
        page([
          movement(4, { kind: 'adjust', source_type: 'count', source_uuid: 'c-1', source_label: 'Sanoq №1' }),
          movement(3, { kind: 'waste', source_type: 'writeoff', source_uuid: 'w-1', source_label: 'Buzildi' }),
        ]),
    });
    renderPage(<MovementsView />);
    expect(await screen.findByText('Sanoq tuzatishi', { selector: 'span' })).toBeInTheDocument();
    expect(screen.getByText('Hisobdan chiqarildi', { selector: 'span' })).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Sanoq №1' })).toHaveAttribute('href', '/stock/counts/c-1');
    expect(screen.getByRole('link', { name: 'Buzildi' })).toHaveAttribute('href', '/stock/waste');
    expect(screen.getByRole('option', { name: 'Hisobdan chiqarildi' })).toBeInTheDocument();
  });

  it('has no money columns without a cost permission', async () => {
    mockFetch(routes(['stock.view']));
    renderPage(<MovementsView />);
    await screen.findByText('Sotuv', { selector: 'span' });
    expect(screen.queryByRole('columnheader', { name: 'Narx' })).not.toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Summa' })).not.toBeInTheDocument();
    expect(screen.queryByText(/so'm/)).not.toBeInTheDocument();
  });

  it('shows the empty and the error state', async () => {
    mockFetch({ ...routes(), 'GET /api/v1/owner/stock/movements': () => page([]) });
    renderPage(<MovementsView />);
    expect(await screen.findByText("Bu davrda harakat yo'q")).toBeInTheDocument();
  });

  it("shows the server's error", async () => {
    mockFetch({ ...routes(), 'GET /api/v1/owner/stock/movements': () => json({ success: false, message: 'Ombor band' }, 422) });
    renderPage(<MovementsView />);
    expect(await screen.findByText('Ombor band')).toBeInTheDocument();
  });
});
