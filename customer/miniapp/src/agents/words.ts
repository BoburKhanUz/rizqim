import burger from '../pictures/category-burger.webp';
import cake from '../pictures/category-cake.webp';
import national from '../pictures/category-national.webp';
import plate from '../pictures/plate.webp';
import storefront from '../pictures/storefront.webp';
import { formatKm, formatMoney, formatNumber } from '@rizqim/ui';
import { groupPhone, phoneDigits } from '../features/signin/words';
import type { Row, Step } from './api';
import type { FieldName, MissingKey } from './drafts/draft';

/* ------------------------------------------------------------------------ kinds */

const PICTURES: Record<string, string> = { bakery: storefront, other: storefront, catering: storefront, fast_food: burger, coffee_shop: cake, cafe: cake, restaurant: national, canteen: national };

export const pictureOf = (kind: string | null | undefined): string => PICTURES[kind ?? ''] ?? plate;

/** The kinds on the first step, in the words of the street; the rest opens behind "Boshqa". */
export const FIRST_KINDS: readonly (readonly [string, string])[] = [
  ['teahouse', 'Choyxona'],
  ['cafe', 'Kafe'],
  ['restaurant', 'Restoran'],
  ['fast_food', 'Fast food'],
  ['bakery', 'Somsaxona'],
];

/* ------------------------------------------------------------------- days, times */

const MONTHS = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];
const DAYS = ['yakshanba', 'dushanba', 'seshanba', 'chorshanba', 'payshanba', 'juma', 'shanba'];
// Tashkent is five hours ahead the year round: the phone's own clock may be set to anything
const TASHKENT_MS = 5 * 3600_000;

/** A day ("2027-03-18") as it is, a moment as the day in Tashkent. */
const dateOf = (value: string): Date => (value.length === 10 ? new Date(`${value}T00:00:00Z`) : new Date(Date.parse(value) + TASHKENT_MS));

/** "18-mart" */
export function dayText(value: string): string {
  const date = dateOf(value);
  return `${date.getUTCDate()}-${MONTHS[date.getUTCMonth()]}`;
}

/** "18-mart, payshanba" */
export const dayAndWeekday = (value: string): string => `${dayText(value)}, ${DAYS[dateOf(value).getUTCDay()]}`;

/** "14:05" */
export const timeText = (value: string): string => dateOf(value).toISOString().slice(11, 16);

/** A word with an ending that asks where or until: "26-martgacha". */
export const untilText = (value: string): string => `${dayText(value)}gacha`;

/* -------------------------------------------------------------- numbers, phones */

export const sum = (value: string | number | null | undefined): string => formatMoney(value, 'uz');
export const number = (value: string | number | null | undefined): string => formatNumber(value, 'uz');

/** "12.34" -> "12,34%", "10.00" -> "10%" */
export const percent = (value: string): string => `${String(Number(value)).replace('.', ',')}%`;

/** What is typed behind "+998" of a number kept whole. */
export const nationalDigits = (phone: string | null | undefined): string => phoneDigits((phone ?? '').replace(/^\+998/, ''));

export const phoneText = (phone: string | null | undefined): string => (phone ? `+998 ${groupPhone(nationalDigits(phone))}` : '');

/** Only the digits of a sum being typed: no more of them than the server takes. */
export const sumDigits = (typed: string): string => typed.replace(/\D/g, '').replace(/^0+(?=\d)/, '').slice(0, 8);

interface Spot {
  lat: number;
  lng: number;
}

/** As the crow flies: "600 m", "1,2 km". */
export function wayText(from: Spot | null, to: { lat: number | null; lng: number | null }): string | null {
  if (!from || to.lat === null || to.lng === null) return null;
  const rad = Math.PI / 180;
  const x = (to.lng - from.lng) * rad * Math.cos(((to.lat + from.lat) / 2) * rad);
  const y = (to.lat - from.lat) * rad;
  const km = Math.hypot(x, y) * 6371;
  return km < 1 ? `${Math.max(50, Math.round((km * 1000) / 50) * 50)} m` : formatKm(Math.round(km * 10) / 10, 'uz');
}

/* ------------------------------------------------------------------------- steps */

export type Tone = 'quiet' | 'good' | 'bad' | 'sun';

export const STEP_TONE: Record<Step, Tone> = { draft: 'quiet', lead: 'sun', agreed: 'quiet', in_review: 'quiet', returned: 'bad', approved: 'good', open: 'good', released: 'quiet' };

/** What the line under a place's name says of it. */
export function noteOf(place: Row): string {
  if (place.step === 'returned') return place.return_reason ? `Qaytarildi: ${place.return_reason}` : "Qaytarildi, to'g'rilab qayta yuboring";
  if (place.step === 'approved') return "Tekshiruvdan o'tdi, ochish mumkin";
  if (place.step === 'lead') return place.contacted ? "Bog'landingiz, endi joyga boring" : "Saytdan ariza, bugun bog'laning";
  if (place.step === 'in_review') return 'RIZQIM tekshiryapti';
  if (place.step === 'agreed') return place.reserved_until ? `Rozilik olingan, ${untilText(place.reserved_until)} yuboring` : 'Rozilik olingan, davom ettiring';
  if (place.step === 'draft') return 'Boshlangan, davom ettiring';
  return place.address ?? place.kind_label;
}

export const MISSING: Record<MissingKey, string> = {
  name: 'Joyning nomi',
  kind: 'Joyning turi',
  point: 'Xaritadagi joyi',
  address: 'Manzil',
  district: 'Tuman',
  photo: "Ko'chadan ko'rinishi",
  phone: 'Restoran egasining telefoni',
  consent: 'Restoran egasining roziligi',
  dishes: 'Menyuda taomlar yetarli emas',
  dish_price: "Narxi yo'q taom bor",
  dish_category: 'Turi tanlanmagan taom bor',
  way: 'Yetkazib berish yoki olib ketish',
  delivery: 'Yetkazish narxi',
  hours: 'Ish vaqti',
  staff: 'Buyurtma kimga kelishi',
  staff_phone: 'Bu RIZQIM agentining raqami. Xodimning raqamini yozing.',
  tin: "STIR 9 ta raqamdan iborat bo'ladi",
};

/** Of a place that is not this agent's any more. */
export const GONE = 'Ofis bu joyni boshqa agentga bergan.';

const FIELDS: Record<FieldName, string> = {
  name: 'Joyning nomi',
  kind: 'Joyning turi',
  point: 'Xaritadagi joyi',
  address: 'Manzil',
  district_id: 'Tuman',
  owner_name: 'Restoran egasining ismi',
  owner_phone: 'Restoran egasining telefoni',
  tin: 'STIR',
  menu: 'Menyu',
  work: 'Ish tartibi',
};
const PARTS: Record<string, string> = {
  'work.delivery_fee': 'Yetkazish narxi',
  'work.open': 'Ish vaqti',
  'work.close': 'Ish vaqti',
  'work.staff.name': 'Xodimning ismi',
  'work.staff.phone': 'Xodimning telefoni',
};
const OF_DISH: Record<string, string> = { name: 'nomi', price: 'narxi', category_id: 'turi' };

/** What the server found wrong ("menu.1.price" of what was sent), as the agent knows it: which dish, which line. */
export function wrongWords(paths: string[], body: Record<string, unknown>): string {
  const names = paths.map((path) => {
    const [field, at, part] = path.split('.');
    const dish = field === 'menu' ? (body.menu as { name: string }[] | undefined)?.[Number(at)] : undefined;
    return dish ? `"${dish.name}" taomining ${OF_DISH[part] ?? "ma'lumoti"}` : (PARTS[path] ?? FIELDS[field as FieldName] ?? 'Yozilganlar');
  });
  return `${[...new Set(names.length > 0 ? names : ['Yozilganlar'])].slice(0, 3).join(', ')} qabul qilinmadi. Tekshirib, to'g'rilang.`;
}
