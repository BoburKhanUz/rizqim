import type { Box, ImportPhoto } from './kind';

// Where a line of the paper is on its photo. The box is only about right, so there is always room around it.

const clamp = (value: number, low: number, high: number) => Math.min(Math.max(value, low), Math.max(low, high));

// The parts of the photo that show a line, 0..1 of its sides: the start of the name and the end of the price, or, of a short
// line, all of it in one.
export function cutLine(box: Box, photo: Pick<ImportPhoto, 'width' | 'height'>, whole = false): Box[] {
  const line = Math.max(box.h, 0.008);
  const h = Math.min(1, line * 2.2);
  const y = clamp(box.y + box.h / 2 - h / 2, 0, 1 - h);
  const edge = 0.015;
  const from = clamp(box.x - edge, 0, 1);
  const to = clamp(box.x + box.w + edge, from + 0.05, 1);
  // Seven line heights wide: the letters come out about as large as those of the screen
  const part = Math.max(0.15, (line * 7 * photo.height) / photo.width);
  if (whole || part * 2 >= to - from) return [{ x: from, y, w: Math.min(to, 1) - from, h }];
  return [
    { x: from, y, w: part, h },
    { x: to - part, y, w: part, h },
  ];
}

// The frame around the line on the whole photo
export function frameOf(box: Box): Box {
  const x = clamp(box.x - 0.012, 0, 1);
  const y = clamp(box.y - 0.008, 0, 1);
  return { x, y, w: Math.min(box.w + 0.024, 1 - x), h: Math.min(box.h + 0.016, 1 - y) };
}
