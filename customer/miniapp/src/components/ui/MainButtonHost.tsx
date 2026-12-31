import { useMainButtonFallback } from '../../hooks/useMainButton';
import { useKeyboard, useOffline } from '../../platform/hooks';
import { Button, cx } from '@rizqim/ui';
import { useLook } from '../../lib/look';
import { ShopButton } from '../look/ShopButton';
import { OFF_BUTTON } from './offButton';

// The main button of the page (hooks/useMainButton.ts), drawn in the bottom dock above the navigation: the customer's always,
// the staff's where Telegram's own is not there. Without a connection it waits (the installed app; Telegram's build covers the
// whole app then), unless the screen says it needs no server. Renders nothing while no screen asks for it.
export function MainButtonHost() {
  const { owner, text, amount, enabled, waiting, progress, visible, needsNetwork, onClick } = useMainButtonFallback();
  const { offline: disconnected } = useOffline();
  const { open: typing } = useKeyboard();
  const offline = disconnected && needsNetwork;
  const shop = useLook() === 'shop';
  if (!owner || !visible) return null;
  // Off, its label is the reason ("Eng kam buyurtma: 30 000 so'm"): grey, and as easy to read as any other text
  const off = ((!enabled && !waiting) || offline) && !progress;
  if (shop) {
    return (
      <div
        data-testid="main-button"
        // The field keeps the focus: else the keyboard goes at the first touch and the button moves away from under the finger
        onMouseDown={typing ? (event) => event.preventDefault() : undefined}
        className="bg-page px-5 pt-2.5 pb-3"
      >
        <ShopButton
          // Off, it is grey and says why
          kind={off ? 'soft' : 'main'}
          fullWidth
          disabled={!enabled || offline}
          loading={progress}
          onClick={onClick}
          amount={off ? undefined : amount}
          // Waiting for an answer, it keeps the look of the action
          className={cx(off ? 'min-h-14' : amount && 'px-5', !off && !enabled && 'disabled:bg-action! disabled:text-main! disabled:font-extrabold! disabled:text-on-action!')}
        >
          {text}
        </ShopButton>
      </div>
    );
  }
  return (
    <div className="dock-ground px-4 pb-3">
      {/* A colour of the dark theme lets the page's text through: the button has a ground of its own */}
      <div className="rounded-card bg-page">
        <Button
          size="lg"
          fullWidth
          variant={off ? 'secondary' : 'primary'}
          disabled={!enabled || offline}
          loading={progress}
          onClick={onClick}
          className={off ? OFF_BUTTON : cx('shadow-lg', waiting && 'disabled:opacity-100!')}
        >
          {text}
        </Button>
      </div>
    </div>
  );
}
