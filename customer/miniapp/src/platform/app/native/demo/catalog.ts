// The sample stores and dishes: invented names, drawn pictures (./pictures), prices of the usual size.
import type { Category, ModifierGroup, Product, ProductVariant, Store } from '../../../../types';
import { makeProduct, makeVariant } from '../../../../test/factories';
import burger from './pictures/burger.svg';
import choy from './pictures/choy.svg';
import cola from './pictures/cola.svg';
import fries from './pictures/fries.svg';
import kofe from './pictures/kofe.svg';
import lavash from './pictures/lavash.svg';
import manti from './pictures/manti.svg';
import muzqaymoq from './pictures/muzqaymoq.svg';
import osh from './pictures/osh.svg';
import pitsa from './pictures/pitsa.svg';
import salat from './pictures/salat.svg';
import shashlik from './pictures/shashlik.svg';
import somsa from './pictures/somsa.svg';
import tort from './pictures/tort.svg';

const id12 = (n: number): string => String(n).padStart(12, '0');

const category = (id: number, name: string, image: string): Category => ({
  id,
  uuid: `c0000000-0000-4000-8000-${id12(id)}`,
  name,
  slug: `namuna-${id}`,
  parent_id: null,
  image: null,
  image_url: image,
});

const MILLIY = category(1, 'Milliy taomlar', osh);
const KABOB = category(2, 'Kabob', shashlik);
const FAST = category(3, 'Fast food', burger);
const PITSA = category(4, 'Pitsa', pitsa);
const SHIRIN = category(5, 'Shirinliklar', tort);
const SALAT = category(6, 'Salatlar', salat);
const ICHIMLIK = category(7, 'Ichimliklar', cola);

export const CATEGORIES: Category[] = [MILLIY, KABOB, FAST, PITSA, SHIRIN, SALAT, ICHIMLIK];

const modifierGroup = (id: number, name: string, required: boolean, max: number | null, choices: Array<[string, number]>): ModifierGroup => ({
  id,
  uuid: `d0000000-0000-4000-8000-${id12(id)}`,
  name,
  min_select: required ? 1 : 0,
  max_select: max,
  is_required: required,
  sort_order: id,
  modifiers: choices.map(([choice, price], index) => ({
    id: id * 10 + index,
    uuid: `e0000000-0000-4000-8000-${id12(id * 10 + index)}`,
    modifier_group_id: id,
    name: choice,
    price_delta: price.toFixed(2),
    max_quantity: 1,
    sort_order: index,
    is_active: true,
  })),
});

const SPICE = modifierGroup(1, 'Achchiqligi', true, 1, [['Achchiq emas', 0], ["O'rtacha", 0], ['Achchiq', 0]]);
const EXTRAS = modifierGroup(2, "Qo'shimchalar", false, 3, [['Pishloq', 5000], ["Qo'shimcha go'sht", 12000], ['Halapenyo', 3000]]);
const TOPPING = modifierGroup(3, 'Ustiga', false, 2, [["Zaytun", 4000], ["Qo'ziqorin", 6000], ['Pishloq', 8000]]);

interface Dish {
  name: string;
  description: string;
  image: string;
  category: Category;
  // One price, or a price per size
  price: number | Array<[string, number]>;
  groups?: ModifierGroup[];
  byWeight?: boolean;
}

export interface SampleStore {
  store: Partial<Store> & Pick<Store, 'id' | 'uuid' | 'name'>;
  branch: { name: string; address: string };
  products: Product[];
}

function menu(storeId: number, dishes: Dish[]): Product[] {
  return dishes.map((dish, index) => {
    const id = storeId * 100 + index + 1;
    const sizes: Array<[string, number]> = Array.isArray(dish.price) ? dish.price : [['Standart', dish.price]];
    const variants: ProductVariant[] = sizes.map(([name, price], size) =>
      makeVariant({
        id: id * 10 + size,
        uuid: `b0000000-0000-4000-8000-${id12(id * 10 + size)}`,
        product_id: id,
        name: dish.byWeight ? 'kg' : name,
        price: price.toFixed(2),
        stock: null,
        ...(dish.byWeight ? { unit: 'kg' as const, quantity_step: '0.500', min_quantity: '0.500' } : {}),
      }),
    );
    return makeProduct({
      id,
      uuid: `a0000000-0000-4000-8000-${id12(id)}`,
      store_id: storeId,
      category_id: dish.category.id,
      name: dish.name,
      slug: `namuna-${id}`,
      description: dish.description,
      image_url: dish.image,
      sort_order: index,
      variants,
      ...(dish.groups ? { modifier_groups: dish.groups } : {}),
    });
  });
}

const storeUuid = (id: number): string => `f0000000-0000-4000-8000-${id12(id)}`;

export const STORES: SampleStore[] = [
  {
    store: { id: 1, uuid: storeUuid(1), name: 'Bahor Choyxona', logo_url: osh, description: "Osh, manti va tandir somsa har kuni", address: "Toshkent, Namuna ko'chasi 1", rating: '4.80', review_count: 126, delivery_fee: 12000 },
    branch: { name: 'Markaziy filial', address: "Namuna ko'chasi, 1-uy" },
    products: menu(1, [
      { name: "To'y oshi", description: "Mol go'shti, sabzi, no'xat, bedana tuxumi", image: osh, category: MILLIY, price: [['Yarim porsiya', 24000], ['Porsiya', 38000]] },
      { name: 'Manti', description: "5 dona, qatiq bilan", image: manti, category: MILLIY, price: 32000 },
      { name: "Go'shtli somsa", description: 'Tandirda pishgan', image: somsa, category: MILLIY, price: 11000 },
      { name: 'Achchiq-chuchuk', description: 'Pomidor, piyoz, qalampir', image: salat, category: SALAT, price: 14000 },
      { name: "Ko'k choy", description: 'Choynakda, limon bilan', image: choy, category: ICHIMLIK, price: 8000 },
    ]),
  },
  {
    store: { id: 2, uuid: storeUuid(2), name: "Ko'cha Grill", logo_url: burger, description: 'Lavash, burger va kabob', address: "Toshkent, Namuna ko'chasi 22", rating: '4.60', review_count: 84, delivery_fee: 9000, min_order_amount: '30000.00', min_order: 30000 },
    branch: { name: 'Grill oshxonasi', address: "Namuna ko'chasi, 22-uy" },
    products: menu(2, [
      { name: 'Lavash', description: "Mol go'shti, sabzavot, maxsus sous", image: lavash, category: FAST, price: [["O'rtacha", 28000], ['Katta', 34000]], groups: [SPICE, EXTRAS] },
      { name: 'Burger', description: "Mol go'shtli kotlet, pishloq, salat bargi", image: burger, category: FAST, price: 32000, groups: [SPICE, EXTRAS] },
      { name: 'Kartoshka fri', description: 'Sous bilan', image: fries, category: FAST, price: 15000 },
      { name: "Mol go'shtli shashlik", description: 'Kilogrammda', image: shashlik, category: KABOB, price: 160000, byWeight: true },
      { name: 'Kola', description: 'Muz bilan', image: cola, category: ICHIMLIK, price: [['0.5 l', 9000], ['1 l', 14000]] },
    ]),
  },
  {
    store: { id: 3, uuid: storeUuid(3), name: 'Pitsa Hovlisi', logo_url: pitsa, description: "O'tin tandirida pishgan pitsa", address: "Toshkent, Namuna ko'chasi 40", rating: '4.70', review_count: 51, delivery_fee: 15000 },
    branch: { name: 'Hovli', address: "Namuna ko'chasi, 40-uy" },
    products: menu(3, [
      { name: 'Pepperoni', description: 'Kolbasa, mozzarella, pomidor sousi', image: pitsa, category: PITSA, price: [['25 sm', 55000], ['30 sm', 72000], ['35 sm', 89000]], groups: [TOPPING] },
      { name: 'Sabzavotli pitsa', description: "Qo'ziqorin, zaytun, bolgar qalampiri", image: pitsa, category: PITSA, price: [['25 sm', 48000], ['30 sm', 64000]], groups: [TOPPING] },
      { name: 'Yangi salat', description: 'Pomidor, bodring, rayhon', image: salat, category: SALAT, price: 26000 },
      { name: 'Kola', description: 'Muz bilan', image: cola, category: ICHIMLIK, price: 10000 },
    ]),
  },
  {
    store: { id: 4, uuid: storeUuid(4), name: 'Shirin Burchak', logo_url: tort, description: 'Tort, muzqaymoq va qahva', address: "Toshkent, Namuna ko'chasi 7", rating: '4.90', review_count: 203, delivery_fee: 10000 },
    branch: { name: 'Qandolat', address: "Namuna ko'chasi, 7-uy" },
    products: menu(4, [
      { name: 'Olchali tort', description: "Bir bo'lak", image: tort, category: SHIRIN, price: 27000 },
      { name: 'Muzqaymoq', description: 'Uch xil: vanil, qulupnay, shokolad', image: muzqaymoq, category: SHIRIN, price: 18000 },
      { name: 'Kapuchino', description: '250 ml', image: kofe, category: ICHIMLIK, price: 22000 },
      { name: 'Limonli choy', description: 'Piyolada', image: choy, category: ICHIMLIK, price: 9000 },
    ]),
  },
];

export const BANNERS = [
  { id: 1, title: "To'y oshi: har kuni 12:00 dan", image_url: null, store_uuid: storeUuid(1), product_id: null },
  { id: 2, title: 'Pitsa Hovlisi: 3 xil kattalik', image_url: null, store_uuid: storeUuid(3), product_id: null },
];
