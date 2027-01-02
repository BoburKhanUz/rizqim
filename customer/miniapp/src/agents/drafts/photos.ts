// The pictures that wait on the phone for the internet: shrunk, in IndexedDB, and in memory where it is not to be had.

const LONG_SIDE = 2000;
const MAX_BYTES = 5 * 1024 * 1024;

/** A picture of the phone's camera, small enough for a weak connection; null: it is no picture the browser can read. */
export async function shrink(file: Blob): Promise<Blob | null> {
  let source: ImageBitmap;
  try {
    source = await createImageBitmap(file, { imageOrientation: 'from-image' });
  } catch {
    return null;
  }
  const scale = Math.min(1, LONG_SIDE / Math.max(source.width, source.height));
  const canvas = document.createElement('canvas');
  canvas.width = Math.round(source.width * scale);
  canvas.height = Math.round(source.height * scale);
  canvas.getContext('2d')?.drawImage(source, 0, 0, canvas.width, canvas.height);
  source.close();
  for (const quality of [0.82, 0.6]) {
    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/jpeg', quality));
    if (!blob) return null;
    if (blob.size <= MAX_BYTES) return blob;
  }
  return null;
}

const STORE = 'photos';
const inMemory = new Map<string, Blob>();
let database: Promise<IDBDatabase | null> | null = null;

const open = (): Promise<IDBDatabase | null> =>
  (database ??= new Promise((resolve) => {
    try {
      const request = indexedDB.open('rizqim-agents', 1);
      request.onupgradeneeded = () => request.result.createObjectStore(STORE);
      request.onsuccess = () => resolve(request.result);
      request.onerror = () => resolve(null);
      request.onblocked = () => resolve(null);
    } catch {
      resolve(null);
    }
  }));

async function inStore<T>(mode: IDBTransactionMode, act: (store: IDBObjectStore) => IDBRequest<T>): Promise<T | undefined> {
  const db = await open();
  if (!db) return undefined;
  return new Promise((resolve) => {
    try {
      const transaction = db.transaction(STORE, mode);
      const request = act(transaction.objectStore(STORE));
      transaction.oncomplete = () => resolve(request.result);
      transaction.onerror = () => resolve(undefined);
      transaction.onabort = () => resolve(undefined);
    } catch {
      resolve(undefined);
    }
  });
}

export async function keepPhoto(key: string, photo: Blob): Promise<void> {
  inMemory.set(key, photo);
  await inStore('readwrite', (store) => store.put(photo, key));
}

/** The same object each time: a picture is told from a newer one by it (every reading of IndexedDB gives another). */
export async function keptPhoto(key: string): Promise<Blob | null> {
  if (!inMemory.has(key)) {
    const stored = await inStore<Blob>('readonly', (store) => store.get(key) as IDBRequest<Blob>);
    if (stored && !inMemory.has(key)) inMemory.set(key, stored);
  }
  return inMemory.get(key) ?? null;
}

/** Only this very picture: a newer one under the same key stays. */
export async function forgetPhoto(key: string, photo?: Blob): Promise<void> {
  if (photo && inMemory.has(key) && inMemory.get(key) !== photo) return;
  inMemory.delete(key);
  await inStore('readwrite', (store) => store.delete(key));
}

/** All of them under this beginning. */
export const forgetPhotos = async (prefix: string): Promise<void> => void (await Promise.all((await keptPhotoKeys(prefix)).map((key) => forgetPhoto(key))));

export async function keptPhotoKeys(prefix: string): Promise<string[]> {
  const stored = (await inStore('readonly', (store) => store.getAllKeys())) ?? [];
  return [...new Set([...stored.map(String), ...inMemory.keys()])].filter((key) => key.startsWith(prefix));
}
