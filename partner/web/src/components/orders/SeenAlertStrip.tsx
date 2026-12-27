'use client';

import { useRef, useState } from 'react';
import { Eye } from 'lucide-react';
import { Button, cx } from '@rizqim/ui';
import { ignoreSecondPress, partnerText, seenAlertText, type SeenAlert } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

// Phase 8 (H1-W): on the card of an order that accepted itself because it was paid online, until somebody has seen it. The
// card opens the order when it is pressed; this part of it does not.
export function SeenAlertStrip({ seen, onSee }: { seen: SeenAlert; onSee: () => void }) {
  const { language } = useI18n();
  const box = useRef<HTMLDivElement>(null);
  // Once pressed it keeps its height: without the button the order's next step would move under a second press
  const [height, setHeight] = useState<number>();
  const asks = seen.state !== 'seen' && seen.state !== 'changed';
  return (
    <div
      ref={box}
      style={{ minHeight: height }}
      onClick={(event) => event.stopPropagation()}
      className={cx('flex flex-col justify-center gap-2 rounded-control p-2 text-footnote', asks ? 'bg-warning-soft text-warning-soft-fg' : 'bg-surface-2 text-fg')}
    >
      <p role="status" className="font-medium [overflow-wrap:anywhere]">
        {seenAlertText(seen, language)}
      </p>
      {asks && (
        <Button
          variant="secondary"
          icon={Eye}
          className="min-h-12"
          loading={seen.state === 'sending'}
          onClick={(event) => {
            ignoreSecondPress(event.nativeEvent, box.current);
            setHeight(box.current?.offsetHeight);
            onSee();
          }}
        >
          {partnerText('seenButton', language)}
        </Button>
      )}
    </div>
  );
}
