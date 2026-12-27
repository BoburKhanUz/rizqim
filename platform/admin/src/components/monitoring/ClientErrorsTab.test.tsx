import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it } from 'vitest';
import { forgetAcceptedCode } from '@/lib/api/usedCodes';
import { createPlatformOps, setPlatformOps } from '@/lib/realtime';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import { MonitoringView } from './MonitoringView';

const VIEW = ['admin.monitoring.view'];
const MANAGE = ['admin.monitoring.view', 'admin.monitoring.manage'];
const ago = (minutes: number) => new Date(Date.now() - minutes * 60_000).toISOString();

const group = (overrides: Record<string, unknown> = {}) => ({
  id: 7,
  app: 'partner_web',
  app_label: 'Hamkor paneli',
  type: 'TypeError',
  message: "Cannot read properties of undefined (reading 'total')",
  first_seen_at: ago(3000),
  last_seen_at: ago(5),
  last_release: '1.4.2',
  total: 48,
  last_24h: 12,
  status: 'open',
  resolved: null,
  anonymous_only: false,
  ...overrides,
});

const GROUPS = [group(), group({ id: 8, app: 'pos_cashier', app_label: 'Kassa', type: 'StateError', message: 'Bad state', last_release: null, total: 3, last_24h: 0 })];

const answer = (data: unknown[] = GROUPS, counts = { open: 2, resolved: 5, muted: 1 }, next: string | null = null) => ok({ data, next_cursor: next, prev_cursor: null, per_page: 25, counts });

const detail = () =>
  ok({
    ...group(),
    samples: [
      {
        id: 90,
        received_at: ago(5),
        release: '1.4.2',
        platform: 'web',
        path: '/orders/:id',
        stack: 'TypeError: x\n    at OrderCard (page.js:1:2)',
        context: { route: 'orders', online: true },
        user_id: 14,
        device_id: null,
        store: { id: 3, name: 'Lazzat Oshxona' },
      },
    ],
  });

function setup(extra: Parameters<typeof mockFetch>[0] = {}, permissions = MANAGE, initialTab: 'errors' | 'rules' = 'errors') {
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions })),
    'GET /monitoring/health': () => ok({ alerts: { open: 0, acknowledged: 0, critical_unresolved: 0 } }),
    'GET /monitoring/rules': () => ok({ rules: [], telegram_configured: true }),
    'GET /monitoring/client-errors': () => answer(),
    ...extra,
  });
  renderPage(<MonitoringView initialTab={initialTab} />);
  return { ...mocks, user: userEvent.setup() };
}

beforeEach(() => {
  window.history.replaceState(null, '', '/monitoring');
  setPlatformOps(createPlatformOps({ loadConfig: async () => null, createEcho: async () => Promise.reject(new Error('off')) }));
});
afterEach(() => {
  forgetAcceptedCode();
  setPlatformOps(null);
});

describe('Monitoring: Ilova xatolari', () => {
  it('lists the groups of open errors with counts, and asks for the open ones first', async () => {
    const { calls } = setup();
    const list = await screen.findByRole('list', { name: 'Ilova xatolari' });
    expect(within(list).getByText('TypeError')).toBeInTheDocument();
    expect(within(list).getByText('Jami 48 ta, oxirgi 24 soatda 12 ta')).toBeInTheDocument();
    expect(within(list).getByText('Versiya: 1.4.2')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Ochiq (2)' })).toHaveAttribute('aria-pressed', 'true');
    expect(screen.getByRole('button', { name: 'Hal qilingan (5)' })).toBeInTheDocument();
    const first = calls.find((call) => call.path === '/monitoring/client-errors');
    expect(first?.query.get('status')).toBe('open');
  });

  it('offers the courier app in the app filter', async () => {
    setup();
    await screen.findByRole('list', { name: 'Ilova xatolari' });
    expect(screen.getByRole('option', { name: 'Kuryer ilovasi' })).toHaveValue('courier');
  });

  it('shows the tab to a viewer too, who sees the groups but no resolve, mute or reopen buttons', async () => {
    const { user } = setup({}, VIEW, 'rules');
    await user.click(await screen.findByRole('tab', { name: 'Ilova xatolari' }));
    const list = await screen.findByRole('list', { name: 'Ilova xatolari' });
    expect(within(list).getAllByRole('heading', { level: 3 }).length).toBeGreaterThan(0);
    expect(within(list).getAllByRole('button', { name: 'Namunalar' }).length).toBeGreaterThan(0);
    expect(screen.queryByRole('button', { name: /Hal qilindi|Jim qilish|Qayta ochish|hal qilindi|jim qilish/i })).toBeNull();
  });

  it('shows the tab to a manager and opens it', async () => {
    const { user } = setup({}, MANAGE, 'rules');
    await user.click(await screen.findByRole('tab', { name: 'Ilova xatolari' }));
    expect(await screen.findByRole('list', { name: 'Ilova xatolari' })).toBeInTheDocument();
  });

  it('filters by status, app and text', async () => {
    const { user, calls } = setup();
    await screen.findByRole('list', { name: 'Ilova xatolari' });
    await user.click(screen.getByRole('button', { name: 'Hal qilingan (5)' }));
    await waitFor(() => expect(calls.some((call) => call.query.get('status') === 'resolved')).toBe(true));
    await user.selectOptions(screen.getByLabelText('Ilova'), 'pos_cashier');
    await waitFor(() => expect(calls.some((call) => call.query.get('app') === 'pos_cashier')).toBe(true));
    await user.type(screen.getByLabelText('Qidirish'), 'total');
    await user.click(screen.getByRole('button', { name: 'Qidirish' }));
    await waitFor(() => expect(calls.some((call) => call.query.get('q') === 'total')).toBe(true));
  });

  it('pages by cursor', async () => {
    const { user, calls } = setup({
      'GET /monitoring/client-errors': (request) => (new URL(request.url).searchParams.get('cursor') === 'c2' ? answer([group({ id: 9, type: 'RangeError' })]) : answer(GROUPS, { open: 3, resolved: 0, muted: 0 }, 'c2')),
    });
    await screen.findByRole('list', { name: 'Ilova xatolari' });
    await user.click(screen.getByRole('button', { name: 'Yana yuklash' }));
    expect(await screen.findByText('RangeError')).toBeInTheDocument();
    expect(calls.some((call) => call.query.get('cursor') === 'c2')).toBe(true);
  });

  it('shows the latest samples with ids only, no names', async () => {
    const { user } = setup({ 'GET /monitoring/client-errors/7': () => detail() });
    const list = await screen.findByRole('list', { name: 'Ilova xatolari' });
    await user.click(within(list.children[0] as HTMLElement).getByRole('button', { name: 'Namunalar' }));
    expect(await screen.findByText('Sahifa: /orders/:id')).toBeInTheDocument();
    expect(screen.getByText('Foydalanuvchi: #14')).toBeInTheDocument();
    expect(screen.getByText('Ovqatxona: Lazzat Oshxona')).toBeInTheDocument();
    expect(screen.getByLabelText('Stack')).toHaveTextContent('at OrderCard');
  });

  it('resolves and mutes a group, reopens a resolved one', async () => {
    const { user, callsTo } = setup({
      'POST /monitoring/client-errors/7/resolve': () => ok({ id: 7, status: 'resolved' }),
      'POST /monitoring/client-errors/8/mute': () => ok({ id: 8, status: 'muted' }),
    });
    await user.click(await screen.findByRole('button', { name: 'Hal qilindi deb belgilash: TypeError' }));
    expect(await screen.findByText('Xato "hal qilindi" deb belgilandi.')).toBeInTheDocument();
    expect(callsTo('POST', '/monitoring/client-errors/7/resolve')).toHaveLength(1);
    await user.click(screen.getByRole('button', { name: 'Jim qilish: StateError' }));
    expect(await screen.findByText(/Xato jim qilindi/)).toBeInTheDocument();
    expect(callsTo('POST', '/monitoring/client-errors/8/mute')).toHaveLength(1);
  });

  it('offers reopen on a resolved group and says it when the server refuses', async () => {
    const { user } = setup({
      'GET /monitoring/client-errors': () => answer([group({ status: 'resolved', resolved: { by: { id: 2, name: 'Sardor Operator' }, at: ago(60) } })]),
      'POST /monitoring/client-errors/7/reopen': () => refusal(409, 'Allaqachon ochiq', { reason: 'client_error_open' }, { code: 'client_error_open' }),
    });
    expect(await screen.findByText(/Hal qildi: Sardor Operator/)).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /^Jim qilish/ })).toBeNull();
    await user.click(screen.getByRole('button', { name: 'Qayta ochish: TypeError' }));
    expect(await screen.findByText('Bu xato allaqachon ochiq.')).toBeInTheDocument();
  });

  it('says so when no error is open, and when the filter finds nothing', async () => {
    const { user } = setup({ 'GET /monitoring/client-errors': () => answer([], { open: 0, resolved: 0, muted: 0 }) });
    expect(await screen.findByText("Ochiq xato yo'q")).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Jim (0)' }));
    expect(await screen.findByText("Bu filtr bo'yicha xato yo'q")).toBeInTheDocument();
  });

  it('badges groups that came only from tokenless callers, with the explanation as a title', async () => {
    setup({ 'GET /monitoring/client-errors': () => answer([group({ anonymous_only: true }), group({ id: 8, type: 'StateError', anonymous_only: false })]) });
    const list = await screen.findByRole('list', { name: 'Ilova xatolari' });
    const badge = within(list).getByText('Faqat tokensiz');
    expect(badge).toHaveAttribute('title', "Barcha xabarlar kirmagan foydalanuvchilardan; ogohlantirishga kirmaydi");
    expect(within(list).getAllByText('Faqat tokensiz')).toHaveLength(1);
  });

  it('never sends q with status=all and hints to pick a status', async () => {
    const { user, calls } = setup();
    await screen.findByRole('list', { name: 'Ilova xatolari' });
    await user.click(screen.getByRole('button', { name: 'Hammasi' }));
    await user.type(screen.getByLabelText('Qidirish'), 'total');
    expect(await screen.findByText("Matn bo'yicha qidirish uchun holatni tanlang")).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Qidirish' }));
    await waitFor(() => expect(calls.some((call) => call.query.get('status') === 'all')).toBe(true));
    expect(calls.filter((call) => call.query.get('status') === 'all').every((call) => !call.query.has('q'))).toBe(true);
    await user.click(screen.getByRole('button', { name: 'Ochiq (2)' }));
    await waitFor(() => expect(calls.some((call) => call.query.get('status') === 'open' && call.query.get('q') === 'total')).toBe(true));
    expect(screen.queryByText("Matn bo'yicha qidirish uchun holatni tanlang")).toBeNull();
  });
});
