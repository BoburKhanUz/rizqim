'use client';

import { forwardRef, useImperativeHandle, useLayoutEffect, useRef, type InputHTMLAttributes } from 'react';
import { formatNumber } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';

type InputProps = Omit<InputHTMLAttributes<HTMLInputElement>, 'value' | 'onChange' | 'type' | 'inputMode'>;

interface PriceInputProps extends InputProps {
  value: number | null;
  onChange: (value: number | null) => void;
}

// 100 000 000 so'm is the most the server takes
const DIGITS = 9;

// A price in whole so'm: the number keyboard, only digits, thinly grouped while they are typed ("24 000").
export const PriceInput = forwardRef<HTMLInputElement, PriceInputProps>(function PriceInput({ value, onChange, ...rest }, outer) {
  const { language } = useI18n();
  const input = useRef<HTMLInputElement>(null);
  useImperativeHandle(outer, () => input.current as HTMLInputElement);
  // How many digits stand before the cursor: the grouping moves it, the digits do not
  const before = useRef<number | null>(null);
  const text = value === null ? '' : formatNumber(value, language);

  useLayoutEffect(() => {
    const digits = before.current;
    before.current = null;
    if (digits === null || !input.current) return;
    let at = 0;
    for (let seen = 0; at < text.length && seen < digits; at++) if (/\d/.test(text[at] ?? '')) seen++;
    input.current.setSelectionRange(at, at);
  });

  return (
    <input
      autoComplete="off"
      {...rest}
      ref={input}
      type="text"
      inputMode="numeric"
      value={text}
      onChange={(event) => {
        const raw = event.target.value;
        const digits = raw.replace(/\D/g, '').slice(0, DIGITS);
        before.current = raw.slice(0, event.target.selectionStart ?? raw.length).replace(/\D/g, '').length;
        onChange(digits === '' ? null : Number(digits));
        // Only a space was deleted: nothing changes, and no render puts the cursor back
        if (digits !== '' && Number(digits) === value) event.target.value = text;
      }}
    />
  );
});
