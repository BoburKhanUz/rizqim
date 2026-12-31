import { useId } from 'react';
import { selectionChanged } from '../../lib/twa';
import { formatMoney } from '../../lib/format';
import { toAmount } from '../../lib/money';
import type { ComboOption, ComboSlot } from '../../types';
import { catalogTexts } from '../../i18n/extra/catalog';
import { PickHead, PickRow } from './PickRow';

interface ComboSlotFieldProps {
  slot: ComboSlot;
  // The options the branch can sell now (an unavailable one is not offered)
  options: ComboOption[];
  picked: string[];
  onPick: (optionUuid: string) => void;
}

// P6-31: one slot of a combo ("Ichimlik"): radio buttons when one is picked, check boxes when several may be, with what
// each option adds to the combo's price. The default is preselected; the server checks the pick again at checkout.
export function ComboSlotField({ slot, options, picked, onPick }: ComboSlotFieldProps) {
  const t = catalogTexts.use();
  const titleId = useId();
  const single = Math.max(1, slot.max_picks) === 1;
  // When some choices cost extra, the free ones say they are in the price ("Narxda") so no one wonders about a missing number
  const hasExtra = options.some((option) => toAmount(option.price_delta) > 0);
  const { min_picks: min, max_picks: max } = slot;
  const rule = min > 0
    ? single ? t('groupRequiredOne') : t(min === max ? 'groupRequiredExact' : 'groupRequiredRange', { min, max })
    : single ? t('groupOptionalOne') : t('groupOptionalUpTo', { max });

  return (
    <section aria-labelledby={titleId} className="flex min-w-0 flex-col gap-0.5">
      <PickHead id={titleId} title={slot.name} rule={options.length === 0 ? t('unavailableNow') : rule} />
      <div role={single ? 'radiogroup' : 'group'} aria-labelledby={titleId} className="flex flex-col divide-y divide-line">
        {options.map((option) => {
          const delta = toAmount(option.price_delta);
          return (
            <PickRow
              key={option.uuid}
              single={single}
              markAtEnd
              checked={picked.includes(option.uuid)}
              onPick={() => {
                selectionChanged();
                onPick(option.uuid);
              }}
              title={`${option.quantity > 1 ? `${option.quantity} × ` : ''}${option.name}`}
              note={[option.variant_name, ...option.modifiers.map((modifier) => modifier.name)].filter(Boolean).join(', ') || undefined}
              value={delta > 0 ? `+${formatMoney(delta)}` : hasExtra ? t('included') : undefined}
            />
          );
        })}
      </div>
    </section>
  );
}
