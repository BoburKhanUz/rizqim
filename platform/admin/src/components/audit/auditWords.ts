import { isMessageKey, type MessageKey } from '@/i18n';

// What an action is in words, where it has any: "fleet_zone.saved" → audit_a_fleet_zone_saved. The rest are shown by their name.
export function actionWords(action: string): MessageKey | null {
  const key = `audit_a_${action.replace(/^admin\./, '').replace(/\./g, '_')}`;
  return isMessageKey(key) ? key : null;
}
