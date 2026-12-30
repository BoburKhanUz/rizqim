import { act, fireEvent, screen, waitFor, within } from '@testing-library/react';
import { focusManager } from '@tanstack/react-query';
import { StrictMode } from 'react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import type { Permissions } from '../AuthProvider';
import { PRINT_CSS } from '../reports/printCss';
import { StoreLinkView } from './StoreLinkView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));
const saveBlob = vi.hoisted(() => vi.fn());
vi.mock('../reports/download', () => ({ saveBlob }));
const access = vi.hoisted(() => ({ value: null as Permissions | null }));
vi.mock('../AuthProvider', () => ({ useAccess: () => access.value }));
const member = (over: Partial<Permissions> = {}): Permissions => ({ role: 'manager', permissions: ['reports.view', 'settings.manage'], branchScoped: false, storeId: 1, branchId: null, userId: 7, timezone: 'Asia/Tashkent', ...over });

beforeEach(() => {
  setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } });
  URL.createObjectURL = vi.fn(() => 'blob:qr');
  URL.revokeObjectURL = vi.fn();
});
afterEach(() => {
  setSession(null);
  saveBlob.mockReset();
  access.value = null;
});

const ok = (data: unknown) => ({ success: true, message: 'ok', data });
const refusal = (status: number, reason?: string, message = 'x') => json({ success: false, message, data: reason ? { reason } : [] }, status);
const counts = (signups: number) => ({ signups, customers_ordered: 2, orders: 3, revenue: '150000.00' });
const link = (collecting = true) => ({
  links: { miniapp: 'https://t.me/rizqim_bot/app?startapp=s_abc', bot: 'https://t.me/rizqim_bot?start=s_abc' },
  counts: counts(5),
  totals: counts(9),
  collecting,
});
const campaign = (id: number, over: Record<string, unknown> = {}) => ({
  id,
  code: `r1_ABC${id}`,
  name: `Instagram ${id}`,
  channel: 'instagram',
  channel_label: 'Instagram',
  starts_at: null,
  ends_at: null,
  is_active: true,
  status: 'active',
  status_label: 'Faol',
  links: { miniapp: `https://t.me/rizqim_bot/app?startapp=r1_ABC${id}`, bot: null },
  counts: counts(4),
  created_at: '2026-12-01T10:00:00+05:00',
  ...over,
});
const list = (rows = [campaign(1)], collecting = true) => ({ data: rows, limit: 20, total_limit: 200, collecting });
const qr = () => new Response('<svg/>', { status: 200, headers: { 'Content-Type': 'image/svg+xml' } });

const routes = (over: Record<string, (request: Request) => Response | Promise<Response>> = {}) => ({
  'GET /api/v1/owner/marketing/link': () => json(ok(link())),
  'GET /api/v1/owner/marketing/campaigns': () => json(ok(list())),
  'GET /api/v1/owner/marketing/link/qr': qr,
  ...over,
});
const calls = (all: Request[], part: string) => all.filter((request) => new URL(request.url).pathname.includes(part));

describe('Marketing', () => {
  it('shows the store link, its counts, the QR preview and the campaigns', async () => {
    mockFetch(routes());
    renderPage(<StoreLinkView />);
    expect(await screen.findByDisplayValue('https://t.me/rizqim_bot/app?startapp=s_abc')).toBeInTheDocument();
    expect(screen.getByDisplayValue('https://t.me/rizqim_bot?start=s_abc')).toBeInTheDocument();
    expect(await screen.findByAltText('Restoran havolasi QR kodi')).toHaveAttribute('src', 'blob:qr');
    expect(screen.getByRole('table', { name: 'Kampaniyalar' })).toHaveTextContent('Instagram 1');
    expect(screen.queryByTestId('not-collecting')).not.toBeInTheDocument();
    expect(screen.getByText(/Faol kampaniyalar: 1 \/ 20/)).toBeInTheDocument();
  });

  it('says the statistics are not switched on while collecting is false', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/marketing/link': () => json(ok(link(false))) }));
    renderPage(<StoreLinkView />);
    expect(await screen.findByTestId('not-collecting')).toHaveTextContent('Statistika hali yoqilmagan');
  });

  it('tells a branch-bound member the section is store-wide and asks nothing', async () => {
    access.value = member({ branchScoped: true, branchId: 3 });
    const { fetchMock } = mockFetch(routes());
    renderPage(<StoreLinkView />);
    expect(await screen.findByRole('status')).toHaveTextContent("butun restoran uchun");
    expect(fetchMock).not.toHaveBeenCalled();
  });

  it('shows the store-wide reason when the server refuses a read with 403 store_wide_report', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/marketing/link': () => refusal(403, 'store_wide_report') }));
    renderPage(<StoreLinkView />);
    expect(await screen.findByRole('alert')).toHaveTextContent("butun restoran uchun");
  });

  it('hides every write control without settings.manage', async () => {
    access.value = member({ permissions: ['reports.view'] });
    mockFetch(routes());
    renderPage(<StoreLinkView />);
    await screen.findByRole('table', { name: 'Kampaniyalar' });
    expect(screen.queryByRole('button', { name: 'Yangi kampaniya' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /O'zgartirish/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /O'chirib qo'yish/ })).not.toBeInTheDocument();
    // the QR files stay: they are reads
    expect(screen.getByRole('button', { name: 'PNG yuklab olish' })).toBeInTheDocument();
  });

  it('creates a campaign with the chosen channel and refreshes the list', async () => {
    let created = false;
    const { calls: all } = mockFetch(
      routes({
        'GET /api/v1/owner/marketing/campaigns': () => json(ok(list(created ? [campaign(2, { name: 'Varaqa' }), campaign(1)] : [campaign(1)]))),
        'POST /api/v1/owner/marketing/campaigns': () => {
          created = true;
          return json(ok(campaign(2, { name: 'Varaqa', channel: 'flyer' })), 201);
        },
      }),
    );
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'Yangi kampaniya' }));
    const dialog = await screen.findByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText('Nomi'), 'Varaqa');
    await userEvent.selectOptions(within(dialog).getByLabelText('Reklama joyi'), 'flyer');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Yaratish' }));
    await waitFor(() => expect(screen.queryByRole('dialog')).not.toBeInTheDocument());
    expect(await screen.findByText('Kampaniya yaratildi.')).toBeInTheDocument();
    expect(await screen.findByText('Varaqa')).toBeInTheDocument();
    expect(await calls(all, 'marketing/campaigns').find((request) => request.method === 'POST')!.json()).toEqual({ name: 'Varaqa', channel: 'flyer', ends_at: null });
  });

  it.each([
    ['campaign_limit', 'Bir vaqtda ko\'pi bilan 20 ta kampaniya'],
    ['campaign_total_limit', 'Restoranda jami 200 ta kampaniya bor'],
  ])('names the limit when the server refuses with %s', async (reason, text) => {
    mockFetch(routes({ 'POST /api/v1/owner/marketing/campaigns': () => refusal(422, reason) }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'Yangi kampaniya' }));
    const dialog = await screen.findByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText('Nomi'), 'Yana bitta');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Yaratish' }));
    expect(await within(dialog).findByRole('alert')).toHaveTextContent(text);
    expect(screen.getByRole('dialog')).toBeInTheDocument();
  });

  it('edits the name of a campaign with PATCH', async () => {
    const { calls: all } = mockFetch(routes({ 'PATCH /api/v1/owner/marketing/campaigns/1': () => json(ok(campaign(1, { name: 'Yangi nom' }))) }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: "O'zgartirish: Instagram 1" }));
    const dialog = await screen.findByRole('dialog');
    const name = within(dialog).getByLabelText('Nomi');
    await userEvent.clear(name);
    await userEvent.type(name, 'Yangi nom');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Kampaniya saqlandi.')).toBeInTheDocument();
    expect(await calls(all, 'marketing/campaigns/1').find((request) => request.method === 'PATCH')!.json()).toEqual({ name: 'Yangi nom' });
  });

  it('deactivates a campaign after confirming', async () => {
    const { calls: all } = mockFetch(routes({ 'POST /api/v1/owner/marketing/campaigns/1/deactivate': () => json(ok(campaign(1, { is_active: false, status: 'inactive' }))) }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: "O'chirib qo'yish: Instagram 1" }));
    const dialog = await screen.findByRole('dialog');
    expect(dialog).toHaveTextContent('«Instagram 1» havolasi sanashni to\'xtatadi');
    expect(dialog).toHaveTextContent("qayta yoqib bo'lmaydi");
    expect(dialog).toHaveTextContent('bosh sahifasini ochadi');
    await userEvent.click(within(dialog).getByRole('button', { name: "O'chirib qo'yish" }));
    expect(await screen.findByText("Kampaniya o'chirib qo'yildi.")).toBeInTheDocument();
    expect(calls(all, 'deactivate')).toHaveLength(1);
  });

  it('downloads the QR code as png and svg', async () => {
    const { calls: all } = mockFetch(routes({ 'GET /api/v1/owner/marketing/link/qr': () => new Response('png-bytes', { status: 200, headers: { 'Content-Type': 'image/png', 'Content-Disposition': 'attachment; filename="rizqim-s_abc.png"' } }) }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'PNG yuklab olish' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalledTimes(1));
    expect(saveBlob.mock.calls[0]![1]).toBe('rizqim-s_abc.png');
    const asked = calls(all, 'link/qr').map((request) => Object.fromEntries(new URL(request.url).searchParams));
    expect(asked).toContainEqual({ format: 'png' });

    await userEvent.click(screen.getByRole('button', { name: 'QR SVG: Instagram 1' }));
    await waitFor(() => expect(saveBlob).toHaveBeenCalledTimes(2));
    expect(calls(all, 'link/qr').map((request) => Object.fromEntries(new URL(request.url).searchParams))).toContainEqual({ format: 'svg', campaign_id: '1' });
  });

  it('prints the QR on a light page with the store link under it, and hides the notice and the rest', async () => {
    mockFetch(routes());
    renderPage(<StoreLinkView />);
    await screen.findByAltText('Restoran havolasi QR kodi');
    expect(document.querySelector('style')?.textContent).toBe(PRINT_CSS);
    const caption = screen.getByTestId('qr-caption');
    expect(caption).toHaveTextContent('https://t.me/rizqim_bot/app?startapp=s_abc');
    expect(caption.className).toContain('print:block');
    expect(caption.className).toMatch(/(^|\s)hidden(\s|$)/);
    // the notice (a copy that failed here) is not on paper
    await userEvent.click(screen.getAllByRole('button', { name: /Nusxa olish/ })[0]!);
    const notice = await screen.findByRole('status');
    expect(notice.closest('.print\\:hidden')).not.toBeNull();
  });

  it('keeps an open dialog when a background refetch fails with 500, and shows an inline error with retry', async () => {
    let failing = false;
    mockFetch(routes({ 'GET /api/v1/owner/marketing/link': () => (failing ? refusal(500) : json(ok(link()))) }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'Yangi kampaniya' }));
    const dialog = await screen.findByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText('Nomi'), 'Yarim');
    failing = true;
    act(() => {
      focusManager.setFocused(false);
      focusManager.setFocused(true);
    });
    expect(await screen.findByRole('button', { name: 'Qayta urinish' })).toBeInTheDocument();
    expect(screen.getByRole('dialog')).toBeInTheDocument();
    expect(within(screen.getByRole('dialog')).getByLabelText('Nomi')).toHaveValue('Yarim');
    expect(screen.getByRole('table', { name: 'Kampaniyalar' })).toBeInTheDocument();
  });

  it('shows the server-mapped text for invalid_schedule, not the generic one', async () => {
    mockFetch(routes({ 'PATCH /api/v1/owner/marketing/campaigns/1': () => refusal(422, 'invalid_schedule', "Tugash vaqti boshlanish vaqtidan keyin bo'lishi kerak.") }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: "O'zgartirish: Instagram 1" }));
    const dialog = await screen.findByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText('Nomi'), '2');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Saqlash' }));
    const alert = await within(dialog).findByRole('alert');
    expect(alert).toHaveTextContent('Tugash vaqti');
    expect(alert).not.toHaveTextContent("Saqlab bo'lmadi");
  });

  it('sends only the end when only the end changed, in Tashkent time', async () => {
    const row = campaign(1, { ends_at: '2026-12-31T18:00:00+05:00' });
    const { calls: all } = mockFetch(routes({ 'GET /api/v1/owner/marketing/campaigns': () => json(ok(list([row]))), 'PATCH /api/v1/owner/marketing/campaigns/1': () => json(ok(row)) }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: "O'zgartirish: Instagram 1" }));
    const dialog = await screen.findByRole('dialog');
    // 18:00 at +05:00 is shown as Tashkent wall time whatever the browser's zone is
    expect(within(dialog).getByLabelText('Tugash vaqti')).toHaveValue('2026-12-31T18:00');
    fireEvent.change(within(dialog).getByLabelText('Tugash vaqti'), { target: { value: '2027-01-02T09:30' } });
    await userEvent.click(within(dialog).getByRole('button', { name: 'Saqlash' }));
    await screen.findByText('Kampaniya saqlandi.');
    expect(await calls(all, 'marketing/campaigns/1').find((request) => request.method === 'PATCH')!.json()).toEqual({ ends_at: '2027-01-02T09:30:00+05:00' });
  });

  it('shows the end of a campaign with its time', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/marketing/campaigns': () => json(ok(list([campaign(1, { ends_at: '2026-12-31T18:45:00+05:00' })]))) }));
    renderPage(<StoreLinkView />);
    const table = await screen.findByRole('table', { name: 'Kampaniyalar' });
    expect(table).toHaveTextContent('31.12.2026 18:45');
  });

  it('shows the "no bot" note once and gives the actions column a hidden label', async () => {
    mockFetch(routes({ 'GET /api/v1/owner/marketing/link': () => json(ok({ ...link(), links: { miniapp: null, bot: null } })) }));
    renderPage(<StoreLinkView />);
    await screen.findByRole('table', { name: 'Kampaniyalar' });
    expect(screen.getAllByText(/Telegram bot hali sozlanmagan/)).toHaveLength(1);
    const header = screen.getByRole('columnheader', { name: 'Amallar' });
    expect(header.querySelector('.sr-only')).not.toBeNull();
  });

  it('revokes every blob URL it made, also under StrictMode', async () => {
    const created: string[] = [];
    const revoked: string[] = [];
    let n = 0;
    URL.createObjectURL = vi.fn(() => {
      const url = `blob:qr-${n++}`;
      created.push(url);
      return url;
    });
    URL.revokeObjectURL = vi.fn((url: string) => void revoked.push(url));
    mockFetch(routes());
    const view = renderPage(
      <StrictMode>
        <StoreLinkView />
      </StrictMode>,
    );
    await screen.findByAltText('Restoran havolasi QR kodi');
    view.unmount();
    expect(created.length).toBeGreaterThan(0);
    expect([...revoked].sort()).toEqual([...created].sort());
  });

  it('refreshes the lists after a change but not the QR picture', async () => {
    const { calls: all } = mockFetch(routes({ 'POST /api/v1/owner/marketing/campaigns': () => json(ok(campaign(2)), 201) }));
    renderPage(<StoreLinkView />);
    await userEvent.click(await screen.findByRole('button', { name: 'Yangi kampaniya' }));
    const dialog = await screen.findByRole('dialog');
    await userEvent.type(within(dialog).getByLabelText('Nomi'), 'Yangi');
    await userEvent.click(within(dialog).getByRole('button', { name: 'Yaratish' }));
    await screen.findByText('Kampaniya yaratildi.');
    await waitFor(() => expect(calls(all, 'marketing/campaigns').filter((request) => request.method === 'GET')).toHaveLength(2));
    expect(calls(all, 'link/qr')).toHaveLength(1);
  });

  it('disables the per-row QR buttons while one file is downloading', async () => {
    let release: (response: Response) => void = () => undefined;
    let first = true;
    mockFetch(
      routes({
        'GET /api/v1/owner/marketing/link/qr': () => {
          if (first) {
            first = false;
            return qr();
          }
          return new Promise<Response>((resolve) => (release = resolve));
        },
      }),
    );
    renderPage(<StoreLinkView />);
    await screen.findByAltText('Restoran havolasi QR kodi');
    await userEvent.click(await screen.findByRole('button', { name: 'QR PNG: Instagram 1' }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'QR PNG: Instagram 1' })).toBeDisabled());
    expect(screen.getByRole('button', { name: 'QR PNG: Instagram 1' })).toHaveAttribute('aria-busy', 'true');
    expect(screen.getByRole('button', { name: 'QR SVG: Instagram 1' })).toBeDisabled();
    release(new Response('png', { status: 200, headers: { 'Content-Type': 'image/png' } }));
    await waitFor(() => expect(screen.getByRole('button', { name: 'QR SVG: Instagram 1' })).toBeEnabled());
  });
});
