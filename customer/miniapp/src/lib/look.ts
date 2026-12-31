import { useLayoutEffect } from 'react';
import { useAuthStore } from '../store/authStore';
import { isCustomerRole } from './roles';

// Whose screens are shown: the customer's have a look of their own (docs/DESIGN.md), the staff's keep the shared one.
// Until somebody is signed in, it is the customer's.
export type Look = 'shop' | 'staff';

export const useLook = (): Look => useAuthStore((state) => (isCustomerRole(state.user?.role) ? 'shop' : 'staff'));

// <html data-look>: the colours, the font and the corners hang on it (index.css)
export function useAppliedLook(): Look {
  const look = useLook();
  useLayoutEffect(() => {
    document.documentElement.dataset.look = look;
  }, [look]);
  return look;
}
