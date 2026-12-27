// A change of language in the sample build: the lists are asked again, and what the phone keeps from before (the cart,
// the first address, the sample person's name) is said anew. A real server's names do not change with the language.
import { queryClient } from '../../../../lib/queryClient';
import { useAddressStore } from '../../../../store/useAddressStore';
import { useAuthStore } from '../../../../store/authStore';
import { useCartStore } from '../../../../store/cartStore';
import { useLanguageStore, type Language } from '../../../../store/languageStore';
import { sayIn } from './words';

function sayAgain(language: Language): void {
  const say = (text: string): string => sayIn(language, text);
  useCartStore.setState(({ items, storeName, storeAddress }) => ({
    items: items.map((item) => ({ ...item, name: say(item.name), ...(item.modifiers ? { modifiers: item.modifiers.map((modifier) => ({ ...modifier, name: say(modifier.name) })) } : {}) })),
    storeName: say(storeName),
    storeAddress: say(storeAddress),
  }));
  useAddressStore.setState(({ addresses }) => ({ addresses: addresses.map((address) => ({ ...address, title: say(address.title), address: say(address.address) })) }));
  const { user, updateUser } = useAuthStore.getState();
  if (user) updateUser({ name: say(user.name) });
  void queryClient.invalidateQueries();
}

/** Follows the language from now on; returns what stops it. */
export function followLanguage(): () => void {
  return useLanguageStore.subscribe((state, before) => {
    if (state.language !== before.language) sayAgain(state.language);
  });
}
