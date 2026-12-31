import { useState } from 'react';
import { screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { renderPage } from '@/test/helpers';
import { PriceInput } from './PriceInput';

vi.mock('next/navigation', () => ({ useRouter: () => ({ refresh: vi.fn() }) }));

function Price({ start = null }: { start?: number | null }) {
  const [value, setValue] = useState<number | null>(start);
  return (
    <>
      <PriceInput aria-label="Narxi" value={value} onChange={setValue} />
      <output>{String(value)}</output>
    </>
  );
}

const field = () => screen.getByRole<HTMLInputElement>('textbox', { name: 'Narxi' });
const said = () => screen.getByRole('status').textContent;

describe('a price field', () => {
  it('groups the digits as they are typed and takes nothing else', async () => {
    renderPage(<Price />);
    await userEvent.type(field(), "2a4 000 so'm");
    expect(field().value).toMatch(/^24\s000$/);
    expect(said()).toBe('24000');
    expect(field()).toHaveAttribute('inputmode', 'numeric');
    await userEvent.clear(field());
    expect(said()).toBe('null');
  });

  it('keeps the cursor behind the digit that was typed in the middle', async () => {
    renderPage(<Price start={24_000} />);
    await userEvent.type(field(), '5', { initialSelectionStart: 1, initialSelectionEnd: 1 });
    expect(field().value).toMatch(/^254\s000$/);
    expect(field().selectionStart).toBe(2);
  });

  it('a pasted price is read, and more digits than any price has are not', async () => {
    renderPage(<Price />);
    await userEvent.click(field());
    await userEvent.paste("35.000 so'm");
    expect(said()).toBe('35000');
    await userEvent.type(field(), '99999999');
    expect(said()).toBe('350009999');
  });
});
