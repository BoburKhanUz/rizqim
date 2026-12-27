import { useCartStore } from '../store/cartStore';
import { launchTelegramId, userStorageKey } from './userStorage';

// Several tabs of one Telegram Web are the same person with the same saved cart, each with a copy of its own in memory. An
// order placed in one empties the cart in the others too, so that it cannot be ordered there once more. (`storage` is
// only heard from other tabs: the installed app, one page, never hears it.)
if (launchTelegramId !== null) {
  const key = userStorageKey('cart-storage', launchTelegramId);
  window.addEventListener('storage', (event) => {
    if (event.key === key) void useCartStore.persist.rehydrate();
  });
}
