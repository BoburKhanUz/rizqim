import { useId } from 'react';
import { Minus, Plus } from 'lucide-react';
import { hapticFeedback } from '../../lib/telegram';
import { selectionChanged } from '../../lib/twa';
import { formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import { groupRule, isSingleChoice, sortedModifiers, stepModifier, toggleModifier, type ModifierSelection } from '../../lib/modifiers';
import type { AvailabilityView } from '../../lib/menuAvailability';
import type { Modifier, ModifierGroup } from '../../types';
import { catalogTexts } from '../../i18n/extra/catalog';
import { choiceClasses } from '../look/classes';
import { cx } from '../ui';
import { PickHead, PickRow } from './PickRow';
import { SoldOutBadge } from './SoldOutBadge';

interface ModifierGroupFieldProps {
  group: ModifierGroup;
  selection: ModifierSelection;
  onChange: (next: ModifierSelection) => void;
  availability: AvailabilityView;
}

const STEP_BUTTON =
  'flex size-11 shrink-0 cursor-pointer items-center justify-center rounded-full text-fg focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-brand';

// One group of choices of a product ("Sous tanlang"), with the price each choice adds. One of a few that cost nothing:
// blocks side by side; else rows, with radio buttons when only one may be chosen and check boxes otherwise. A choice the
// stop-list took off is shown, marked "Tugadi", and cannot be picked.
export function ModifierGroupField({ group, selection, onChange, availability }: ModifierGroupFieldProps) {
  // groupRule() reads the chosen language: this follows it
  catalogTexts.use();
  const titleId = useId();
  const single = isSingleChoice(group);
  const modifiers = sortedModifiers(group);
  const asBlocks = single && modifiers.length > 1 && modifiers.length <= 3 && modifiers.every((modifier) => toAmount(modifier.price_delta) === 0 && !availability.isModifierStopped(modifier.id));
  const toggle = (modifier: Modifier) => {
    selectionChanged();
    onChange(toggleModifier(group, selection, modifier));
  };

  return (
    <section aria-labelledby={titleId} className={cx('flex min-w-0 flex-col', asBlocks ? 'gap-2.5' : 'gap-0.5')}>
      <PickHead id={titleId} title={group.name} rule={groupRule(group)} />
      <div role={single ? 'radiogroup' : 'group'} aria-labelledby={titleId} className={asBlocks ? 'flex gap-2' : 'flex flex-col divide-y divide-line'}>
        {modifiers.map((modifier) =>
          asBlocks ? (
            <button
              key={modifier.id}
              type="button"
              role="radio"
              aria-checked={(selection[modifier.id] ?? 0) > 0}
              onClick={() => toggle(modifier)}
              className={cx(
                'min-h-[46px] min-w-0 flex-1 rounded-control px-1.5 py-1.5 text-note font-bold break-words text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                choiceClasses((selection[modifier.id] ?? 0) > 0),
              )}
            >
              {modifier.name}
            </button>
          ) : (
            <ModifierRow
              key={modifier.id}
              modifier={modifier}
              single={single}
              count={selection[modifier.id] ?? 0}
              stopped={availability.isModifierStopped(modifier.id)}
              onToggle={() => toggle(modifier)}
              onStep={(delta) => {
                hapticFeedback('light');
                onChange(stepModifier(group, selection, modifier, delta));
              }}
            />
          ),
        )}
      </div>
    </section>
  );
}

interface ModifierRowProps {
  modifier: Modifier;
  single: boolean;
  count: number;
  stopped: boolean;
  onToggle: () => void;
  onStep: (delta: 1 | -1) => void;
}

function ModifierRow({ modifier, single, count, stopped, onToggle, onStep }: ModifierRowProps) {
  const t = catalogTexts.use();
  const checked = count > 0;
  const delta = toAmount(modifier.price_delta);
  const repeatable = !single && modifier.max_quantity > 1;

  return (
    <div className="flex items-center gap-2">
      <PickRow
        single={single}
        checked={checked}
        disabled={stopped}
        onPick={onToggle}
        title={modifier.name}
        value={stopped ? <SoldOutBadge /> : delta !== 0 ? `${delta > 0 ? '+' : '−'}${formatMoney(Math.abs(delta))}` : undefined}
      />
      {repeatable && checked && !stopped && (
        <div role="group" aria-label={t('quantityOf', { name: modifier.name })} className="inline-flex shrink-0 items-center rounded-full bg-soft">
          <button type="button" aria-label={t('decrease', { name: modifier.name })} onClick={() => onStep(-1)} className={STEP_BUTTON}>
            <Minus aria-hidden="true" className="size-[18px]" />
          </button>
          <span aria-live="polite" className="min-w-5 text-center text-body font-bold text-fg">
            {count}
          </span>
          <button
            type="button"
            aria-label={t('increase', { name: modifier.name })}
            aria-disabled={count >= modifier.max_quantity || undefined}
            onClick={() => onStep(1)}
            className={cx(STEP_BUTTON, count >= modifier.max_quantity && 'opacity-40')}
          >
            <Plus aria-hidden="true" className="size-[18px]" />
          </button>
        </div>
      )}
    </div>
  );
}
