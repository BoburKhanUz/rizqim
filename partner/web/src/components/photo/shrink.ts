// A photo of the phone's camera as it is sent: at most 2576 px on the long side, JPEG, under 2 MB, upright and without what the
// camera wrote into it (the place, the time). Eight of them have to fit into one request of 16 MB, so each stays under 1.9.

export const MAX_SIDE = 2576;
export const MAX_BYTES = 1_900_000;
// Narrower than this the small letters of a paper are often not read
export const SMALL_SIDE = 900;
// The small copy the screen shows: eight whole photos, unpacked, are more than a phone has memory for
export const PREVIEW_SIDE = 480;

export interface ReadyPhoto {
  blob: Blob;
  preview: Blob;
  small: boolean;
}

export class UnreadableFile extends Error {}

export function fitInto(width: number, height: number, side = MAX_SIDE): { width: number; height: number } {
  const scale = Math.min(1, side / Math.max(width, height));
  return { width: Math.max(1, Math.round(width * scale)), height: Math.max(1, Math.round(height * scale)) };
}

// The best quality that fits; `encode` draws at that size. A picture no quality makes small enough is drawn smaller.
export async function encodeUnder(encode: (side: number, quality: number) => Promise<Blob | null>, limit = MAX_BYTES): Promise<Blob> {
  for (const side of [MAX_SIDE, 2048, 1600]) {
    for (const quality of [0.9, 0.8, 0.68]) {
      const blob = await encode(side, quality);
      if (!blob) throw new UnreadableFile();
      if (blob.size <= limit) return blob;
    }
  }
  throw new UnreadableFile();
}

// The browser itself opens the file: whatever it can show (an iPhone shows HEIC) can be sent
async function open(file: Blob): Promise<{ image: HTMLImageElement; close: () => void }> {
  const url = URL.createObjectURL(file);
  const image = new Image();
  image.src = url;
  try {
    await image.decode();
    if (image.naturalWidth === 0) throw new UnreadableFile();
  } catch {
    URL.revokeObjectURL(url);
    throw new UnreadableFile();
  }
  return { image, close: () => URL.revokeObjectURL(url) };
}

async function draw(canvas: HTMLCanvasElement, image: HTMLImageElement, side: number, quality: number): Promise<Blob | null> {
  const size = fitInto(image.naturalWidth, image.naturalHeight, side);
  const context = canvas.getContext('2d');
  if (!context) return null;
  if (canvas.width !== size.width || canvas.height !== size.height) {
    Object.assign(canvas, size);
    context.fillStyle = '#ffffff';
    context.fillRect(0, 0, size.width, size.height);
    context.imageSmoothingQuality = 'high';
    context.drawImage(image, 0, 0, size.width, size.height);
  }
  return new Promise((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
}

// `work` with the photo opened and a canvas; both are given back afterwards
async function withPhoto<T>(file: Blob, work: (image: HTMLImageElement, canvas: HTMLCanvasElement) => Promise<T>): Promise<T> {
  const { image, close } = await open(file);
  const canvas = document.createElement('canvas');
  try {
    return await work(image, canvas);
  } finally {
    // iOS keeps the memory of a canvas until it is empty
    canvas.width = 0;
    canvas.height = 0;
    close();
  }
}

const previewOf = async (image: HTMLImageElement, canvas: HTMLCanvasElement): Promise<Blob> => {
  const preview = await draw(canvas, image, PREVIEW_SIDE, 0.8);
  if (!preview) throw new UnreadableFile();
  return preview;
};

export const makePreview = (photo: Blob): Promise<Blob> => withPhoto(photo, previewOf);

// An image element is drawn the way up its camera data says, and measured so too
export const shrinkPhoto = (file: Blob): Promise<ReadyPhoto> =>
  withPhoto(file, async (image, canvas) => {
    const blob = await encodeUnder((side, quality) => draw(canvas, image, side, quality));
    // Of what is sent, which the canvas still holds: a long receipt becomes a narrow picture
    const small = Math.min(canvas.width, canvas.height) < SMALL_SIDE;
    return { blob, preview: await previewOf(image, canvas), small };
  });
