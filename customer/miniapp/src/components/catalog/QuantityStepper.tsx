import { Minus, Plus, Trash2 } from 'lucide-react';
import { cx } from '@rizqim/ui';

interface QuantityStepperProps {
  quantity: number;
  onDecrement: () => void;
  onIncrement: () => void;
  decrementLabel: string;
  incrementLabel: string;
  // The "-" at quantity 1 removes the line: show a bin instead of a minus
  removeAtOne?: boolean;
  // ... or at this quantity (the least a weighed item can be ordered)
  removeAt?: number;
  // The "+" is at the stock limit: it stays pressable (it says why) but looks off
  incrementDimmed?: boolean;
  // The "-" is at the least that can be ordered (a weighed item's minimum): same
  decrementDimmed?: boolean;
  // What is shown between the buttons instead of the number: "0,5 kg" for an item sold by weight
  valueLabel?: string;
  // line: a pill in a row of the cart; bar: beside the main button; weight: across the page, for a dish sold by weight
  size?: keyof typeof SIZE;
  className?: string;
}

const SIZE = {
  line: { group: 'inline-flex rounded-full', button: '', value: 'text-body font-bold', icon: 'size-5' },
  bar: { group: 'inline-flex min-h-14 rounded-button', button: '', value: 'text-headline font-bold', icon: 'size-[22px]' },
  weight: { group: 'flex justify-between rounded-photo px-4 py-5', button: 'bg-surface dark:bg-outline', value: 'text-hero font-extrabold', icon: 'size-[22px]' },
} as const;

const BUTTON =
  'flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-fg transition-transform motion-safe:active:scale-90 ' +
  'focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand';

// - 2 +: two 44x44 buttons on the soft ground. Used on the store page, in a dish's sheet and in the cart.
export function QuantityStepper({
  quantity,
  onDecrement,
  onIncrement,
  decrementLabel,
  incrementLabel,
  removeAtOne = false,
  removeAt = 1,
  incrementDimmed = false,
  decrementDimmed = false,
  valueLabel,
  size = 'line',
  className,
}: QuantityStepperProps) {
  const look = SIZE[size];
  const DecrementIcon = removeAtOne && quantity <= removeAt ? Trash2 : Minus;
  return (
    <div role="group" className={cx('shrink-0 items-center bg-soft', look.group, className)}>
      <button
        type="button"
        aria-label={decrementLabel}
        title={decrementLabel}
        aria-disabled={decrementDimmed || undefined}
        onClick={onDecrement}
        className={cx(BUTTON, look.button, decrementDimmed && 'opacity-40')}
      >
        <DecrementIcon aria-hidden="true" className={look.icon} />
      </button>
      <span aria-live="polite" className={cx('text-center text-fg', look.value, valueLabel ? 'min-w-14 whitespace-nowrap' : 'min-w-6 max-[379px]:min-w-5')}>
        {valueLabel ?? quantity}
      </span>
      <button
        type="button"
        aria-label={incrementLabel}
        title={incrementLabel}
        aria-disabled={incrementDimmed || undefined}
        onClick={onIncrement}
        className={cx(BUTTON, look.button, incrementDimmed && 'opacity-40')}
      >
        <Plus aria-hidden="true" className={look.icon} />
      </button>
    </div>
  );
}
