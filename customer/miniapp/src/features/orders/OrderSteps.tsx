import { Bike, Check, Clock, CookingPot, House, ShoppingBag, type LucideIcon } from 'lucide-react';
import { cx } from '@rizqim/ui';
import { orderViewTexts } from '../../i18n/extra/orderView';
import { getOrderStatusLook } from '../../lib/orderStatus';
import { useLanguageStore } from '../../store/languageStore';
import type { Order } from '../../types';
import { stepsOf, type StepKey } from './orderView';

// How far an open order is: done in ink, the step it is at in orange with the status as its name, the rest grey
export function OrderSteps({ order }: { order: Order }) {
  const { t } = useLanguageStore();
  const tx = orderViewTexts.use();
  const known = stepsOf(order);
  if (!known) return null;
  const { steps, current } = known;

  const icons: Record<StepKey, LucideIcon> = {
    taken: order.status === 'new' ? Clock : Check,
    cooked: CookingPot,
    onTheWay: Bike,
    handed: order.type === 'delivery' ? House : ShoppingBag,
  };
  const names: Record<StepKey, string> = {
    taken: t('status_accepted'),
    cooked: tx('prepared'),
    onTheWay: t('status_on_the_way'),
    handed: t(order.type === 'delivery' ? 'status_delivered' : 'status_handedOver'),
  };
  const labelKey = getOrderStatusLook(order.status).labelKey;
  const now = order.status === 'preparing' ? tx('cooking') : labelKey && t(labelKey);

  return (
    <ol aria-label={tx('steps')} className="-mx-3.5 flex">
      {steps.map((step, index) => {
        const Icon = icons[step];
        const isNow = index === current;
        const done = index < current;
        return (
          <li key={step} aria-current={isNow ? 'step' : undefined} className="relative flex min-w-0 flex-1 flex-col items-center gap-2 px-0.5">
            {index > 0 && <span aria-hidden="true" className={cx('absolute top-[21px] right-[calc(50%+23px)] h-1 w-[calc(100%-46px)]', index <= current ? 'bg-ink' : 'bg-track')} />}
            <span
              aria-hidden="true"
              className={cx('flex size-[46px] shrink-0 items-center justify-center rounded-full', isNow ? 'bg-action text-on-action' : done ? 'bg-ink text-on-ink' : 'bg-track text-fg-muted')}
            >
              <Icon className="size-[22px]" />
            </span>
            <span className={cx('w-full text-center text-footnote leading-[17px] break-words hyphens-auto text-fg', isNow ? 'font-extrabold' : 'font-semibold')}>
              {(isNow && now) || names[step]}
            </span>
            {done && <span className="sr-only">{tx('stepDone')}</span>}
          </li>
        );
      })}
    </ol>
  );
}
