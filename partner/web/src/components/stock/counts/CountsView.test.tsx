import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { visibleNav } from '@/lib/permissions';
import { CountsView } from './CountsView';
import { baseRoutes, count, ok, signIn } from './fixtures';

const push = vi.fn();
vi.mock('next/navigation', () => ({ useRouter: () => ({ push, replace: vi.fn(), refresh: vi.fn() }) }));

signIn();
beforeEach(() => push.mockReset());

const list = (counts: object[]) => ok({ counts, next_cursor: null });

describe('CountsView', () => {
  it('lists the counts and offers the open one instead of a second', async () => {
    mockFetch({
      ...baseRoutes(['stock.adjust']),
      'GET /api/v1/owner/stock/counts': () => list([count({ status: 'submitted', submitted_by: { id: 9, name: 'Bek' } }), count({ uuid: 'c0', status: 'posted', posted_by: { id: 3, name: 'Ega' }, differing_lines: 4 })]),
    });
    renderPage(<CountsView />);
    expect(await screen.findByRole('link', { name: 'Ochiq sanoqni davom ettirish' })).toHaveAttribute('href', '/stock/counts/c1');
    expect(screen.queryByRole('button', { name: 'Yangi sanoq' })).not.toBeInTheDocument();
    expect(screen.getByText('Bek')).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'Farqli qatorlar' })).toBeInTheDocument();
  });

  it('keeps the key after an unknown outcome and takes a new one after a definite refusal', async () => {
    const answers = [() => json({ success: false, message: 'x' }, 500), () => json({ success: false, message: 'Filial yopiq' }, 422), () => ok({ count: count({ uuid: 'n1' }) })];
    const { calls } = mockFetch({
      ...baseRoutes(['stock.count']),
      'GET /api/v1/owner/stock/counts': () => list([]),
      'POST /api/v1/owner/stock/counts': () => answers.shift()!(),
    });
    const user = userEvent.setup();
    renderPage(<CountsView />);
    const button = await screen.findByRole('button', { name: 'Yangi sanoq' });
    const posts = () => calls.filter((call) => call.method === 'POST');
    await user.click(button);
    expect(await screen.findByText(/Natija noma'lum/)).toBeInTheDocument();
    await user.click(button);
    expect(await screen.findByText('Filial yopiq')).toBeInTheDocument();
    await user.click(button);
    await waitFor(() => expect(push).toHaveBeenCalledWith('/stock/counts/n1'));
    const keys = posts().map((call) => call.headers.get('Idempotency-Key'));
    expect(keys[0]).toBeTruthy();
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).not.toBe(keys[1]);
  });

  it('goes to the open count on count_open', async () => {
    mockFetch({
      ...baseRoutes(['stock.count']),
      'GET /api/v1/owner/stock/counts': () => list([]),
      'POST /api/v1/owner/stock/counts': () => json({ success: false, message: 'Ochiq sanoq bor', data: { reason: 'count_open', uuid: 'old' } }, 409),
    });
    const user = userEvent.setup();
    renderPage(<CountsView />);
    await user.click(await screen.findByRole('button', { name: 'Yangi sanoq' }));
    await waitFor(() => expect(push).toHaveBeenCalledWith('/stock/counts/old'));
  });

  it("shows the message and stays when somebody else's count is open", async () => {
    const message = "Bu filialda ochiq sanoq bor. Uni menejer ochib ko'ra oladi.";
    const { calls } = mockFetch({
      ...baseRoutes(['stock.count'], 'cashier'),
      // A blind caller's list holds only their own counts, so it is empty here
      'GET /api/v1/owner/stock/counts': () => list([]),
      'POST /api/v1/owner/stock/counts': () => json({ success: false, message, data: { reason: 'count_open' } }, 409),
    });
    const user = userEvent.setup();
    renderPage(<CountsView />);
    await user.click(await screen.findByRole('button', { name: 'Yangi sanoq' }));
    expect(await screen.findByText(message)).toBeInTheDocument();
    expect(push).not.toHaveBeenCalled();
    expect(screen.getByRole('button', { name: 'Yangi sanoq' })).toBeEnabled();
    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(1);
  });

  it('gives no approver column to a floor role that holds stock.adjust', async () => {
    mockFetch({ ...baseRoutes(['stock.adjust'], 'cashier'), 'GET /api/v1/owner/stock/counts': () => list([count()]) });
    renderPage(<CountsView />);
    await screen.findByRole('link', { name: 'Ochiq sanoqni davom ettirish' });
    expect(screen.queryByRole('columnheader', { name: 'Farqli qatorlar' })).not.toBeInTheDocument();
  });

  it('is closed without a count permission', async () => {
    mockFetch(baseRoutes(['stock.view']));
    renderPage(<CountsView />);
    expect(await screen.findByText("Sanoqni ko'rishga ruxsatingiz yo'q.")).toBeInTheDocument();
    expect(within(document.body).queryByRole('button', { name: 'Yangi sanoq' })).not.toBeInTheDocument();
  });

  it('shows each menu page by its own permission', () => {
    const stock = (permissions: string[]) => visibleNav(permissions).find((item) => item.key === 'stock');
    expect(stock(['stock.count'])?.href).toBe('/stock/counts');
    expect(stock(['stock.count'])?.children?.map((child) => child.href)).toEqual(['/stock/counts']);
    expect(stock(['costs.view'])?.children?.map((child) => child.href)).toEqual(['/stock/no-recipe']);
    expect(stock(['stock.view'])?.children?.map((child) => child.href)).toEqual(['/stock', '/stock/movements', '/stock/receipts', '/stock/waste', '/stock/no-recipe']);
    expect(stock(['orders.view'])).toBeUndefined();
  });
});
