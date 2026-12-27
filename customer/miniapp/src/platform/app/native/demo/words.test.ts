import { beforeEach, describe, expect, it } from 'vitest';
import type { Order, StoreCatalog, StoreListItem } from '../../../../types';
import { useAddressStore } from '../../../../store/useAddressStore';
import { useAuthStore } from '../../../../store/authStore';
import { useCartStore } from '../../../../store/cartStore';
import { useLanguageStore, type Language } from '../../../../store/languageStore';
import { DEMO_TOKEN, DemoApi } from './backend';
import { sampleWords, sayIn } from './words';

const LANGUAGES: Language[] = ['uz', 'ru', 'en'];

function open() {
  let language: Language = 'uz';
  const now = Date.parse('2026-12-27T09:00:00Z');
  const api = new DemoApi(null, () => now, () => language);
  const get = <T>(path: string, query: Record<string, string> = {}, method = 'GET', body: Record<string, unknown> | null = null) =>
    (api.handle(method, path, query, body, `Bearer ${DEMO_TOKEN}`).body as { data: T; message: string });
  return { api, get, speak: (next: Language) => { language = next; } };
}

// Everything people read in an answer
const READ = ['name', 'description', 'title', 'message', 'address', 'legal_name', 'legal_address', 'product_name', 'variant_name', 'group_name'];
function read(answer: unknown, found: string[] = []): string[] {
  if (Array.isArray(answer)) for (const part of answer) read(part, found);
  else if (answer && typeof answer === 'object') {
    for (const [key, value] of Object.entries(answer)) {
      if (typeof value === 'string' && value && READ.includes(key)) found.push(value);
      else read(value, found);
    }
  }
  return found;
}

describe('the words of the sample', () => {
  it('come back the same from any language to any other', () => {
    for (const said of sampleWords()) {
      expect(said.every(Boolean)).toBe(true);
      LANGUAGES.forEach((from, i) => LANGUAGES.forEach((to, j) => expect(`${from}>${to} ${sayIn(to, said[i])}`).toBe(`${from}>${to} ${said[j]}`)));
    }
  });

  it('leave what a person wrote alone', () => {
    for (const language of LANGUAGES) {
      expect(sayIn(language, 'Qayroqi 7, podyezd 2')).toBe('Qayroqi 7, podyezd 2');
      expect(sayIn(language, "To'y oshi (ikkita)")).toBe("To'y oshi (ikkita)");
    }
    expect(sayIn('ru', "To'y oshi (Porsiya)")).toBe('Свадебный плов (Порция)');
  });
});

describe('the sample backend in the language of the person', () => {
  it('leaves nothing in Uzbek for a Russian or an English reader', () => {
    const { get, speak } = open();
    const pages = () => {
      const stores = get<StoreListItem[]>('/stores').data;
      return [stores, get('/catalog', { view: 'cards' }), get('/orders', { scope: 'history' }), get('/notifications'), get('/user'), ...stores.map((store) => get<StoreCatalog>('/catalog', { store_id: store.uuid }))];
    };
    const uzbek = new Set(read(pages()));
    expect(uzbek.size).toBeGreaterThan(80);

    speak('ru');
    const russian = read(pages());
    expect(russian.filter((text) => !/[а-яё]/i.test(text) || /[a-z]/i.test(text.replace(/N\d+/g, '')))).toEqual([]);

    speak('en');
    const same = new Set(sampleWords().filter(([uz, , en]) => uz === en).map(([uz]) => uz));
    expect(read(pages()).filter((text) => uzbek.has(text) && !same.has(text))).toEqual([]);
  });

  it('writes the number of an order the same way everywhere', () => {
    const { get, speak } = open();
    const [order] = get<Order[]>('/orders', { scope: 'history' }).data;
    expect(order.short_code).toBe('N1');
    for (const [language, title] of [['uz', 'Buyurtma #N1'], ['ru', 'Заказ #N1'], ['en', 'Order #N1']] as const) {
      speak(language);
      expect(get<{ items: Array<{ title: string }> }>('/notifications').data.items[0].title).toBe(title);
    }
  });

  it('keeps the enums of an answer, which are no words', () => {
    const { get, speak } = open();
    speak('ru');
    const [, grill] = get<StoreListItem[]>('/stores').data;
    const byWeight = get<StoreCatalog>('/catalog', { store_id: grill.uuid }).data.products.flatMap((product) => product.variants).find((variant) => variant.unit === 'kg');
    expect(byWeight).toMatchObject({ unit: 'kg', name: 'кг' });
  });

  it('finds a place by its name in any of the languages', () => {
    const { get, speak } = open();
    speak('ru');
    expect(get<Array<{ address: string }>>('/geocode/search', { q: 'самарканд' }).data.map((place) => place.address)).toEqual(['Самарканд, ул. Регистан']);
    expect(get<unknown[]>('/geocode/search', { q: 'Registon' }).data).toHaveLength(1);
    expect(get<unknown[]>('/geocode/search', { q: 'Paris' }).data).toHaveLength(0);
  });

  it('refuses a promo code in the language of the person', () => {
    const { get, speak } = open();
    speak('en');
    expect(get('/promo/validate', {}, 'POST', { code: 'X' }).message).toBe('The sample has no promo codes.');
  });
});

describe('a change of language in the sample', () => {
  beforeEach(() => useLanguageStore.setState({ language: 'uz' }));

  it('reaches what the phone already keeps: the cart, the first address and the name', async () => {
    const { followLanguage } = await import('./language');
    const stop = followLanguage();
    useCartStore.setState({ items: [{ id: 'a', productId: 101, storeId: 's', name: "To'y oshi (Porsiya)", price: 38000, quantity: 1 }], storeName: 'Bahor Choyxona', storeAddress: "Toshkent, Namuna ko'chasi 1", specialInstructions: 'Uy' });
    useAddressStore.setState({ addresses: [{ id: 1, title: 'Uy', address: "Toshkent, Namuna ko'chasi, 5-uy", lat: 41, lng: 69, is_default: true }, { id: 2, title: 'Buvim', address: 'Qayroqi 7', lat: 41, lng: 69, is_default: false }] });
    useAuthStore.getState().setAuth(DEMO_TOKEN, { ...open().api.account(), name: 'Namuna Mijoz' }, null, false);

    useLanguageStore.getState().setLanguage('ru');
    expect(useCartStore.getState()).toMatchObject({ storeName: 'Чайхана Бахор', specialInstructions: 'Uy', items: [{ id: 'a', name: 'Свадебный плов (Порция)', quantity: 1 }] });
    expect(useAddressStore.getState().addresses.map(({ title, address }) => [title, address])).toEqual([['Дом', 'Ташкент, ул. Образцовая, 5'], ['Buvim', 'Qayroqi 7']]);
    expect(useAuthStore.getState().user?.name).toBe('Клиент Образцов');
    stop();
  });
});
