import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { mockFetch, renderPage } from '@/test/helpers';
import { BalancesView } from './BalancesView';
import { balance, ok, signIn, stockRoutes } from './fixtures';

const push = vi.fn();
vi.mock('next/navigation', () => ({ useRouter: () => ({ push, replace: vi.fn(), refresh: vi.fn() }) }));

signIn();

const sent: unknown[] = [];
const routes = (permissions: string[] = ['stock.view', 'stock.manage']) => {
  sent.length = 0;
  return {
    ...stockRoutes(permissions),
    'GET /api/v1/owner/stock/balances': () =>
      ok({
        sees_money: false,
        balances: [
          balance(1, "Go'sht", { min_quantity: null, low: false, days_left: '3.2' }),
          balance(2, 'Guruch', { quantity: '3.500000', min_quantity: '5.000000', low: true, days_left: null }),
        ],
      }, { low_count: 1 }),
    'PUT /api/v1/owner/stock/thresholds': async (request: Request) => {
      sent.push(await request.json());
      return ok({ branch_id: 1, changed: [] });
    },
  };
};

const rowOf = (name: string) => screen.getByRole('link', { name: `${name} harakatlari` }).closest('tr') as HTMLElement;

describe('Low stock', () => {
  it('marks the low rows, hints how long the stock lasts and filters them', async () => {
    mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<BalancesView />);
    await screen.findByRole('link', { name: 'Guruch harakatlari' });

    expect(within(rowOf('Guruch')).getByText('Kam qoldi')).toBeInTheDocument();
    expect(within(rowOf('Guruch')).getByText('5 kg')).toBeInTheDocument();
    expect(within(rowOf("Go'sht")).queryByText('Kam qoldi')).not.toBeInTheDocument();
    expect(within(rowOf("Go'sht")).getByText('≈ 3,2 kunga yetadi')).toBeInTheDocument();

    const chip = screen.getByRole('button', { name: 'Faqat kam qolganlar (1)' });
    await user.click(chip);
    expect(chip).toHaveAttribute('aria-pressed', 'true');
    expect(screen.queryByRole('link', { name: "Go'sht harakatlari" })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Guruch harakatlari' })).toBeInTheDocument();
  });

  it('edits a threshold in the row without opening the history, and an empty field clears it', async () => {
    mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<BalancesView />);
    await screen.findByRole('link', { name: 'Guruch harakatlari' });
    push.mockClear();

    await user.click(screen.getByRole('button', { name: "Go'sht: chegarani o'zgartirish" }));
    await user.type(screen.getByRole('textbox', { name: "Go'sht: chegara" }), '1,5');
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(sent).toEqual([{ branch_id: 1, items: [{ ingredient_id: 1, min_quantity: '1.5', unit: 'kg' }] }]));
    await waitFor(() => expect(screen.queryByRole('textbox', { name: "Go'sht: chegara" })).not.toBeInTheDocument());

    await user.click(screen.getByRole('button', { name: "Guruch: chegarani o'zgartirish" }));
    await user.clear(screen.getByRole('textbox', { name: 'Guruch: chegara' }));
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(sent[1]).toEqual({ branch_id: 1, items: [{ ingredient_id: 2, min_quantity: null, unit: 'kg' }] }));
    expect(push).not.toHaveBeenCalled();
  });

  it('sends only the changed rows of the dialog', async () => {
    mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<BalancesView />);
    await user.click(await screen.findByRole('button', { name: 'Chegaralarni kiritish' }));
    const dialog = screen.getByRole('dialog');
    expect(within(dialog).getByRole('textbox', { name: 'Guruch: chegara' })).toHaveValue('5');
    await user.type(within(dialog).getByRole('textbox', { name: "Go'sht: chegara" }), '800');
    await user.selectOptions(within(dialog).getByRole('combobox', { name: "Go'sht: birlik" }), 'g');
    await user.click(within(dialog).getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Chegaralar saqlandi.')).toBeInTheDocument();
    expect(sent).toEqual([{ branch_id: 1, items: [{ ingredient_id: 1, min_quantity: '800', unit: 'g' }] }]);
  });

  it('cannot be edited without stock.manage', async () => {
    mockFetch(routes(['stock.view']));
    renderPage(<BalancesView />);
    await screen.findByRole('link', { name: 'Guruch harakatlari' });
    expect(screen.queryByRole('button', { name: /chegarani/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Chegaralarni kiritish' })).not.toBeInTheDocument();
  });
});
