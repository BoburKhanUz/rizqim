import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { CountView } from './CountView';
import { baseRoutes, count, detail, ok, signIn } from './fixtures';

vi.mock('next/navigation', () => ({ useRouter: () => ({ push: vi.fn(), replace: vi.fn(), refresh: vi.fn() }) }));

signIn();

const DETAIL = 'GET /api/v1/owner/stock/counts/c1';
const LINES = 'PUT /api/v1/owner/stock/counts/c1/lines';

const variance = (over: object) => ({
  ingredient_id: 1, name: 'Guruch', base_unit: 'kg', first_count: false, negative_before: false, no_receipts: false, late_postings: 0,
  expected: '10', counted: '8', difference: '-2', opening: '20', receipts: '5', theoretical: '14', waste: '1', closing: '8', actual_usage: '17', variance: '2', variance_percent: '14.3', ...over,
});

describe('CountView, draft', () => {
  it('shows no balance, to an approver either, and asks only for the count', async () => {
    const { calls } = mockFetch({ ...baseRoutes(['stock.adjust', 'stock.view', 'costs.view']), [DETAIL]: () => ok(detail()) });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByLabelText('Guruch: miqdor')).toHaveValue('12.5');
    expect(screen.getByTestId('progress')).toHaveTextContent('Sanaldi 1 / 2');
    expect(screen.queryByText(/Daftarda|Qoldiq|so'm/)).not.toBeInTheDocument();
    expect(calls.filter((call) => /balances|review|variance/.test(call.url))).toHaveLength(0);
  });

  it('saves each row when left, then confirms and submits', async () => {
    const { calls } = mockFetch({
      ...baseRoutes(['stock.count']),
      [DETAIL]: () => ok(detail({}, [])),
      [LINES]: () => ok({}),
      'POST /api/v1/owner/stock/counts/c1/submit': () => ok({}),
    });
    const user = userEvent.setup();
    renderPage(<CountView uuid="c1" />);
    await user.click(await screen.findByRole('button', { name: "Hamma masalliqlarni qo'shish" }));
    await user.type(screen.getByLabelText('Guruch: miqdor'), '1,5');
    await user.tab();
    await waitFor(() => expect(calls.filter((call) => call.method === 'PUT')).toHaveLength(1));
    expect(await calls.find((call) => call.method === 'PUT')!.json()).toEqual({ lines: [{ ingredient_id: 1, quantity: '1.5', unit: 'kg' }] });
    expect(await screen.findByText('Saqlandi')).toBeInTheDocument();

    await user.click(screen.getByRole('button', { name: 'Yuborish' }));
    const dialog = screen.getByRole('alertdialog');
    expect(within(dialog).getByText('1 ta masalliq sanaldi, 1 tasi sanalmay qoldi.')).toBeInTheDocument();
    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(0);
    await user.click(within(dialog).getByRole('button', { name: 'Yuborish' }));
    await waitFor(() => expect(calls.filter((call) => call.url.endsWith('/submit'))).toHaveLength(1));
  });

  it('does not submit while a row is not saved', async () => {
    const { calls } = mockFetch({
      ...baseRoutes(['stock.count']),
      [DETAIL]: () => ok(detail({}, [])),
      [LINES]: () => json({ success: false, message: 'Ombor band' }, 409),
    });
    const user = userEvent.setup();
    renderPage(<CountView uuid="c1" />);
    await user.click(await screen.findByRole('button', { name: "Hamma masalliqlarni qo'shish" }));
    await user.type(screen.getByLabelText('Tuz: miqdor'), '3');
    await user.tab();
    expect(await screen.findByText('Saqlanmadi: Ombor band')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Yuborish' }));
    await user.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Yuborish' }));
    expect(await screen.findByText(/Ba'zi qatorlar saqlanmadi/)).toBeInTheDocument();
    expect(calls.filter((call) => call.method === 'POST')).toHaveLength(0);
  });
});

describe('CountView, who edits a draft', () => {
  const theirs = () => ok(detail({ created_by: { id: 9, name: 'Bek' } }));

  it('is read only for a manager who did not open it', async () => {
    mockFetch({ ...baseRoutes(['stock.adjust'], 'manager'), [DETAIL]: theirs });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByText('12,5')).toBeInTheDocument();
    expect(screen.getByText(/Qoralamani faqat sanoqni ochgan xodim/)).toBeInTheDocument();
    expect(screen.queryByRole('textbox', { name: 'Guruch: miqdor' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Yuborish' })).not.toBeInTheDocument();
  });

  it('is editable for the owner who did not open it', async () => {
    mockFetch({ ...baseRoutes(['stock.adjust'], 'owner'), [DETAIL]: theirs });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByLabelText('Guruch: miqdor')).toHaveValue('12.5');
  });

  it('is editable for its opener and says why it came back', async () => {
    mockFetch({ ...baseRoutes(['stock.count'], 'cashier'), [DETAIL]: () => ok(detail({ reopen_reason: 'Tuzni qayta sanang' })) });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByLabelText('Guruch: miqdor')).toHaveValue('12.5');
    expect(screen.getByText('Qaytarildi: Tuzni qayta sanang')).toBeInTheDocument();
  });

  it('gives no approver controls to a floor role that holds stock.adjust', async () => {
    const { calls } = mockFetch({ ...baseRoutes(['stock.adjust'], 'cashier'), [DETAIL]: () => ok(detail({ status: 'submitted' })) });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByText('12,5')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Tasdiqlash' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Qaytarish' })).not.toBeInTheDocument();
    expect(calls.filter((call) => call.url.includes('review'))).toHaveLength(0);
  });
});

describe('CountView, submitted', () => {
  const submitted = () => ok(detail({ status: 'submitted', submitted_by: { id: 7, name: 'Aziz' }, counted_at: '2026-12-22T07:00:00Z' }));
  const review = () => ok({
    count: count({ status: 'submitted' }),
    lines: [{ ingredient_id: 1, name: 'Guruch', base_unit: 'kg', counted: '12.5', expected: '15', difference: '-2.5', entered_by: { id: 9, name: 'Bek' } }],
    after_count: { receipts: [{ uuid: 'r1', occurred_at: '2026-12-22T08:00:00Z', lines: [] }], writeoffs: [] },
  });

  it('hides the review without stock.adjust and says it is waiting', async () => {
    const { calls } = mockFetch({ ...baseRoutes(['stock.count']), [DETAIL]: submitted });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByRole('columnheader', { name: 'Sanaldi' })).toBeInTheDocument();
    expect(screen.getAllByText('Tasdiq kutilmoqda').length).toBeGreaterThan(0);
    expect(screen.queryByRole('columnheader', { name: 'Daftarda' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Tasdiqlash' })).not.toBeInTheDocument();
    expect(calls.filter((call) => call.url.includes('review'))).toHaveLength(0);
  });

  it('shows the review and the own_count refusal', async () => {
    mockFetch({
      ...baseRoutes(['stock.adjust']),
      [DETAIL]: submitted,
      'GET /api/v1/owner/stock/counts/c1/review': review,
      'POST /api/v1/owner/stock/counts/c1/post': () => json({ success: false, message: 'Forbidden', data: { reason: 'own_count' } }, 403),
    });
    const user = userEvent.setup();
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByText('-2,5')).toBeInTheDocument();
    expect(screen.getByRole('columnheader', { name: 'Kim kiritdi' })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: 'Bek' })).toBeInTheDocument();
    expect(screen.getByRole('region', { name: 'Sanoqdan keyin kiritilgan' })).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Tasdiqlash' }));
    await user.click(within(screen.getByRole('alertdialog')).getByRole('button', { name: 'Tasdiqlash' }));
    expect(await screen.findByText("Siz sanagan, yuborgan yoki tuzatgan sanoqni boshqa odam tasdiqlashi kerak.")).toBeInTheDocument();
  });
});

describe('CountView, posted', () => {
  const posted = () => ok(detail({ status: 'posted', posted_at: '2026-12-22T09:00:00Z' }));
  const report = (sees_money: boolean) => () => ok({
    count: count({ status: 'posted' }),
    sees_money,
    rows: [
      variance(sees_money ? { variance_amount: '24000.00', late_postings: 3, no_receipts: true } : { late_postings: 3, no_receipts: true }),
      variance({ ingredient_id: 2, name: 'Tuz', first_count: true }),
    ],
    ...(sees_money ? { totals: { shortage_amount: '24000.00', surplus_amount: '0.00' } } : {}),
  });

  it("follows the server's sees_money and renders the flags", async () => {
    // costs.view is held, but the server says no money: none is shown
    mockFetch({ ...baseRoutes(['stock.adjust', 'costs.view']), [DETAIL]: posted, 'GET /api/v1/owner/stock/counts/c1/variance': report(false) });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByText('kech kelgan sotuvlar: 3')).toBeInTheDocument();
    expect(screen.getByText("kirim kiritilmagan bo'lishi mumkin")).toBeInTheDocument();
    expect(screen.getByText(/birinchi sanoq/)).toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: "Farq so'm" })).not.toBeInTheDocument();
    expect(screen.queryByTestId('shortage')).not.toBeInTheDocument();
  });

  it('shows the money and the totals when the server sends them', async () => {
    mockFetch({ ...baseRoutes(['stock.adjust']), [DETAIL]: posted, 'GET /api/v1/owner/stock/counts/c1/variance': report(true) });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByRole('columnheader', { name: "Farq so'm" })).toBeInTheDocument();
    expect(screen.getByTestId('shortage')).toHaveTextContent("so'm");
    // Whole figures carry no note
    expect(screen.queryByText('qisman')).not.toBeInTheDocument();
  });

  it('marks a total that lacks an unpriced line as partial, each total on its own', async () => {
    const partial = (totals: object) => () =>
      ok({ count: count({ status: 'posted' }), sees_money: true, rows: [variance({ variance_amount: null })], totals: { shortage_amount: '24000.00', surplus_amount: '0.00', ...totals } });
    mockFetch({
      ...baseRoutes(['stock.adjust']),
      [DETAIL]: posted,
      'GET /api/v1/owner/stock/counts/c1/variance': partial({ shortage_amount_partial: true, surplus_amount_partial: false }),
    });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByTestId('shortage')).toHaveTextContent(/24\s000 so'm\s*qisman/);
    expect(within(screen.getByTestId('shortage')).getByText('qisman')).toHaveAttribute('title', "Narxi yo'q qatorlar hisobga kirmagan");
    expect(screen.getByTestId('surplus')).not.toHaveTextContent('qisman');
  });

  it('marks a partial surplus too', async () => {
    mockFetch({
      ...baseRoutes(['stock.adjust']),
      [DETAIL]: posted,
      'GET /api/v1/owner/stock/counts/c1/variance': () =>
        ok({ count: count({ status: 'posted' }), sees_money: true, rows: [variance({})], totals: { shortage_amount: '0.00', surplus_amount: '5000.00', shortage_amount_partial: false, surplus_amount_partial: true } }),
    });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByTestId('surplus')).toHaveTextContent('qisman');
    expect(screen.getByTestId('shortage')).not.toHaveTextContent('qisman');
  });

  it('asks for no variance without stock.adjust', async () => {
    const { calls } = mockFetch({ ...baseRoutes(['stock.count']), [DETAIL]: posted });
    renderPage(<CountView uuid="c1" />);
    expect(await screen.findByText('12,5')).toBeInTheDocument();
    expect(calls.filter((call) => call.url.includes('variance'))).toHaveLength(0);
  });
});
