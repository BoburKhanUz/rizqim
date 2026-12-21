import { describe, expect, it } from 'vitest';
import { PRINT_CSS } from './printCss';

describe('PRINT_CSS', () => {
  it('puts the colour tokens back to the light palette for paper, under the three palette selectors', () => {
    expect(PRINT_CSS).toContain('@media print');
    expect(PRINT_CSS).toContain(':root, :root[data-theme="dark"], :root:not([data-theme="light"])');
    expect(PRINT_CSS).toContain('--rz-page: #ffffff !important');
    expect(PRINT_CSS).toContain('--rz-fg: #0f172a !important');
    expect(PRINT_CSS).toContain('color-scheme: light !important');
  });
});
