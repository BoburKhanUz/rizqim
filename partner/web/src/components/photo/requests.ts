import { getApiErrorStatus, isStaffApiError } from '@rizqim/staff';

// The parts of the requests that every kind of photo import makes alike.

// A form goes out as it is: the generated type of a file is a string
export const multipart = (form: FormData) => ({ body: form as never, bodySerializer: (body: unknown) => body as FormData });

export function photosForm(photos: readonly Blob[], fields: Record<string, string> = {}): FormData {
  const form = new FormData();
  photos.forEach((photo, index) => form.append('photos[]', photo, `${index + 1}.jpg`));
  for (const [name, value] of Object.entries(fields)) form.append(name, value);
  return form;
}

export function photoForm(photo: Blob, n: number): FormData {
  const form = new FormData();
  form.append('photo', photo, `${n}.jpg`);
  return form;
}

// null in place of a 404
export async function orNull<T>(request: Promise<T>): Promise<T | null> {
  try {
    return await request;
  } catch (error) {
    if (getApiErrorStatus(error) === 404) return null;
    throw error;
  }
}

// Throwing an import away that is gone already is what was wanted
export async function gone(request: Promise<unknown>, closed: string): Promise<void> {
  try {
    await request;
  } catch (error) {
    const status = getApiErrorStatus(error);
    if (status !== 404 && !(status === 409 && isStaffApiError(error) && error.reason === closed)) throw error;
  }
}
