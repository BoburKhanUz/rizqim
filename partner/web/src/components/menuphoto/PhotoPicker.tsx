'use client';

import { useRef, useState, type ReactNode } from 'react';
import { useT } from '../I18nProvider';
import { shrinkPhoto, UnreadableFile, type ReadyPhoto } from './shrink';

// The phone's own sheet (camera or gallery) behind a button of ours. Every photo is made ready to be sent as soon as it is chosen.
export function usePhotoPicker({ multiple = false, onPhoto }: { multiple?: boolean; onPhoto: (photo: ReadyPhoto) => void }) {
  const t = useT();
  const input = useRef<HTMLInputElement>(null);
  const [waiting, setWaiting] = useState(0);
  const [problems, setProblems] = useState<string[]>([]);

  async function take(files: File[], limit: number) {
    const taken = files.slice(0, limit);
    setProblems(files.length > taken.length ? [t('mph_too_many', { n: 8 })] : []);
    setWaiting(taken.length);
    // One after another: a phone has no memory for eight open photos
    for (const file of taken) {
      try {
        onPhoto(await shrinkPhoto(file));
      } catch (error) {
        if (!(error instanceof UnreadableFile)) throw error;
        setProblems((old) => [...old, t('mph_file_bad', { name: file.name })]);
      } finally {
        setWaiting((left) => left - 1);
      }
    }
  }

  const field = (limit: number): ReactNode => (
    <input
      ref={input}
      type="file"
      accept="image/*"
      multiple={multiple}
      hidden
      data-testid="photo-files"
      onChange={(event) => {
        const files = [...(event.target.files ?? [])];
        // The same photo may be chosen again after it was removed
        event.target.value = '';
        if (files.length > 0) void take(files, limit);
      }}
    />
  );
  return { open: () => input.current?.click(), field, waiting, problems };
}
