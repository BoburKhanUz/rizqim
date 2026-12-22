import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { account, ok, ownerAnswer, signIn } from '../pos/testSupport';
import { AccountsView } from './AccountsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(signIn);
afterEach(() => setSession(null));

const UUID = 'a0000000-0000-4000-8000-000000000001';
const URL_ROOT = `/api/v1/pos/customer-accounts/${UUID}/reminder`;
const TEXT = "Lifecycle Burger\nHurmatli mijoz, nasiya hisobingizda 350 000 so'm qarz bor.";

const preview = (over: Record<string, unknown> = {}) => ({
  text: TEXT,
  channels: { telegram: true },
  enabled: true,
  cooldown_days: 3,
  can_send: true,
  reason: null,
  reason_text: null,
  last_reminded_at: null,
  next_allowed_at: null,
  ...over,
});

const ACCOUNTS = [
  account({ last_reminded_at: '2026-12-20T09:05:00.000000Z' }),
  account({ uuid: 'a2', name: 'Qarzsiz', balance: '0.00' }),
  account({ uuid: 'a3', name: 'Korxona', kind: 'corporate', balance: '1000.00' }),
];

const base = (over: Parameters<typeof mockFetch>[0] = {}) =>
  mockFetch({
    'GET /api/v1/me/permissions': () => ownerAnswer(),
    'GET /api/v1/pos/customer-accounts/debtors': () => ok({ total_debt: '351000.00', count: 2, accounts: [] }),
    'GET /api/v1/pos/customer-accounts': () => ok({ accounts: ACCOUNTS, meta: { current_page: 1, last_page: 1, per_page: 30, total: 3 } }),
    [`GET ${URL_ROOT}`]: () => ok(preview()),
    ...over,
  });

const open = async () => {
  const typing = userEvent.setup();
  renderPage(<AccountsView />);
  await typing.click(await screen.findByRole('button', { name: 'Karim Rahimov: eslatma yuborish' }));
  const dialog = await screen.findByRole('dialog');
  await within(dialog).findByText(/Hurmatli mijoz/);
  return { typing, dialog };
};

describe('Nasiya eslatmasi', () => {
  it('is offered only for a person who owes, and shows when they were last reminded', async () => {
    base();
    renderPage(<AccountsView />);
    expect(await screen.findByRole('button', { name: 'Karim Rahimov: eslatma yuborish' })).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Qarzsiz: eslatma yuborish' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Korxona: eslatma yuborish' })).not.toBeInTheDocument();
    expect(screen.getByText('Oxirgi eslatma: 20.12, 14:05')).toBeInTheDocument();
  });

  it('sends once with an Idempotency-Key and says it was sent', async () => {
    let sent = false;
    const { calls } = base({
      [`GET ${URL_ROOT}`]: () => ok(preview(sent ? { can_send: false, reason: 'reminder_cooldown', reason_text: 'Keyingisi: 25.12, 12:00 dan keyin.' } : {})),
      [`POST ${URL_ROOT}`]: () => {
        sent = true;
        return ok({ channel: 'telegram', last_reminded_at: '2026-12-22T07:00:00.000000Z', next_allowed_at: '2026-12-25T07:00:00.000000Z' });
      },
    });
    const { typing, dialog } = await open();
    await typing.click(within(dialog).getByRole('button', { name: 'Telegramga yuborish' }));
    expect(await within(dialog).findByText('Eslatma yuborildi.')).toBeInTheDocument();
    expect(await within(dialog).findByText('Keyingisi: 25.12, 12:00 dan keyin.')).toBeInTheDocument();
    expect(within(dialog).getByRole('button', { name: 'Telegramga yuborish' })).toBeDisabled();
    const posts = calls.filter((call) => call.method === 'POST');
    expect(posts).toHaveLength(1);
    expect(posts[0]!.headers.get('Idempotency-Key')).toBeTruthy();
  });

  it('shows the refusal in Uzbek', async () => {
    base({ [`POST ${URL_ROOT}`]: () => json({ success: false, message: "Eslatma 09:00-21:00 oralig'ida yuboriladi.", data: { reason: 'quiet_hours' } }, 422) });
    const { typing, dialog } = await open();
    await typing.click(within(dialog).getByRole('button', { name: 'Telegramga yuborish' }));
    expect(await within(dialog).findByRole('alert')).toHaveTextContent("Eslatma 09:00-21:00 oralig'ida yuboriladi.");
  });

  it('keeps the same key when the answer was lost', async () => {
    let tries = 0;
    const { calls } = base({
      [`POST ${URL_ROOT}`]: () => (tries++ === 0 ? Promise.reject(new TypeError('Failed to fetch')) : ok({ channel: 'telegram', last_reminded_at: 'x', next_allowed_at: 'y' })),
    });
    const { typing, dialog } = await open();
    const button = within(dialog).getByRole('button', { name: 'Telegramga yuborish' });
    await typing.click(button);
    await within(dialog).findByRole('alert');
    await waitFor(() => expect(button).toBeEnabled());
    await typing.click(button);
    await within(dialog).findByText('Eslatma yuborildi.');
    const keys = calls.filter((call) => call.method === 'POST').map((call) => call.headers.get('Idempotency-Key'));
    expect(keys).toHaveLength(2);
    expect(keys[0]).toBe(keys[1]);
  });

  it('without Telegram the text is copied; with reminders off there is no send button, only the copy', async () => {
    const write = vi.fn().mockResolvedValue(undefined);
    base({ [`GET ${URL_ROOT}`]: () => ok(preview({ enabled: false, channels: { telegram: false }, can_send: false, reason: 'debt_reminders_disabled', reason_text: "Eslatmalar o'chirilgan." })) });
    const { typing, dialog } = await open();
    Object.defineProperty(navigator, 'clipboard', { value: { writeText: write }, configurable: true });
    expect(within(dialog).queryByRole('button', { name: 'Telegramga yuborish' })).not.toBeInTheDocument();
    expect(within(dialog).getByText("Eslatmalar o'chirilgan.")).toBeInTheDocument();
    await typing.click(within(dialog).getByRole('button', { name: 'Matndan nusxa olish' }));
    expect(write).toHaveBeenCalledWith(TEXT);
    expect(await within(dialog).findByText("Matn nusxalandi. Uni qarzdorga o'zingiz yuboring.")).toBeInTheDocument();
  });

  it('has no copy button when there is no text', async () => {
    base({ [`GET ${URL_ROOT}`]: () => ok(preview({ text: null, can_send: false, reason: 'no_debt', reason_text: "Qarz yo'q." })) });
    const typing = userEvent.setup();
    renderPage(<AccountsView />);
    await typing.click(await screen.findByRole('button', { name: 'Karim Rahimov: eslatma yuborish' }));
    const dialog = await screen.findByRole('dialog');
    await within(dialog).findByText("Qarz yo'q.");
    expect(within(dialog).queryByRole('button', { name: 'Matndan nusxa olish' })).not.toBeInTheDocument();
  });
});
