'use client';

import { useId, useState } from 'react';
import { cx, Field, fieldClass } from '@rizqim/ui';
import { useStockIngredients } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { plain, type Target } from './check';

const SHOWN = 6;

interface IngredientFieldProps {
  branchId: number;
  target: Target;
  // The name as it is typed; it counts only once something is chosen, or as the name of a new one
  text: string;
  error: string | undefined;
  onType: (text: string) => void;
  onChoose: (target: Target) => void;
}

// The store's ingredients, found by a part of the name, or a new one under the name that is typed.
export function IngredientField({ branchId, target, text, error, onType, onChoose }: IngredientFieldProps) {
  const t = useT();
  const id = useId();
  const all = useStockIngredients(branchId).data ?? [];
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const wanted = plain(text);
  const matches = all.filter((one) => plain(one.name).includes(wanted)).slice(0, SHOWN);
  const exact = all.some((one) => plain(one.name) === wanted);
  const choices: Target[] = [...matches.map((one) => ({ id: one.id, name: one.name, base: one.base_unit })), ...(wanted !== '' && !exact ? [{ id: null, name: text.trim() }] : [])];
  const choose = (choice: Target | undefined) => {
    if (!choice) return;
    onChoose(choice);
    setOpen(false);
    setActive(-1);
  };

  return (
    <div className="flex flex-col gap-1">
      <Field label={t('sph_ingredient')} error={error}>
        {(control) => (
          <input
            {...control}
            role="combobox"
            aria-autocomplete="list"
            aria-expanded={open}
            aria-controls={`${id}-list`}
            aria-activedescendant={open && active >= 0 ? `${id}-${active}` : undefined}
            value={text}
            maxLength={255}
            autoComplete="off"
            onChange={(event) => {
              onType(event.target.value);
              setOpen(true);
              setActive(-1);
            }}
            onKeyDown={(event) => {
              if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                setOpen(true);
                setActive((old) => (choices.length === 0 ? -1 : (old + (event.key === 'ArrowDown' ? 1 : old < 0 ? choices.length : choices.length - 1)) % choices.length));
              } else if (event.key === 'Enter' && open && active >= 0) {
                event.preventDefault();
                choose(choices[active]);
              }
            }}
            className={cx(fieldClass, 'min-h-12 font-bold')}
          />
        )}
      </Field>
      <p role="status" className="sr-only">
        {open ? t('sph_ingredient_found', { n: matches.length }) : ''}
      </p>
      <ul id={`${id}-list`} role="listbox" aria-label={t('sph_ingredient')} hidden={!open || choices.length === 0} className="overflow-hidden rounded-control border border-line bg-surface">
        {choices.map((choice, index) => (
          <li
            key={choice.id ?? 'new'}
            id={`${id}-${index}`}
            role="option"
            aria-selected={choice.id !== null && choice.id === target.id}
            // The field keeps the focus, and the keyboard of a phone stays where it is
            onMouseDown={(event) => event.preventDefault()}
            onClick={() => choose(choice)}
            className={cx('flex min-h-11 cursor-pointer items-center px-3 py-1.5 text-body [overflow-wrap:anywhere] [&+li]:border-t [&+li]:border-line', index === active && 'bg-surface-2', choice.id === null ? 'font-bold text-brand' : 'text-fg')}
          >
            {choice.id === null ? t('sph_ingredient_new', { name: choice.name }) : choice.name}
          </li>
        ))}
      </ul>
    </div>
  );
}
