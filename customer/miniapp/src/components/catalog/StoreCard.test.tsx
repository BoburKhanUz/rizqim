import { render } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import { makeStore } from '../../test/factories';
import type { StoreListItem } from '../../types';
import { StoreCard } from './StoreCard';

// The line under a restaurant's name: only what the list's answer carries.
const line = (variant: 'cover' | 'row', over: Partial<StoreListItem>) => {
  const store = { ...makeStore({ name: 'Evos' }), branches: [], description: null, min_order: 30000, delivery_fee: 0, ...over } as StoreListItem;
  const { container } = render(<MemoryRouter><StoreCard store={store} variant={variant} /></MemoryRouter>);
  return container.textContent!.replace(/\s/g, ' ');
};

describe('StoreCard', () => {
  it('a cover says the time and what a delivery costs', () => {
    expect(line('cover', { delivery_time: '30 min', delivery_fee: 12000 })).toContain("30 min · yetkazish 12 000 so'm");
    expect(line('cover', { delivery_fee: 12000 })).not.toMatch(/dan|eng kam/);
  });

  it('priced by the kilometre, from the least price', () => {
    expect(line('cover', { delivery_fee: 8000, delivery_fee_from: '8000.00' })).toContain("yetkazish 8 000 so'mdan");
  });

  it('without a price of delivery it says the minimum order, and never "0"', () => {
    const text = line('cover', {});
    expect(text).toContain("eng kam buyurtma 30 000 so'm");
    expect(text).not.toContain('yetkazish');
  });

  it('a row has room for one of them', () => {
    expect(line('row', { delivery_time: '30 min', delivery_fee: 12000 })).toMatch(/30 min$/);
    expect(line('row', { delivery_fee: 12000 })).toMatch(/yetkazish 12 000 so'm$/);
  });

  it('shows a rating only when somebody rated', () => {
    expect(line('row', { rating: '4.80', review_count: 0 })).not.toContain('4.8');
    expect(line('row', { rating: '4.80', review_count: 3 })).toContain('4.8');
  });
});
