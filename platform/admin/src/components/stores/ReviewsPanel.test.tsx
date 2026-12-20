import { screen, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it } from 'vitest';
import { json, meBody, mockFetch, ok, refusal, renderPage } from '@/test/helpers';
import type { StoreReview, StoreReviewPage } from '@/lib/api/stores';
import { storeCard } from './fixtures';
import { StoreCardView } from './StoreCardView';

const review = (overrides: Partial<StoreReview> = {}): StoreReview => ({
  id: 1,
  store_id: 12,
  order_id: 501,
  rating: 5,
  comment: 'Juda mazali',
  created_at: '2026-11-01T12:00:00+05:00',
  author: { id: 7, name: 'Dilnoza', phone: '+998 90 *** ** 11' },
  hidden: false,
  hidden_at: null,
  hidden_by: null,
  hidden_reason: null,
  ...overrides,
});

const hiddenReview = review({
  id: 2,
  rating: 1,
  comment: 'Haqorat matni',
  author: null,
  hidden: true,
  hidden_at: '2026-11-02T10:00:00+05:00',
  hidden_by: { id: 3, name: 'Aziza Karimova' },
  hidden_reason: 'Haqoratli so‘zlar',
});

const pageOf = (data: StoreReview[], overrides: Partial<StoreReviewPage> = {}): StoreReviewPage => ({
  data,
  current_page: 1,
  last_page: 1,
  per_page: 20,
  total: data.length,
  counts: { total: 2, hidden: 1 },
  store: { id: 12, name: 'Lazzat Oshxona', rating: 4.5, review_count: 2 },
  ...overrides,
});

const VIEW = ['stores.view'].map((name) => `admin.${name}`);
const MODERATE = [...VIEW, 'admin.reviews.moderate'];

async function open(routes: Parameters<typeof mockFetch>[0] = {}, permissions = MODERATE) {
  const mocks = mockFetch({
    'GET /auth/me': () => json(meBody({ permissions })),
    'GET /stores/12': () => ok(storeCard()),
    'GET /stores/12/reviews': () => ok(pageOf([review(), hiddenReview])),
    ...routes,
  });
  renderPage(<StoreCardView id={12} />);
  const user = userEvent.setup();
  await screen.findByRole('heading', { name: 'Lazzat Oshxona', level: 1 });
  await user.click(screen.getByRole('tab', { name: 'Sharhlar' }));
  await screen.findByRole('list', { name: "Sharhlar ro'yxati" });
  return { ...mocks, user };
}

describe('ReviewsPanel', () => {
  it('lists the reviews with counts, the hidden badge, who hid it and why, and the deleted author', async () => {
    await open();
    const list = screen.getByRole('list', { name: "Sharhlar ro'yxati" });
    expect(within(list).getByText('Juda mazali')).toBeInTheDocument();
    expect(within(list).getByText('Dilnoza')).toBeInTheDocument();
    expect(within(list).getByText("O'chirilgan foydalanuvchi")).toBeInTheDocument();
    expect(within(list).getAllByText('Yashirilgan')).toHaveLength(1);
    expect(within(list).getByText(/Yashirdi: Aziza Karimova/)).toBeInTheDocument();
    expect(within(list).getByText('Sabab: Haqoratli so‘zlar')).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Hammasi (2)' })).toBeInTheDocument();
    expect(screen.getByRole('button', { name: 'Yashirilgan (1)' })).toBeInTheDocument();
  });

  it('filters by hidden and asks the next page', async () => {
    const { user, callsTo } = await open({
      'GET /stores/12/reviews': (request) => {
        const query = new URL(request.url).searchParams;
        if (query.get('hidden') === '1') return ok(pageOf([hiddenReview]));
        return ok(pageOf([review()], { last_page: 2, current_page: Number(query.get('page')) }));
      },
    });
    await user.click(screen.getByRole('button', { name: 'Keyingi' }));
    expect(await screen.findByText('2 / 2')).toBeInTheDocument();
    expect(callsTo('GET', '/stores/12/reviews').at(-1)?.query.get('page')).toBe('2');
    await user.click(screen.getByRole('button', { name: 'Yashirilgan (1)' }));
    expect(await screen.findByText('Haqorat matni')).toBeInTheDocument();
    const last = callsTo('GET', '/stores/12/reviews').at(-1);
    expect(last?.query.get('hidden')).toBe('1');
    expect(last?.query.get('page')).toBe('1');
  });

  it('hides a review with a reason', async () => {
    const { user, callsTo } = await open({ 'POST /store-reviews/1/hide': () => ok({ review: review({ hidden: true }) }) });
    const item = screen.getByText('Juda mazali').closest('li') as HTMLElement;
    await user.click(within(item).getByRole('button', { name: 'Yashirish' }));
    const dialog = await screen.findByRole('dialog');
    const submit = within(dialog).getByRole('button', { name: 'Yashirish' });
    expect(submit).toBeDisabled();
    await user.type(within(dialog).getByRole('textbox', { name: /Sabab/ }), 'Haqorat');
    await user.click(submit);
    expect(await screen.findByText('Sharh yashirildi.')).toBeInTheDocument();
    expect(callsTo('POST', '/store-reviews/1/hide')[0]?.body).toEqual({ reason: 'Haqorat' });
  });

  it('shows a hidden review again with a reason', async () => {
    const { user, callsTo } = await open({ 'POST /store-reviews/2/unhide': () => ok({ review: review({ id: 2 }) }) });
    const item = screen.getByText('Haqorat matni').closest('li') as HTMLElement;
    await user.click(within(item).getByRole('button', { name: "Qayta ko'rsatish" }));
    const dialog = await screen.findByRole('dialog');
    await user.type(within(dialog).getByRole('textbox', { name: /Sabab/ }), 'Xato yashirilgan');
    await user.click(within(dialog).getByRole('button', { name: "Qayta ko'rsatish" }));
    expect(await screen.findByText("Sharh qayta ko'rsatildi.")).toBeInTheDocument();
    expect(callsTo('POST', '/store-reviews/2/unhide')[0]?.body).toEqual({ reason: 'Xato yashirilgan' });
  });

  it('asks for the 2FA code when the backend wants a fresh confirmation, then hides', async () => {
    let attempts = 0;
    const { user, callsTo } = await open({
      'POST /store-reviews/1/hide': () => (++attempts === 1 ? refusal(403, 'Qayta tasdiqlang', { reason: 'reauth_required' }, { code: 'reauth_required' }) : ok({ review: review({ hidden: true }) })),
      'POST /auth/confirm': () => ok({}),
    });
    const item = screen.getByText('Juda mazali').closest('li') as HTMLElement;
    await user.click(within(item).getByRole('button', { name: 'Yashirish' }));
    const dialog = await screen.findByRole('dialog');
    await user.type(within(dialog).getByRole('textbox', { name: /Sabab/ }), 'Haqorat');
    await user.click(within(dialog).getByRole('button', { name: 'Yashirish' }));
    const stepUp = await screen.findByRole('alertdialog', { name: 'Amalni tasdiqlang' });
    await user.type(within(stepUp).getByLabelText('6 xonali kod'), '654321');
    await user.click(within(stepUp).getByRole('button', { name: 'Tasdiqlash' }));
    expect(await screen.findByText('Sharh yashirildi.')).toBeInTheDocument();
    expect(callsTo('POST', '/store-reviews/1/hide')).toHaveLength(2);
    expect(callsTo('POST', '/auth/confirm')[0]?.body).toEqual({ code: '654321' });
  });

  it('hides the buttons without admin.reviews.moderate', async () => {
    await open({}, VIEW);
    expect(screen.getByText('Juda mazali')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Yashirish' })).toBeNull();
    expect(screen.queryByRole('button', { name: "Qayta ko'rsatish" })).toBeNull();
  });
});
