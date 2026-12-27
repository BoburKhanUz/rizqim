import { useRef, useState } from 'react';
import { Eye } from 'lucide-react';
import { ignoreSecondPress, partnerText, seenAlertText, type SeenAlert } from '@rizqim/staff';
import { useLanguageStore } from '../../store/languageStore';
import { hapticFeedback } from '../../lib/telegram';
import { Button, cx } from '../ui';

// Phase 8 (H1-W): on the card and the screen of an order that accepted itself because it was paid online, until somebody has
// seen it
export function SeenAlertStrip({ seen, onSee }: { seen: SeenAlert; onSee: (seen: SeenAlert) => void }) {
  const language = useLanguageStore((state) => state.language);
  const box = useRef<HTMLDivElement>(null);
  // Once pressed it keeps its height: without the button the order's next step would move under a second press
  const [height, setHeight] = useState<number>();
  const asks = seen.state !== 'seen' && seen.state !== 'changed';
  return (
    <div
      ref={box}
      style={{ minHeight: height }}
      className={cx('flex flex-col justify-center gap-2 rounded-control p-2.5 text-footnote', asks ? 'bg-warning-soft text-warning-soft-fg' : 'bg-surface-2 text-fg')}
    >
      <p role="status" className="font-medium [overflow-wrap:anywhere]">
        {seenAlertText(seen, language)}
      </p>
      {asks && (
        <Button
          variant="secondary"
          icon={Eye}
          fullWidth
          className="min-h-12"
          loading={seen.state === 'sending'}
          onClick={(event) => {
            hapticFeedback('medium');
            ignoreSecondPress(event.nativeEvent, box.current);
            setHeight(box.current?.offsetHeight);
            onSee(seen);
          }}
        >
          {partnerText('seenButton', language)}
        </Button>
      )}
    </div>
  );
}
