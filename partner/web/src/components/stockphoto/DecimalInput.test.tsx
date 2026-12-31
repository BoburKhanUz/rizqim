import { useState } from 'react';
import { fireEvent, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { describe, expect, it, vi } from 'vitest';
import { renderPage } from '@/test/helpers';
import { DecimalInput } from './DecimalInput';

vi.mock('next/navigation', () => ({ useRouter: () => ({ refresh: vi.fn() }) }));

function Box({ start = null, decimals }: { start?: string | null; decimals?: number }) {
  const [value, setValue] = useState<string | null>(start);
  return (
    <>
      <DecimalInput aria-label="Miqdor" value={value} onChange={setValue} decimals={decimals} />
      <output>{String(value)}</output>
    </>
  );
}
const field = () => screen.getByRole<HTMLInputElement>('textbox', { name: 'Miqdor' });
const shown = () => field().value.replace(/\u00a0/g, ' ');

describe('DecimalInput', () => {
  it('has the number keyboard and takes a comma as it is typed', async () => {
    renderPage(<Box />);
    expect(field()).toHaveAttribute('inputmode', 'decimal');
    await userEvent.type(field(), '4,85');
    expect([shown(), screen.getByRole('status').textContent]).toEqual(['4,85', '4.85']);
  });

  it('groups thinly and keeps the cursor where it was', async () => {
    renderPage(<Box start="1530000" decimals={2} />);
    expect(shown()).toBe('1 530 000');
    const input = field();
    // A digit in the middle: "1 5|30 000" -> "15 5|30 000"
    fireEvent.change(input, { target: { value: '1\u00a0555\u00a030\u00a0000', selectionStart: 5, selectionEnd: 5 } });
    expect(shown()).toBe('155 530 000');
    expect(input.value.slice(input.selectionStart ?? 0).replace(/\D/g, '')).toBe('30000');
  });

  it('leaves out what is no number', async () => {
    renderPage(<Box />);
    await userEvent.type(field(), 'a5b');
    expect(shown()).toBe('5');
    await userEvent.clear(field());
    expect(screen.getByRole('status')).toHaveTextContent('null');
  });
});
