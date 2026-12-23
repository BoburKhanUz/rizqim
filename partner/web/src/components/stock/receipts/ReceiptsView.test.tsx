import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { sectionOf, visibleNav } from '@/lib/permissions';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { remainingTiyin } from './amounts';
import { ReceiptsView } from './ReceiptsView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn(), replace: vi.fn() }), usePathname: () => '/stock/receipts' }));

const sent: Array<Record<string, unknown>> = [];
// The Idempotency-Key header of each stock-in
const keys: Array<string | null> = [];
afterEach(() => {
  sent.length = 0;
  keys.length = 0;
  vi.unstubAllGlobals();
});

const ok = (data: unknown, meta?: object) => json({ success: true, data, ...(meta ? { meta } : {}) });
const me = (...permissions: string[]) => () => ok({ role: 'owner', permissions, branch_scoped: false, branch_id: null });
const OWNER = ['stock.view', 'stock.manage', 'costs.view', 'costs.manage'];

const expense = { uuid: 'exp-1', category: 'meat', note: 'Ali bozorga', created_at: '2026-12-22T05:00:00Z', user_name: 'Ali', amount: '850000.00', received_amount: '100000.00', remaining_amount: '750000.00', received: true, receipts: 1, suggested_ingredient_id: 1 };
const receipt = { uuid: 'r-1', branch_id: 3, received_at: '2026-12-22T06:00:00Z', created_by_name: 'Vali', note: null, total_amount: '950000.00', cash_movement_uuid: null, voided_at: null, lines: [{ ingredient_id: 1, name: "Go'sht", quantity: '10.000000', base_unit: 'kg', amount: '950000.00' }] };

// seesMoney is the server's answer. The money fields stay in the fixtures either way, so a test sees what the page hides
const routes = (permissions: string[] = OWNER, post: (body: Record<string, unknown>) => Response = () => ok({}), seesMoney = permissions.includes('costs.view')) => ({
  'GET /api/v1/me/permissions': me(...permissions),
  'GET /api/v1/owner/branches': () => ok([{ id: 3, name: 'Chilonzor' }]),
  'GET /api/v1/owner/stock/balances': () => ok({ balances: [{ ingredient_id: 1, name: "Go'sht", base_unit: 'kg', archived: false, quantity: '2.000000', last_in_at: null }] }, { low_count: 0 }),
  'GET /api/v1/owner/stock/receipts': () => ok({ sees_money: seesMoney, receipts: [receipt] }),
  'GET /api/v1/owner/stock/purchases': () => ok({ sees_money: seesMoney, purchases: [expense] }),
  'POST /api/v1/owner/stock/receipts': async (request: Request) => {
    const body = (await request.json()) as Record<string, unknown>;
    sent.push(body);
    keys.push(request.headers.get('Idempotency-Key'));
    return post(body);
  },
});

const openForm = async (user: ReturnType<typeof userEvent.setup>, button = 'Yangi kirim') => {
  await user.click(await screen.findByRole('button', { name: button }));
  const select = await screen.findByRole('combobox', { name: '1-qator: masalliq' });
  await within(select).findByRole('option', { name: "Go'sht" });
  return select;
};

describe('Ombor navigation', () => {
  it('shows the section with a stock permission and owns its pages', () => {
    // A3: a cost permission opens the section for "Retseptsiz taomlar" only
    expect(visibleNav(['costs.manage']).find((item) => item.key === 'stock')?.children?.map((child) => child.href)).toEqual(['/stock/no-recipe']);
    expect(visibleNav(['stock.view']).some((item) => item.key === 'stock')).toBe(true);
    expect(sectionOf('/stock/receipts')?.key).toBe('stock');
  });

  it('counts the expense in whole tiyin, below zero when the lines are more', () => {
    expect(remainingTiyin('0.30', ['0.1', '0.2'])).toBe(0);
    expect(remainingTiyin('60.00', ['70', null])).toBe(-1000);
  });
});

describe('Kirim', () => {
  it('counts the expense down while the lines are typed and sends it with the stock-in', async () => {
    mockFetch(routes());
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Kirim qilish' }));
    expect(screen.getByTestId('remaining')).toHaveTextContent(/750\s000/);
    // The category hint chooses the meat
    await waitFor(() => expect(screen.getByRole('combobox', { name: '1-qator: masalliq' })).toHaveValue('1'));
    await user.type(screen.getByRole('textbox', { name: '1-qator: miqdor' }), '5,5');
    await user.type(screen.getByRole('textbox', { name: "1-qator: to'langan summa" }), '500 000');
    expect(screen.getByTestId('remaining')).toHaveTextContent(/250\s000/);
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Kirim saqlandi.')).toBeInTheDocument();
    expect(sent[0]).toMatchObject({ branch_id: 3, cash_movement_uuid: 'exp-1', lines: [{ ingredient_id: 1, quantity: '5.5', unit: 'kg', amount: '500000' }] });
    expect(keys[0]).toMatch(/^[0-9a-f]{8}-/);
    expect(sent[0]).not.toHaveProperty('idempotency_key');
  });

  it('asks about a price jump and confirms it under the same key', async () => {
    mockFetch(
      routes(OWNER, (body) =>
        body.confirm
          ? ok({})
          : json(
              {
                success: false,
                message: "Go'sht narxi 3 baravardan ko'p o'zgardi.",
                data: { reason: 'price_jump', lines: [{ index: 0, ingredient_id: 1, name: "Go'sht", current_price: '95000.0000', new_price: '900000.0000' }] },
              },
              422,
            ),
      ),
    );
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    await user.selectOptions(await openForm(user), '1');
    await user.type(screen.getByRole('textbox', { name: '1-qator: miqdor' }), '1');
    await user.type(screen.getByRole('textbox', { name: "1-qator: to'langan summa" }), '900000');
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent("3 baravardan ko'p");
    expect(dialog).toHaveTextContent("1-qator: Go'sht");
    expect(dialog).toHaveTextContent(/Hozirgi narx[^:]*: 95\s000/);
    expect(dialog).toHaveTextContent(/Yangi narx[^:]*: 900\s000/);
    await user.click(within(dialog).getByRole('button', { name: "Ha, to'g'ri" }));
    expect(await screen.findByText('Kirim saqlandi.')).toBeInTheDocument();
    expect(sent).toHaveLength(2);
    expect(sent[1]?.confirm).toBe(true);
    expect(keys[1]).toBe(keys[0]);
  });

  it('names the jumped line without prices to a person who is sent none', async () => {
    mockFetch(
      routes(['stock.manage'], () =>
        json({ success: false, message: 'Narx keskin farq qilyapti.', data: { reason: 'price_jump', lines: [{ index: 0, ingredient_id: 1, name: "Go'sht" }] } }, 422),
      ),
    );
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    await user.selectOptions(await openForm(user), '1');
    await user.type(screen.getByRole('textbox', { name: '1-qator: miqdor' }), '1');
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    const dialog = await screen.findByRole('alertdialog');
    expect(dialog).toHaveTextContent("1-qator: Go'sht");
    expect(dialog).not.toHaveTextContent(/Hozirgi narx|Yangi narx/);
  });

  it('retries under the same key and makes a new one for the next stock-in', async () => {
    let attempts = 0;
    mockFetch(routes(OWNER, () => (++attempts === 1 ? json({ success: false, message: 'Ombor band, qayta urinib ko\'ring.' }, 503) : ok({}))));
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    const fill = async () => {
      await user.selectOptions(await openForm(user), '1');
      await user.type(screen.getByRole('textbox', { name: '1-qator: miqdor' }), '1');
    };
    await fill();
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText(/Saqlash natijasi noma'lum/)).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Kirim saqlandi.')).toBeInTheDocument();
    await fill();
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    await waitFor(() => expect(sent).toHaveLength(3));
    expect(keys[1]).toBe(keys[0]);
    expect(keys[2]).not.toBe(keys[0]);
  });

  it('voids a receipt with a reason', async () => {
    const voided: unknown[] = [];
    mockFetch({
      ...routes(),
      'POST /api/v1/owner/stock/receipts/r-1/void': async (request: Request) => {
        voided.push(await request.json());
        return ok({});
      },
    });
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: /kirimini bekor qilish/ }));
    const dialog = screen.getByRole('alertdialog');
    const confirm = () => within(dialog).getByRole('button', { name: 'Bekor qilish' });
    await user.click(confirm());
    expect(within(dialog).getByText(/Sababini yozing/)).toBeInTheDocument();
    await user.type(within(dialog).getByRole('textbox', { name: 'Sababi' }), ' x ');
    await user.click(confirm());
    expect(within(dialog).getByText('Sababini yozing (kamida 2 ta belgi)')).toBeInTheDocument();
    expect(voided).toEqual([]);
    await user.clear(within(dialog).getByRole('textbox', { name: 'Sababi' }));
    await user.type(within(dialog).getByRole('textbox', { name: 'Sababi' }), 'Xato miqdor');
    await user.click(confirm());
    expect(await screen.findByText('Kirim bekor qilindi.')).toBeInTheDocument();
    expect(voided).toEqual([{ reason: 'Xato miqdor' }]);
  });

  it('gives a cook with stock.manage the form with the sum paid, and no money figures', async () => {
    const { calls } = mockFetch(routes(['stock.manage']));
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    await openForm(user);
    expect(screen.getByRole('textbox', { name: "1-qator: to'langan summa" })).toBeInTheDocument();
    expect(await screen.findByText('Vali')).toBeInTheDocument();
    expect(screen.queryByText(/950\s000/)).not.toBeInTheDocument();
    expect(screen.queryByText(/850\s000/)).not.toBeInTheDocument();
    expect(calls.some((call) => call.url.includes('/costing/'))).toBe(false);
  });

  it('shows money by the server sees_money, not by the panel permissions', async () => {
    mockFetch(routes(OWNER, undefined, false));
    renderPage(<ReceiptsView />);
    expect(await screen.findByText('Vali')).toBeInTheDocument();
    await screen.findByRole('button', { name: 'Kirim qilish' });
    expect(screen.queryByText(/950\s000|850\s000|100\s000/)).not.toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Jami' })).not.toBeInTheDocument();
    expect(screen.queryByRole('columnheader', { name: 'Sarflangan' })).not.toBeInTheDocument();
  });

  it('shows the money columns when the server says so', async () => {
    mockFetch(routes(['stock.manage'], undefined, true));
    renderPage(<ReceiptsView />);
    expect(await screen.findByRole('columnheader', { name: 'Jami' })).toBeInTheDocument();
    expect(await screen.findByRole('columnheader', { name: 'Sarflangan' })).toBeInTheDocument();
  });

  it('says a replayed stock-in had been saved before', async () => {
    mockFetch(routes(OWNER, () => ok({ replayed: true })));
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    await user.selectOptions(await openForm(user), '1');
    await user.type(screen.getByRole('textbox', { name: '1-qator: miqdor' }), '1');
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Bu kirim avval saqlangan.')).toBeInTheDocument();
    expect(screen.queryByText('Kirim saqlandi.')).not.toBeInTheDocument();
  });

  // Fills one line; `save(n)` presses Saqlash and waits for the n-th request to be answered
  const startStockIn = async () => {
    renderPage(<ReceiptsView />);
    const user = userEvent.setup();
    await user.selectOptions(await openForm(user), '1');
    const quantity = screen.getByRole('textbox', { name: '1-qator: miqdor' });
    await user.type(quantity, '1');
    const save = async (count: number) => {
      await user.click(screen.getByRole('button', { name: 'Saqlash' }));
      await waitFor(() => expect(sent).toHaveLength(count));
      await waitFor(() => expect(screen.getByRole('button', { name: 'Saqlash' })).toBeEnabled());
    };
    const edit = async (value: string) => {
      await user.clear(quantity);
      await user.type(quantity, value);
    };
    return { user, save, edit };
  };
  const unknownText = "Saqlash natijasi noma'lum — kirimlar ro'yxatini tekshiring";
  const refused = () => json({ success: false, message: 'Xato.', errors: { 'lines.0.quantity': ['Miqdor noto\'g\'ri.'] } }, 422);

  it.each([
    ['a server error', () => json({ success: false, message: 'Server xatosi.' }, 500)],
    [
      'a lost connection',
      (): Response => {
        throw new TypeError('Failed to fetch');
      },
    ],
  ])('keeps the key after %s, warns and reloads the list', async (_name, fail) => {
    let attempts = 0;
    const { calls } = mockFetch(routes(OWNER, () => (++attempts < 3 ? fail() : ok({ replayed: true }))));
    const { user, save, edit } = await startStockIn();
    const listReads = () => calls.filter((call) => call.method === 'GET' && call.url.includes('/stock/receipts')).length;
    const before = listReads();
    expect(screen.queryByText(unknownText)).not.toBeInTheDocument();
    await save(1);
    expect(screen.getByText(unknownText)).toBeInTheDocument();
    await waitFor(() => expect(listReads()).toBeGreaterThan(before));
    await edit('2');
    await save(2);
    expect(keys[1]).toBe(keys[0]);
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Bu kirim avval saqlangan.')).toBeInTheDocument();
    expect(keys[2]).toBe(keys[0]);
  });

  it('takes a new key after a definite refusal, without the warning', async () => {
    mockFetch(routes(OWNER, refused));
    const { save, edit } = await startStockIn();
    await save(1);
    await edit('2');
    await save(2);
    expect(keys[1]).not.toBe(keys[0]);
    expect(screen.queryByText(unknownText)).not.toBeInTheDocument();
  });

  it('keeps the key of an unanswered save through a later refusal', async () => {
    let attempts = 0;
    mockFetch(routes(OWNER, () => (++attempts === 1 ? json({ success: false, message: 'Server xatosi.' }, 502) : refused())));
    const { save } = await startStockIn();
    await save(1);
    await save(2);
    await save(3);
    expect(new Set(keys).size).toBe(1);
  });

  it('keeps the confirmed key when the confirmation of a price jump is not answered', async () => {
    mockFetch(
      routes(OWNER, (body) =>
        body.confirm ? json({ success: false, message: 'Server xatosi.' }, 500) : json({ success: false, message: 'Narx keskin farq qilyapti.', data: { reason: 'price_jump', lines: [] } }, 422),
      ),
    );
    const { user, save } = await startStockIn();
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    await user.click(within(await screen.findByRole('alertdialog')).getByRole('button', { name: "Ha, to'g'ri" }));
    expect(await screen.findByText(unknownText)).toBeInTheDocument();
    await waitFor(() => expect(screen.getByRole('button', { name: 'Saqlash' })).toBeEnabled());
    await save(3);
    expect(new Set(keys).size).toBe(1);
  });

  it('is read only with stock.view', async () => {
    const { calls } = mockFetch(routes(['stock.view']));
    renderPage(<ReceiptsView />);
    expect(await screen.findByText('Vali')).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: 'Yangi kirim' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: /kirimini bekor qilish/ })).not.toBeInTheDocument();
    expect(calls.some((call) => call.url.includes('/purchases'))).toBe(false);
  });
});
