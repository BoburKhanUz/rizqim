import { act, fireEvent, screen } from '@testing-library/react';

// The payment is a screen of its own over the cart (uz)

export async function openPayment() {
  await act(async () => { fireEvent.click(screen.getByRole('button', { name: /^(Promo-kod|Промокод|Promo code)/ })); });
}

// Its button leads back to the cart, with everything as it was chosen
export async function closePayment() {
  await act(async () => { fireEvent.click(screen.getByRole('button', { name: 'Tayyor' })); });
}
