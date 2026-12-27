import { describe, expect, it } from 'vitest';
import { makeStaffOrder } from '../test/board';
import { matchesBoardQuery } from '../realtime/boardCache';
import { codeBeginsWith } from './codeSearch';

// The cases of backend/tests/Feature/Partner/OrderCodeSearchTest.php, word for word: what the server finds, a live patch keeps
const found = (codes: string[], q: string) => codes.filter((code) => codeBeginsWith(code, q)).sort();

describe('codeBeginsWith', () => {
  it('finds a marketplace order however its number is written', () => {
    const codes = ['ORD-AB12CD', 'ORD-ZZ99ZZ'];
    for (const q of ['ORD-AB12CD', 'ord-ab12cd', 'Ord-Ab12cD', 'ORDAB12CD', 'ordab12cd', 'AB12CD', 'ab12cd', '#ORD-AB12CD', '#ab12cd', 'ORD-AB', 'ORDAB1', 'ab1', ' ORD-AB12CD ']) {
      expect(found(codes, q), q).toEqual(['ORD-AB12CD']);
    }
    for (const q of ['O', 'or', 'ORD', 'ord-']) expect(found(codes, q), q).toEqual(codes);
    for (const q of ['B12CD', 'ORD-AB12CE', 'ORD-AB12CDE', 'AB12CDE', 'ORDER']) expect(found(codes, q), q).toEqual([]);
  });

  it('finds still what it found before', () => {
    const codes = ['A1B2C3D', 'A1B2C3DEF', 'A1B2', 'POSAB12CD', 'POSAB12EF', 'ORDER1'];
    const cases: Record<string, string[]> = {
      a1: ['A1B2', 'A1B2C3D', 'A1B2C3DEF'],
      A1B2: ['A1B2', 'A1B2C3D', 'A1B2C3DEF'],
      A1B2C3DE: ['A1B2C3DEF'],
      posab12: ['POSAB12CD', 'POSAB12EF'],
      POSAB12CD: ['POSAB12CD'],
      'POS-AB12CD': ['POSAB12CD'],
      ORDER: ['ORDER1'],
      ord: ['ORDER1'],
    };
    for (const [q, expected] of Object.entries(cases)) expect(found(codes, q), q).toEqual(expected);
    // A number that itself begins with the letters of the prefix
    for (const q of ['ORD123', 'ORDORD123', 'ORD-ORD123']) expect(found([...codes, 'ORD-ORD123'], q), q).toEqual(['ORD-ORD123']);
  });

  it('finds nothing by what the server refuses', () => {
    for (const q of ["A1'--", '%', '_', 'AB%', 'ORD-%', 'A--B', '-AB', '#', '##AB', 'AB 12', 'AB12\n1', 'АБ12', 'ORD-AB12-CD', 'A'.repeat(21)]) {
      expect(found(['ORD-AB12CD'], q), q).toEqual([]);
    }
  });

  it('is the rule of the board: a found order stays in the list when it changes, and the other filters stay', () => {
    const order = makeStaffOrder({ status: 'new', short_code: 'ORD-AB12CD' });
    expect(matchesBoardQuery(order, { q: 'ordab12' })).toBe(true);
    expect(matchesBoardQuery(order, { q: 'ab12cd', status: 'new' })).toBe(true);
    expect(matchesBoardQuery(order, { q: 'ab12cd', status: 'delivered' })).toBe(false);
    expect(matchesBoardQuery({ ...order, short_code: null } as unknown as typeof order, { q: 'ab' })).toBe(false);
  });
});
