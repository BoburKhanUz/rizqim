import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it, vi } from 'vitest';

// C1-W4: a long list lays out only what is near the screen, and a list that is opened again is as tall as it was.
let measured: (element: Element, height: number) => void = () => {};
const watched = new Set<Element>();

beforeEach(() => {
  vi.stubGlobal('ResizeObserver', class {
    constructor(callback: ResizeObserverCallback) {
      measured = (target, height) => callback([{ target, contentRect: { height } } as ResizeObserverEntry], this as unknown as ResizeObserver);
    }
    observe = (element: Element) => void watched.add(element);
    unobserve = (element: Element) => void watched.delete(element);
    disconnect = () => watched.clear();
  });
});

describe('Offscreen', () => {
  it('keeps an estimated height until it was shown, and the real one when the list is opened again', async () => {
    const { Offscreen } = await import('./Offscreen');
    const row = (name: string) => <Offscreen as="li" name={name} estimate={90}>{name}</Offscreen>;
    const first = render(<ul>{row('menu:1')}{row('menu:2')}</ul>);
    const [one, two] = screen.getAllByRole('listitem');
    expect(one.style.contentVisibility).toBe('auto');
    expect(one.style.containIntrinsicHeight).toBe('auto 90px');
    expect(watched.size).toBe(2);
    measured(one, 131.5);
    // Hidden with the whole page: that is not its height
    measured(two, 0);
    first.unmount();
    expect(watched.size).toBe(0);

    render(<ul>{row('menu:1')}{row('menu:2')}</ul>);
    expect(screen.getAllByRole('listitem').map((item) => item.style.containIntrinsicHeight)).toEqual(['auto 131.5px', 'auto 90px']);
  });
});
