import { describe, expect, it } from 'vitest';
import { StaffApiError } from '../api/errors';
import type { PausableBranch } from '../api/pause';
import { partnerFixture } from '../test/partnerFixtures';
import { branchTime, PAUSE_TEXTS, pauseLeftText, pauseLengthLabel, pauseMinutes, pauseOutcome, pauseRefusalText } from './pause';

const [PAUSED, OPEN] = partnerFixture('branches.list').response.data as unknown as [PausableBranch, PausableBranch];
const refusal = (name: string) => new StaffApiError(partnerFixture(name).status, partnerFixture(name).response);

describe('the texts of a pause', () => {
  it('are written in all three languages with the same placeholders', () => {
    const names = (text: string) => [...text.matchAll(/\{\{(\w+)\}\}/g)].map((match) => match[1]).sort();
    for (const [key, text] of Object.entries(PAUSE_TEXTS)) {
      expect(text.uz, `${key} uz is Latin`).toMatch(/^[^А-Яа-яЁё]+$/);
      expect(text.ru, `${key} ru is Cyrillic`).toMatch(/[А-Яа-яЁё]/);
      expect(text.en, `${key} en is Latin`).toMatch(/^[^А-Яа-яЁё]+$/);
      expect(names(text.ru), key).toEqual(names(text.uz));
      expect(names(text.en), key).toEqual(names(text.uz));
    }
  });

  it('say the end by the clock on the wall of the branch, not of this device', () => {
    const until = '2027-01-15T18:00:00.000Z';
    expect(branchTime(until, PAUSED.working_hours)).toBe('23:00');
    expect(branchTime(until, { ...PAUSED.working_hours, timezone: 'Asia/Tokyo' })).toBe('03:00');
    expect(branchTime(until, { ...PAUSED.working_hours, timezone: 'Mars/Base' })).toMatch(/^\d\d:\d\d$/);
  });

  it('count what is left from the time at the server, and say nothing about it when that is not known', () => {
    const now = Date.parse('2027-01-15T08:00:00.000Z');
    const left = (until: string) => pauseLeftText(until, now, 'uz');
    expect(left('2027-01-15T08:30:00.000Z')).toBe('30 daqiqa qoldi');
    expect(left('2027-01-15T09:30:04.000Z')).toBe('1 soat 30 daqiqa qoldi');
    expect(left('2027-01-15T08:00:04.000Z')).toBe('1 daqiqa qoldi');
    expect(left('2027-01-15T08:00:00.000Z')).toBe('Pauza tugadi, hozir ochiladi');
    expect(left('2027-01-15T07:59:00.000Z')).toBe('Pauza tugadi, hozir ochiladi');
    expect(pauseLeftText('2027-01-15T08:30:00.000Z', null, 'uz')).toBeNull();
  });

  it('name the lengths', () => {
    expect([15, 60, 120].map((minutes) => pauseMinutes(minutes, 'uz'))).toEqual(['15 daqiqa', '1 soat', '2 soat']);
    expect(pauseLengthLabel('until_close', OPEN.working_hours, 'en')).toBe('Until the branch closes (23:00)');
  });

  it.each([
    ['pause.start.409.branch_not_open', /закрыт вручную/],
    ['pause.start.422.no_closing_time', /круглосуточно/],
    ['pause.start.422.outside_hours', /не рабочее время/],
    ['pause.start.404.not_found', /не найден/],
    ['error.403.partner_app_off', /не включена/],
    ['error.403.forbidden', /нет права/],
    ['error.429.too_many_requests', /Слишком много/],
  ])('say the refusal %s in the language of the screen', (name, words) => {
    expect(pauseRefusalText(refusal(name), 'ru')).toMatch(words);
  });

  it('say how the branch is after a press, not what was asked for', () => {
    const answer = (name: string) => ({ kind: 'done', answer: partnerFixture(name).response.data }) as unknown as Parameters<typeof pauseOutcome>[0];
    const end = { length: null };
    expect(pauseOutcome(answer('pause.start'), { length: 30 }, OPEN, 'uz')).toEqual({ ok: true, text: 'Yunusobod: 13:30 gacha pauza.' });
    expect(pauseOutcome(answer('pause.end'), end, PAUSED, 'uz')).toEqual({ ok: true, text: 'Chilonzor ochildi, buyurtma qabul qiladi.' });
    expect(pauseOutcome(answer('pause.end.not_paused'), end, PAUSED, 'uz')).toMatchObject({ ok: false, text: expect.stringContaining("qo'lda yopilgan") });
  });

  it('claim nothing after an answer that never came', () => {
    const unanswered = (branch: PausableBranch | null | undefined) => ({ kind: 'unanswered' as const, branch });
    expect(pauseOutcome(unanswered(PAUSED), { length: 30 }, { ...PAUSED, pause: null }, 'uz')).toEqual({ ok: true, text: "Javob kelmadi, holat qayta o'qildi. Chilonzor: 13:30 gacha pauza." });
    // Paused until then before the press too: whether the new end was taken is not known
    expect(pauseOutcome(unanswered(PAUSED), { length: 120 }, PAUSED, 'uz')).toMatchObject({ ok: false, text: expect.stringContaining("Kerak bo'lsa, yana bosing.") });
    expect(pauseOutcome(unanswered(PAUSED), { length: null }, PAUSED, 'uz')).toMatchObject({ ok: false, text: expect.stringContaining('13:30 gacha pauza') });
    expect(pauseOutcome(unanswered(undefined), { length: 30 }, OPEN, 'uz')).toMatchObject({ ok: false, text: expect.stringContaining("noma'lum") });
    expect(pauseOutcome(unanswered(null), { length: 30 }, OPEN, 'uz')).toMatchObject({ ok: false, text: expect.stringContaining('topilmadi') });
  });
});
