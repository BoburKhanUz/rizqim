'use client';

import { cx } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { frameOf } from './geometry';
import type { ImportPhoto, PhotoKind, PhotoLine } from './kind';

interface SidePhotoProps {
  kind: Pick<PhotoKind, 'words'>;
  photos: ImportPhoto[];
  urls: Record<number, string>;
  // The photo that is shown, and the line the person is at
  n: number;
  marked: PhotoLine | null;
  onChoose: (n: number) => void;
  onOpen: () => void;
}

// A computer: the photo stands beside the list, as large as the window lets it be, with the line the person is at marked on it
export function SidePhoto({ kind, photos, urls, n, marked, onChoose, onOpen }: SidePhotoProps) {
  const t = useT();
  return (
    <aside className="sticky top-20 flex flex-col gap-3">
      <button
        type="button"
        onClick={onOpen}
        aria-label={`${t(`${kind.words}_photo_alt`, { n })}. ${t('ph_line_open')}`}
        className="relative mx-auto block max-w-full cursor-zoom-in overflow-hidden rounded-card bg-surface-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
        style={sizeOf(photos.find((photo) => photo.n === n))}
      >
        {/* eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture */}
        {urls[n] && <img src={urls[n]} alt="" className="size-full" />}
        {marked?.box && marked.photo === n && <Mark box={marked.box} />}
      </button>
      {photos.length > 1 && (
        <div role="group" aria-label={t('ph_photos')} className="flex flex-wrap gap-2">
          {photos.map((photo) => (
            <button
              key={photo.n}
              type="button"
              aria-pressed={photo.n === n}
              onClick={() => onChoose(photo.n)}
              className={cx(
                'min-h-11 rounded-control border border-line px-4 text-body font-bold focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                photo.n === n ? 'bg-fg text-surface' : 'bg-surface text-fg',
              )}
            >
              {t('ph_photo_n', { n: photo.n })}
            </button>
          ))}
        </div>
      )}
    </aside>
  );
}

// All of it in sight
const sizeOf = (photo: ImportPhoto | undefined) => {
  const ratio = photo && photo.width && photo.height ? photo.width / photo.height : 3 / 4;
  return { aspectRatio: ratio, width: `min(100%, calc((100dvh - 172px) * ${ratio}))` };
};

function Mark({ box }: { box: NonNullable<PhotoLine['box']> }) {
  const { x, y, w, h } = frameOf(box);
  return <span data-testid="line-mark" className="absolute rounded-control border-3 border-brand transition-[top,left] duration-150 motion-reduce:transition-none" style={{ left: `${x * 100}%`, top: `${y * 100}%`, width: `${w * 100}%`, height: `${h * 100}%` }} />;
}
