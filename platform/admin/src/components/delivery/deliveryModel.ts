import { formatDate } from '@rizqim/ui';
import type { MessageKey } from '@/i18n';
import type { BusyHours, CourierState, FleetTariff, PayoutListRow, Period, TariffInput } from '@/lib/api/delivery';

export const DELIVERY_TABS = ['today', 'couriers', 'payouts', 'zones'] as const;
export type DeliveryTab = (typeof DELIVERY_TABS)[number];

export const COURIER_TONE: Record<CourierState, 'success' | 'warning' | 'danger'> = { new: 'warning', approved: 'success', blocked: 'danger' };
export const LIST_TONE: Record<PayoutListRow['state'], 'success' | 'warning' | 'neutral'> = { pending: 'warning', approved: 'success', rejected: 'neutral' };

// --- Days --------------------------------------------------------------------------------------------------------------

// "2026-10-20" as "20-okt": the day itself, whatever the browser's time zone
export function day(value: string): string {
  const [year, month, date] = value.split('-').map(Number);
  return formatDate(new Date(year!, month! - 1, date), 'uz');
}

export const periodText = (row: { period_from: string; period_to: string }): string => `${day(row.period_from)} – ${day(row.period_to)}`;

// This week in Tashkent, Monday to today
export function thisWeek(now = new Date()): Period {
  const to = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Tashkent' }).format(now);
  const monday = new Date(`${to}T00:00:00Z`);
  monday.setUTCDate(monday.getUTCDate() - ((monday.getUTCDay() + 6) % 7));
  return { from: monday.toISOString().slice(0, 10), to };
}

// --- A tariff as it is typed ----------------------------------------------------------------------------------------------

export interface TariffForm {
  base: string;
  included: string;
  perKm: string;
  max: string;
  share: string;
  // How much a busy hour adds, percent ("20" is the server's factor 1.2)
  busyPercent: string;
  busyHours: BusyHours[];
}

export type TariffField = 'base' | 'included' | 'perKm' | 'max' | 'share' | 'busyPercent' | 'busyHours';

const plain = (value: string): string => String(Number(value)).replace('.', ',');
// "1.20" → 20, without going through a float
export const percentOf = (factor: string): number => {
  const [whole, part = ''] = factor.split('.');
  return Number(whole) * 100 + Number(part.padEnd(2, '0').slice(0, 2)) - 100;
};

export const tariffForm = (tariff: FleetTariff | undefined): TariffForm => ({
  base: tariff ? plain(tariff.base_fee) : '',
  included: tariff ? plain(tariff.included_km) : '',
  perKm: tariff ? plain(tariff.per_km_fee) : '',
  max: tariff ? plain(tariff.max_fee) : '',
  share: tariff ? plain(tariff.courier_share) : '85',
  busyPercent: tariff && tariff.busy_hours.length > 0 ? String(percentOf(tariff.busy_factor)) : '20',
  busyHours: tariff?.busy_hours ?? [],
});

const FEE_STEP = 500;

// The numbers for the server, or which of them are wrong. The server checks again and prices every order itself.
export function readTariff(form: TariffForm): { input: TariffInput | null; problems: Partial<Record<TariffField, MessageKey>> } {
  const problems: Partial<Record<TariffField, MessageKey>> = {};
  const read = (field: Exclude<TariffField, 'busyHours'>, pattern: RegExp, ok: (value: number) => boolean): number => {
    const text = form[field].replace(/[\s ]/g, '').replace(',', '.');
    const value = pattern.test(text) ? Number(text) : NaN;
    if (Number.isNaN(value) || !ok(value)) problems[field] = 'delivery_err_number';
    return value;
  };
  const som = /^\d{1,7}$/;
  const base = read('base', som, (value) => value > 0);
  const included = read('included', /^\d{1,3}(\.\d)?$/, (value) => value <= 100);
  const perKm = read('perKm', som, () => true);
  const max = read('max', som, (value) => value > 0);
  const share = read('share', /^\d{1,3}(\.\d{1,2})?$/, (value) => value <= 100);
  if (!problems.base && base % FEE_STEP !== 0) problems.base = 'delivery_err_step';
  if (!problems.max && max % FEE_STEP !== 0) problems.max = 'delivery_err_step';
  else if (!problems.max && !problems.base && max < base) problems.max = 'delivery_err_max';
  const busy = form.busyHours.length > 0;
  const percent = busy ? read('busyPercent', /^\d{1,3}$/, (value) => value > 0 && value <= 200) : 0;
  if (form.busyHours.some((hours) => !hours.from || !hours.to || hours.from === hours.to)) problems.busyHours = 'delivery_err_hours';
  if (Object.keys(problems).length > 0) return { input: null, problems };
  return {
    input: { base_fee: base, included_km: included, per_km_fee: perKm, max_fee: max, busy_factor: (100 + percent) / 100, busy_hours: form.busyHours, courier_share: share },
    problems,
  };
}

export interface Example {
  km: string;
  // Decimal strings, as the server writes money
  fee: string;
  courier: string;
}

// What a way of a kilometre and a half past the included ones costs, counted as App\Domain\Delivery\DistanceFee counts it:
// (base + per km × the km past the included ones) × busy, to the nearest 500 so'm, at most the highest fee. Whole numbers only:
// tenths of a km, hundredths of the factor and of the share.
export function exampleOf(input: TariffInput, busy = false): Example {
  const includedTenths = Math.round(input.included_km * 10);
  const paidTenths = 15;
  const thousandths = (input.base_fee * 10 + paidTenths * input.per_km_fee) * (busy ? Math.round(input.busy_factor * 100) : 100);
  const step = FEE_STEP * 1000;
  const fee = Math.min(input.max_fee, Math.floor((thousandths + step / 2) / step) * FEE_STEP);
  const tiyin = Math.floor((fee * Math.round(input.courier_share * 100) + 50) / 100);
  return { km: String((includedTenths + paidTenths) / 10).replace('.', ','), fee: `${fee}.00`, courier: `${Math.floor(tiyin / 100)}.${String(tiyin % 100).padStart(2, '0')}` };
}
