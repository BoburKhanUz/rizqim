import { describe, expect, it } from 'vitest';
import { useCartStore, type CartItem } from '../store/cartStore';
import './cartTabs';

// Two tabs of one Telegram Web share the device's storage, not their memory
const item: CartItem = { id: 'v', productId: 1, variantId: 'v', storeId: '1', name: 'Lavash', price: 25000, quantity: 1 };

describe('the cart in two tabs', () => {
  it('is emptied here when the other tab placed the order', () => {
    useCartStore.setState({ items: [item] });
    const key = Object.keys({ ...localStorage }).find((name) => name.startsWith('cart-storage:')) as string;
    const saved = JSON.parse(localStorage.getItem(key) as string);
    localStorage.setItem(key, JSON.stringify({ ...saved, state: { ...saved.state, items: [] } }));
    expect(useCartStore.getState().items).toHaveLength(1);

    window.dispatchEvent(new StorageEvent('storage', { key }));
    expect(useCartStore.getState().items).toEqual([]);
  });

  it("another account's cart changes nothing here", () => {
    useCartStore.setState({ items: [item] });
    window.dispatchEvent(new StorageEvent('storage', { key: 'cart-storage:somebody-else' }));
    expect(useCartStore.getState().items).toHaveLength(1);
  });
});
