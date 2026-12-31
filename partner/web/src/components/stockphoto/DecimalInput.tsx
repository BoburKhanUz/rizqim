'use client';

import { forwardRef, useImperativeHandle, useLayoutEffect, useRef, type InputHTMLAttributes } from 'react';
import { useI18n } from '../I18nProvider';
import { decimalText, typed } from './decimal';

interface DecimalInputProps extends Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type' | 'inputMode'> {
  // A decimal string; "12." while the rest is being typed
  value: string | null;
  onChange: (value: string | null) => void;
  // 3 for a quantity, 2 for so'm
  decimals?: number;
}

const signs = (text: string) => text.replace(/[^\d.,]/g, '').length;

// A number with a comma or a dot, whatever is typed, thinly grouped, with the number keyboard of a phone.
export const DecimalInput = forwardRef<HTMLInputElement, DecimalInputProps>(function DecimalInput({ value, onChange, decimals = 3, ...rest }, outer) {
  const { language } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  useImperativeHandle(outer, () => input.current as HTMLInputElement);
  // How many digits and commas stand after the cursor: the grouping moves it, they do not
  const after = useRef<number | null>(null);
  const text = value === null ? '' : decimalText(value, language);

  useLayoutEffect(() => {
    const left = after.current;
    after.current = null;
    if (left === null || !input.current) return;
    let at = text.length;
    for (let seen = 0; at > 0 && seen < left; at--) if (/[\d.,]/.test(text[at - 1] ?? '')) seen++;
    input.current.setSelectionRange(at, at);
  });

  return (
    <input
      autoComplete="off"
      {...rest}
      ref={input}
      type="text"
      inputMode="decimal"
      value={text}
      onChange={(event) => {
        const raw = event.target.value;
        const next = typed(raw, decimals);
        after.current = signs(raw.slice(event.target.selectionStart ?? raw.length));
        onChange(next);
        // Nothing changes, and no render puts the text back
        if (next === value) event.target.value = text;
      }}
    />
  );
});
