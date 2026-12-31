import { useEffect, useRef } from 'react';
import { Info, RotateCw } from 'lucide-react';
import { checkoutTexts, type CheckoutText } from '../../i18n/extra/checkout';
import { ShopButton } from '../look';
import { Spinner } from '../ui';

// What is known of an order that was sent and not answered (lib/checkoutAttempt.ts), above the cart
export type AttemptState = 'checking' | 'waiting' | 'notSent' | 'unsure' | 'outdated';

const TEXT: Record<AttemptState, CheckoutText> = {
  checking: 'attemptChecking',
  waiting: 'attemptWaiting',
  notSent: 'attemptNotSent',
  unsure: 'attemptUnsure',
  outdated: 'outdated',
};

// `onLeave`: a new order without waiting to hear of the earlier one, offered when nobody can say what became of it
export function AttemptNotice({ state, onCheck, onLeave }: { state: AttemptState | null; onCheck: () => void; onLeave?: () => void }) {
  const t = checkoutTexts.use();
  const box = useRef<HTMLDivElement>(null);
  // "Order" is pressed from the end of a long cart: what became of it must not stay above the screen
  useEffect(() => {
    if (state !== null) box.current?.scrollIntoView?.({ block: 'center' });
  }, [state]);
  return (
    // Always there: a screen reader reads what appears in it
    <div ref={box} role="status" data-testid="checkout-attempt" className={state === null ? 'sr-only' : 'flex items-start gap-3 rounded-button bg-sun px-4 py-3.5 text-on-sun'}>
      {state !== null && (
        <>
          {state === 'checking' ? <Spinner className="mt-px size-[22px] shrink-0" /> : <Info aria-hidden="true" className="mt-px size-[22px] shrink-0" />}
          <div className="flex min-w-0 flex-col items-start gap-2">
            <p className="text-item font-bold">{t(TEXT[state])}</p>
            {(state === 'waiting' || state === 'unsure') && (
              <div className="flex flex-wrap gap-2">
                <ShopButton size="sm" icon={RotateCw} onClick={onCheck}>
                  {t('attemptCheckAgain')}
                </ShopButton>
                {onLeave && (
                  <ShopButton kind="soft" size="sm" onClick={onLeave}>
                    {t('attemptLeave')}
                  </ShopButton>
                )}
              </div>
            )}
          </div>
        </>
      )}
    </div>
  );
}
