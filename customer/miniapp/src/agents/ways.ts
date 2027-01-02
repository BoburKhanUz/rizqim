import { useSearchParams } from 'react-router-dom';
import type { Step } from './api';

/** Where a place is gone on with: its wizard while it may be changed, its opening once the office agreed, else its page. */
export function wayTo(uuid: string, step: Step | null): string {
  if (step === 'approved') return `/joylar/${uuid}/ochish`;
  if (step === null || step === 'draft' || step === 'agreed' || step === 'returned') return `/joylar/${uuid}/davom`;
  return `/joylar/${uuid}`;
}

/** The month the pay is looked at, null for this one. */
export const useMonth = (): string | null => useSearchParams()[0].get('oy');

/** The same month on another screen of the pay. */
export const withMonth = (path: string, month: string | null): string => (month ? `${path}?oy=${month}` : path);
