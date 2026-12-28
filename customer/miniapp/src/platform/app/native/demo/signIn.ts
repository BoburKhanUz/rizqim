// Stands in for ../../signIn in the sample build: the sample session never ends.
import { demoTexts } from '../../../../i18n/extra/demo';
import type { PlatformAccount } from '../../../types';
import { DEMO_TOKEN } from './backend';

export function renew(): Promise<string | null> {
  return Promise.resolve(DEMO_TOKEN);
}

export const endsSession: PlatformAccount['endsSession'] = () => false;

export function accessToken(): Promise<string | null> {
  return Promise.resolve(DEMO_TOKEN);
}

// There is no sign-in screen to go to
export function leave(): void {
  void import('../../../../lib/dialogs').then(({ showAlert }) => showAlert(demoTexts.get('leave')));
}
