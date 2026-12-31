import { createEvent, fireEvent, render, screen } from '@testing-library/react';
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
let now = 1_000_000;
function press(name: string, madeAt = now) {
  const button = screen.getByRole('button', { name });
  const event = createEvent.click(button);
  Object.defineProperty(event, 'timeStamp', { value: madeAt });
  fireEvent(button, event);
}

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

it('counts from the moment the finger was down, however late the page hears it', () => {
  const { rerender } = render(<Careful />);
  now += 5000;
  press('other');
  now += 900;
  press('careful', now - 650); // 250 ms after the first
  expect(done).not.toHaveBeenCalled();
  now += 5000;
  press('other', now - 300);
  now += 450;
  press('careful');
  expect(done).toHaveBeenCalledTimes(1);

  now += 5000;
  rerender(<Careful shown="two" />);
  now += 750;
  press('careful', now - 100);
  expect(done).toHaveBeenCalledTimes(1);
});
