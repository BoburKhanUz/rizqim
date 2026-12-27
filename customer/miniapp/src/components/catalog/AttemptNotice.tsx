import { useEffect, useRef } from 'react';
import { Info, RotateCw } from 'lucide-react';
import { checkoutTexts, type CheckoutText } from '../../i18n/extra/checkout';
import { Button, Spinner } from '../ui';

// What is known of an order that was sent and not answered (lib/checkoutAttempt.ts), above the cart
export type AttemptState = 'checking' | 'waiting' | 'notSent' | 'unsure' | 'outdated';

const TEXT: Record<AttemptState, CheckoutText> = {
  checking: 'attemptChecking',
  waiting: 'attemptWaiting',
  notSent: 'attemptNotSent',
  unsure: 'attemptUnsure',
  outdated: 'outdated',
};

export function AttemptNotice({ state, onCheck }: { state: AttemptState | null; onCheck: () => void }) {
  const t = checkoutTexts.use();
  const box = useRef<HTMLDivElement>(null);
  // "Order" is pressed from the end of a long cart: what became of it must not stay above the screen
  useEffect(() => {
    if (state !== null) box.current?.scrollIntoView?.({ block: 'center' });
  }, [state]);
  return (
    // Always there: a screen reader reads what appears in it
    <div ref={box} role="status" data-testid="checkout-attempt" className={state === null ? 'sr-only' : 'flex items-start gap-3 rounded-card bg-warning-soft p-4 text-warning-soft-fg'}>
      {state !== null && (
        <>
          {state === 'checking' ? <Spinner className="mt-0.5 size-5 shrink-0" /> : <Info aria-hidden="true" className="mt-0.5 size-5 shrink-0" />}
          <div className="flex min-w-0 flex-col items-start gap-2">
            <p className="text-body font-medium">{t(TEXT[state])}</p>
            {(state === 'waiting' || state === 'unsure') && (
              <Button variant="secondary" icon={RotateCw} onClick={onCheck}>
                {t('attemptCheckAgain')}
              </Button>
            )}
          </div>
        </>
      )}
    </div>
  );
}
