import { describe, expect, it } from 'vitest';
import { daySpan } from './format';

describe('daySpan', () => {
  it.each([
    ['2027-02-01', '2027-02-15', '1–15 fevral'],
    ['2027-02-01', '2027-02-01', '1-fevral'],
    ['2026-12-16', '2027-01-03', '16-dekabr – 3-yanvar'],
  ])('%s and %s: %s', (from, to, words) => expect(daySpan(from, to)).toBe(words));
});
