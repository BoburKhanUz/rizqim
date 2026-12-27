import { act, render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import { reloadPage, useReloads } from './reload';

function Page() {
  return <p>drawn {useReloads()}</p>;
}

it('draws the page anew without restarting the app; asked again within seconds, it restarts', () => {
  const restart = vi.fn();
  render(<Page />);
  act(() => reloadPage(restart, 100_000));
  expect(screen.getByText('drawn 1')).toBeInTheDocument();
  expect(restart).not.toHaveBeenCalled();
  act(() => reloadPage(restart, 105_000));
  expect(restart).toHaveBeenCalledTimes(1);
  act(() => reloadPage(restart, 200_000));
  expect(screen.getByText('drawn 2')).toBeInTheDocument();
  expect(restart).toHaveBeenCalledTimes(1);
});

it('restarts the app when there is no page to draw anew', () => {
  const restart = vi.fn();
  reloadPage(restart, 900_000);
  expect(restart).toHaveBeenCalledTimes(1);
});
