/// <reference types="node" />
import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';

// The customer's dark theme, as written in index.css: neutral greys that can be read on our own dark page and on Telegram's,
// which is a plain grey (an iPhone's #2c2c2e), and a card that is black, not blue.
// By a variable: Vite would turn the literal into the address of an asset
const path = '../index.css';
const css = readFileSync(new URL(path, import.meta.url), 'utf8');
const blocks = (selector: string) => css.split(selector).slice(1).map((rest) => rest.slice(0, rest.indexOf('}')));
// Written twice: a dark theme that is asked for, and a dark system
const DARK = [
  [...blocks(':root[data-theme="dark"] {'), ...blocks(':root[data-look="shop"][data-theme="dark"] {')].join(''),
  [...blocks(':root:not([data-theme="light"]) {'), ...blocks(':root[data-look="shop"]:not([data-theme="light"]) {')].join(''),
];
const GROUNDS = ['#17212b', '#2c2c2e', '#1c1c1e'];

const rgb = (hex: string) => [1, 3, 5].map((at) => parseInt(hex.slice(at, at + 2), 16));
const luminance = (hex: string) => {
  const [r, g, b] = rgb(hex).map((c) => c / 255).map((c) => (c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4));
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};
const contrast = (a: string, b: string) => {
  const [low, high] = [luminance(a), luminance(b)].sort((x, y) => x - y);
  return (high + 0.05) / (low + 0.05);
};
// `soft` is a tint of white over the ground
const softOn = (ground: string) => `#${rgb(ground).map((c) => Math.round(c * 0.92 + 255 * 0.08).toString(16).padStart(2, '0')).join('')}`;

describe.each(DARK.map((block, index) => [['asked for', 'of the system'][index], block]))("the customer's dark theme (%s)", (_name, block) => {
  const token = (name: string) => new RegExp(`--rz-${name}: ([^;]+);`).exec(block)?.[1] ?? '';

  it.each(['night', 'night-muted', 'fg-muted', 'ink', 'on-ink'])('%s has no hue', (name) => {
    const [r, g, b] = rgb(token(name));
    expect(Math.max(r, g, b) - Math.min(r, g, b), token(name)).toBeLessThanOrEqual(5);
  });

  it.each(GROUNDS)('muted words are read on %s and on the soft grey there', (ground) => {
    expect(contrast(token('fg-muted'), ground)).toBeGreaterThanOrEqual(4.5);
    expect(contrast(token('fg-muted'), softOn(ground))).toBeGreaterThanOrEqual(4.5);
  });

  it.each(GROUNDS)("the open tab's words are read on %s", (ground) => {
    expect(contrast(token('tab-on'), ground)).toBeGreaterThanOrEqual(4.5);
  });

  it('the black card is darker than any ground, with an edge that is seen', () => {
    for (const ground of GROUNDS) expect(luminance(token('night'))).toBeLessThan(luminance(ground));
    expect(token('night-line')).toMatch(/^rgba\(255, 255, 255, 0\.1\d?\)$/);
    expect(contrast(token('night-muted'), token('night'))).toBeGreaterThanOrEqual(7);
  });
});

it('the customer has no blue: what is only to know is said in the quiet grey', () => {
  const shop = blocks(':root[data-look="shop"] {').join('');
  expect(shop).toContain('--rz-info-soft: var(--rz-soft);');
  expect(shop).toContain('--rz-info-soft-fg: var(--rz-fg);');
});
