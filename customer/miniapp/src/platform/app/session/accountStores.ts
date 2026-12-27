// The per-user stores (lib/userStorage.ts) change hands here and nowhere else. In Telegram another person is another page;
// in the app one page may see several: whoever comes next starts from empty stores, then reads their own from the device.
import { useAddressStore } from '../../../store/useAddressStore';
import { useCartStore } from '../../../store/cartStore';
import { useConsentStore } from '../../../store/consentStore';
import { USER_STORE_NAMES, userStorageKey } from '../../../lib/userStorage';
import { forgetAttempt } from '../storage/accountStorage';
import { identity, setIdentity } from './identity';

// Nobody is named while the stores are emptied: an empty cart is never written over anyone's
function emptyStores(): void {
  setIdentity(null);
  forgetAttempt();
  useCartStore.setState(useCartStore.getInitialState(), true);
  useAddressStore.setState(useAddressStore.getInitialState(), true);
  useConsentStore.setState(useConsentStore.getInitialState(), true);
}

/** Opens the stores of `account`. Resolves once they are read. */
export async function openStoresOf(account: string): Promise<void> {
  if (identity() === account) return;
  emptyStores();
  setIdentity(account);
  await Promise.all([useCartStore.persist.rehydrate(), useAddressStore.persist.rehydrate(), useConsentStore.persist.rehydrate()]);
}

// lib/checkoutAttempt.ts keeps its record of the last order under the account too
const KEPT_NAMES: readonly string[] = [...USER_STORE_NAMES, 'checkout-attempt'];
// What waits for a person whose session the server ended
const CART_NAMES: readonly string[] = ['cart-storage', 'checkout-attempt'];

function forgetKeys(which: (key: string) => boolean): void {
  try {
    for (const key of Object.keys(window.localStorage)) if (which(key)) window.localStorage.removeItem(key);
  } catch {
    // blocked storage holds nothing either
  }
}

/** Closes them and leaves nothing of `account` in the device's localStorage, or their cart alone. */
export function closeStoresOf(account: string | null, keepCart: boolean): void {
  emptyStores();
  if (account === null) return;
  const names = KEPT_NAMES.filter((name) => !keepCart || !CART_NAMES.includes(name));
  forgetKeys((key) => names.some((name) => key === userStorageKey(name, account)));
}

/** `account` signs in: a cart that waited for somebody else goes. */
export function forgetOthersThan(account: string): void {
  forgetKeys((key) => KEPT_NAMES.some((name) => key.startsWith(userStorageKey(name, '')) && key !== userStorageKey(name, account)));
}
