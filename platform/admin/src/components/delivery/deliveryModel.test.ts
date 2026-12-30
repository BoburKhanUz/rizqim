import { describe, expect, it } from 'vitest';
import type { FleetTariff } from '@/lib/api/delivery';
import { day, exampleOf, percentOf, readTariff, tariffForm, thisWeek } from './deliveryModel';

const TARIFF: FleetTariff = { version: 1, base_fee: '13500.00', included_km: '2.0', per_km_fee: '2500.00', max_fee: '31500.00', busy_factor: '1.20', busy_hours: [{ from: '12:00', to: '14:00' }], courier_share: '85.00', created_at: null };

describe('deliveryModel', () => {
  it('reads a tariff into the form and the same numbers out of it', () => {
    const form = tariffForm(TARIFF);
    expect(form).toEqual({ base: '13500', included: '2', perKm: '2500', max: '31500', share: '85', busyPercent: '20', busyHours: [{ from: '12:00', to: '14:00' }] });
    expect(readTariff(form).input).toEqual({ base_fee: 13500, included_km: 2, per_km_fee: 2500, max_fee: 31500, busy_factor: 1.2, busy_hours: [{ from: '12:00', to: '14:00' }], courier_share: 85 });
    expect(percentOf('1.00')).toBe(0);
    expect(percentOf('1.05')).toBe(5);
    expect(percentOf('2.5')).toBe(150);
  });

  it('says what is wrong in the form, and asks for no percent without busy hours', () => {
    expect(readTariff({ base: '13 250', included: '2,55', perKm: '', max: '12000', share: '101', busyPercent: '0', busyHours: [{ from: '12:00', to: '' }] }).problems).toEqual({
      base: 'delivery_err_step', included: 'delivery_err_number', perKm: 'delivery_err_number', share: 'delivery_err_number', busyPercent: 'delivery_err_number', busyHours: 'delivery_err_hours',
    });
    expect(readTariff({ ...tariffForm(TARIFF), busyPercent: '', busyHours: [] }).input?.busy_factor).toBe(1);
    expect(readTariff({ ...tariffForm(TARIFF), max: '13000' }).problems).toEqual({ max: 'delivery_err_max' });
  });

  // The same numbers as DistanceFee: 13 500 + 1.5 × 2 500 = 17 250 → 17 500; busy × 1.2 = 20 700 → 20 500
  it('counts the example as the server prices an order', () => {
    const input = readTariff(tariffForm(TARIFF)).input!;
    expect(exampleOf(input)).toEqual({ km: '3,5', fee: '17500.00', courier: '14875.00' });
    expect(exampleOf(input, true)).toEqual({ km: '3,5', fee: '20500.00', courier: '17425.00' });
    expect(exampleOf({ ...input, max_fee: 15000 }).fee).toBe('15000.00');
    expect(exampleOf({ ...input, courier_share: 33.33 }).courier).toBe('5832.75');
  });

  it('starts the week on Monday, by the clock of Tashkent', () => {
    // Sunday 21:00 in London is Monday in Tashkent
    expect(thisWeek(new Date('2026-10-25T21:00:00Z'))).toEqual({ from: '2026-10-26', to: '2026-10-26' });
    expect(thisWeek(new Date('2026-10-25T10:00:00Z'))).toEqual({ from: '2026-10-19', to: '2026-10-25' });
    expect(day('2026-10-26')).toMatch(/^26-okt/);
  });
});
