import { describe, expect, it } from 'vitest';
import { pathOfPush, readLink } from './links';

const ORDER = '0190a3b0-0000-7000-8000-0000000000c1';

describe('a link that opened the app', () => {
  it.each([`rizqim://pay/${ORDER}`, `https://links.rizqim.uz/p/${ORDER}`, `https://links.rizqim.uz/p/${ORDER.toUpperCase()}?paid=1#x`])('%s is the return from the payment page', (url) => {
    expect(readLink(url)).toBe('payReturn');
  });

  it.each([
    'https://links.rizqim.uz/p/',
    'https://links.rizqim.uz/p/12',
    `https://links.rizqim.uz/s/${ORDER}`,
    `https://links.rizqim.uz/p/${ORDER}/admin`,
    `https://links.rizqim.uz.evil.example/p/${ORDER}`,
    `https://evil.example/p/${ORDER}`,
    `https://user@evil.example/p/${ORDER}`,
    `http://links.rizqim.uz/p/${ORDER}`,
    `rizqim://order/${ORDER}`,
    'rizqim://pay/../../profile',
    'javascript:alert(1)',
    'not a link',
    '',
  ])('%s means nothing to the app', (url) => {
    expect(readLink(url)).toBeNull();
  });
});

describe('a tapped notification', () => {
  it('about an order opens the orders', () => {
    expect(pathOfPush({ type: 'order_updates', order_uuid: ORDER, status: 'on_the_way' })).toBe('/orders');
    expect(pathOfPush({ type: 'order_updates' })).toBe('/orders');
  });

  it('about a sign-in from a new phone opens no page: the window comes over the one that is there', () => {
    expect(pathOfPush({ type: 'new_device_sign_in', notice_id: '7' })).toBeNull();
  });

  it('about the number of the account opens the profile', () => {
    expect(pathOfPush({ type: 'phone_proof_shared' })).toBe('/profile');
    expect(pathOfPush({ type: 'complaint', complaint_uuid: 'c-7' })).toBe('/complaints');
  });

  it.each([{}, { type: 'staff_new_order', order_uuid: ORDER }, { type: 'promotions', url: 'https://evil.example' }, { type: '/cart' }, { type: 'constructor' }])('of an unknown type opens nothing, any app can send one: %o', (data) => {
    expect(pathOfPush(data as Record<string, string>)).toBeNull();
  });
});
