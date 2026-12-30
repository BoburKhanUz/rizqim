import { render, screen } from '@testing-library/react';
import { afterEach, expect, it, vi } from 'vitest';
import { TabStrip } from './TabStrip';

afterEach(() => vi.restoreAllMocks());

const strip = (label: string) => (
  <TabStrip value="sync">
    <div role="tablist">
      <button type="button" role="tab" aria-selected>
        {label}
      </button>
    </div>
  </TabStrip>
);

it('brings the open tab back into view when the labels grow, and leaves a row the person scrolled alone', () => {
  let width = 500;
  let left = 300;
  vi.spyOn(HTMLElement.prototype, 'scrollWidth', 'get').mockImplementation(() => width);
  vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockImplementation(function (this: HTMLElement) {
    return new DOMRect(this.getAttribute('role') === 'tab' ? left : 0, 0, 0, 0);
  });
  const { rerender } = render(strip('Xatolar'));
  const row = screen.getByRole('tablist');
  expect(row.scrollLeft).toBe(300);

  row.scrollLeft = 10;
  rerender(strip('Xatolar'));
  expect(row.scrollLeft).toBe(10);

  width = 560;
  left = 340;
  rerender(strip('Xatolar (2)'));
  expect(row.scrollLeft).toBe(350);
});
