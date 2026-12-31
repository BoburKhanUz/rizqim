import { describe, expect, it } from 'vitest';
import { keyboardState, type KeyboardInput } from './keyboard';

const input = (more: Partial<KeyboardInput> = {}): KeyboardInput => ({ native: { open: false, height: 0 }, typing: false, base: 780, inner: 780, visual: 780, ...more });

describe('keyboardState', () => {
  it.each([
    ['nothing is open', input(), { open: false, height: 0 }],
    ['a field has the focus, no keyboard yet', input({ typing: true }), { open: false, height: 0 }],
    // The shell resizes the page (adjustResize): open, and nothing of the page is covered
    ['the page was made smaller for it', input({ typing: true, inner: 480, visual: 480 }), { open: true, height: 0 }],
    ['the shell says so and the page was made smaller', input({ native: { open: true, height: 300 }, inner: 480, visual: 480 }), { open: true, height: 0 }],
    // The shell does not resize the page: the keyboard lies over it
    ['the shell says so and the page kept its size', input({ native: { open: true, height: 300 } }), { open: true, height: 300 }],
    ['only the visible part became smaller', input({ typing: true, visual: 480 }), { open: true, height: 300 }],
    // iOS moved the visible part down to the field: less of the keyboard is below the page's bottom
    ['the visible part was moved down', input({ typing: true, visual: 480, offset: 120 }), { open: true, height: 180 }],
    // Telegram on an iPhone may lay the keyboard over the page and tell only its own height, by viewportChanged
    ['only Telegram says that less is seen', input({ typing: true, reported: 480 }), { open: true, height: 300 }],
    ['Telegram and the visible part say the same', input({ typing: true, visual: 480, reported: 480 }), { open: true, height: 300 }],
    ['Telegram says it and made the page smaller', input({ typing: true, inner: 480, visual: 480, reported: 480 }), { open: true, height: 0 }],
    ['Telegram has not said it yet', input({ typing: true, inner: 480, visual: 480, reported: 780 }), { open: true, height: 0 }],
    ['the panel is half open and nothing is typed', input({ reported: 400 }), { open: false, height: 0 }],
    // Not a keyboard: a split screen, or the browser's own bars
    ['the page is smaller without a field', input({ inner: 480, visual: 480 }), { open: false, height: 0 }],
    ['a few pixels less while typing', input({ typing: true, inner: 724, visual: 724 }), { open: false, height: 0 }],
  ] as const)('%s', (_name, state, expected) => {
    expect(keyboardState(state)).toEqual(expected);
  });
});
