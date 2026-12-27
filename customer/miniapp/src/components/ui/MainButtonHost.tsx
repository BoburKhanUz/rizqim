import { useMainButtonFallback } from '../../hooks/useMainButton';
import { useOffline } from '../../platform/hooks';
import { Button } from '@rizqim/ui';

// The in-page stand-in for Telegram's MainButton (hooks/useMainButton.ts), drawn in the bottom dock above the
// navigation. It sends something to the server on every screen that has it, so without a connection it waits (the
// installed app; Telegram's build covers the whole app then). Renders nothing while no screen asks for a main button or
// while Telegram's own is used.
export function MainButtonHost() {
  const { owner, text, enabled, progress, visible, onClick } = useMainButtonFallback();
  const { offline } = useOffline();
  if (!owner || !visible) return null;
  return (
    <div className="dock-ground px-4 pb-3">
      {/* A disabled button is half transparent: without a ground of its own the page's text runs through its label */}
      <div className="rounded-card bg-page">
        <Button size="lg" fullWidth disabled={!enabled || offline} loading={progress} onClick={onClick} className="shadow-lg">
          {text}
        </Button>
      </div>
    </div>
  );
}
