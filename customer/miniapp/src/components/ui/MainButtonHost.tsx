import { useMainButtonFallback } from '../../hooks/useMainButton';
import { useOffline } from '../../platform/hooks';
import { Button, cx } from '@rizqim/ui';
import { OFF_BUTTON } from './offButton';

// The in-page stand-in for Telegram's MainButton (hooks/useMainButton.ts), drawn in the bottom dock above the
// navigation. It sends something to the server on every screen that has it, so without a connection it waits (the
// installed app; Telegram's build covers the whole app then). Renders nothing while no screen asks for a main button or
// while Telegram's own is used.
export function MainButtonHost() {
  const { owner, text, enabled, waiting, progress, visible, onClick } = useMainButtonFallback();
  const { offline } = useOffline();
  if (!owner || !visible) return null;
  // Off, its label is the reason ("Minimal buyurtma: 30 000 so'm"): grey, and as easy to read as any other text
  const off = ((!enabled && !waiting) || offline) && !progress;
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
