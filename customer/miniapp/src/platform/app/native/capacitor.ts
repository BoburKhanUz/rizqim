// The only file that touches Capacitor. The plugins themselves are in the Android package (customer/mobile); here they are
// named, not imported: each plugin's npm package would bring its browser stand-in into the bundle.
import { Capacitor, registerPlugin } from '@capacitor/core';
import type { NativeBridge } from '../native';
import { createBridge, type ShellPlugins } from './bridge';

let bridge: NativeBridge | null = null;

/** The bridge of the installed app; null in a plain browser. */
export function capacitorBridge(): NativeBridge | null {
  if (!Capacitor.isNativePlatform()) return null;
  return (bridge ??= createBridge(
    {
      platform: Capacitor.getPlatform() === 'ios' ? 'ios' : 'android',
      shell: registerPlugin<ShellPlugins['shell']>('RizqimShell'),
      app: registerPlugin<ShellPlugins['app']>('App'),
      browser: registerPlugin<ShellPlugins['browser']>('Browser'),
      push: registerPlugin<ShellPlugins['push']>('PushNotifications'),
      session: registerPlugin<ShellPlugins['session']>('RizqimSession'),
    },
    () => import('./effects'),
  ));
}
