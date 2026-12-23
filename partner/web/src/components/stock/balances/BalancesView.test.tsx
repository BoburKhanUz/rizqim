import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { BalancesView } from './BalancesView';
import { ok, signIn, stockRoutes } from './fixtures';

const push = vi.fn();
vi.mock('next/navigation', () => ({ useRouter: () => ({ push, replace: vi.fn(), refresh: vi.fn() }) }));

signIn();

const rowOf = (name: string) => screen.getByRole('link', { name: `${name} harakatlari` }).closest('tr') as HTMLElement;

describe('BalancesView', () => {
  it('shows the balances of a branch, marks the negative one and opens the history', async () => {
    const { calls } = mockFetch(stockRoutes());
    const user = userEvent.setup();
    renderPage(<BalancesView />);

    await screen.findByRole('link', { name: 'Guruch harakatlari' });
    expect(rowOf('Guruch')).toHaveAttribute('data-negative');
    expect(within(rowOf('Guruch')).getByText('minusda — kirim kiritilmaganmi?')).toBeInTheDocument();
    expect(within(rowOf('Guruch')).getByText('-3,25')).toBeInTheDocument();
    expect(rowOf("Go'sht")).not.toHaveAttribute('data-negative');
    expect(within(rowOf("Go'sht")).getByText('12,5')).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'Qiymati' })).toBeInTheDocument();
    expect(new URL(calls.find((call) => call.url.includes('balances'))!.url).searchParams.get('branch_id')).toBe('1');

    await user.click(within(rowOf("Go'sht")).getByText('12,5'));
    expect(push).toHaveBeenCalledWith('/stock/movements?branch=1&ingredient=1');
  });

  it('filters the negative rows and the rows that ever moved', async () => {
    mockFetch(stockRoutes());
    const user = userEvent.setup();
    renderPage(<BalancesView />);
    await screen.findByRole('link', { name: 'Tuz harakatlari' });

    await user.click(screen.getByLabelText('Faqat harakati borlar'));
    expect(screen.queryByRole('link', { name: 'Tuz harakatlari' })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: "Go'sht harakatlari" })).toBeInTheDocument();

    await user.click(screen.getByLabelText('Faqat minusdagilar'));
    expect(screen.queryByRole('link', { name: "Go'sht harakatlari" })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Guruch harakatlari' })).toBeInTheDocument();
  });

  it('has no money columns without a cost permission', async () => {
    mockFetch(stockRoutes(['stock.manage']));
    renderPage(<BalancesView />);
    await screen.findByRole('link', { name: "Go'sht harakatlari" });
    expect(screen.queryByRole('columnheader', { name: "O'rtacha narx" })).not.toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Qiymati' })).not.toBeInTheDocument();
    expect(screen.queryByText(/so'm/)).not.toBeInTheDocument();
  });

  it('says when there is nothing yet', async () => {
    mockFetch({ ...stockRoutes(), 'GET /api/v1/owner/stock/balances': () => ok({ sees_money: true, balances: [] }, { low_count: 0 }) });
    renderPage(<BalancesView />);
    expect(await screen.findByText("Omborda hali hech narsa yo'q")).toBeInTheDocument();
  });

  it("shows the server's error and reads again", async () => {
    let fail = true;
    mockFetch({ ...stockRoutes(), 'GET /api/v1/owner/stock/balances': () => (fail ? json({ success: false, message: 'Ombor band' }, 422) : ok({ sees_money: true, balances: [] }, { low_count: 0 })) });
    const user = userEvent.setup();
    renderPage(<BalancesView />);
    await screen.findByText('Ombor band');
    fail = false;
    await user.click(screen.getByRole('button', { name: /Qayta/ }));
    expect(await screen.findByText("Omborda hali hech narsa yo'q")).toBeInTheDocument();
  });

  it('is closed without a stock permission', async () => {
    mockFetch(stockRoutes(['costs.view']));
    renderPage(<BalancesView />);
    expect(await screen.findByText("Omborni ko'rishga ruxsatingiz yo'q.")).toBeInTheDocument();
  });
});
