import { screen, waitFor, within } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { sectionOf, visibleNav } from '@/lib/permissions';
import { json, mockFetch, renderPage } from '@/test/helpers';
import { IngredientsView } from '../ingredients/IngredientsView';
import { PricesView } from '../ingredients/PricesView';
import { RecipeEditorView } from './RecipeEditorView';
import { RecipePickerView } from './RecipePickerView';

vi.mock('next/navigation', () => ({ useRouter: () => ({ refresh: vi.fn(), push: vi.fn(), replace: vi.fn() }), usePathname: () => '/costing/recipes' }));

afterEach(() => {
  sent.length = 0;
  vi.unstubAllGlobals();
});

const ok = (data: unknown) => json({ success: true, data });
// Records the body of each write as the server would read it
const sent: unknown[] = [];
const take = (data: unknown) => async (request: Request) => {
  sent.push(await request.json());
  return ok(data);
};
const me = (...permissions: string[]) => () => ok({ role: 'owner', permissions, branch_scoped: false, branch_id: null });
const MANAGE = ['costs.view', 'costs.manage'];

const meat = { id: 1, uuid: 'a', name: "Go'sht", base_unit: 'kg', kind: 'raw', supplier_note: null, archived: false, price: '95000.0000', price_since: '2026-12-20T09:00:00Z', price_missing: false, has_recipe: false, used_in: 1, locked: true };
const onion = { ...meat, id: 2, uuid: 'b', name: 'Piyoz', price: null, price_since: null, price_missing: true, used_in: 0, locked: false };

const line = { ingredient_id: 1, name: "Go'sht", base_unit: 'kg', kind: 'raw', archived: false, quantity: '150.000', unit: 'g', loss_percent: '0.00', gross_quantity: '150.000', unit_price: '95000.0000', cost: '14250.00', price_missing: false };
const show = (over: Record<string, unknown> = {}) => ({
  target: 'product',
  target_id: 5,
  name: 'Osh',
  yield_unit: 'piece',
  recipe: { id: 9, version_no: 2, valid_from: '2026-12-20T09:00:00Z', valid_to: null, yield_quantity: '1.000', yield_unit: 'piece', source: 'manual', note: null, unit_cost: '14250.0000', status: 'ok', lines: [line] },
  inherited: null,
  versions: [{ version_no: 2, valid_from: '2026-12-20T09:00:00Z', valid_to: null, source: 'manual', note: null, author: 'Ali', unit_cost_then: '14000.0000', status_then: 'ok' }],
  ...over,
});

const variant = (id: number, price: string) => ({ id, name: null, price, unit: 'piece', is_active: true, has_recipe: false });
const dish = (id: number, name: string, variants: ReturnType<typeof variant>[]) => ({ target: 'product', id, name, category_id: null, category_name: null, group_name: null, price: null, unit: 'piece', is_active: true, has_recipe: false, variants });
const osh = dish(5, 'Osh', [variant(50, '40000.00')]);
const lagman = dish(6, "Lag'mon", [variant(60, '30000.00')]);
const targets = (request: Request) => ok({ targets: new URL(request.url).searchParams.get('type') === 'product' ? [osh, lagman] : [] });

const editorRoutes = (permissions: string[] = MANAGE) => ({
  'GET /api/v1/me/permissions': me(...permissions),
  'GET /api/v1/owner/costing/recipes/product/5': () => ok(show()),
  'GET /api/v1/owner/costing/ingredients': () => ok({ ingredients: [meat, onion] }),
  'GET /api/v1/owner/costing/targets': targets,
});

describe('Tannarx navigation', () => {
  it('shows the section only with a costs permission and owns its pages', () => {
    expect(visibleNav(['reports.view']).some((item) => item.key === 'costing')).toBe(false);
    expect(visibleNav(['costs.view']).some((item) => item.key === 'costing')).toBe(true);
    expect(sectionOf('/costing/recipes/product/5')?.key).toBe('costing');
  });
});

describe('Ingredients', () => {
  it('refuses a person without costs permissions and asks nothing', async () => {
    const { calls } = mockFetch({ 'GET /api/v1/me/permissions': me('menu.view') });
    renderPage(<IngredientsView />);
    expect(await screen.findByText("Tannarxni ko'rishga ruxsatingiz yo'q.")).toBeInTheDocument();
    expect(calls.filter((call) => call.url.includes('/costing/'))).toEqual([]);
  });

  it('is read only with costs.view', async () => {
    mockFetch({ 'GET /api/v1/me/permissions': me('costs.view'), 'GET /api/v1/owner/costing/ingredients': () => ok({ ingredients: [meat] }) });
    renderPage(<IngredientsView />);
    expect(await screen.findByText("Go'sht")).toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Masalliq qo'shish" })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "Go'sht ni tahrirlash" })).not.toBeInTheDocument();
  });

  it('saves only the typed market prices, tidied', async () => {
    mockFetch({
      'GET /api/v1/me/permissions': me(...MANAGE),
      'GET /api/v1/owner/costing/ingredients': () => ok({ ingredients: [meat, onion] }),
      'POST /api/v1/owner/costing/ingredients/prices': take({ changed: [2], unchanged: [] }),
    });
    renderPage(<PricesView />);
    const user = userEvent.setup();
    await user.type(await screen.findByRole('textbox', { name: 'Piyoz: yangi narx' }), '4 500,5');
    await user.click(screen.getByRole('button', { name: 'Saqlash (1)' }));
    expect(await screen.findByText("1 ta narx yangilandi, 0 tasi o'zgarmagan.")).toBeInTheDocument();
    expect(sent).toEqual([{ prices: [{ ingredient_id: 2, price: '4500.5' }] }]);
  });
});

describe('Recipe editor', () => {
  it('shows the server figures and saves against the version it edited', async () => {
    mockFetch({ ...editorRoutes(), 'PUT /api/v1/owner/costing/recipes/product/5': take(null) });
    renderPage(<RecipeEditorView target="product" id="5" />);
    const user = userEvent.setup();
    const quantity = await screen.findByRole('textbox', { name: '1-qator: Miqdor' });
    expect(quantity).toHaveValue('150');
    expect(screen.getAllByText("14 250 so'm").length).toBeGreaterThan(0);
    await user.clear(quantity);
    await user.type(quantity, '200');
    // A changed line has no figure until it is saved
    expect(screen.getByText('Saqlangach')).toBeInTheDocument();
    await user.click(screen.getByRole('button', { name: 'Saqlash' }));
    expect(await screen.findByText('Retsept saqlandi.')).toBeInTheDocument();
    expect(sent[0]).toEqual({ expected_version: 2, yield_quantity: '1', note: null, lines: [{ ingredient_id: 1, quantity: '200', unit: 'g', loss_percent: '0' }] });
  });

  it('labels the yield as batch units and warns when the dish is sold by the batch', async () => {
    mockFetch(editorRoutes());
    const { unmount } = renderPage(<RecipeEditorView target="product" id="5" />);
    expect(await screen.findByRole('textbox', { name: 'Chiqishi (dona)' })).toBeInTheDocument();
    expect(screen.queryByText(/qozondan necha porsiya chiqishini yozing/)).not.toBeInTheDocument();
    unmount();

    mockFetch({ ...editorRoutes(), 'GET /api/v1/owner/costing/recipes/product/5': () => ok(show({ yield_in_batch_units: true })) });
    renderPage(<RecipeEditorView target="product" id="5" />);
    expect(await screen.findByRole('textbox', { name: 'Chiqishi (qozon porsiyasi)' })).toBeInTheDocument();
    expect(screen.getByText(/qozondan necha porsiya chiqishini yozing/)).toBeInTheDocument();
    expect(screen.getByText('1 qozon porsiyasi tannarxi:')).toBeInTheDocument();
  });

  it('offers a reload after a version conflict', async () => {
    mockFetch({ ...editorRoutes(), 'PUT /api/v1/owner/costing/recipes/product/5': () => json({ message: "Retsept boshqa joyda o'zgartirilgan", data: { reason: 'version_conflict', version: 3 } }, 409) });
    renderPage(<RecipeEditorView target="product" id="5" />);
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: 'Saqlash' }));
    await user.click(await screen.findByRole('button', { name: 'Yangilash' }));
    await waitFor(() => expect(screen.queryByRole('button', { name: 'Yangilash' })).not.toBeInTheDocument());
  });

  it('copies from a similar dish, replacing the recipe it has', async () => {
    mockFetch({ ...editorRoutes(), 'POST /api/v1/owner/costing/recipes/copy': take({ copied: [{ target: 'product', id: 5, version_no: 3 }], skipped: [] }) });
    renderPage(<RecipeEditorView target="product" id="5" />);
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: "O'xshashidan nusxa" }));
    const dialog = screen.getByRole('dialog');
    await user.selectOptions(await within(dialog).findByRole('combobox'), 'product:6');
    await user.click(within(dialog).getByRole('button', { name: 'Nusxa olish' }));
    expect(await screen.findByText('Retsept nusxalandi.')).toBeInTheDocument();
    expect(sent[0]).toEqual({ from: { target: 'product', id: 6 }, to: [{ target: 'product', id: 5 }], replace: true });
  });

  it('shows why a copy onto an unknown target was refused', async () => {
    mockFetch({
      ...editorRoutes(),
      'POST /api/v1/owner/costing/recipes/copy': () => json({ success: false, message: "Taom topilmadi.", errors: { 'to.0.id': ["Taom topilmadi."] } }, 422),
    });
    renderPage(<RecipeEditorView target="product" id="5" />);
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: "O'xshashidan nusxa" }));
    const dialog = screen.getByRole('dialog');
    await user.selectOptions(await within(dialog).findByRole('combobox'), 'product:6');
    await user.click(within(dialog).getByRole('button', { name: 'Nusxa olish' }));
    expect(await within(dialog).findByRole('alert')).toHaveTextContent('Taom topilmadi.');
    expect(screen.queryByText('Retsept nusxalandi.')).not.toBeInTheDocument();
  });

  it('previews the osh norms and creates the recipe after confirmation', async () => {
    const preview = { product_id: 5, product_name: 'Osh', in_calculator: true, persons_per_kg: '10', yield_quantity: null, yield_unit: 'kg', yield_missing: true, portion_grams: null, current_version: 2, lines: [{ name: 'Guruch', ingredient_id: null, exists: false, quantity: '1.000', unit: 'kg', base_unit: 'kg', unit_conflict: false }] };
    mockFetch({
      ...editorRoutes(),
      'POST /api/v1/owner/costing/recipes/import-osh/preview': () => ok(preview),
      'POST /api/v1/owner/costing/recipes/import-osh': take(null),
    });
    renderPage(<RecipeEditorView target="product" id="5" />);
    const user = userEvent.setup();
    await user.click(await screen.findByRole('button', { name: "Osh me'yorlaridan nusxa" }));
    const dialog = screen.getByRole('dialog');
    const save = within(dialog).getByRole('button', { name: 'Retsept yaratish' });
    expect(save).toBeDisabled();
    await user.type(await within(dialog).findByRole('textbox'), '3,5');
    await user.click(save);
    expect(await screen.findByText("Retsept osh me'yorlaridan yaratildi.")).toBeInTheDocument();
    expect(sent[0]).toEqual({ product_id: 5, yield_quantity: '3.5', expected_version: 2 });
  });

  it('cannot be changed with costs.view', async () => {
    mockFetch(editorRoutes(['costs.view']));
    renderPage(<RecipeEditorView target="product" id="5" />);
    expect(await screen.findByRole('textbox', { name: '1-qator: Miqdor' })).toBeDisabled();
    expect(screen.queryByRole('button', { name: 'Saqlash' })).not.toBeInTheDocument();
    expect(screen.queryByRole('button', { name: "O'xshashidan nusxa" })).not.toBeInTheDocument();
  });
});

describe('Recipe picker', () => {
  it('loads for a manager with costs.view alone, asking nothing of the menu', async () => {
    const row = (target: string, id: number, name: string, group_name: string | null = null) => ({ ...dish(id, name, []), target, group_name });
    const answers: Record<string, unknown[]> = {
      product: [dish(5, 'Osh', [variant(50, '40000.00'), variant(51, '50000.00')])],
      modifier: [row('modifier', 3, 'Qatiq', "Qo'shimcha")],
      ingredient: [row('ingredient', 4, 'Zirvak')],
    };
    const { calls } = mockFetch({
      'GET /api/v1/me/permissions': () => ok({ role: 'manager', permissions: ['costs.view'], branch_scoped: true, branch_id: 1 }),
      'GET /api/v1/owner/costing/targets': (request) => ok({ targets: answers[new URL(request.url).searchParams.get('type')!] }),
    });
    renderPage(<RecipePickerView />);
    expect(await screen.findByRole('link', { name: 'Osh' })).toHaveAttribute('href', '/costing/recipes/product/5');
    expect(screen.getByRole('link', { name: 'Osh (50)' })).toHaveAttribute('href', '/costing/recipes/variant/50');
    expect(screen.getByRole('link', { name: "Qo'shimcha: Qatiq" })).toHaveAttribute('href', '/costing/recipes/modifier/3');
    expect(screen.getByRole('link', { name: 'Zirvak' })).toHaveAttribute('href', '/costing/recipes/ingredient/4');
    expect(calls.some((call) => /owner\/(products|modifier-groups)/.test(call.url))).toBe(false);
  });
});
