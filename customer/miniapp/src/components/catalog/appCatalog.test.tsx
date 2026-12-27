import { act, createEvent, fireEvent, render, screen } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { platform } from '../../platform';
import { makeProduct, makeVariant } from '../../test/factories';
import HeroPromoSlider from '../HeroPromoSlider';
import ProductSheet from '../ProductSheet';
import { SearchField } from './SearchField';

// C1-W4: what only the installed app does on the catalogue, and that Telegram stays as it was. The unit tests run the
// Telegram build's platform; "the app" here is the same object with the app's two answers.
vi.mock('../../lib/telegram', () => ({ hapticFeedback: vi.fn(), tg: { initDataUnsafe: {} } }));

const device = platform as { kind: string; features: { sheetSwipeToClose: boolean } };

const { kind, features } = device;
afterEach(() => void Object.assign(device, { kind, features }));
const inApp = () => Object.assign(device, { kind: 'app', features: { ...device.features, sheetSwipeToClose: true } });

describe('the search field', () => {
  const field = () => {
    render(<SearchField value="lavash" onChange={vi.fn()} placeholder="Qidirish" />);
    const input = screen.getByRole('textbox');
    input.focus();
    return input;
  };

  it('shows the "Search" key and, in the app, that key puts the keyboard away', () => {
    inApp();
    const input = field();
    expect(input).toHaveAttribute('enterkeyhint', 'search');
    fireEvent.keyDown(input, { key: 'Enter' });
    expect(input).not.toHaveFocus();
  });

  it('not while a word is still being composed, nor for another key', () => {
    inApp();
    const input = field();
    const composing = createEvent.keyDown(input, { key: 'Enter' });
    Object.defineProperty(composing, 'isComposing', { value: true });
    fireEvent(input, composing);
    fireEvent.keyDown(input, { key: 'a' });
    expect(input).toHaveFocus();
  });

  it('in Telegram the key does what it did: nothing', () => {
    const input = field();
    fireEvent.keyDown(input, { key: 'Enter' });
    expect(input).toHaveFocus();
  });
});

describe('the banner', () => {
  const promos = [1, 2].map((id) => ({ id, title: `P${id}`, image_url: null, store_uuid: null, product_id: null }));
  const show = () => render(<MemoryRouter><HeroPromoSlider promos={promos} /></MemoryRouter>).container.innerHTML;

  it('moves lightly in the app: short, and nothing but transforms and colours', () => {
    inApp();
    const html = show();
    expect(html).toContain('duration-300');
    expect(html).not.toContain('duration-700');
    expect(html).not.toContain('transition-all');
  });

  it('moves as before in Telegram', () => {
    const html = show();
    expect(html).toContain('duration-700');
    expect(html).toContain('transition-all');
  });
});

describe('swiping the dish sheet down', () => {
  const touch = (y: number, x = 100) => ({ touches: [{ clientX: x, clientY: y, identifier: 1 }] });
  const open = () => {
    const onClose = vi.fn();
    render(<ProductSheet isOpen product={makeProduct({ variants: [makeVariant()] })} onAdd={vi.fn()} onClose={onClose} />);
    return { onClose, panel: screen.getByRole('dialog') };
  };
  // Slowly: the speed is another test's
  const swipe = (panel: HTMLElement, moves: Array<[y: number, x?: number]>, ms = 300) => {
    let now = 1000;
    vi.spyOn(performance, 'now').mockImplementation(() => now);
    fireEvent.touchStart(panel, touch(200));
    for (const [y, x] of moves) {
      now += ms;
      fireEvent.touchMove(panel, touch(y, x));
    }
    now += ms;
    act(() => void fireEvent.touchEnd(panel, { touches: [] }));
  };

  it('closes it in the app', () => {
    inApp();
    const { panel, onClose } = open();
    swipe(panel, [[220], [260], [330]]);
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it('goes with the finger, and a short pull lets it back', () => {
    inApp();
    const { panel, onClose } = open();
    fireEvent.touchStart(panel, touch(200));
    fireEvent.touchMove(panel, touch(220));
    fireEvent.touchMove(panel, touch(250));
    expect(panel.style.translate).toBe('0 50px');
    fireEvent.touchCancel(panel, { touches: [] });
    expect(panel.style.translate).toBe('');
    swipe(panel, [[220], [250]]);
    expect(onClose).not.toHaveBeenCalled();
    expect(panel.style.translate).toBe('');
  });

  it('a short quick flick closes it', () => {
    inApp();
    const { panel, onClose } = open();
    swipe(panel, [[220], [250]], 20);
    expect(onClose).toHaveBeenCalledTimes(1);
  });

  it.each([
    ['up', [[180], [100]]],
    ['sideways', [[210, 160], [330, 300]]],
  ] as Array<[string, Array<[number, number?]>]>)('%s is not it', (_name, moves) => {
    inApp();
    const { panel, onClose } = open();
    swipe(panel, moves);
    expect(onClose).not.toHaveBeenCalled();
    expect(panel.style.translate).toBe('');
  });

  it('content that is scrolled down is scrolled back first', () => {
    inApp();
    const { panel, onClose } = open();
    Object.defineProperty(panel, 'scrollTop', { configurable: true, value: 40 });
    swipe(panel, [[220], [260], [400]]);
    expect(onClose).not.toHaveBeenCalled();
  });

  it('two fingers are not a swipe', () => {
    inApp();
    const { panel, onClose } = open();
    fireEvent.touchStart(panel, touch(200));
    fireEvent.touchMove(panel, { touches: [touch(300).touches[0], { clientX: 5, clientY: 5, identifier: 2 }] });
    fireEvent.touchEnd(panel, { touches: [] });
    expect(onClose).not.toHaveBeenCalled();
  });

  it('does nothing in Telegram', () => {
    const { panel, onClose } = open();
    swipe(panel, [[220], [260], [330]]);
    expect(onClose).not.toHaveBeenCalled();
    expect(panel.style.translate).toBe('');
  });
});
