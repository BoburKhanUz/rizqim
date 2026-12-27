import { beforeEach, describe, expect, it, vi } from 'vitest';
import type { StateStorage } from 'zustand/middleware';
import { setIdentity } from '../session/identity';
import { attemptKey, attemptSaved, followAccount, forgetAttempt } from './accountStorage';

const held = new Map<string, string>();
vi.mock('../session/bridge', () => ({
  sessionBridge: () => ({
    store: {
      get: (key: string) => Promise.resolve(held.get(key) ?? null),
      set: (key: string, value: string) => Promise.resolve(void held.set(key, value)),
      remove: (key: string) => Promise.resolve(void held.delete(key)),
    },
  }),
}));

const base: StateStorage = { getItem: () => 'before', setItem: () => {}, removeItem: () => {} };
const storage = followAccount(base);
const cart = (checkoutAttempt: unknown) => JSON.stringify({ state: { items: [1], checkoutAttempt }, version: 0 });

beforeEach(() => {
  localStorage.clear();
  held.clear();
  forgetAttempt();
  setIdentity(null);
});

describe('the stores of whoever is signed in', () => {
  it('is the very object the stores hold on to', () => expect(storage).toBe(base));

  it('keeps nothing while nobody is signed in', async () => {
    void storage.setItem('address-storage', '{}');
    expect(localStorage.length).toBe(0);
    expect(await storage.getItem('address-storage')).toBeNull();
  });

  it('keeps each person under their own key', async () => {
    setIdentity('1');
    void storage.setItem('address-storage', '"home of 1"');
    setIdentity('2');
    expect(await storage.getItem('address-storage')).toBeNull();
    setIdentity('1');
    expect(await storage.getItem('address-storage')).toBe('"home of 1"');
  });

  it('never writes the session', async () => {
    setIdentity('1');
    void storage.setItem('auth-storage', '{"state":{"token":"access"}}');
    expect(localStorage.length).toBe(0);
    expect(await storage.getItem('auth-storage')).toBeNull();
  });

  it('gives the open checkout attempt to the native store and puts it back when reading', async () => {
    setIdentity('1');
    void storage.setItem('cart-storage', cart({ key: 'k', body: { phone: '+998901234567' } }));
    await attemptSaved();
    expect(JSON.stringify({ ...localStorage })).not.toMatch(/998901234567|checkoutAttempt/);
    expect(held.get(attemptKey('1'))).toContain('+998901234567');
    expect(JSON.parse((await storage.getItem('cart-storage'))!)).toEqual(JSON.parse(cart({ key: 'k', body: { phone: '+998901234567' } })));
    void storage.setItem('cart-storage', cart(null));
    await attemptSaved();
    expect(held.has(attemptKey('1'))).toBe(false);
  });

  it('never gives one person’s open attempt to another', async () => {
    setIdentity('1');
    void storage.setItem('cart-storage', cart({ key: 'k' }));
    await attemptSaved();
    forgetAttempt();
    setIdentity('2');
    expect(await storage.getItem('cart-storage')).toBeNull();
    void storage.setItem('cart-storage', cart(null));
    await attemptSaved();
    forgetAttempt();
    setIdentity('1');
    expect(await storage.getItem('cart-storage')).toContain('"k"');
  });

  it('fits the keys the native store takes', () => expect(attemptKey('1000')).toMatch(/^[a-z0-9_.:-]{1,64}$/));
});
