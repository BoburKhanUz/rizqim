import { describe, expect, it } from 'vitest';
import { belowScreen, keyboardState, type KeyboardInput } from './keyboard';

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

describe('belowScreen: a panel open by half', () => {
  const at = (height: number, more: { stable?: number; expanded?: boolean } = {}) => ({ height, stable: height, expanded: false, ...more });
  it.each([
    ['the page goes on below the screen', 0, at(500), false, 344],
    ['open to its full height', 344, at(844, { expanded: true }), false, 0],
    ['the page was made as tall as the panel', 0, at(844), false, 0],
    ['dragged: as it was', 344, at(640, { stable: 500 }), false, 344],
    ['dragged to the top, not let go yet', 344, at(844, { stable: 500, expanded: true }), false, 344],
    ['nothing is said', 344, undefined, false, 0],
    ['no height', 344, at(0), false, 0],
    ['too little', 344, at(40), false, 0],
    ['more than the page', 344, at(5000), false, 0],
    ['a keyboard over the panel is not counted', 344, at(300), true, 344],
    ['opened fully for the keyboard', 344, at(508, { expanded: true }), true, 0],
  ] as const)('%s', (_name, before, viewport, typing, expected) => {
    expect(belowScreen(before, { viewport, inner: 844, typing })).toBe(expected);
  });
});
