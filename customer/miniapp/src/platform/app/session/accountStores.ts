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

/** Closes them and leaves nothing of `account` in the device's localStorage. */
export function closeStoresOf(account: string | null): void {
  emptyStores();
  if (account === null) return;
  for (const name of USER_STORE_NAMES) {
    try {
      window.localStorage.removeItem(userStorageKey(name, account));
    } catch {
      // blocked storage holds nothing either
    }
  }
}
