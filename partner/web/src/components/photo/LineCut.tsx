import { cx } from '@rizqim/ui';
import { cutLine } from './geometry';
import type { Box, ImportPhoto, PhotoLine } from './kind';

const percent = (part: number) => `${part * 100}%`;

// One part of a photo as a strip: the photo itself behind a window, so nothing is drawn or fetched again
function Strip({ url, part, photo, className }: { url: string | undefined; part: Box; photo: ImportPhoto; className?: string }) {
  return (
    <span
      className={cx('relative block min-w-0 overflow-hidden bg-surface-2 after:absolute after:inset-0 after:rounded-[inherit] after:border after:border-line', className)}
      style={{ aspectRatio: (part.w * photo.width) / (part.h * photo.height), flex: `${part.w * 100} 1 0` }}
    >
      {url && (
        // eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture
        <img src={url} alt="" decoding="sync" draggable={false} className="absolute max-w-none" style={{ width: percent(1 / part.w), height: percent(1 / part.h), left: percent(-part.x / part.w), top: percent(-part.y / part.h) }} />
      )}
    </span>
  );
}

// A line of the paper cut out of its photo: the start of the name and the end of the price side by side, so both are read without
// opening the photo. Nothing where the place of the line is not known.
// `whole`: all of the line in one strip, smaller.
export function LineCut({ line, photo, url, whole = false }: { line: PhotoLine; photo: ImportPhoto | undefined; url: string | undefined; whole?: boolean }) {
  if (!line.box || !photo || !photo.width || !photo.height) return null;
  const parts = cutLine(line.box, photo, whole);
  return (
    <span aria-hidden="true" className="flex w-full gap-[3px]">
      {parts.map((part, index) => (
        <Strip key={index} url={url} part={part} photo={photo} className={parts.length === 1 ? 'rounded-control' : index === 0 ? 'rounded-l-control rounded-r-[3px]' : 'rounded-l-[3px] rounded-r-control'} />
      ))}
    </span>
  );
}
