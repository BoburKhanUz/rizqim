import { afterEach, beforeEach, expect, it, vi } from 'vitest';
import { guardPresses } from './pressGuard';

const taken = vi.fn();
let now = 1_000_000;
let stop: () => void;

// jsdom measures nothing: where a control stands is written on it
function draw(html: string) {
  document.body.innerHTML = html;
  for (const element of document.querySelectorAll<HTMLElement>('a, button')) {
    const [x, y] = (element.dataset.at ?? '0,0').split(',').map(Number);
    element.getBoundingClientRect = () => new DOMRect(x, y, 100, 50);
    element.addEventListener('click', (event) => {
      event.preventDefault();
      taken(element.id);
    });
  }
}
// In the middle of the control, or where the finger is; `madeAt`: when it was made, where the page hears it later
function press(id: string, { detail = 1, madeAt = now, at }: { detail?: number; madeAt?: number; at?: [number, number] } = {}) {
  const element = document.getElementById(id)!;
  const { x, y, width, height } = element.getBoundingClientRect();
  const [clientX, clientY] = at ?? [x + width / 2, y + height / 2];
  const event = new MouseEvent('click', { bubbles: true, cancelable: true, detail, clientX, clientY });
  Object.defineProperty(event, 'timeStamp', { value: madeAt });
  element.dispatchEvent(event);
}
const dock = (html: string) => `<button id="page" data-at="0,560">Sahifa</button><div data-press-guard>${html}</div>`;
const NOTICE = dock('<button id="close" data-at="0,600">x</button><button id="order" data-at="0,540">Buyurtma 37 000</button>');
const CLOSED = dock('<button id="order" data-at="0,600">Buyurtma 37 000</button>');

beforeEach(() => {
  now += 10_000;
  vi.spyOn(performance, 'now').mockImplementation(() => now);
  taken.mockClear();
  stop = guardPresses();
});
afterEach(() => stop());

it('a press for what has moved under the finger is not taken for 700 ms, and does not start the time again', () => {
  draw(NOTICE);
  press('close');
  draw(CLOSED);
  for (const wait of [300, 399]) {
    now += wait;
    press('order');
  }
  expect(taken.mock.calls).toEqual([['close']]);
  now += 1;
  press('order');
  expect(taken).toHaveBeenLastCalledWith('order');
});

it('nor is one for what has appeared, or does something else, since any press of that time', () => {
  draw(dock('<button id="main" data-at="0,600">Tayyor</button>'));
  press('main');
  draw(dock('<button id="main" data-at="0,540">Buyurtma</button><a id="tab" href="/orders" data-at="0,600">Buyurtmalar</a>'));
  now += 300;
  press('page'); // elsewhere, and after the change: the first press still counts
  now += 100;
  press('tab');
  draw(dock('<button id="main" data-at="0,600">Buyurtma</button>'));
  press('main');
  expect(taken.mock.calls).toEqual([['main'], ['page']]);
});

it('what stays as it was answers at once, also with another number on a link', () => {
  const tabs = (count: number) => dock(`<a id="orders" href="/orders" data-at="0,600">Buyurtmalar</a><a id="cart" href="/cart" data-at="100,600">Savat ${count}</a>`);
  draw(tabs(1));
  press('orders');
  draw(tabs(2));
  now += 80;
  press('cart');
  now += 80;
  press('orders');
  expect(taken).toHaveBeenCalledTimes(3);
});

it('the keyboard and a screen reader are never held back, and other parts of the page neither', () => {
  draw(NOTICE);
  press('close');
  draw(CLOSED);
  now += 50;
  press('order', { detail: 0 });
  press('page');
  expect(taken.mock.calls.flat()).toEqual(['close', 'order', 'page']);
});

it('the counter and the button beside it answer at once: only the numbers on them change', () => {
  const bar = (count: number) => dock(`<button id="less" data-at="0,600" aria-label="Kamaytirish">-</button><button id="more" data-at="100,600" aria-label="Ko'paytirish">+</button><button id="add" data-at="200,600">Savatga ${count * 25} 000 so'm</button>`);
  draw(bar(3));
  for (const [id, count] of [['more', 4], ['more', 5], ['less', 4], ['add', 4]] as const) {
    press(id);
    draw(bar(count));
    now += 100;
  }
  expect(taken.mock.calls.flat()).toEqual(['more', 'more', 'less', 'add']);
});

it('counts from the moment the finger was down, however late the page hears it', () => {
  draw(NOTICE);
  const first = now;
  press('close');
  draw(CLOSED);
  now += 900; // frozen: the second tap was made 250 ms after the first
  press('order', { madeAt: first + 250 });
  expect(taken.mock.calls.flat()).toEqual(['close']);

  now += 10_000;
  draw(NOTICE);
  press('close', { madeAt: now - 300 }); // heard 300 ms late
  draw(CLOSED);
  now += 450;
  press('order');
  expect(taken.mock.calls.flat()).toEqual(['close', 'close', 'order']);
});

it('a press far from the one before is not the second tap of it', () => {
  const page = '<button id="plus" data-at="250,300">+</button>';
  draw(page + dock(''));
  press('plus');
  draw(page + dock('<a id="bar" href="/cart" data-at="100,600">Savat</a>'));
  now += 250;
  press('bar');
  expect(taken.mock.calls.flat()).toEqual(['plus', 'bar']);

  now += 10_000;
  draw(NOTICE);
  press('close', { at: [50, 625] });
  draw(CLOSED);
  now += 250;
  press('order', { at: [50 + 47, 625] });
  press('order', { at: [50 + 49, 625] });
  expect(taken.mock.calls.flat()).toEqual(['plus', 'bar', 'close', 'order']);
});
