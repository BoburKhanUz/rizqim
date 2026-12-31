import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { act, cleanup, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter, Route, Routes } from 'react-router-dom';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import api from '../services/api';
import { showAlert } from '../lib/dialogs';
import { catalogTexts } from '../i18n/extra/catalog';
import { useCartStore } from '../store/cartStore';
import { useLanguageStore, type Language } from '../store/languageStore';
import { makeProduct, makeStore, makeVariant } from '../test/factories';
import type { ComboOption, Modifier, ModifierGroup, Product, ProductCardItem } from '../types';
import CategoryDetail from './CategoryDetail';
import Home from './Home';
import StoreDetail from './StoreDetail';
import StoreRanking from './StoreRanking';
import Stores from './Stores';

// C1-W4: the catalogue speaks one language, the one that was picked. Everything a store wrote is marked with § in this
// data; every other word on the screens (texts and the names a screen reader says) is the app's own and must change
// with the language.

vi.mock('../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));
vi.mock('../services/api', () => ({ default: { get: vi.fn(), post: vi.fn() } }));
vi.mock('../lib/dialogs', () => ({ showAlert: vi.fn().mockResolvedValue(undefined) }));

const LANGUAGES: Language[] = ['uz', 'ru', 'en'];
// The same in every language: the brand, units
const NEUTRAL = /^(rizqim|[()+·–×:\s\d.,/%-]*(kg)?)$/i;

const modifier = (id: number, over: Partial<Modifier> = {}): Modifier => ({ id, uuid: `m-${id}`, modifier_group_id: 1, name: `§M${id}`, price_delta: '1000.00', max_quantity: 1, sort_order: id, is_active: true, ...over });
const group = (id: number, over: Partial<ModifierGroup> = {}): ModifierGroup => ({ id, uuid: `g-${id}`, name: `§G${id}`, min_select: 0, max_select: null, is_required: false, sort_order: id, modifiers: [modifier(id * 10), modifier(id * 10 + 1)], ...over });
const option = (id: number, over: Partial<ComboOption> = {}): ComboOption => ({ id, uuid: `o-${id}`, variant_id: id, variant_uuid: `v-${id}`, product_id: null, name: `§O${id}`, variant_name: null, quantity: 1, price_delta: '0.00', modifiers: [], is_default: false, label: null, receipt_label: `§O${id}`, ...over });
const variant = (id: number, over = {}) => makeVariant({ id, uuid: `v-${id}`, product_id: id, name: `§V${id}`, stock: 9, ...over });
const dish = (id: number, over: Partial<Product> = {}): Product => makeProduct({ id, uuid: `p-${id}`, name: `§Dish${id}`, category_id: 1, variants: [variant(id)], ...over });

const plain = dish(1, { description: '§Text' });
const withChoices = dish(2, {
  variants: [variant(20), variant(21, { stock: 0 })],
  modifier_groups: [
    group(1, { min_select: 1, max_select: 1, is_required: true }),
    group(2, { max_select: 1 }),
    group(3, { min_select: 2, max_select: 2, is_required: true }),
    group(4, { min_select: 1, max_select: 3, is_required: true }),
    group(5, { max_select: 3, modifiers: [modifier(50, { max_quantity: 3 })] }),
    group(6, { min_select: 2, is_required: true }),
    group(7),
  ],
});
const weighed = dish(3, { variants: [variant(30, { unit: 'kg', quantity_step: '0.500', min_quantity: '1.000' })] });
const soldOut = dish(4, { variants: [variant(40, { stock: 0 })] });
const combo = dish(5, {
  combo: {
    id: 1, uuid: 'c', product_id: 5,
    slots: [
      { id: 1, uuid: 's1', name: '§S1', min_picks: 1, max_picks: 1, is_required: true, allow_modifiers: false, options: [option(1), option(2, { price_delta: '500.00' })] },
      { id: 2, uuid: 's2', name: '§S2', min_picks: 0, max_picks: 1, is_required: false, allow_modifiers: false, options: [option(3)] },
      { id: 3, uuid: 's3', name: '§S3', min_picks: 1, max_picks: 2, is_required: true, allow_modifiers: false, options: [option(4)] },
      { id: 4, uuid: 's4', name: '§S4', min_picks: 0, max_picks: 2, is_required: false, allow_modifiers: false, options: [] },
    ],
  },
});
const uncategorized = dish(6, { category_id: 99 });
const DISHES = [plain, withChoices, weighed, soldOut, combo, uncategorized];

const listed = (over = {}) => ({ ...makeStore({ name: '§Store', min_order: 5000, delivery_fee: 7000, rating: '4.50', review_count: 3 }), accepting_orders: true, ...over });
const card = (product: Product, accepting = true): ProductCardItem => ({
  id: product.id, uuid: product.uuid, store_id: 1, category_id: product.category_id, name: product.name, description: product.description, image_url: null, batch_tracked: false,
  price: product.variants[0].price, unit: product.variants[0].unit ?? 'piece', needs_options: product !== plain && product !== soldOut,
  variant: product === plain || product === soldOut ? { id: product.id, uuid: product.variants[0].uuid, name: '§V', price: '1000.00', unit: 'piece', stock: product.variants[0].stock } : null,
  store: { id: 1, uuid: 'store', name: '§Store', address: null, logo_url: null, accepting_orders: accepting },
});
const categories = [
  { id: 1, uuid: 'k1', name: '§Cat', slug: '', parent_id: null, image: null, image_url: null },
  { id: 2, uuid: 'k2', name: '§Sub', slug: '', parent_id: 1, image: null, image_url: null },
];

interface Data { stores?: unknown[]; cards?: ProductCardItem[]; store?: Record<string, unknown>; empty?: boolean; lastPage?: number }
function serve({ stores = [listed(), listed({ id: 2, is_open: false }), listed({ id: 3, accepting_orders: false })], cards = DISHES.map((product) => card(product)), store = {}, empty = false, lastPage = 1 }: Data = {}) {
  vi.mocked(api.get).mockImplementation((url) => {
    const data = (body: unknown, meta?: unknown) => Promise.resolve({ data: { success: true, data: body, meta } });
    if (url === '/stores') return data(empty ? [] : stores, { page: 1, per_page: 20, total: stores.length, last_page: lastPage });
    if (url === '/notifications') return data([]);
    if (url.startsWith('/catalog/availability')) return data({ store_id: 1, branches: [] });
    if (url.startsWith('/catalog?store_id=')) {
      return data({
        store: { ...listed(), branches: [], ratings: [{ id: 1, rating: 5, comment: null, created_at: '2026-01-02T00:00:00Z', user: null }], seller: null, ...store },
        categories, products: DISHES,
        availability: [{ branch_id: 1, stopped: { products: [], variants: [], modifiers: [] }, sold_out: { variants: [] }, next_batches: [{ product_id: 4, product_variant_id: null, planned_at: '', time: '12:30' }] }],
      });
    }
    return data({
      categories: empty ? [] : categories,
      products: empty ? [] : cards,
      promos: empty ? [] : [{ id: 1, title: '§Promo', image_url: null, store_uuid: 'store', product_id: null }, { id: 2, title: '§Promo2', image_url: null, store_uuid: null, product_id: null }],
      highlight_product: empty ? null : cards[0],
    });
  });
}

const flush = async () => {
  for (let i = 0; i < 4; i += 1) await act(async () => { await new Promise((resolve) => setTimeout(resolve, 0)); });
};

async function open(path: string) {
  render(
    <QueryClientProvider client={new QueryClient({ defaultOptions: { queries: { retry: false } } })}>
      <MemoryRouter initialEntries={[path]}>
        <Routes>
          <Route path="/" element={<Home />} />
          <Route path="/stores" element={<Stores />} />
          <Route path="/stores/ranking" element={<StoreRanking />} />
          <Route path="/category/:id" element={<CategoryDetail />} />
          <Route path="/store/:id" element={<StoreDetail />} />
        </Routes>
      </MemoryRouter>
    </QueryClientProvider>,
  );
  await flush();
}

// Every word on the screen that no store wrote: the texts, and what a screen reader says
function words(): string[] {
  const found = new Set<string>();
  const add = (value: string | null) => {
    const text = value?.replace(/\s+/g, ' ').trim() ?? '';
    if (text && !NEUTRAL.test(text)) found.add(text);
  };
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  while (walker.nextNode()) add(walker.currentNode.textContent);
  for (const element of document.body.querySelectorAll('*')) for (const name of ['aria-label', 'title', 'placeholder', 'aria-roledescription']) add(element.getAttribute(name));
  // A store's own words are fine alone; inside a sentence of the app's the sentence still counts
  return [...found].filter((text) => !/^§\S*(\. §\S*)*$/.test(text));
}

const SCREENS: Record<string, { path: string; data?: Data; then?: () => Promise<void> | void }> = {
  home: { path: '/' },
  'home, nothing taken now': { path: '/', data: { cards: DISHES.map((product) => card(product, false)) } },
  'home, a search without results': { path: '/', then: () => void fireEvent.change(screen.getByRole('textbox'), { target: { value: 'zzz' } }) },
  'home, a search': { path: '/', then: () => void fireEvent.change(screen.getByRole('textbox'), { target: { value: '§' } }) },
  'home, no stores yet': { path: '/', data: { empty: true } },
  stores: { path: '/stores', data: { lastPage: 2 } },
  'stores, a favourite': { path: '/stores', then: () => void fireEvent.click(document.querySelector('button[aria-pressed="false"]')!) },
  'stores, none found': { path: '/stores', data: { empty: true } },
  ranking: { path: '/stores/ranking' },
  category: { path: '/category/1' },
  'a category without dishes': { path: '/category/7', data: { empty: true } },
  store: { path: '/store/store' },
  'a closed store': { path: '/store/store', data: { store: { is_open: false } } },
  'a store that takes no orders': { path: '/store/store', data: { store: { accepting_orders: false } } },
  'stores priced by the kilometre': { path: '/stores', data: { stores: [listed({ delivery_fee_from: '8000.00' })] } },
  'a store priced by the kilometre': { path: '/store/store', data: { store: { delivery_fee_from: '8000.00' } } },
  'a search in a menu': { path: '/store/store', then: () => void fireEvent.click(screen.getByRole('button', { name: catalogTexts.get('menuSearch') })) },
  'a search in a category': { path: '/category/1', then: () => void fireEvent.click(document.querySelector('button[aria-expanded]')!) },
  reviews: { path: '/store/store?section=reviews' },
  'no reviews': { path: '/store/store?section=reviews', data: { store: { ratings: [] } } },
  'the sheet: options and choices': { path: '/store/store?product_id=2', then: () => void fireEvent.click(screen.getByRole('checkbox', { name: /§M50/ })) },
  'the sheet: a weight': { path: '/store/store?product_id=3' },
  'the sheet: a combo': { path: '/store/store?product_id=5' },
  'the sheet: nothing left': { path: '/store/store?product_id=4' },
};

beforeEach(() => {
  useCartStore.setState({ items: [], storeName: '', storeAddress: '' });
});

describe('one language on every catalogue screen', () => {
  it.each(Object.entries(SCREENS))('%s', async (_name, { path, data, then }) => {
    const said = {} as Record<Language, string[]>;
    for (const language of LANGUAGES) {
      useCartStore.setState({ items: [], storeName: '', storeAddress: '' });
      useLanguageStore.setState({ language });
      serve(data);
      await open(path);
      await act(async () => { await then?.(); });
      said[language] = words();
      expect(said[language].length).toBeGreaterThan(2);
      cleanup();
    }
    expect(said.uz.filter((text) => said.ru.includes(text)), 'the same in Uzbek and Russian').toEqual([]);
    expect(said.uz.filter((text) => said.en.includes(text)), 'the same in Uzbek and English').toEqual([]);
    expect([...said.en, ...said.uz].filter((text) => /\p{Script=Cyrillic}/u.test(text)), 'Russian in English or Uzbek').toEqual([]);
  });
});

describe('the messages of adding to the cart', () => {
  const cases = [
    ['the stock is reached', 'uz', 'Kechirasiz, faqat 1 dona qolgan.'],
    ['the stock is reached', 'ru', 'Извините, в наличии только 1 шт.'],
    ['the stock is reached', 'en', 'Sorry, only 1 pcs left.'],
  ] as const;
  it.each(cases)('%s, %s', async (_name, language, message) => {
    useLanguageStore.setState({ language });
    serve({ cards: [{ ...card(plain), variant: { ...card(plain).variant!, stock: 1 } }] });
    await open('/category/1');
    const button = document.querySelector<HTMLButtonElement>('article button[aria-label]')!;
    fireEvent.click(button);
    fireEvent.click(button);
    expect(vi.mocked(showAlert)).toHaveBeenLastCalledWith(message);
  });
});

// The words live in src/i18n/extra/catalog.ts: no screen decides a language by itself
describe('the sources of the catalogue', () => {
  const sources = import.meta.glob<string>(
    ['./{Home,Stores,CategoryDetail,StoreRanking,StoreDetail}.tsx', '../components/{ProductSheet,HeroPromoSlider}.tsx',
      '../components/catalog/{AddButton,CategoryTile,DishPage,DishRow,PickRow,ProductCard,Rating,StoreCard,StoreReviews,StoreLogo,SearchField,FavoriteButton,QuantityStepper,ModifierGroupField,ComboSlotField,SoldOutBadge,NotificationBell}.tsx', '../components/ui/ProductImage.tsx'],
    { query: '?raw', import: 'default', eager: true },
  );
  it('are all read', () => expect(Object.keys(sources)).toHaveLength(25));
  it.each(Object.entries(sources))('%s picks no language by hand', (_path, source) => {
    expect(source).not.toMatch(/language\s*[!=]==?\s*'/);
    expect(source).not.toMatch(/\p{Script=Cyrillic}/u);
    expect([...source.matchAll(/\b(?:aria-label|title|placeholder|label|text)="([^"{]+)"/g)].map((match) => match[1])).toEqual([]);
  });
});

describe('what a delivery costs, before the address is known', () => {
  it.each([['/stores', "yetkazish 8 000 so'mdan"], ['/store/store', "yetkazish8 000 so'mdan"]])('%s: from the least price, where the store counts by the kilometre', async (path, words) => {
    useLanguageStore.setState({ language: 'uz' });
    serve({ stores: [listed({ delivery_fee_from: '8000.00' })], store: { delivery_fee_from: '8000.00' } });
    await open(path);
    expect(document.body.textContent?.replace(/\s/g, ' ')).toContain(words);
    // Nobody pays the store's flat fee there
    expect(document.body.textContent).not.toMatch(/7\s000/);
  });

  it('and as before anywhere else', async () => {
    useLanguageStore.setState({ language: 'uz' });
    serve();
    await open('/stores');
    expect(document.body.textContent?.replace(/\s/g, ' ')).toContain("yetkazish 7 000 so'm");
    expect(document.body.textContent).not.toContain("so'mdan");
    cleanup();
    await open('/store/store');
    expect(document.body.textContent?.replace(/\s/g, ' ')).toContain("yetkazish7 000 so'm");
    expect(document.body.textContent).not.toContain("so'mdan");
  });
});
