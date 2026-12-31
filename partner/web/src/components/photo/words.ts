import { isStaffApiError } from '@rizqim/staff';
import type { Translate } from '@/i18n';
import { describeError } from '../menu/serverError';
import type { PhotoKind } from './kind';

// What a failed request about the photos says. A limit (of the day, of one import) is said in the server's own words.
export function photoTrouble(kind: Pick<PhotoKind, 'limit'>, error: unknown, t: Translate): string {
  if (isStaffApiError(error) && error.status === 429 && error.reason === kind.limit) return error.message;
  const view = describeError(error, t);
  const about = Object.entries(view.fields).map(([field, message]) => {
    const index = /^photos\.(\d+)$/.exec(field)?.[1];
    return index === undefined ? message : `${t('ph_photo_n', { n: Number(index) + 1 })}: ${message}`;
  });
  return about.length > 0 ? [...new Set(about)].join(' ') : view.message;
}
