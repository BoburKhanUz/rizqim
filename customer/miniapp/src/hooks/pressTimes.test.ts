import { beforeEach, expect, it, vi } from 'vitest';
import { isEarly, noteAction, notePress, timeOfPress } from './pressTimes';

const NOW = 50_000;
beforeEach(() => {
  vi.spyOn(performance, 'now').mockReturnValue(NOW);
});

it("a press is as old as its event says, unless that is no time of the page's clock", () => {
  expect(timeOfPress({ timeStamp: NOW - 800 })).toBe(NOW - 800);
  for (const timeStamp of [0, -5, NaN, Infinity, NOW + 1, 1_767_000_000_000, NOW - 5_000, 7]) expect(timeOfPress({ timeStamp }), `${timeStamp}`).toBe(NOW);
  expect(timeOfPress()).toBe(NOW);
});

it('the main button: early is what was pressed early, not what is heard early', () => {
  notePress(NOW - 900);
  expect(isEarly(NOW - 650)).toBe(true);
  expect(isEarly(NOW)).toBe(false);
  noteAction('one');
  noteAction('two'); // now
  expect(isEarly(NOW - 100)).toBe(true);
  expect(isEarly(NOW + 700)).toBe(false);
});
