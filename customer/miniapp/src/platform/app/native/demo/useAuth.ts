// Stands in for ../../useAuth in the sample build: signs the sample person in, and hands the API client the backend that
// lives in the page.
import { useEffect } from 'react';
import api from '../../../../services/api';
import { authClient } from '../../../../services/authClient';
import { useAddressStore } from '../../../../store/useAddressStore';
import { useAuthStore } from '../../../../store/authStore';
import { useLanguageStore } from '../../../../store/languageStore';
import type { PlatformSession } from '../../../types';
import { DEMO_TOKEN } from './backend';
import { demoAdapter, demoApi, demoFetch } from './http';
import { followLanguage } from './language';
import { sayIn } from './words';

api.defaults.adapter = authClient.defaults.adapter = demoAdapter(demoApi());
window.fetch = demoFetch(demoApi);
followLanguage();

const SEEDED_KEY = 'rizqim-namuna-address';

// One address to begin with (the map has no tiles without a network); once removed it stays removed
function firstAddress(): void {
  try {
    if (window.localStorage.getItem(SEEDED_KEY)) return;
    window.localStorage.setItem(SEEDED_KEY, '1');
  } catch {
    return;
  }
  const { addresses, addAddress } = useAddressStore.getState();
  const say = (text: string) => sayIn(useLanguageStore.getState().language, text);
  if (addresses.length === 0) addAddress({ id: 1, title: say('Uy'), address: say("Toshkent, Namuna ko'chasi, 5-uy"), lat: 41.2856, lng: 69.2034, apartment: '12', floor: '3', is_default: true });
}

export const useTelegramAuth = (): PlatformSession => {
  const { token, isAuthenticated, user } = useAuthStore();
  useEffect(() => {
    if (isAuthenticated) return;
    firstAddress();
    useAuthStore.getState().setAuth(DEMO_TOKEN, demoApi().account(), null, false);
  }, [isAuthenticated]);
  return { isAuthenticating: !isAuthenticated, error: null, reopen: false, isAuthenticated, token, user };
};
