import { describe, expect, it } from 'vitest';
import { addMoney, cashMoney, moneyToType, signOf, typedMoney } from './money';

const plain = (text: string) => text.replace(/\s/g, ' ');

describe('amounts of the couriers’ accounts', () => {
  it('reads what a person types as the exact decimal string', () => {
    for (const [typed, sent] of [
      ['85 000', '85000.00'],
      ['85000', '85000.00'],
      ['85\u00a0000,5', '85000.50'],
      ['1500.05', '1500.05'],
      ['85,000', '85000.00'],
      ['1,250,000.50', '1250000.50'],
      ['85,00', '85.00'],
      ['007', '7.00'],
      ['0', '0.00'],
      ['9999999999', '9999999999.00'],
    ] as const) {
      expect(typedMoney(typed), typed).toBe(sent);
    }
    for (const typed of ['', ' ', '-5', '85.000', '1,2345', '12345678901', 'ming', '1.5.5', '5 so\'m']) expect(typedMoney(typed), typed).toBeNull();
  });

  it('shows tiyin only when there are some, and types back what the server sent', () => {
    expect(plain(cashMoney('85000.00', 'uz'))).toBe("85 000 so'm");
    expect(plain(cashMoney('-1500.50', 'uz'))).toBe("-1 500,50 so'm");
    expect(plain(cashMoney('1500.05', 'en'))).toBe('1,500.05 UZS');
    expect(plain(cashMoney('-0.40', 'ru'))).toBe('-0,40 сум');
    for (const amount of ['85000.00', '1500.05', '0.40', '9999999999.00']) expect(typedMoney(moneyToType(amount))).toBe(amount);
  });

  it('adds without losing a tiyin', () => {
    expect(addMoney('0.10', '0.20')).toBe(0.3);
    expect(addMoney('85000.00', '85000.00', -1)).toBe(0);
    expect([signOf('-0.01'), signOf('0.00'), signOf('60000.00')]).toEqual([-1, 0, 1]);
  });
});
