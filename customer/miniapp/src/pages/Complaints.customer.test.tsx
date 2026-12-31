import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { DialogHost } from '../components/ui/DialogHost';
import { useDialogQueue } from '../lib/dialogs';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeOrder, makeUser } from '../test/factories';
import { aMomentLater } from '../test/later';
import type { Complaint } from '../types';
import Complaints from './Complaints';

// The customer's side: a complaint about one of the orders, and what became of the earlier ones

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));

const get = vi.mocked(api.get);
const post = vi.mocked(api.post);

const answered: Complaint = {
  id: 7, uuid: 'c-7', order_id: 31, user_id: 2, type: 'WRONG_ITEM', description: "Osh o'rniga manti keldi", status: 'owner_replied', reply: 'Uzr, almashtirib beramiz',
  resolution_comment: null, resolved_by: null, created_at: '2026-12-20T10:00:00Z', updated_at: '2026-12-20T10:00:00Z',
};
const orders = [makeOrder({ id: 31, short_code: 'N1', status: 'delivered' }), makeOrder({ id: 32, uuid: 'other', short_code: 'N2', status: 'delivered' })];

const flush = () => act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); await new Promise((resolve) => setTimeout(resolve, 0)); });

async function open(state?: object) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[{ pathname: '/complaints', state }]}>
        <Complaints />
        <DialogHost />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

beforeEach(() => {
  useDialogQueue.setState({ queue: [] });
  useLanguageStore.setState({ language: 'uz' });
  useAuthStore.getState().setAuth('token', makeUser({ role: 'customer' }), null, false);
  post.mockReset().mockResolvedValue({ data: { success: true } });
  get.mockReset().mockImplementation((url) => Promise.resolve({ data: { success: true, data: url === '/complaints' ? [answered] : url === '/orders' ? orders : [] } }));
});

describe('a new complaint', () => {
  it('is about the order it was opened from, and says what and in which words', async () => {
    await open({ orderId: 32 });
    expect(screen.getByRole('combobox', { name: 'Buyurtmani tanlang' })).toHaveValue('32');
    fireEvent.click(screen.getByRole('radio', { name: 'Buyurtma kelmadi' }));
    expect(screen.getByRole('radio', { name: 'Buyurtma kelmadi' })).toBeChecked();
    fireEvent.change(screen.getByRole('textbox', { name: 'Batafsil yozing' }), { target: { value: ' Ikki soat kutdim ' } });
    fireEvent.click(screen.getByRole('button', { name: 'Yuborish' }));
    await flush();
    expect(post).toHaveBeenCalledWith('/complaints', { order_id: 32, type: 'ORDER_NOT_RECEIVED', description: 'Ikki soat kutdim' });
    expect(screen.getByRole('textbox', { name: 'Batafsil yozing' })).toHaveValue('');
  });

  it.each([
    [undefined, 'Matn', 'Iltimos, buyurtmani tanlang.'],
    [{ orderId: 31 }, '  ', "Iltimos, nima bo'lganini yozing."],
  ])('is not sent while something is missing', async (state, words, said) => {
    await open(state);
    fireEvent.change(screen.getByRole('textbox', { name: 'Batafsil yozing' }), { target: { value: words } });
    fireEvent.click(screen.getByRole('button', { name: 'Yuborish' }));
    await flush();
    expect(screen.getByRole('alertdialog')).toHaveTextContent(said);
    expect(post).not.toHaveBeenCalled();
  });
});

it('an answered complaint may be taken to RIZQIM, after a question', async () => {
  await open();
  expect(screen.getByText('Uzr, almashtirib beramiz')).toBeInTheDocument();
  fireEvent.click(screen.getByRole('button', { name: 'RIZQIM yordamiga yuborish' }));
  await flush();
  expect(post).not.toHaveBeenCalled();
  aMomentLater();
  fireEvent.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'RIZQIM yordamiga yuborish' }));
  await flush();
  expect(post).toHaveBeenCalledWith('/complaints/7/escalate');
});
