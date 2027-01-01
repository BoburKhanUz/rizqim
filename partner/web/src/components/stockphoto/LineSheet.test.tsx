import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import type { StockLine } from './api';
import { NO_EDITS, rowOf, withEdit, type LineEdit } from './check';
import { LineSheet } from './LineSheet';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn(), push: vi.fn() }) }));

beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: null }));
afterEach(() => setSession(null));

const paste: StockLine = {
  key: '1-6',
  photo: 1,
  box: null,
  printed: 'Томатная паста',
  printed_pack: null,
  ingredient: null,
  new: { name: 'Tomat pastasi', base_unit: 'kg', unit: 'kg' },
  quantity: '4.8',
  unit: 'kg',
  unit_label: 'kg',
  units: [{ unit: 'kg', label: 'kg', each: '1' }],
  amount: '144000.00',
  unit_price: null,
  last_price: null,
  marks: [],
  options: [],
  ask: null,
  pack: null,
  leave_out: null,
};

// The sheet of a new ingredient; `name`: what the line is called after all that was done in it
function open(before?: Partial<LineEdit>) {
  mockFetch({ 'GET /api/v1/owner/stock/balances': () => json({ success: true, data: { balances: [] }, meta: { low_count: 0 } }) });
  let edits = before ? withEdit(NO_EDITS, paste, before) : NO_EDITS;
  const edit = vi.fn((line: StockLine, change: Partial<LineEdit>) => {
    edits = withEdit(edits, line, change);
  });
  const onClose = vi.fn();
  renderPage(<LineSheet line={paste} edit={edits.lines[paste.key]} branchId={1} photo={undefined} url={undefined} wide={false} errors={undefined} actions={{ edit, look: vi.fn(), open: vi.fn(), next: vi.fn() }} onClose={onClose} />);
  return { onClose, name: () => rowOf(paste, edits).target.name };
}

const field = () => screen.getByRole('combobox', { name: 'Masalliq' });
const erase = async () => {
  await userEvent.click(field());
  await userEvent.keyboard('{Backspace>120/}');
  expect(field()).toHaveValue('');
};

it('the name of a new ingredient, cleared letter by letter, is asked for; left so, it is the one before', async () => {
  const { onClose, name } = open();
  await erase();
  await userEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
  expect(screen.getByText('Masalliq nomini yozing')).toBeInTheDocument();
  expect(onClose).not.toHaveBeenCalled();
  await userEvent.click(screen.getByRole('button', { name: 'Yopish' }));
  expect(onClose).toHaveBeenCalled();
  expect(name()).toBe('Tomat pastasi');
});

it('left out with its name cleared, a new ingredient comes back under the name it was given before', async () => {
  const { name } = open({ target: { id: null, name: 'Tomat' } });
  await erase();
  await userEvent.click(screen.getByRole('button', { name: 'Bu qatorni kiritmaslik' }));
  expect(name()).toBe('Tomat');
});

it('a name typed anew after it was cleared counts', async () => {
  const { name } = open();
  await erase();
  await userEvent.keyboard('Ketchup');
  await userEvent.click(screen.getByRole('button', { name: 'Saqlash' }));
  expect(name()).toBe('Ketchup');
});
