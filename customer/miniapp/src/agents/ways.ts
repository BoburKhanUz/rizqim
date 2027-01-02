import type { Step } from './api';

/** Where a place is gone on with: its wizard while it may be changed, its opening once the office agreed, else its page. */
export function wayTo(uuid: string, step: Step | null): string {
  if (step === 'approved') return `/joylar/${uuid}/ochish`;
  if (step === null || step === 'draft' || step === 'agreed' || step === 'returned') return `/joylar/${uuid}/davom`;
  return `/joylar/${uuid}`;
}
