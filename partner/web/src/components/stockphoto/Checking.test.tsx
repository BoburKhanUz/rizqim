import { screen, waitFor } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useStockIngredients } from '@rizqim/staff';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { OTHER_QUANTITY, type ApplyBody, type StockImport, type StockLine } from './api';
import { NO_EDITS, withEdit } from './check';
import { Checking } from './Checking';
import { stockDraft } from './draft';
import { stockPhoto } from './kind';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn(), push: vi.fn() }) }));

beforeEach(() => {
  localStorage.clear();
  setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: null });
});
afterEach(() => setSession(null));

const carrots: StockLine = {
  key: '1-5',
  photo: 1,
  box: null,
  printed: 'Морковь',
  printed_pack: null,
  ingredient: { id: 5, name: 'Sabzi' },
  new: null,
  quantity: '20',
  unit: 'kg',
  unit_label: 'kg',
  units: [{ unit: 'kg', label: 'kg', each: '1' }],
  amount: '80000.00',
  unit_price: null,
  last_price: null,
  marks: [],
  options: [],
  ask: null,
  pack: null,
  leave_out: null,
};
const paper = { id: 7, branch_id: 1, status: 'ready', photos: [], lines: [carrots], lines_max: 100, paper: { number: null, date: null, supplier: null, total: null }, same_as: null, result: null } as unknown as StockImport;

// What a field that is open all the time would offer
const Known = () => <p data-testid="known">{(useStockIngredients(1).data ?? []).map((one) => `${one.name} ${one.base_unit}`).join()}</p>;

// Twenty kilos of eggs at half a kilo each; then the store room counts eggs in kilos
function eggs({ unreadable = false } = {}) {
  let base = 'piece';
  let broken = false;
  const sent: ApplyBody[] = [];
  mockFetch({
    'GET /api/v1/owner/menu/branches': () => json({ success: true, data: [] }),
    'GET /api/v1/owner/stock/balances': () =>
      broken ? json({ success: false, message: 'Server Error' }, 500) : json({ success: true, data: { balances: [{ ingredient_id: 9, name: 'Tuxum', base_unit: base, archived: false }] }, meta: { low_count: 0 } }),
    'GET /api/v1/owner/stock/imports/7': () => json({ success: true, data: paper }),
    'POST /api/v1/owner/stock/imports/7/apply': async (request) => {
      sent.push((await request.json()) as ApplyBody);
      base = 'kg';
      broken = unreadable;
      return json({ success: false, message: OTHER_QUANTITY, errors: { 'lines.0.quantity': [OTHER_QUANTITY] } }, 422);
    },
  });
  stockDraft(null, 1).keep(7, withEdit(NO_EDITS, carrots, { target: { id: 9, name: 'Tuxum', base: 'piece' }, unit: 'kg', each: '500', answered: true }));
  renderPage(
    <>
      <Known />
      <Checking kind={stockPhoto(1)} current={paper} arrived={false} onRequest={vi.fn()} onDone={vi.fn()} onDiscarded={vi.fn()} />
    </>,
  );
  return { sent, enter: async () => userEvent.click(await screen.findByRole('button', { name: /^Omborga kirim qilish/ })) };
}

it('one is kept in another unit now: the ingredients are read again, and the row has the new number', async () => {
  const { sent, enter } = eggs();
  await waitFor(() => expect(screen.getByTestId('known')).toHaveTextContent('Tuxum piece'));
  await enter();
  expect(await screen.findByText(/Tuxum.*miqdori ekrandagidan boshqacha chiqdi/)).toBeInTheDocument();
  expect(screen.getByTestId('known')).toHaveTextContent('Tuxum kg');
  await enter();
  await waitFor(() => expect(sent).toHaveLength(2));
  expect(sent.map(({ lines }) => lines[0]?.stock_quantity)).toEqual(['40', '20']);
});

it('when the ingredients cannot be read the refusal is said all the same', async () => {
  const { enter } = eggs({ unreadable: true });
  await waitFor(() => expect(screen.getByTestId('known')).toHaveTextContent('Tuxum piece'));
  await enter();
  expect(await screen.findByText(/Tuxum.*miqdori ekrandagidan boshqacha chiqdi/)).toBeInTheDocument();
  expect(screen.getByTestId('known')).toHaveTextContent('Tuxum piece');
});
