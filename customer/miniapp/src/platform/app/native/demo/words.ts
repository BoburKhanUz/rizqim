// The sample's own words in the app's three languages. The sample backend works in Uzbek (catalog.ts, backend.ts) and
// its answers are put into the person's language on the way out; words kept from before a change of language (the cart,
// the first address) go through the same table. Anything the person typed is not in it and stays as it is.
import type { Language } from '../../../../store/languageStore';

type Said = readonly [uz: string, ru: string, en: string];
const AT: Record<Language, 0 | 1 | 2> = { uz: 0, ru: 1, en: 2 };

const street = (house: number): Said => [`Namuna ko'chasi, ${house}-uy`, `ул. Образцовая, ${house}`, `${house} Sample Street`];
const inTashkent = ([uz, ru, en]: Said): Said => [`Toshkent, ${uz}`, `Ташкент, ${ru}`, `${en}, Tashkent`];
const storeStreet = (house: number): Said => [`Toshkent, Namuna ko'chasi ${house}`, `Ташкент, ул. Образцовая, дом ${house}`, `${house} Sample St, Tashkent`];

const WORDS: readonly Said[] = [
  // Stores and their branches
  ['Bahor Choyxona', 'Чайхана Бахор', 'Bahor Tea House'],
  ['Osh, manti va tandir somsa har kuni', 'Плов, манты и самса из тандыра каждый день', 'Plov, manti and tandoor samsa every day'],
  ['Markaziy filial', 'Центральный филиал', 'Main branch'],
  ["Ko'cha Grill", 'Уличный гриль', 'Street Grill'],
  ['Lavash, burger va kabob', 'Лаваш, бургеры и кебаб', 'Wraps, burgers and kebabs'],
  ['Grill oshxonasi', 'Кухня гриля', 'Grill kitchen'],
  ['Pitsa Hovlisi', 'Пицца во дворе', 'Pizza Yard'],
  ["O'tin tandirida pishgan pitsa", 'Пицца из дровяной печи', 'Pizza from a wood-fired oven'],
  ['Hovli', 'Двор', 'Yard'],
  ['Shirin Burchak', 'Сладкий уголок', 'Sweet Corner'],
  ['Tort, muzqaymoq va qahva', 'Торты, мороженое и кофе', 'Cakes, ice cream and coffee'],
  ['Qandolat', 'Кондитерская', 'Pastry shop'],
  // Categories
  ['Milliy taomlar', 'Узбекская кухня', 'Uzbek dishes'],
  ['Kabob', 'Кебаб', 'Kebabs'],
  ['Fast food', 'Фастфуд', 'Fast food'],
  ['Pitsa', 'Пицца', 'Pizza'],
  ['Shirinliklar', 'Десерты', 'Desserts'],
  ['Salatlar', 'Салаты', 'Salads'],
  ['Ichimliklar', 'Напитки', 'Drinks'],
  // Dishes
  ["To'y oshi", 'Свадебный плов', 'Wedding plov'],
  ["Mol go'shti, sabzi, no'xat, bedana tuxumi", 'Говядина, морковь, нут, перепелиное яйцо', 'Beef, carrots, chickpeas, quail egg'],
  ['Manti', 'Манты', 'Manti'],
  ['5 dona, qatiq bilan', '5 штук, с катыком', '5 pieces, with yoghurt'],
  ["Go'shtli somsa", 'Самса с мясом', 'Meat samsa'],
  ['Tandirda pishgan', 'Из тандыра', 'Baked in a tandoor'],
  ['Achchiq-chuchuk', 'Ачик-чучук', 'Achichuk salad'],
  ['Pomidor, piyoz, qalampir', 'Помидоры, лук, перец', 'Tomatoes, onion, chilli'],
  ["Ko'k choy", 'Зелёный чай', 'Green tea'],
  ['Choynakda, limon bilan', 'В чайнике, с лимоном', 'In a pot, with lemon'],
  ['Lavash', 'Лаваш', 'Lavash wrap'],
  ["Mol go'shti, sabzavot, maxsus sous", 'Говядина, овощи, фирменный соус', 'Beef, vegetables, house sauce'],
  ['Burger', 'Бургер', 'Burger'],
  ["Mol go'shtli kotlet, pishloq, salat bargi", 'Говяжья котлета, сыр, лист салата', 'Beef patty, cheese, lettuce'],
  ['Kartoshka fri', 'Картофель фри', 'French fries'],
  ['Sous bilan', 'С соусом', 'With sauce'],
  ["Mol go'shtli shashlik", 'Шашлык из говядины', 'Beef shashlik'],
  ['Kilogrammda', 'На вес', 'By weight'],
  ['Kola', 'Кола', 'Cola'],
  ['Muz bilan', 'Со льдом', 'With ice'],
  ['Pepperoni', 'Пепперони', 'Pepperoni'],
  ['Kolbasa, mozzarella, pomidor sousi', 'Колбаса, моцарелла, томатный соус', 'Sausage, mozzarella, tomato sauce'],
  ['Sabzavotli pitsa', 'Овощная пицца', 'Vegetable pizza'],
  ["Qo'ziqorin, zaytun, bolgar qalampiri", 'Грибы, оливки, болгарский перец', 'Mushrooms, olives, bell pepper'],
  ['Yangi salat', 'Свежий салат', 'Fresh salad'],
  ['Pomidor, bodring, rayhon', 'Помидоры, огурцы, базилик', 'Tomatoes, cucumber, basil'],
  ['Olchali tort', 'Вишнёвый торт', 'Cherry cake'],
  ["Bir bo'lak", 'Один кусок', 'One slice'],
  ['Muzqaymoq', 'Мороженое', 'Ice cream'],
  ['Uch xil: vanil, qulupnay, shokolad', 'Три вкуса: ваниль, клубника, шоколад', 'Three kinds: vanilla, strawberry, chocolate'],
  ['Kapuchino', 'Капучино', 'Cappuccino'],
  ['250 ml', '250 мл', '250 ml'],
  ['Limonli choy', 'Чай с лимоном', 'Lemon tea'],
  ['Piyolada', 'В пиале', 'In a cup'],
  // Sizes
  ['Standart', 'Стандарт', 'Standard'],
  ['Yarim porsiya', 'Полпорции', 'Half portion'],
  ['Porsiya', 'Порция', 'Portion'],
  ["O'rtacha", 'Средний', 'Medium'],
  ['Katta', 'Большой', 'Large'],
  ['0.5 l', '0,5 л', '0.5 l'],
  ['1 l', '1 л', '1 l'],
  ['25 sm', '25 см', '25 cm'],
  ['30 sm', '30 см', '30 cm'],
  ['35 sm', '35 см', '35 cm'],
  ['kg', 'кг', 'kg'],
  // Choices
  ['Achchiqligi', 'Острота', 'How spicy'],
  ['Achchiq emas', 'Не острый', 'Not spicy'],
  ['Achchiq', 'Острый', 'Spicy'],
  ["Qo'shimchalar", 'Добавки', 'Extras'],
  ['Pishloq', 'Сыр', 'Cheese'],
  ["Qo'shimcha go'sht", 'Дополнительное мясо', 'Extra meat'],
  ['Halapenyo', 'Халапеньо', 'Jalapeño'],
  ['Ustiga', 'Сверху', 'Toppings'],
  ['Zaytun', 'Оливки', 'Olives'],
  ["Qo'ziqorin", 'Грибы', 'Mushrooms'],
  // Banners
  ["To'y oshi: har kuni 12:00 dan", 'Свадебный плов: каждый день с 12:00', 'Wedding plov: every day from 12:00'],
  ['Pitsa Hovlisi: 3 xil kattalik', 'Пицца во дворе: 3 размера', 'Pizza Yard: 3 sizes'],
  // Orders
  ["Restoran buyurtmangizni qabul qildi", 'Ресторан принял ваш заказ', 'The restaurant accepted your order'],
  ['Buyurtmangiz tayyorlanmoqda', 'Ваш заказ готовится', 'Your order is being prepared'],
  ['Buyurtmangiz tayyor', 'Ваш заказ готов', 'Your order is ready'],
  ["Kuryer yo'lga chiqdi", 'Курьер в пути', 'The courier is on the way'],
  ['Buyurtma yetkazildi. Yoqimli ishtaha!', 'Заказ доставлен. Приятного аппетита!', 'Your order was delivered. Enjoy your meal!'],
  ['Buyurtma bekor qilindi', 'Заказ отменён', 'The order was canceled'],
  ["Namunada promokodlar yo'q.", 'В образце нет промокодов.', 'The sample has no promo codes.'],
  ["Restoran topilmadi.", 'Ресторан не найден.', 'The restaurant was not found.'],
  // The person and the places
  ['Namuna Mijoz', 'Клиент Образцов', 'Sample Customer'],
  ['Uy', 'Дом', 'Home'],
  ["Toshkent, Chilonzor, Bunyodkor ko'chasi", 'Ташкент, Чиланзар, ул. Бунёдкор', 'Bunyodkor Street, Chilonzor, Tashkent'],
  ['Toshkent, Amir Temur xiyoboni', 'Ташкент, сквер Амира Темура', 'Amir Temur Square, Tashkent'],
  ["Samarqand, Registon ko'chasi", 'Самарканд, ул. Регистан', 'Registan Street, Samarkand'],
  inTashkent(street(5)),
  ...[1, 5, 7, 22, 40].map(street),
  ...[1, 7, 22, 40].map(storeStreet),
];

const byText = new Map<string, Said>();
for (const said of WORDS) for (const text of said) if (!byText.has(text)) byText.set(text, said);

/** A sample word, whichever of the three languages it is in, in `language`; any other text unchanged. */
export function sayIn(language: Language, text: string): string {
  const said = byText.get(text);
  if (said) return said[AT[language]];
  // "Buyurtma #N1"
  const order = /^(?:Buyurtma|Заказ|Order) (#N\d+)$/.exec(text);
  if (order) return `${(['Buyurtma', 'Заказ', 'Order'] as const)[AT[language]]} ${order[1]}`;
  // "To'y oshi (Porsiya)", and the seller's "Bahor Choyxona" (namuna)
  const seller = /^"(.+)" \((?:namuna|образец|sample)\)$/.exec(text);
  if (seller) return `"${sayIn(language, seller[1])}" (${(['namuna', 'образец', 'sample'] as const)[AT[language]]})`;
  const sized = /^(.+) \((.+)\)$/.exec(text);
  if (sized && byText.has(sized[1]) && byText.has(sized[2])) return `${sayIn(language, sized[1])} (${sayIn(language, sized[2])})`;
  return text;
}

// The fields of an answer that people read
const READ = new Set(['name', 'description', 'title', 'message', 'address', 'legal_name', 'legal_address', 'product_name', 'variant_name', 'group_name']);

/** An answer of the sample backend with everything people read in it in `language`: a copy, the backend keeps its own. */
export function answerIn<T>(language: Language, answer: T): T {
  if (Array.isArray(answer)) return answer.map((part) => answerIn(language, part)) as T;
  if (answer === null || typeof answer !== 'object') return answer;
  return Object.fromEntries(Object.entries(answer).map(([key, value]) => [key, typeof value === 'string' ? (READ.has(key) ? sayIn(language, value) : value) : answerIn(language, value)])) as T;
}

/** The sample's words, for the tests. */
export const sampleWords = (): readonly Said[] => WORDS;
