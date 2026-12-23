import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { ok, signIn, stockRoutes } from '../balances/fixtures';
import { WasteView } from './WasteView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ push: vi.fn(), replace: vi.fn(), refresh: vi.fn() }) }));

signIn();

const sent: Array<{ body: Record<string, unknown>; key: string | null }> = [];

const writeoff = (over: object = {}) => ({
  uuid: 'w-1', branch_id: 1, reason: 'spoiled', reason_label: 'Buzildi', voided_by_name: null, note: null, written_at: '2026-12-22T06:00:00Z', created_by_name: 'Vali', voided_at: null, void_reason: null,
  total_amount: '190000.00', lines: [{ ingredient_id: 1, name: "Go'sht", base_unit: 'kg', quantity: '2.000000' }], ...over,
});

// The money fields stay in the fixtures whatever sees_money says, so a test sees what the page hides
const report = (seesMoney: boolean) => ({
  sees_money: seesMoney,
  ingredients: [{ reason: 'voided_cooked', ingredient_id: 1, name: "Go'sht", base_unit: 'kg', quantity: '0.300000', amount: '28500.00' }],
  ingredients_amount: '28500.00',
  dishes: [
    { product_id: 4, product_variant_id: 9, product_name: 'Osh', variant_name: 'Katta', reason: 'spoiled', quantity: '4', unit: 'portion', amount: '80000.00' },
    { product_id: 4, product_variant_id: 9, product_name: 'Osh', variant_name: 'Katta', reason: 'unsold', quantity: '7', unit: 'portion', amount: '140000.00' },
    { product_id: 5, product_variant_id: null, product_name: 'Ayron', variant_name: null, reason: 'dropped', quantity: '1.500', unit: 'l', amount: null },
  ],
  dishes_amount: '80000.00',
  unsold_amount: '140000.00',
});

interface Options {
  seesMoney?: boolean;
  post?: (body: Record<string, unknown>) => Response;
}

const routes = (permissions: string[] = ['stock.view', 'stock.manage', 'stock.adjust', 'costs.view'], { seesMoney = true, post = () => ok({ writeoff: writeoff() }) }: Options = {}) => {
  sent.length = 0;
  return {
    ...stockRoutes(permissions),
    'GET /api/v1/owner/stock/writeoffs': () => ok({ sees_money: seesMoney, writeoffs: [writeoff()], next_cursor: null }),
    'GET /api/v1/owner/stock/waste': () => ok(report(seesMoney)),
    'POST /api/v1/owner/stock/writeoffs': async (request: Request) => {
      const body = (await request.json()) as Record<string, unknown>;
      sent.push({ body, key: request.headers.get('Idempotency-Key') });
      return post(body);
    },
    'POST /api/v1/owner/stock/writeoffs/w-1/void': () => ok({ writeoff: writeoff({ voided_at: '2026-12-22T08:00:00Z' }) }),
  };
};

type User = ReturnType<typeof userEvent.setup>;

const fill = async (user: User) => {
  await user.click(await screen.findByRole('button', { name: 'Hisobdan chiqarish' }));
  await user.selectOptions(screen.getByRole('combobox', { name: 'Sabab' }), 'dropped');
  const ingredient = screen.getByRole('combobox', { name: '1-qator: masalliq' });
  await within(ingredient).findByRole('option', { name: "Go'sht" });
  await user.selectOptions(ingredient, '1');
  await user.type(screen.getByRole('textbox', { name: '1-qator: miqdor' }), '20,5');
};
const save = (user: User) => user.click(screen.getByRole('button', { name: 'Hisobdan chiqarishni saqlash' }));

const refusal = (status: number, message: string, data?: object) => json({ success: false, message, ...(data ? { data } : {}) }, status);

describe('Chiqit', () => {
  it('writes off with a reason, a key in the header and no sum', async () => {
    mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<WasteView />);
    await fill(user);
    await save(user);
    expect(await screen.findByText('Hisobdan chiqarish saqlandi.')).toBeInTheDocument();
    expect(sent[0]?.body).toEqual({ branch_id: 1, reason: 'dropped', note: null, lines: [{ ingredient_id: 1, quantity: '20.5', unit: 'kg' }] });
    expect(sent[0]?.key).toMatch(/^[0-9a-f]{8}-/);
  });

  it('needs a note for another reason', async () => {
    mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<WasteView />);
    await fill(user);
    await user.selectOptions(screen.getByRole('combobox', { name: 'Sabab' }), 'other');
    expect(screen.getByRole('button', { name: 'Hisobdan chiqarishni saqlash' })).toBeDisabled();
    await user.type(screen.getByRole('textbox', { name: 'Izoh (majburiy)' }), 'Sinov');
    expect(screen.getByRole('button', { name: 'Hisobdan chiqarishni saqlash' })).toBeEnabled();
  });

  it('asks before writing off more than the balance and confirms under the same key', async () => {
    mockFetch(
      routes(undefined, {
        post: (body) => (body.confirm ? ok({ writeoff: writeoff() }) : refusal(422, "Miqdor qoldiqdan ko'p.", { reason: 'large_writeoff', lines: [{ index: 0, name: "Go'sht" }] })),
      }),
    );
    const user = userEvent.setup();
    renderPage(<WasteView />);
    await fill(user);
    await save(user);
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent("Miqdor qoldiqdan ko'p.");
    expect(dialog).toHaveTextContent("Go'sht");
    await user.click(within(dialog).getByRole('button', { name: 'Ha, yozilsin' }));
    expect(await screen.findByText('Hisobdan chiqarish saqlandi.')).toBeInTheDocument();
    expect(sent).toHaveLength(2);
    expect(sent[1]?.body.confirm).toBe(true);
    expect(sent[1]?.key).toBe(sent[0]?.key);
  });

  it('keeps the key after an unknown outcome and says it had been saved', async () => {
    let calls = 0;
    mockFetch(routes(undefined, { post: () => (++calls === 1 ? refusal(500, 'Server Error') : ok({ replayed: true, writeoff: writeoff() })) }));
    const user = userEvent.setup();
    renderPage(<WasteView />);
    await fill(user);
    await save(user);
    expect(await screen.findByText(/Saqlash natijasi noma'lum/)).toBeInTheDocument();
    await save(user);
    expect(await screen.findByText('Bu yozuv avval saqlangan.')).toBeInTheDocument();
    expect(sent[1]?.key).toBe(sent[0]?.key);
  });

  it('takes a new key after a definite refusal', async () => {
    let calls = 0;
    mockFetch(routes(undefined, { post: () => (++calls === 1 ? refusal(409, 'Ombor band.', { reason: 'stock_busy' }) : ok({ writeoff: writeoff() })) }));
    const user = userEvent.setup();
    renderPage(<WasteView />);
    await fill(user);
    await save(user);
    expect(await screen.findByText('Ombor band.')).toBeInTheDocument();
    await save(user);
    await screen.findByText('Hisobdan chiqarish saqlandi.');
    expect(sent[1]?.key).not.toBe(sent[0]?.key);
  });

  it('shows the two sections apart, with the leftovers on their own, and the money the server sends', async () => {
    const { calls } = mockFetch(routes());
    renderPage(<WasteView />);
    expect(await screen.findByText('Pishgan taom bekor qilindi')).toBeInTheDocument();
    expect(screen.getByText(/Jami: 28\s500 so'm/)).toBeInTheDocument();
    expect(screen.getByText(/Jami: 80\s000 so'm/)).toBeInTheDocument();
    expect(screen.getByText(/Sotilmay qolgani jami: 140\s000 so'm/)).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: '1,5 l' })).toBeInTheDocument();
    const query = new URL(calls.find((call) => call.url.includes('/waste'))!.url).searchParams;
    expect(query.get('branch_id')).toBe('1');
    expect(query.get('from')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
    expect(query.get('to')).toMatch(/^\d{4}-\d{2}-\d{2}$/);
  });

  it('marks a sum that lacks unpriced quantities as partial, row and total', async () => {
    const full = report(true);
    mockFetch({
      ...routes(),
      'GET /api/v1/owner/stock/waste': () => ok({ ...full, ingredients: full.ingredients.map((row) => ({ ...row, amount_partial: true })), ingredients_amount_partial: true }),
    });
    renderPage(<WasteView />);
    await screen.findByText('Pishgan taom bekor qilindi');
    const notes = screen.getAllByText('qisman');
    expect(notes).toHaveLength(2);
    for (const note of notes) expect(note).toHaveAttribute('title', "Narxi yo'q qatorlar hisobga kirmagan");
    expect(screen.getByRole('cell', { name: /28\s500 so'm\s*qisman/ })).toBeInTheDocument();
    expect(screen.getByText(/Jami: 28\s500 so'm/)).toHaveTextContent('qisman');
    // The qozon section and the write-offs are whole here
    expect(screen.getByText(/Jami: 80\s000 so'm/)).not.toHaveTextContent('qisman');
    expect(screen.getByText(/Sotilmay qolgani jami: 140\s000 so'm/)).not.toHaveTextContent('qisman');
  });

  it('marks a partial dish row and each total of the qozon section on its own', async () => {
    const full = report(true);
    mockFetch({
      ...routes(),
      'GET /api/v1/owner/stock/waste': () =>
        ok({ ...full, dishes: full.dishes.map((row) => ({ ...row, amount_partial: row.reason === 'spoiled' })), dishes_amount_partial: true, unsold_amount_partial: false }),
    });
    renderPage(<WasteView />);
    await screen.findByText('Pishgan taom bekor qilindi');
    expect(screen.getAllByText('qisman')).toHaveLength(2);
    expect(screen.getByRole('cell', { name: /80\s000 so'm\s*qisman/ })).toBeInTheDocument();
    expect(screen.getByText(/Jami: 80\s000 so'm/)).toHaveTextContent('qisman');
    // The leftovers are whole; a row without any figure has nothing to call partial
    expect(screen.getByRole('cell', { name: /^140\s000 so'm$/ })).toBeInTheDocument();
    expect(screen.getByText(/Sotilmay qolgani jami: 140\s000 so'm/)).not.toHaveTextContent('qisman');
    expect(screen.getByText(/Jami: 28\s500 so'm/)).not.toHaveTextContent('qisman');
  });

  it('marks a partial total of the leftovers', async () => {
    mockFetch({ ...routes(), 'GET /api/v1/owner/stock/waste': () => ok({ ...report(true), dishes_amount_partial: false, unsold_amount_partial: true }) });
    renderPage(<WasteView />);
    await screen.findByText('Pishgan taom bekor qilindi');
    expect(screen.getAllByText('qisman')).toHaveLength(1);
    expect(screen.getByText(/Sotilmay qolgani jami: 140\s000 so'm/)).toHaveTextContent('qisman');
  });

  it("marks a write-off whose total lacks an unpriced line, and not a whole one", async () => {
    mockFetch({
      ...routes(),
      'GET /api/v1/owner/stock/writeoffs': () =>
        ok({
          sees_money: true,
          writeoffs: [writeoff({ total_amount_partial: true }), writeoff({ uuid: 'w-2', total_amount: '50000.00', total_amount_partial: false }), writeoff({ uuid: 'w-3', total_amount: null, total_amount_partial: false })],
          next_cursor: null,
        }),
    });
    renderPage(<WasteView />);
    expect(await screen.findByRole('cell', { name: /190\s000 so'm\s*qisman/ })).toBeInTheDocument();
    expect(screen.getByRole('cell', { name: /^50\s000 so'm$/ })).toBeInTheDocument();
    expect(screen.getAllByText('qisman')).toHaveLength(1);
    expect(screen.getByText('qisman')).toHaveAttribute('title', "Narxi yo'q qatorlar hisobga kirmagan");
  });

  it('shows no partial note without money, whatever the flags say', async () => {
    mockFetch({
      ...routes(undefined, { seesMoney: false }),
      'GET /api/v1/owner/stock/writeoffs': () => ok({ sees_money: false, writeoffs: [writeoff({ total_amount_partial: true })], next_cursor: null }),
      'GET /api/v1/owner/stock/waste': () => ok({ ...report(false), dishes_amount_partial: true, unsold_amount_partial: true, ingredients_amount_partial: true }),
    });
    renderPage(<WasteView />);
    await screen.findByText('Pishgan taom bekor qilindi');
    await screen.findByText('Vali');
    expect(screen.queryByText('qisman')).not.toBeInTheDocument();
  });

  it('has no money when the server says so, whatever the permissions', async () => {
    mockFetch(routes(undefined, { seesMoney: false }));
    renderPage(<WasteView />);
    await screen.findByText('Pishgan taom bekor qilindi');
    await screen.findByText('Vali');
    expect(screen.queryByRole('columnheader', { name: 'Summa' })).not.toBeInTheDocument();
    expect(screen.queryByText(/so'm/)).not.toBeInTheDocument();
  });

  it('voids only with stock.adjust', async () => {
    const { calls } = mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<WasteView />);
    await user.click(await screen.findByRole('button', { name: /yozuvini bekor qilish/ }));
    const dialog = screen.getByRole('alertdialog');
    await user.type(within(dialog).getByRole('textbox', { name: 'Bekor qilish sababi' }), 'Xato');
    await user.click(within(dialog).getByRole('button', { name: 'Bekor qilish' }));
    expect(await screen.findByText('Hisobdan chiqarish bekor qilindi.')).toBeInTheDocument();
    await waitFor(() => expect(calls.some((call) => call.url.endsWith('/writeoffs/w-1/void'))).toBe(true));
  });

  it('hides the void button without stock.adjust and the form without stock.manage', async () => {
    mockFetch(routes(['stock.view']));
    renderPage(<WasteView />);
    await screen.findByText('Vali');
    expect(screen.queryByRole('button', { name: /bekor qilish/ })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Hisobdan chiqarish' })).not.toBeInTheDocument();
  });
});
