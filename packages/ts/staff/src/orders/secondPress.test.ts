import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { ignoreSecondPress } from './secondPress';

const pressed = vi.fn();
let strip: HTMLElement;
let next: HTMLElement;

const press = (target: HTMLElement, clientX: number, clientY: number, detail = 1): MouseEvent => {
  const event = new MouseEvent('click', { bubbles: true, cancelable: true, clientX, clientY, detail });
  target.dispatchEvent(event);
  return event;
};

beforeEach(() => {
  vi.useFakeTimers();
  pressed.mockClear();
  document.body.innerHTML = '<div id="strip"><button>seen</button></div><button id="next">next</button>';
  strip = document.getElementById('strip')!;
  next = document.getElementById('next')!;
  next.addEventListener('click', pressed);
  strip.addEventListener('click', pressed);
});
afterEach(() => {
  // The press that takes the guard away
  vi.advanceTimersByTime(600);
  press(document.body, 0, 0);
  vi.useRealTimers();
});

it('the second half of a double press does not press what has moved under the finger', () => {
  ignoreSecondPress(press(strip.querySelector('button')!, 100, 200), strip);
  pressed.mockClear();
  expect(press(next, 104, 197).defaultPrevented).toBe(true);
  expect(pressed).not.toHaveBeenCalled();
});

it('a press on the strip, elsewhere, or later counts', () => {
  ignoreSecondPress(press(strip.querySelector('button')!, 100, 200), strip);
  pressed.mockClear();
  press(strip, 100, 200);
  press(next, 100, 260);
  vi.advanceTimersByTime(600);
  press(next, 100, 200);
  expect(pressed).toHaveBeenCalledTimes(3);
});

it('a key press has no spot: nothing is ignored after it', () => {
  ignoreSecondPress(press(strip.querySelector('button')!, 0, 0, 0), strip);
  pressed.mockClear();
  press(next, 0, 0, 0);
  expect(pressed).toHaveBeenCalledTimes(1);
});

it('the first press after the moment takes the guard away', () => {
  const taken = vi.spyOn(window, 'removeEventListener');
  ignoreSecondPress(press(strip.querySelector('button')!, 100, 200), strip);
  press(next, 100, 200);
  expect(taken).not.toHaveBeenCalled();
  vi.advanceTimersByTime(600);
  press(next, 100, 200);
  expect(taken).toHaveBeenCalledTimes(1);
});

it('leaves nothing running that would go off after the page has gone', () => {
  ignoreSecondPress(press(strip.querySelector('button')!, 100, 200), strip);
  expect(vi.getTimerCount()).toBe(0);
});
