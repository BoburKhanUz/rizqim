import { useState } from 'react';
import { render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { expect, it } from 'vitest';
import { SwitchRow } from './SwitchRow';

function Harness() {
  const [on, setOn] = useState(false);
  return <SwitchRow checked={on} onChange={setOn} label="Tavsiya etilgan" />;
}

it('shows its words, and the words and the switch each flip it once', async () => {
  const user = userEvent.setup();
  render(<Harness />);
  const toggle = screen.getByRole('switch', { name: 'Tavsiya etilgan' });
  await user.click(screen.getByText('Tavsiya etilgan'));
  expect(toggle).toHaveAttribute('aria-checked', 'true');
  await user.click(toggle);
  expect(toggle).toHaveAttribute('aria-checked', 'false');
});
