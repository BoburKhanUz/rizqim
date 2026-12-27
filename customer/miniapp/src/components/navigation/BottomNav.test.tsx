import { render, screen, within } from '@testing-library/react';
import { MemoryRouter } from 'react-router-dom';
import { describe, expect, it } from 'vitest';
import type { UserRole } from '../../types';
import { BottomNav } from './BottomNav';
import { getNavItems, tabOf } from './navItems';

const STORE = '/store/f0000000-0000-4000-8000-000000000001';

describe('tabOf', () => {
  it.each([
    ['/', '/'], ['/stores', '/'], ['/stores/ranking', '/'], [STORE, '/'], ['/category/3', '/'],
    ['/cart', '/cart'], ['/orders', '/orders'],
    ['/profile', '/profile'], ['/notifications', '/profile'], ['/complaints', '/profile'],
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
  const show = (path: string, role: UserRole = 'customer') => {
    render(<MemoryRouter initialEntries={[path]}><BottomNav items={getNavItems(role)} /></MemoryRouter>);
    return within(screen.getByRole('navigation')).getAllByRole('link').filter((link) => link.hasAttribute('aria-current'));
  };

  it('says "this page" on a tab\'s own page', () => {
    const [lit, ...others] = show('/orders');
    expect(others).toEqual([]);
    expect(lit).toHaveAccessibleName('Buyurtmalarim');
    expect(lit).toHaveAttribute('aria-current', 'page');
    expect(lit).toHaveClass('text-brand');
  });

  it('lights the tab a page belongs to without calling it the page', () => {
    const [lit, ...others] = show('/complaints');
    expect(others).toEqual([]);
    expect(lit).toHaveAccessibleName('Profil');
    expect(lit).toHaveAttribute('aria-current', 'true');
    expect(lit).toHaveClass('text-brand');
  });
});
