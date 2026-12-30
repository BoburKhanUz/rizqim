import { describe, expect, it } from 'vitest';
import { fleetLine, type OrderFleet } from './fleet';

const fleet = (state: string, over: Partial<OrderFleet> = {}): OrderFleet => ({ state, text: '', name: null, phone: null, ...over });
const WHERE = ['Amir Temur 1', '+998901234567'];

describe('fleetLine', () => {
  it('says whose turn it is to bring the order', () => {
    expect(fleetLine(fleet('searching'), 'uz', WHERE)).toBe('RIZQIM kuryeri qidirilmoqda');
    expect(fleetLine(fleet('found', { name: 'Jasur', phone: '+998935550011' }), 'uz')).toBe('RIZQIM kuryeri: Jasur, +998935550011');
    expect(fleetLine(fleet('found'), 'ru')).toBe('Курьер RIZQIM');
    expect(fleetLine(fleet('yours'), 'uz')).toBe("Kuryer topilmadi, o'zingiz yetkazing");
    expect(fleetLine(fleet('yours'), 'uz', WHERE)).toBe("Kuryer topilmadi, o'zingiz yetkazing: Amir Temur 1, +998901234567");
    expect(fleetLine(fleet('yours'), 'en', [null, undefined])).toBe('No courier found, deliver it yourself');
  });

  it('is nothing for an order brought as ever, or a state it does not know', () => {
    expect([fleetLine(undefined, 'uz'), fleetLine(null, 'uz'), fleetLine(fleet('yandex'), 'uz')]).toEqual([null, null, null]);
  });
});
