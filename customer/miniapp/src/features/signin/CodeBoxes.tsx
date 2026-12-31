import type { ComponentProps, Ref } from 'react';
import { cx } from '@rizqim/ui';
import { useTyping } from './useTyping';
import { CODE_LENGTH } from './words';

type CodeBoxesProps = Omit<ComponentProps<'input'>, 'value' | 'className' | 'ref'> & { value: string; ref?: Ref<HTMLInputElement> };

/**
 * Six boxes over ONE field: what the person types, pastes or the keyboard offers goes into it whole, and a screen reader
 * meets one field with one name. The field itself is see-through; its digits are drawn in the boxes.
 */
export function CodeBoxes({ value, ref, ...input }: CodeBoxesProps) {
  const { tight } = useTyping();
  const wrong = Boolean(input['aria-invalid']);
  const next = Math.min(value.length, CODE_LENGTH - 1);
  return (
    <div className="relative">
      <div aria-hidden="true" className="flex justify-between gap-1.5">
        {Array.from({ length: CODE_LENGTH }, (_, place) => (
          <span
            key={place}
            className={cx(
              'flex max-w-12.5 min-w-0 flex-1 items-center justify-center rounded-field text-[26px] font-extrabold text-fg ring-inset transition-shadow',
              tight ? 'h-12' : 'h-15.5',
              wrong ? 'bg-surface ring-2 ring-danger' : place === next ? 'bg-surface ring-2 ring-ink' : 'bg-soft',
            )}
          >
            {value[place]}
          </span>
        ))}
      </div>
      <input
        {...input}
        ref={ref}
        value={value}
        inputMode="numeric"
        enterKeyHint="done"
        // The boxes fill from the left: a digit is added at the end wherever the field was tapped
        onSelect={({ currentTarget: field }) => {
          const { selectionStart: start, selectionEnd: end } = field;
          if (start === end && start !== field.value.length) field.setSelectionRange(field.value.length, field.value.length);
        }}
        className="absolute inset-0 size-full scroll-mb-4 bg-transparent text-center text-[26px] text-transparent caret-transparent outline-none selection:bg-transparent placeholder:text-transparent"
      />
    </div>
  );
}
