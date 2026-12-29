import { describe, expect, it } from 'vitest';
import { pickupForLaterWords, type PickupForLater } from './pickup';

const NOW = Date.parse('2026-12-29T12:00:00+05:00');
const pickup = (over: Partial<PickupForLater> = {}): PickupForLater => ({
  pickup_at: '2026-12-29T12:00:00.000Z',
  kitchen_fire_at: '2026-12-29T11:30:00.000Z',
  kitchen_fired_at: null,
  waiting: true,
  local_time: '29.12 17:00',
  ...over,
});

describe('a pickup for later', () => {
  it('says for when it is and when to start cooking', () => {
    expect(pickupForLaterWords({ status: 'new', pickup: pickup() }, 'uz', NOW)).toEqual({ forTime: 'Bugun 17:00 ga', cook: 'Tayyorlashni 16:30 da boshlang' });
    expect(pickupForLaterWords({ status: 'accepted', pickup: pickup() }, 'ru', NOW)).toEqual({ forTime: 'На сегодня, 17:00', cook: 'Начните готовить: 16:30' });
    expect(pickupForLaterWords({ status: 'new', pickup: pickup() }, 'en', NOW)?.forTime).toBe('For today, 17:00');
  });

  it('names another day', () => {
    const tomorrow = pickup({ local_time: '30.12 10:00', kitchen_fire_at: '2026-12-30T04:30:00.000Z' });
    expect(pickupForLaterWords({ status: 'new', pickup: tomorrow }, 'uz', NOW)).toEqual({ forTime: 'Ertaga 10:00 ga', cook: 'Tayyorlashni 30.12, 09:30 da boshlang' });
    expect(pickupForLaterWords({ status: 'new', pickup: pickup({ local_time: '02.01 10:00' }) }, 'uz', NOW)?.forTime).toBe('02.01, 10:00 ga');
  });

  it('says nothing of cooking once it is time, cooked or closed, and nothing at all of an ordinary order', () => {
    const later = Date.parse('2026-12-29T16:31:00+05:00');
    expect(pickupForLaterWords({ status: 'accepted', pickup: pickup() }, 'uz', later)?.cook).toBeNull();
    expect(pickupForLaterWords({ status: 'ready', pickup: pickup() }, 'uz', NOW)?.cook).toBeNull();
    expect(pickupForLaterWords({ status: 'accepted', pickup: pickup({ kitchen_fired_at: '2026-12-29T07:00:00.000Z' }) }, 'uz', NOW)?.cook).toBeNull();
    expect(pickupForLaterWords({ status: 'new', pickup: null }, 'uz', NOW)).toBeNull();
    expect(pickupForLaterWords({ status: 'new' }, 'uz', NOW)).toBeNull();
  });
});
