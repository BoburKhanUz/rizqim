import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { setSession } from '@/lib/session/client';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { permissionsAnswer } from '../../menu/menuFixtures';
import { ProfitSection } from '../../reports/ProfitSection';
import { parsePrice, isNegative } from './format';
import { MarginView } from './MarginView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ replace: vi.fn(), refresh: vi.fn() }) }));

beforeEach(() => setSession({ accessToken: 'token', expiresAt: Date.now() + 600_000, user: { id: 7, name: 'Aziz', role: 'owner' } }));
afterEach(() => setSession(null));

const ok = (data: unknown) => json({ success: true, data });

const dish = (variantId: number, name: string, over: object = {}) => ({
  product_id: variantId + 100, product_name: name, category_id: 1, category_name: 'Issiq', variant_id: variantId, variant_name: null,
  price: '40000.00', status: 'ok', unit_cost: '12000.00', food_cost_percent: '30.0', margin: '28000.00', margin_percent: '70.0',
  loss_making: false, missing: [], recipe_target: 'variant', recipe_target_id: variantId, shared_recipe_warning: false, ...over,
});

const empty = { unit_cost: null, food_cost_percent: null, margin: null, margin_percent: null };

const menu = {
  rows: [
    dish(1, 'Osh', { recipe_target: 'product', recipe_target_id: 101 }),
    dish(2, 'Shashlik', { unit_cost: '45000.00', food_cost_percent: '112.5', margin: '-5000.00', loss_making: true }),
    dish(3, 'Choy', { ...empty, status: 'no_recipe', recipe_target: null, recipe_target_id: null, category_id: 2, category_name: 'Ichimlik' }),
  ],
  modifiers: [],
  summary: { dishes: 3, with_recipe: 2, no_recipe: 1, price_missing: 0, loss_making: 1, avg_food_cost_percent: '71.3' },
  missing_ingredients: [],
};

const sums = { revenue: '400000.00', costed_revenue: '400000.00', uncosted_revenue: '0.00', cost: '120000.00', profit: '280000.00', food_cost_percent: '30.0', coverage_percent: '100.0' };
const profit = {
  rows: [{ ...sums, key: 'v:1', date: null, name: 'Osh', variant_name: null, quantity: '10' }],
  totals: { ...sums, revenue: '500000.00', uncosted_revenue: '100000.00', coverage_percent: '80.0', uncosted: { no_recipe: '100000.00', price_missing: '0.00', pending: '0.00' }, discount: '15000.00', costed_discount: '12000.00', profit_after_discount: '268000.00' },
  has_recipes: true,
  limits: ['Kanal komissiyasi ayirilmagan'],
};

const routes = (permissions: string[] = ['costs.view']) => ({
  'GET /api/v1/me/permissions': () => permissionsAnswer(permissions),
  'GET /api/v1/owner/costing/menu': () => ok(menu),
  'GET /api/v1/owner/costing/ingredients': () => ok({ ingredients: [{ id: 9, name: "Go'sht", base_unit: 'kg', kind: 'raw', price: '95000.0000' }] }),
  'POST /api/v1/owner/costing/menu/what-if': () =>
    ok({ rows: [{ variant_id: 1, unit_cost_if: '13500.00', food_cost_percent_if: '33.8', margin_if: '26500.00', delta: '1500.00' }], modifiers: [], summary: { affected: 1 } }),
  'GET /api/v1/owner/analytics': () => ok({ period: { from: '2026-12-22', to: '2026-12-22', timezone: 'Asia/Tashkent' } }),
  'GET /api/v1/owner/reports/profit': () => ok(profit),
});

const rowOf = (text: string) => screen.getByRole('link', { name: text }).closest('tr') as HTMLElement;

describe('MarginView', () => {
  it('shows the server figures, marks the loss and filters the dishes without a recipe', async () => {
    mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<MarginView />);

    await screen.findByRole('link', { name: 'Shashlik' });
    expect(rowOf('Shashlik')).toHaveAttribute('data-loss');
    expect(rowOf('Osh')).not.toHaveAttribute('data-loss');
    expect(within(rowOf('Choy')).getByText('Retseptsiz')).toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Osh' })).toHaveAttribute('href', '/costing/recipes/product/101');

    await user.selectOptions(screen.getByLabelText('Holat bo\'yicha'), 'noRecipe');
    expect(screen.queryByRole('link', { name: 'Osh' })).not.toBeInTheDocument();
    expect(screen.getByRole('link', { name: 'Choy' })).toBeInTheDocument();
  });

  it('says which variants are costed through the dish recipe and its batch units', async () => {
    const lavash = (variantId: number, name: string) => ({ ...dish(variantId, 'Lavash', { recipe_target: 'product', recipe_target_id: 300 }), product_id: 300, variant_name: name });
    mockFetch({ ...routes(), 'GET /api/v1/owner/costing/menu': () => ok({ ...menu, rows: [...menu.rows, lavash(7, 'Kichik'), lavash(8, 'Katta')] }) });
    renderPage(<MarginView />);

    await screen.findByRole('link', { name: 'Shashlik' });
    // Two variants of one dish share the dish's recipe: each costs its share of a batch unit
    expect(screen.getAllByText(/partiya birligi × variant sarfi/)).toHaveLength(2);
    // One variant with the dish's recipe (Osh), or a recipe of its own (Shashlik): nothing to say
    expect(within(rowOf('Osh')).queryByText(/partiya birligi/)).not.toBeInTheDocument();
  });

  it('sends the new prices as strings and shows the "if" columns', async () => {
    const { calls } = mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<MarginView />);

    await screen.findByRole('option', { name: "Go'sht" });
    await user.selectOptions(screen.getByLabelText('Masalliq'), '9');
    await user.type(screen.getByLabelText('Yangi narx'), '110 000');
    await user.click(screen.getByRole('button', { name: 'Hisoblash' }));

    await screen.findByText('Agar tannarx');
    const call = calls.find((request) => request.method === 'POST');
    expect(await call?.json()).toEqual({ prices: [{ ingredient_id: 9, price: '110000' }] });
    expect(rowOf('Osh').textContent).toContain('+1');

    // Changing a price drops the answer that no longer matches it
    await user.type(screen.getByLabelText('Yangi narx'), '0');
    await waitFor(() => expect(screen.queryByText('Agar tannarx')).not.toBeInTheDocument());
  });

  it('asks nothing without costs.view', async () => {
    const { calls } = mockFetch(routes(['reports.view']));
    renderPage(<MarginView />);
    await screen.findByText("Ruxsat yo'q");
    expect(calls.map((call) => new URL(call.url).pathname)).toEqual(['/api/v1/me/permissions']);
  });
});

describe('ProfitSection', () => {
  it('shows the coverage and asks for the chosen basis and grouping', async () => {
    const { calls } = mockFetch(routes());
    const user = userEvent.setup();
    renderPage(<ProfitSection />);

    expect(await screen.findByTestId('coverage')).toHaveTextContent('80,0%');
    expect(screen.getByText('Kanal komissiyasi ayirilmagan')).toBeInTheDocument();
    // the total bill discount, and apart from it the part that belongs to the costed lines (next to the profit)
    expect(screen.getByText("Chek chegirmasi (jami): 15 000 so'm")).toBeInTheDocument();
    expect(screen.getByText(/to'g'ri kelgani: 12 000 so'm. Chegirmadan keyingi foyda: 268 000 so'm/)).toBeInTheDocument();
    const last = () => Object.fromEntries(new URL(calls.filter((call) => call.url.includes('reports/profit')).at(-1)!.url).searchParams);
    expect(last()).toEqual({ from: '2026-12-01', to: '2026-12-22', group_by: 'dish', basis: 'recorded' });

    await user.click(screen.getByRole('button', { name: 'Bugungi narxlarda (taxminiy)' }));
    await user.selectOptions(screen.getByLabelText('Guruhlash'), 'category');
    await waitFor(() => expect(last()).toMatchObject({ basis: 'current', group_by: 'category' }));
    expect(screen.getByText(/TAXMINIY/)).toBeInTheDocument();
  });

  // Review L (LH 4)
  it('says what the till gave back, and which of it belongs to an earlier sale', async () => {
    const refunds = { count: 2, amount: '60000.00', earlier: { count: 1, amount: '50000.00', items: [{ number: 'POSAB12CD-1', sale_date: '2026-11-30', amount: '50000.00', method: 'cash' }] } };
    mockFetch({ ...routes(), 'GET /api/v1/owner/reports/profit': () => ok({ ...profit, refunds }) });
    renderPage(<ProfitSection />);
    expect(await screen.findByText("Davrda kassadan qaytarilgan pul: 2 ta, 60 000 so'm (foydadan ayirilmagan)")).toBeInTheDocument();
    expect(screen.getByText("Shundan oldingi sotuvlar uchun: 1 ta, 50 000 so'm")).toBeInTheDocument();
    expect(screen.getByText(/^#POSAB12CD-1 \(30-noy( 2026)?\): 50 000 so'm$/)).toBeInTheDocument();
  });

  it('is closed without costs.view', async () => {
    mockFetch(routes(['reports.view']));
    renderPage(<ProfitSection />);
    await screen.findByText("Ruxsat yo'q");
  });
});

describe('format', () => {
  it('reads a typed price and a sign without doing arithmetic', () => {
    expect(parsePrice('110 000,5')).toBe('110000.5');
    expect(parsePrice('-1')).toBeNull();
    expect(parsePrice('1.23456')).toBeNull();
    expect(isNegative('-0.00')).toBe(false);
    expect(isNegative('-5.00')).toBe(true);
  });
});
