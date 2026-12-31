import { cx } from '@rizqim/ui';

// The class lists of the customer's look (docs/DESIGN.md): for what has to look like one of the pieces here but is
// something else (a <Link>, a <summary>).

export const FOCUS = 'focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand';

export type ShopButtonKind = 'main' | 'ink' | 'soft' | 'link';
export type ShopButtonSize = 'md' | 'sm';

const KIND: Record<ShopButtonKind, string> = {
  main: 'min-h-14 rounded-button bg-action px-4 py-2 text-main font-extrabold text-on-action',
  ink: 'rounded-button bg-ink text-on-ink',
  soft: 'rounded-button bg-soft text-fg',
  link: 'min-h-11 text-item font-bold text-fg',
};
const SIZE: Record<ShopButtonSize, string> = {
  md: 'min-h-13 px-5 py-2 text-item font-bold',
  sm: 'min-h-11 px-4 py-1.5 text-body font-bold',
};

// main: the one orange button of a screen; ink: the small and second main ones; soft: the quiet ones; link: ink words alone.
// A main button that is off is grey with words that can be read: they say why.
export function shopButtonClasses({
  kind = 'ink',
  size = 'md',
  fullWidth = false,
  className,
}: { kind?: ShopButtonKind; size?: ShopButtonSize; fullWidth?: boolean; className?: string } = {}): string {
  return cx(
    'inline-flex cursor-pointer select-none items-center justify-center gap-2 text-center',
    'transition-[transform,opacity,background-color] duration-150 motion-safe:active:scale-[0.98]',
    FOCUS,
    'disabled:cursor-not-allowed disabled:aria-busy:opacity-60',
    kind !== 'link' && 'not-aria-busy:disabled:bg-soft',
    'not-aria-busy:disabled:text-fg-muted',
    kind === 'main' && 'not-aria-busy:disabled:text-headline not-aria-busy:disabled:font-bold',
    KIND[kind],
    (kind === 'ink' || kind === 'soft') && SIZE[size],
    fullWidth && 'w-full',
    className,
  );
}

// The look of an input, a select or a textarea: a soft block without a border, 16px letters at least (iOS zooms into less)
export const softFieldClass = cx(
  'min-h-13 w-full min-w-0 rounded-field bg-soft px-4 py-3 text-item text-fg outline-none transition-shadow',
  'placeholder:text-fg-muted focus:ring-2 focus:ring-ink focus:ring-inset aria-invalid:ring-2 aria-invalid:ring-danger aria-invalid:ring-inset',
  'disabled:cursor-not-allowed disabled:opacity-60',
);

// A part of a page after another: the 8px soft band across the screen (the page's own side padding is 20px, px-5)
export const BAND = '-mx-5 border-t-8 border-soft px-5';

const CHOICE = 'cursor-pointer transition-[background-color,box-shadow] has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand';
// A choice of a few: taken, it has a 2px ink edge on the soft ground; else a hairline
export const choiceClasses = (taken: boolean, off = false): string =>
  cx(CHOICE, taken ? 'bg-soft ring-2 ring-ink ring-inset' : 'ring-1 ring-outline ring-inset', off && 'cursor-not-allowed opacity-50');
