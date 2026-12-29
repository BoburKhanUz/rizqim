import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, fireEvent, render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { useDialogQueue } from '../lib/dialogs';
import api from '../services/api';
import { useAuthStore } from '../store/authStore';
import { useLanguageStore } from '../store/languageStore';
import { makeStore, makeUser } from '../test/factories';
import { failedRequest } from '../test/httpErrors';
import type { Complaint } from '../types';
import Complaints from './Complaints';

// Round X2 (audit S4): the store's answer is refused with 409 `complaint_not_open` once the customer took the complaint
// to RIZQIM or support closed it. The screen then shows the complaint as it is now (its status) and stops offering the
// answer, instead of a bare error.

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
vi.mock('../hooks/useOrders', () => ({
  useOrders: () => ({ data: { orders: [] } }),
  useOrderHistory: () => ({ orders: [] }),
  mergeOrders: () => [],
}));

const get = vi.mocked(api.get);
const post = vi.mocked(api.post);

const complaint = (overrides: Partial<Complaint> = {}): Complaint => ({
  id: 7, uuid: 'c-7', order_id: 31, user_id: 2, type: 'QUALITY_ISSUE', description: 'Osh sovuq keldi', status: 'pending', reply: null,
  resolution_comment: null, resolved_by: null, created_at: '2026-12-20T10:00:00Z', updated_at: '2026-12-20T10:00:00Z', ...overrides,
});

// What GET /complaints answers now
let listed: Complaint[];

const flush = () => act(async () => {
  await new Promise((resolve) => setTimeout(resolve, 0));
  await new Promise((resolve) => setTimeout(resolve, 0));
});
const lastAlert = () => useDialogQueue.getState().queue.at(-1)?.message;

async function renderScreen() {
  get.mockImplementation((url) => (url === '/complaints' ? Promise.resolve({ data: { success: true, data: listed } }) : Promise.reject(new Error(`unexpected GET ${url}`))));
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter>
        <Complaints />
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

const notOpen = (status: string) =>
  failedRequest(409, { success: false, message: "Bu shikoyat RIZQIM yordam xizmatiga yuborilgan yoki yopilgan: javobni endi o'zgartirib bo'lmaydi.", data: { reason: 'complaint_not_open', status } }, '/complaints/7/reply');

beforeEach(() => {
  vi.spyOn(console, 'error').mockImplementation(() => {});
  useDialogQueue.setState({ queue: [] });
  useAuthStore.getState().setAuth('token', makeUser({ role: 'owner' }), makeStore(), false);
  listed = [complaint()];
  get.mockReset();
  post.mockReset();
});

afterEach(() => {
  useLanguageStore.setState({ language: 'uz' });
});

describe('Complaints: the store\'s answer to a complaint that is no longer open', () => {
  it('says the status it has now, reloads it and takes the answer form away', async () => {
    await renderScreen();
    fireEvent.change(screen.getByRole('textbox', { name: 'Mijozga javob yozing...' }), { target: { value: 'Uzr, qaytaramiz' } });

    // Meanwhile support closed it
    listed = [complaint({ status: 'closed' })];
    post.mockRejectedValueOnce(notOpen('closed'));
    fireEvent.click(screen.getByRole('button', { name: 'Javob yuborish' }));
    await flush();

    expect(post).toHaveBeenCalledWith('/complaints/7/reply', { reply: 'Uzr, qaytaramiz' });
    expect(lastAlert()).toBe("Bu shikoyat endi «Yopilgan» holatida: javob yuborib bo'lmaydi.");
    // The list was asked again, and the card shows the complaint as it is now
    expect(get.mock.calls.filter(([url]) => url === '/complaints')).toHaveLength(2);
    expect(screen.getByText('Yopilgan')).toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: 'Mijozga javob yozing...' })).toBeNull();
    expect(screen.queryByRole('button', { name: 'Javob yuborish' })).toBeNull();
    expect(screen.getByTestId('complaint-not-open-7')).toHaveTextContent("Bu shikoyat endi «Yopilgan» holatida: javob yuborib bo'lmaydi.");
  });

  it('shows the status of the refusal at once, before the list has answered again', async () => {
    await renderScreen();
    fireEvent.change(screen.getByRole('textbox', { name: 'Mijozga javob yozing...' }), { target: { value: 'Javob' } });
    post.mockRejectedValueOnce(notOpen('in_review'));
    // The reload fails: the refusal's own status is what the card shows
    get.mockImplementation(() => Promise.reject(new Error('offline')));
    fireEvent.click(screen.getByRole('button', { name: 'Javob yuborish' }));
    await flush();

    expect(within(screen.getByTestId('complaint-not-open-7')).getByText(/Ko'rib chiqilmoqda/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Javob yuborish' })).toBeNull();
  });

  it('offers no answer form for a complaint that is already with RIZQIM or closed', async () => {
    listed = [complaint({ status: 'in_review' })];
    await renderScreen();

    expect(screen.queryByRole('textbox', { name: 'Mijozga javob yozing...' })).toBeNull();
    expect(screen.getByTestId('complaint-not-open-7')).toHaveTextContent("Ko'rib chiqilmoqda");
  });

  it('says it in Russian and English', async () => {
    listed = [complaint({ status: 'closed' })];
    useLanguageStore.setState({ language: 'ru' });
    await renderScreen();
    expect(screen.getByTestId('complaint-not-open-7')).toHaveTextContent('Жалоба сейчас в статусе «Закрыта»: ответ отправить нельзя.');

    act(() => useLanguageStore.setState({ language: 'en' }));
    expect(screen.getByTestId('complaint-not-open-7')).toHaveTextContent('This complaint is now "Closed": a reply can no longer be sent.');
  });

  it('any other failure keeps the form and shows the server\'s sentence', async () => {
    await renderScreen();
    fireEvent.change(screen.getByRole('textbox', { name: 'Mijozga javob yozing...' }), { target: { value: 'Javob' } });
    post.mockRejectedValueOnce(failedRequest(422, { success: false, message: 'Javob juda qisqa.' }, '/complaints/7/reply'));
    fireEvent.click(screen.getByRole('button', { name: 'Javob yuborish' }));
    await flush();

    expect(lastAlert()).toBe('Javob juda qisqa.');
    expect(screen.getByRole('button', { name: 'Javob yuborish' })).toBeInTheDocument();
  });
});

describe('Complaints: what RIZQIM answered', () => {
  beforeEach(() => useAuthStore.getState().setAuth('token', makeUser({ role: 'customer' }), null, false));

  it('shows the customer the support\'s answers and how it was closed, and no longer says an answer is awaited', async () => {
    listed = [complaint({ status: 'closed', resolution_comment: 'Pul qaytarildi', replies: [{ id: 1, body: 'Tekshiryapmiz', created_at: '2026-12-20T11:00:00Z' }] })];
    await renderScreen();

    expect(screen.getByText('RIZQIM javobi')).toBeInTheDocument();
    expect(screen.getByText('Tekshiryapmiz')).toBeInTheDocument();
    expect(screen.getByText('RIZQIM qarori')).toBeInTheDocument();
    expect(screen.getByText('Pul qaytarildi')).toBeInTheDocument();
    expect(screen.queryByText('Javob kutilmoqda...')).toBeNull();
  });

  it('an older server sends no answers of the support: the complaint still waits', async () => {
    await renderScreen();
    expect(screen.getByText('Javob kutilmoqda...')).toBeInTheDocument();
  });
});
