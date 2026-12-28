import { render, screen } from '@testing-library/react';
import { beforeEach, describe, expect, it } from 'vitest';
import { useLanguageStore } from '../store/languageStore';
import { OrderCourier } from './OrderCourier';

describe('OrderCourier', () => {
  beforeEach(() => useLanguageStore.setState({ language: 'uz' }));

  it('shows the code the customer tells the courier', () => {
    render(<OrderCourier order={{ delivery_code: '4821' }} />);
    expect(screen.getByText("Kuryeringiz yo'lda")).toBeInTheDocument();
    // Seen as one number, read out digit by digit
    expect(screen.getByText('4821')).toHaveAttribute('aria-hidden', 'true');
    expect(screen.getByText('4 8 2 1')).toHaveClass('sr-only');
  });

  it.each([undefined, null])('is not there when the server sends no code (%s)', (delivery_code) => {
    const { container } = render(<OrderCourier order={{ delivery_code }} />);
    expect(container).toBeEmptyDOMElement();
  });
});
