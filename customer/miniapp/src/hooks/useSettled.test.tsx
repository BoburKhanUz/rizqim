import { fireEvent, render, screen } from '@testing-library/react';
import { beforeEach, expect, it, vi } from 'vitest';
import { useSettled } from './useSettled';

const done = vi.fn();
function Careful({ shown = 'one', afterPresses }: { shown?: string; afterPresses?: boolean }) {
  const settled = useSettled(shown, afterPresses);
  return (
    <>
      <button type="button">other</button>
      <button type="button" onClick={() => settled() && done()}>careful</button>
    </>
  );
}
const press = (name: string) => fireEvent.click(screen.getByRole('button', { name }));

let now = 1_000_000;
beforeEach(() => {
  now += 10_000;
  vi.spyOn(performance, 'now').mockImplementation(() => now);
});

it('waits after it was shown and after another press', () => {
  const { rerender } = render(<Careful />);
  now += 600;
  press('careful');
  expect(done).not.toHaveBeenCalled();
  now += 100;
  press('careful');
  expect(done).toHaveBeenCalledTimes(1);

  now += 5000;
  press('other');
  now += 600;
  press('careful');
  expect(done).toHaveBeenCalledTimes(1);

  now += 5000;
  rerender(<Careful shown="two" />);
  now += 600;
  press('careful');
  expect(done).toHaveBeenCalledTimes(1);
});

it('an ignored press does not start the time again', () => {
  render(<Careful />);
  now += 5000;
  press('other');
  for (const time of [1, 2]) {
    now += 400;
    press('careful');
    expect(done).toHaveBeenCalledTimes(time - 1);
  }
});

it("is not dead for as long as the phone's clock was put back", () => {
  const clock = vi.spyOn(Date, 'now').mockReturnValue(5_000_000);
  render(<Careful />);
  clock.mockReturnValue(5_000_000 - 3_600_000);
  now += 700;
  press('careful');
  expect(done).toHaveBeenCalledTimes(1);
});
