// Stands in for ../../native in the sample build: the phone's own bridge (back button, system bars), but nothing leaves
// the app: links, payment pages and sharing only say so, and there are no notifications.
import * as real from '../../native';
import { demoTexts } from '../../../../i18n/extra/demo';
import type { NativeBridge } from '../../native';

export type { NativeBridge };
export const FAKE_NATIVE_KEY = real.FAKE_NATIVE_KEY;

const saySample = (): void => {
  void import('../../../../lib/dialogs').then(({ showAlert }) => showAlert(demoTexts.get('outside')));
};

const PUSH: NativeBridge['push'] = {
  permission: () => Promise.resolve('unsupported'),
  request: () => Promise.resolve('unsupported'),
  token: () => Promise.resolve(null),
  onOpen: () => () => {},
};

export function native(): NativeBridge {
  return { ...real.native(), openExternal: saySample, openPayment: saySample, share: saySample, startLink: () => undefined, onStartLink: () => () => {}, push: PUSH };
}
