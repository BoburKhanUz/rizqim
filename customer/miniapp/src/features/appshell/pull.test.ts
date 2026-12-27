import { describe, expect, it } from 'vitest';
import { PULL_MAX, PULL_TRIGGER, pullAxis, pullOffset } from './pull';

describe('pullAxis: whose gesture it is', () => {
  it.each([
    [0, 5, 'undecided'],
    [3, -4, 'undecided'],
    [2, 14, 'pull'],
    [14, 16, 'pull'],
    [20, 14, 'other'], // chips and carousels moved sideways
    [0, -14, 'other'], // an ordinary scroll
  ] as const)('dx %d, dy %d: %s', (dx, dy, expected) => {
    expect(pullAxis(dx, dy)).toBe(expected);
  });
});

describe('pullOffset: how far the indicator follows the finger', () => {
  it('is nothing for a finger at or above where it started', () => {
    expect(pullOffset(0)).toBe(0);
    expect(pullOffset(-40)).toBe(0);
  });

  it('follows slower than the finger and never past its end', () => {
    expect(pullOffset(60)).toBeGreaterThan(0);
    expect(pullOffset(60)).toBeLessThan(60);
    expect(pullOffset(5000)).toBe(PULL_MAX);
  });

  it('needs a real pull to refresh, but one a thumb can do', () => {
    expect(pullOffset(60)).toBeLessThan(PULL_TRIGGER);
    expect(pullOffset(160)).toBeGreaterThanOrEqual(PULL_TRIGGER);
  });
});
