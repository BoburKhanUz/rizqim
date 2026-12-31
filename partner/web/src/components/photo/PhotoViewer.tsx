'use client';

import { useEffect, useRef, useState, type PointerEvent } from 'react';
import { createPortal } from 'react-dom';
import { X } from 'lucide-react';
import { cx, FOCUSABLE, keepTabInside, Spinner } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { frameOf } from './geometry';
import type { ImportPhoto, PhotoKind, PhotoLine } from './kind';

const MAX_ZOOM = 6;
const DOUBLE_TAP_MS = 300;

interface View {
  scale: number;
  x: number;
  y: number;
}
const WHOLE: View = { scale: 1, x: 0, y: 0 };

// A whole photo over the whole screen. Two fingers, a double tap, the wheel or + and - make it larger, a finger moves it.
export function PhotoViewer({ kind, photos, urls, line, start, onClose }: { kind: Pick<PhotoKind, 'words'>; photos: ImportPhoto[]; urls: Record<number, string>; line: PhotoLine | null; start: number; onClose: () => void }) {
  const t = useT();
  const [n, setN] = useState(start);
  const [view, setView] = useState<View>(WHOLE);
  const panel = useRef<HTMLDivElement>(null);
  const stage = useRef<HTMLDivElement>(null);
  const fingers = useRef(new Map<number, { x: number; y: number }>());
  const lastTap = useRef({ at: 0, x: 0, y: 0 });
  const close = useRef(onClose);
  useEffect(() => {
    close.current = onClose;
  });

  // `by` times larger around a point of the screen, which stays under the finger; never moved off the screen
  const zoom = (by: number, at?: { x: number; y: number }, moved = { x: 0, y: 0 }) =>
    setView((old) => {
      const box = stage.current?.getBoundingClientRect();
      if (!box) return old;
      const scale = Math.min(MAX_ZOOM, Math.max(1, old.scale * by));
      const point = { x: (at?.x ?? box.left + box.width / 2) - box.left - box.width / 2, y: (at?.y ?? box.top + box.height / 2) - box.top - box.height / 2 };
      const real = scale / old.scale;
      const edge = { x: (box.width * (scale - 1)) / 2, y: (box.height * (scale - 1)) / 2 };
      return {
        scale,
        x: Math.min(edge.x, Math.max(-edge.x, point.x - (point.x - old.x) * real + moved.x)),
        y: Math.min(edge.y, Math.max(-edge.y, point.y - (point.y - old.y) * real + moved.y)),
      };
    });
  const zoomRef = useRef(zoom);
  useEffect(() => {
    zoomRef.current = zoom;
  });

  useEffect(() => {
    const previous = document.activeElement as HTMLElement | null;
    const box = panel.current;
    box?.querySelector<HTMLElement>(FOCUSABLE)?.focus();
    const overflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';
    const onKeyDown = (event: KeyboardEvent) => {
      if (event.key === 'Escape') close.current();
      if (event.key === '+' || event.key === '=') zoomRef.current(1.5);
      if (event.key === '-') zoomRef.current(1 / 1.5);
      if (box) keepTabInside(event, box);
    };
    // Not React's onWheel: that one may not stop the page
    const onWheel = (event: WheelEvent) => {
      event.preventDefault();
      zoomRef.current(Math.exp(-event.deltaY / 300), { x: event.clientX, y: event.clientY });
    };
    document.addEventListener('keydown', onKeyDown);
    box?.addEventListener('wheel', onWheel, { passive: false });
    return () => {
      document.removeEventListener('keydown', onKeyDown);
      box?.removeEventListener('wheel', onWheel);
      document.body.style.overflow = overflow;
      previous?.focus?.();
    };
  }, []);

  const middle = () => {
    const all = [...fingers.current.values()];
    const [a, b] = all;
    if (!a) return null;
    return b ? { x: (a.x + b.x) / 2, y: (a.y + b.y) / 2, apart: Math.hypot(a.x - b.x, a.y - b.y) } : { ...a, apart: 0 };
  };
  const down = (event: PointerEvent<HTMLDivElement>) => {
    event.currentTarget.setPointerCapture(event.pointerId);
    fingers.current.set(event.pointerId, { x: event.clientX, y: event.clientY });
    if (fingers.current.size > 1) lastTap.current.at = 0;
  };
  const move = (event: PointerEvent<HTMLDivElement>) => {
    if (!fingers.current.has(event.pointerId)) return;
    const was = middle();
    fingers.current.set(event.pointerId, { x: event.clientX, y: event.clientY });
    const now = middle();
    if (was && now) zoom(was.apart && now.apart ? now.apart / was.apart : 1, now, { x: now.x - was.x, y: now.y - was.y });
  };
  const up = (event: PointerEvent<HTMLDivElement>) => {
    const held = fingers.current.delete(event.pointerId);
    if (!held || event.type === 'pointercancel' || fingers.current.size > 0) return;
    const tap = { at: event.timeStamp, x: event.clientX, y: event.clientY };
    const last = lastTap.current;
    const again = tap.at - last.at < DOUBLE_TAP_MS && Math.hypot(tap.x - last.x, tap.y - last.y) < 30;
    lastTap.current = again ? { at: 0, x: 0, y: 0 } : tap;
    if (again) zoom(view.scale > 1.2 ? 0 : 2.5, tap);
  };

  const photo = photos.find((one) => one.n === n);
  const frame = line?.box && line.photo === n ? frameOf(line.box) : null;
  const ratio = photo && photo.width && photo.height ? photo.width / photo.height : 3 / 4;

  return createPortal(
    <div ref={panel} role="dialog" aria-modal="true" aria-label={t('ph_photo_n', { n })} className="fixed inset-0 z-[130] flex animate-fade-in flex-col bg-black text-white">
      <div onPointerDown={down} onPointerMove={move} onPointerUp={up} onPointerCancel={up} className="grid min-h-0 flex-1 touch-none select-none place-items-center overflow-hidden" data-testid="photo-stage">
        <div ref={stage} className="relative" style={{ aspectRatio: ratio, width: `min(100vw, calc((100dvh - 92px) * ${ratio}))` }}>
          <div className="absolute inset-0" style={{ transform: `translate(${view.x}px, ${view.y}px) scale(${view.scale})` }}>
            {urls[n] ? (
              // eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture
              <img src={urls[n]} alt={t(`${kind.words}_photo_alt`, { n })} draggable={false} className="size-full" />
            ) : (
              <span className="grid size-full place-items-center">
                <Spinner className="size-8" />
              </span>
            )}
            {frame && (
              <span
                data-testid="photo-mark"
                className="absolute rounded-control border-accent"
                style={{ left: `${frame.x * 100}%`, top: `${frame.y * 100}%`, width: `${frame.w * 100}%`, height: `${frame.h * 100}%`, borderWidth: `${3 / view.scale}px` }}
              />
            )}
          </div>
        </div>
      </div>
      {photos.length > 1 && (
        <div role="group" aria-label={t('ph_photos')} className="flex min-h-23 shrink-0 flex-wrap items-center justify-center gap-2 px-4 py-3">
          {photos.map((one) => (
            <button
              key={one.n}
              type="button"
              aria-pressed={one.n === n}
              onClick={() => {
                setN(one.n);
                setView(WHOLE);
              }}
              className={cx('min-h-11 rounded-full border border-white px-5 text-body font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white', one.n === n ? 'bg-white text-black' : 'text-white')}
            >
              {t('ph_photo_n', { n: one.n })}
            </button>
          ))}
        </div>
      )}
      <button
        type="button"
        aria-label={t('ph_close')}
        onClick={onClose}
        className="absolute right-3 top-[calc(var(--rz-inset-top)+12px)] grid size-12 place-items-center rounded-full bg-white text-black shadow-lg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-white"
      >
        <X aria-hidden="true" className="size-5.5" />
      </button>
    </div>,
    document.body,
  );
}
