import { afterEach, describe, expect, it, vi } from 'vitest';
import { getRootPaths } from '../../components/navigation/navItems';
import { connectBack, hasBackLayer, nextBackStep, openBackLayer, pressBack, resetBackForTests, setPageBack, type BackState } from './back';

const TABS = getRootPaths('customer');

const at = (pathname: string, more: Partial<BackState> = {}): BackState => ({ layers: 0, pathname, tabs: TABS, hasHistory: true, ...more });

describe('nextBackStep: window, page, tab, background', () => {
  it.each([
    // 1. an open window (sheet, dialog, picker) is closed, wherever it is open
    ['a sheet over the catalog', at('/', { layers: 1 }), { kind: 'layer' }],
    ['a dialog over a sheet on a store page', at('/store/a', { layers: 2 }), { kind: 'layer' }],
    ['a dialog on a tab', at('/orders', { layers: 1 }), { kind: 'layer' }],
    ['a sheet on a page opened directly', at('/store/a', { layers: 1, hasHistory: false }), { kind: 'layer' }],
    // 2. a page that is not a tab: back in the history, or the catalog when there is none
    ['a store', at('/store/a'), { kind: 'history' }],
    ['the list of stores', at('/stores'), { kind: 'history' }],
    ['the ranking', at('/stores/ranking'), { kind: 'history' }],
    ['a category', at('/category/7'), { kind: 'history' }],
    ['the notifications', at('/notifications'), { kind: 'history' }],
    ['the complaints', at('/complaints'), { kind: 'history' }],
    ['a store opened by a link', at('/store/a', { hasHistory: false }), { kind: 'go', to: '/' }],
    ['the notifications opened by a push', at('/notifications', { hasHistory: false }), { kind: 'go', to: '/' }],
    // the confirmation never goes back to the paid cart: the orders
    ['the confirmation', at('/success'), { kind: 'go', to: '/orders' }],
    ['the confirmation without a history', at('/success', { hasHistory: false }), { kind: 'go', to: '/orders' }],
    // 3. a tab: the catalog first, whatever the history holds
    ['the cart', at('/cart'), { kind: 'tab', to: '/' }],
    ['the orders', at('/orders'), { kind: 'tab', to: '/' }],
    ['the profile', at('/profile'), { kind: 'tab', to: '/' }],
    ['the profile without a history', at('/profile', { hasHistory: false }), { kind: 'tab', to: '/' }],
    ['a tab written with a slash at the end', at('/orders/'), { kind: 'tab', to: '/' }],
    // 4. the catalog: the app goes to the background, it is not closed
    ['the catalog', at('/'), { kind: 'background' }],
    ['the catalog with a history behind it', at('/', { hasHistory: false }), { kind: 'background' }],
  ] as const)('%s', (_name, state, step) => {
    expect(nextBackStep(state)).toEqual(step);
  });
});

describe('pressBack', () => {
  afterEach(() => resetBackForTests());

  it('closes the window opened last, one per press, then hands over to the page', () => {
    const background = vi.fn();
    const page = vi.fn();
    setPageBack(page);
    const closed: string[] = [];
    let closeSheet = () => {};
    let closeDialog = () => {};
    closeSheet = openBackLayer(() => { closed.push('sheet'); closeSheet(); });
    closeDialog = openBackLayer(() => { closed.push('dialog'); closeDialog(); });

    pressBack(background);
    expect(closed).toEqual(['dialog']);
    pressBack(background);
    expect(closed).toEqual(['dialog', 'sheet']);
    expect(hasBackLayer()).toBe(false);
    expect(page).not.toHaveBeenCalled();
    pressBack(background);
    expect(page).toHaveBeenCalledTimes(1);
    expect(background).not.toHaveBeenCalled();
  });

  it('is swallowed by a window that cannot be closed now (a request is running)', () => {
    const page = vi.fn();
    const background = vi.fn();
    setPageBack(page);
    openBackLayer(() => {});
    pressBack(background);
    pressBack(background);
    expect(page).not.toHaveBeenCalled();
    expect(background).not.toHaveBeenCalled();
  });

  it('goes to the background where no page is shown (the sign-in screens)', () => {
    const background = vi.fn();
    pressBack(background);
    expect(background).toHaveBeenCalledTimes(1);
  });

  it('forgets a page that is gone, and only that one', () => {
    const background = vi.fn();
    const first = vi.fn();
    const second = vi.fn();
    const removeFirst = setPageBack(first);
    setPageBack(second);
    removeFirst();
    pressBack(background);
    expect(second).toHaveBeenCalledTimes(1);
  });
});

describe('listening to the shell', () => {
  it('only while a page or a window of the app is there', () => {
    const [stop, toBackground] = [vi.fn(), vi.fn()];
    let press = () => {};
    const onBack = vi.fn((listener: () => void) => {
      press = listener;
      return stop;
    });
    const untie = connectBack(onBack, toBackground);
    expect(onBack).not.toHaveBeenCalled();
    const page = vi.fn();
    const leavePage = setPageBack(page);
    const close = vi.fn();
    const gone = openBackLayer(close);
    expect(onBack).toHaveBeenCalledTimes(1);
    press();
    expect([close.mock.calls.length, page.mock.calls.length]).toEqual([1, 0]);
    gone();
    press();
    expect(page).toHaveBeenCalledTimes(1);
    expect(stop).not.toHaveBeenCalled();
    leavePage();
    expect(stop).toHaveBeenCalledTimes(1);
    setPageBack(page);
    expect(onBack).toHaveBeenCalledTimes(2);
    untie();
    expect(stop).toHaveBeenCalledTimes(2);
  });
});
