import { act, fireEvent, screen } from '@testing-library/react';
import { resetPressTimes } from '../hooks/pressTimes';

// The payment is a screen of its own over the cart (uz)

export async function openPayment() {
  await act(async () => { fireEvent.click(screen.getByRole('button', { name: /^(Promo-kod|Промокод|Promo code)/ })); });
}

// Its button leads back to the cart, with everything as it was chosen
export async function closePayment() {
  await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Tayyor' })); });
  resetPressTimes(); // whatever is pressed next is pressed later than the second tap of a double one
}
