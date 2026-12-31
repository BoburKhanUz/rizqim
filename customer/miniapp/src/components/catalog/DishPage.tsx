import { useEffect, useId, useRef, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { ArrowLeft } from 'lucide-react';
import { keepTabInside } from '@rizqim/ui';
import { useBackLayer } from '../../platform/hooks';
import { useLanguageStore } from '../../store/languageStore';
import { RoundButton } from '../look/RoundButton';
import { cx } from '../ui';
import { useSheetSwipe } from './sheetSwipe';

interface DishPageProps {
  title: ReactNode;
  // Above the title: the restaurant
  over?: ReactNode;
  description?: ReactNode;
  photo: ReactNode;
  // The height of the photo on a phone of the usual size; on a smaller one it gives way to the words
  photoSize: 'tall' | 'medium' | 'short';
  titleSize?: 'hero' | 'screen';
  // The buttons at the bottom, always in sight
  bar?: ReactNode;
  onClose: () => void;
  children?: ReactNode;
}

// Taller than wide only where the screen has the room: svh, so Telegram's half-open window counts too
const PHOTO = { tall: 'h-[min(448px,53svh)]', medium: 'h-[min(330px,39svh)]', short: 'h-[min(236px,28svh)]' } as const;

// A dish on the whole screen, over the page it was opened from: its photo, and what there is to choose on a sheet over the
// photo's edge. It is a dialog: Escape, the system back, the button and a swipe down close it, the focus stays inside and
// goes back to where it was, the page behind does not scroll.
export function DishPage({ title, over, description, photo, photoSize, titleSize = 'hero', bar, onClose, children }: DishPageProps) {
  const close = useLanguageStore((state) => state.t('close'));
  const titleId = useId();
  const descriptionId = useId();
  const panel = useRef<HTMLDivElement>(null);
  const sheet = useRef<HTMLDivElement>(null);
  const onCloseRef = useRef(onClose);
  useEffect(() => {
    onCloseRef.current = onClose;
  });
  useBackLayer(true, onClose);
  useSheetSwipe(sheet, onClose);

  useEffect(() => {
    const element = panel.current;
    const previous = document.activeElement as HTMLElement | null;
    element?.focus({ preventScroll: true });
    const overflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const onKeyDown = (event: KeyboardEvent) => {
      // A question over the page (DialogHost) answers for itself
      if (element && document.activeElement !== document.body && !element.contains(document.activeElement)) return;
      if (event.key === 'Escape') {
        event.stopPropagation();
        onCloseRef.current();
      }
      if (element) keepTabInside(event, element);
    };
    document.addEventListener('keydown', onKeyDown);
    return () => {
      document.removeEventListener('keydown', onKeyDown);
      document.body.style.overflow = overflow;
      previous?.focus?.({ preventScroll: true });
    };
  }, []);

  return createPortal(
    <div className="fixed inset-0 z-[120] flex justify-center bg-page pl-[var(--rz-inset-left)] pr-[var(--rz-inset-right)] pt-[var(--rz-inset-top)] animate-fade-in">
      <div
        ref={panel}
        role="dialog"
        aria-modal="true"
        aria-labelledby={titleId}
        aria-describedby={description ? descriptionId : undefined}
        tabIndex={-1}
        className="flex h-full w-full max-w-md flex-col overflow-x-clip overflow-y-auto bg-page text-fg outline-none"
      >
        <div className="sticky top-0 z-20 h-0">
          <RoundButton icon={ArrowLeft} label={close} tone="photo" onClick={onClose} className="absolute left-4 top-3.5" />
        </div>
        <div className={cx('flex shrink-0 [&>*]:size-full', PHOTO[photoSize])}>{photo}</div>
        <div ref={sheet} className="relative z-10 -mt-7 flex flex-1 flex-col gap-5.5 rounded-t-panel bg-page px-5 pb-6 pt-6">
          <div className="flex flex-col gap-1">
            {over && <p className="text-note text-fg-muted">{over}</p>}
            <h2 id={titleId} className={cx('font-extrabold break-words', titleSize === 'hero' ? 'text-hero' : 'text-screen')}>{title}</h2>
            {description && <p id={descriptionId} className="text-body leading-[1.47] text-fg-muted">{description}</p>}
          </div>
          {children}
        </div>
        {bar && (
          <div data-testid="dish-bar" className="sticky bottom-0 z-20 flex gap-3 border-t border-line bg-page px-5 pb-[max(22px,calc(var(--rz-inset-bottom)+12px))] pt-3">
            {bar}
          </div>
        )}
      </div>
    </div>,
    document.body,
  );
}
