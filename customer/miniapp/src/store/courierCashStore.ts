import { create } from 'zustand';
import { persist } from 'zustand/middleware';
import { userPersistStorage } from '../lib/userStorage';

// Phase 7 (K2): whether the store's server keeps the couriers' cash, as this person's screens last learned it (see
// hooks/useKeptCash.ts). Remembered so that the screens have their cash part from the next launch on without asking anybody.
interface CourierCashState {
  kept: boolean;
  remember: (kept: boolean) => void;
}

export const useCourierCashStore = create<CourierCashState>()(
  persist(
    (set) => ({
      kept: false,
      remember: (kept) => set({ kept }),
    }),
    {
      name: 'courier-cash-storage', // per Telegram user (lib/userStorage.ts)
      storage: userPersistStorage<Pick<CourierCashState, 'kept'>>(),
      partialize: (state) => ({ kept: state.kept }),
    },
  ),
);
