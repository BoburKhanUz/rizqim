import { cx } from '@rizqim/ui';

// The field of a phone number: "+998" stands before what is typed
export const phoneFieldClass = (wrong = false): string =>
  cx(
    'flex min-h-15 items-stretch gap-2.5 rounded-button bg-soft px-4.5 text-title font-bold text-fg transition-shadow',
    'focus-within:ring-2 focus-within:ring-ink focus-within:ring-inset',
    wrong && 'ring-2 ring-danger ring-inset',
  );
export const phoneInputClass = 'min-w-0 flex-1 border-none bg-transparent py-2 outline-none placeholder:font-semibold placeholder:text-fg-muted';
