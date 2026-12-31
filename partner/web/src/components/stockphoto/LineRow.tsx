'use client';

import { useRef, useState, type ReactNode } from 'react';
import { cx, fieldClass, formatMoney } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { openField } from '../photo/styles';
import type { StockLine } from './api';
import { chosenOption, isYellow, type LineEdit, type Row } from './check';
import { DecimalInput } from './DecimalInput';
import { UnitChoice } from './UnitChoice';
import { same } from './decimal';
import { eachQuestion, optionText, quantityText, reasonsOf, secondLine } from './words';

export interface LineActions {
  edit: (line: StockLine, change: Partial<LineEdit>) => void;
  // The line the person is at: it is marked on the photo beside
  look: (line: StockLine) => void;
  open: (line: StockLine) => void;
  // From one field to the next one that is still empty
  next: () => void;
}

interface LineRowProps {
  row: Row;
  wide: boolean;
  errors: Record<string, string> | undefined;
  actions: LineActions;
}

// "12,5 kg"
const SHORT = 8;

// One line of the paper as it goes into stock. Two rows of words on a phone; where the list is wide enough, one.
export function LineRow({ row, wide, errors, actions }: LineRowProps) {
  const { t, language } = useI18n();
  const words = { t, language };
  const { line, target, amount, open } = row;
  const [expanded, setExpanded] = useState(false);
  const choice = useRef<HTMLDivElement>(null);
  const { name } = target;
  const asks = row.asksQuantity || row.asksEach !== null;
  const yellow = isYellow(row);
  const second = secondLine(row, words);
  const quantity = quantityText(row, words);
  // Beside a question they are answers to it, in sight at once
  const options = (yellow || line.ask !== null || !row.answered) && line.options.length > 1 ? line.options : [];
  const inPlace = expanded || asks;
  const chosen = chosenOption(row);
  const answers = options.map((_, index) => optionText(row, index, words));
  // On a wide list two short ones stand where the quantity would, as long as one of them says it; anything longer has its own line
  const beside = !asks && chosen >= 0 && answers.every((text) => text.length <= SHORT) && options.every((option) => option.quantity !== null) && !same(options[0]?.quantity ?? null, options[1]?.quantity ?? null);
  const reasons = reasonsOf(row, words, wide);

  const press = () => {
    actions.look(line);
    // The two choices are in sight already where the row is wide
    const inSight = (asks || !expanded) && choice.current !== null && choice.current.offsetParent !== null;
    if (options.length === 0 || inSight) actions.open(line);
    else setExpanded((old) => !old);
  };

  const input = (value: string | null, isOpen: boolean, label: string, onChange: (value: string | null) => void) => (
    <DecimalInput
      value={value}
      onChange={onChange}
      aria-label={`${name}: ${label}`}
      data-open={isOpen ? '' : undefined}
      enterKeyHint="next"
      onKeyDown={(event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        actions.next();
      }}
      className={cx(fieldClass, 'min-h-12.5 w-26! shrink-0 text-center text-headline font-bold tabular-nums', isOpen && openField)}
    />
  );

  let fields: ReactNode = null;
  if (asks) {
    fields = (
      <div className="relative z-1 col-span-full basis-full flex flex-wrap items-center justify-end gap-2 pt-2 @xl:order-7">
        {row.asksQuantity && line.units.length > 1 && <UnitChoice units={line.units} value={row.unit.unit} name={name} onChoose={(unit) => actions.edit(line, { unit, each: null })} />}
        {row.asksQuantity && input(row.quantityTyped, open.includes('quantity'), t('sph_ask_quantity'), (value) => actions.edit(line, { quantity: value }))}
        {row.asksEach && (
          <label className="flex flex-wrap items-center justify-end gap-x-3 gap-y-1">
            {row.asksQuantity && <span className="text-footnote font-bold text-warning-soft-fg">{eachQuestion(row.asksEach, t)}</span>}
            {input(row.eachTyped, open.includes('each'), eachQuestion(row.asksEach, t), (value) => actions.edit(line, { each: value }))}
          </label>
        )}
      </div>
    );
  }

  return (
    <li
      data-line={line.key}
      onFocusCapture={() => actions.look(line)}
      className={cx(
        'relative flex flex-wrap items-start justify-between gap-x-3 px-4 py-[11px] @xl:grid @xl:min-h-[66px] @xl:grid-cols-[minmax(0,186px)_minmax(8rem,1fr)_auto_minmax(118px,auto)] @xl:items-center',
        yellow && 'bg-warning-soft/30',
      )}
    >
      {/* All of the row is one press; what can be pressed inside of it lies above */}
      <button
        type="button"
        aria-label={t('sph_edit_name', { name })}
        aria-expanded={options.length > 0 && !wide && !asks ? expanded : undefined}
        onClick={press}
        className="absolute inset-0 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand"
      />
      {/* With large text the numbers go under the name before the name is broken into letters */}
      <div className="min-w-[min(100%,7.5rem)] flex-1">
        <p className="text-body font-bold text-fg [overflow-wrap:anywhere]">
          {name}
          {target.id === null && <span className="ml-1.5 inline-block rounded-full bg-success-soft px-2 text-footnote font-bold text-success-soft-fg">{t('sph_new')}</span>}
        </p>
        {second && <p className="text-footnote text-fg-muted [overflow-wrap:anywhere]">{second}</p>}
      </div>
      <div className="ml-auto text-right tabular-nums @xl:contents">
        <p className={cx('text-body font-bold text-fg @xl:order-3 @xl:min-w-16', (row.asksQuantity || beside) && '@xl:hidden')}>{quantity}</p>
        <p className="text-footnote text-fg-muted @xl:order-5 @xl:col-start-4 @xl:text-body @xl:font-bold @xl:text-fg">{amount === null ? '' : formatMoney(amount, language)}</p>
      </div>
      {reasons.length > 0 && (
        <div className="col-span-full basis-full text-footnote font-bold text-warning-soft-fg @xl:order-2 @xl:col-span-1">
          {reasons.map((reason) => (
            <p key={reason} className="[overflow-wrap:anywhere]">
              {reason}
            </p>
          ))}
        </div>
      )}
      {reasons.length === 0 && <span aria-hidden="true" className="hidden @xl:order-2 @xl:block" />}
      {options.length > 0 && (
        <div ref={choice} role="group" aria-label={name} className={cx('relative z-1 col-span-full basis-full grid-cols-2 gap-2 pt-2.5 @xl:flex', beside ? '@xl:order-3 @xl:col-span-1 @xl:pt-0' : '@xl:order-6 @xl:flex-wrap @xl:justify-end', inPlace ? 'grid' : 'hidden')}>
          {options.map((option, index) => (
            <button
              key={`${option.quantity}|${option.amount}`}
              type="button"
              aria-pressed={index === chosen}
              onClick={() => {
                actions.edit(line, { ...(option.quantity !== null && { quantity: option.quantity }), amount: option.amount, unit: line.unit });
                setExpanded(false);
              }}
              className={cx(
                'min-h-11.5 rounded-control border px-3 text-body font-bold tabular-nums @xl:px-2.5 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand @xl:min-h-11',
                index === chosen ? 'border-fg bg-fg text-surface' : 'border-line bg-surface text-fg',
              )}
            >
              {answers[index]}
            </button>
          ))}
          {!asks && (
            <button type="button" onClick={() => actions.open(line)} className="col-span-2 min-h-11 rounded-control text-body font-bold text-brand focus-visible:outline-2 focus-visible:outline-brand @xl:hidden">
              {t('sph_other')}
            </button>
          )}
        </div>
      )}
      {fields}
      {errors && Object.keys(errors).length > 0 && (
        <p role="alert" className="col-span-full basis-full pt-1 text-footnote font-bold text-danger-soft-fg @xl:order-8">
          {[...new Set(Object.values(errors))].join(' ')}
        </p>
      )}
    </li>
  );
}
