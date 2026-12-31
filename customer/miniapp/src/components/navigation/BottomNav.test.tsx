import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { normalizeUser } from '../../lib/user';
import api from '../../services/api';
import { useAuthStore } from '../../store/authStore';
import { useCartStore } from '../../store/cartStore';
import { makeOrder, makeUser } from '../../test/factories';
import { ordersKeys } from '../../hooks/useOrders';
import type { UserRole } from '../../types';
import { BottomNav } from './BottomNav';
import { getNavItems, tabOf } from './navItems';

const STORE = '/store/f0000000-0000-4000-8000-000000000001';

describe('tabOf', () => {
  it.each([
    ['/', '/'], ['/stores', '/'], ['/stores/ranking', '/'], [STORE, '/'], ['/category/3', '/'],
    ['/cart', '/cart'], ['/orders', '/orders'],
    ['/profile', '/profile'], ['/notifications', '/profile'], ['/complaints', '/profile'],
    ['/profile/settings', '/profile'], ['/profile/addresses/new', '/profile'], ['/orders/00000000-0000-4000-8000-000000000001', '/orders'],
    ['/orders/', '/orders'],
  ])('%s belongs to %s', (path, tab) => {
    expect(tabOf(path, getNavItems('customer'))).toBe(tab);
  });

  it('names no tab the role does not have', () => {
    expect(tabOf('/stores', getNavItems('courier'))).toBeNull();
    expect(tabOf('/complaints', getNavItems('owner'))).toBe('/profile');
    expect(tabOf('/admin/stoplist', getNavItems('owner'))).toBeNull();
    expect(tabOf('/admin/stoplist', getNavItems('manager'))).toBe('/admin/stoplist');
  });
});

describe('BottomNav', () => {
  afterEach(() => {
    useAuthStore.setState({ user: null });
    useCartStore.setState(useCartStore.getInitialState());
  });

  const show = (path: string, role: UserRole = 'customer', client = new QueryClient()) => {
    useAuthStore.setState({ user: normalizeUser(makeUser({ role })) });
    render(<QueryClientProvider client={client}><MemoryRouter initialEntries={[path]}><BottomNav items={getNavItems(role)} /></MemoryRouter></QueryClientProvider>);
    return within(screen.getByRole('navigation')).getAllByRole('link').filter((link) => link.hasAttribute('aria-current'));
  };

  it('says "this page" on a tab\'s own page', () => {
    const [lit, ...others] = show('/orders');
    expect(others).toEqual([]);
    expect(lit).toHaveAccessibleName('Buyurtmalar');
    expect(lit).toHaveAttribute('aria-current', 'page');
    expect(lit).toHaveClass('text-action');
  });

  it('lights the tab a page belongs to without calling it the page', () => {
    const [lit, ...others] = show('/complaints');
    expect(others).toEqual([]);
    expect(lit).toHaveAccessibleName('Profil');
    expect(lit).toHaveAttribute('aria-current', 'true');
    expect(lit).toHaveClass('text-action');
  });

  it('keeps the look of a staff role', () => {
    const [lit] = show('/manager', 'manager');
    expect(lit).toHaveClass('text-brand', 'text-caption');
    expect(lit).not.toHaveClass('text-action');
  });

  it('says how many are in the cart in the name of the tab, and the number on it is not read twice', () => {
    useCartStore.setState({ items: [{ id: '1-v', productId: 1, variantId: 'v', storeId: '1', name: 'Osh', price: 35000, quantity: 2 }] });
    show('/');
    const tab = screen.getByRole('link', { name: 'Savat, 2 ta taom' });
    expect(within(tab).getByText('Savat')).toBeInTheDocument();
    expect(within(tab).getByText('2')).toHaveAttribute('aria-hidden', 'true');
  });

  it('has a dot on the orders while one is on its way, from what was read already', () => {
    const asked = vi.spyOn(api, 'get');
    const client = new QueryClient();
    client.setQueryData(ordersKeys.active('customer'), { orders: [makeOrder({ status: 'preparing' }), makeOrder({ status: 'on_the_way' })], truncated: false });
    show('/', 'customer', client);
    expect(screen.getByRole('link', { name: "Buyurtmalar, bittasi yo'lda" })).toContainElement(screen.getByTestId('order-dot'));
    expect(asked).not.toHaveBeenCalled();
  });

  it('has no dot while the kitchen still has it', () => {
    const client = new QueryClient();
    client.setQueryData(ordersKeys.active('customer'), { orders: [makeOrder({ status: 'preparing' })], truncated: false });
    show('/', 'customer', client);
    expect(screen.queryByTestId('order-dot')).not.toBeInTheDocument();
  });
});
