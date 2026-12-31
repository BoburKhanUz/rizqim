'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, Check, RotateCcw, TriangleAlert } from 'lucide-react';
import { Button, buttonClasses, Spinner } from '@rizqim/ui';
import { useStaffApi } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { Frame } from './Frame';
import { usePhotoUrls } from './hooks';
import { photoKeys, type ImportPhoto, type PhotoImport, type PhotoKind } from './kind';
import { usePhotoPicker } from './PhotoPicker';
import { Problems } from './Problems';

interface StepProps<Import extends PhotoImport> {
  kind: PhotoKind<Import>;
  current: Import;
  arrived: boolean;
}

// What can be done about the photos of an open import; the import is asked again after each, so the step follows by itself
function usePhotoWork<Import extends PhotoImport>(kind: PhotoKind<Import>, current: Import) {
  const t = useT();
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  const run = async (work: () => Promise<unknown>) => {
    setBusy(true);
    setFailure(null);
    try {
      await work();
    } catch (error) {
      const view = describeError(error, t);
      setFailure([view.message, ...Object.values(view.fields)].join(' '));
    }
    // Also after a refusal: somebody else may have been quicker
    await queryClient.refetchQueries({ queryKey: photoKeys.one(kind, current.id), exact: true });
    setBusy(false);
  };
  return {
    busy,
    failure,
    replace: (n: number, photo: Blob) =>
      run(async () => {
        await kind.replacePhoto(api, current.id, n, photo);
        queryClient.setQueryData(photoKeys.photo(kind, current.id, n), photo);
      }),
    readAgain: (numbers: readonly number[]) =>
      run(async () => {
        for (const n of numbers) await kind.replacePhoto(api, current.id, n, await queryClient.ensureQueryData({ queryKey: photoKeys.photo(kind, current.id, n), queryFn: () => kind.fetchPhoto(api, current.id, n) }));
      }),
    removeAll: (numbers: readonly number[]) =>
      run(async () => {
        for (const n of numbers) await kind.removePhoto(api, current.id, n);
      }),
    run,
  };
}

const numbersOf = (current: PhotoImport) => current.photos.map((photo) => photo.n);

function PhotoRow({ words, found, photo, url, work }: { words: PhotoKind['words']; found: number; photo: ImportPhoto; url: string | undefined; work: ReturnType<typeof usePhotoWork> }) {
  const t = useT();
  const picker = usePhotoPicker({ max: 1, onPhoto: (ready) => void work.replace(photo.n, ready.blob) });
  const failed = photo.status === 'failed';
  const again = photo.reason === 'unavailable';
  return (
    <li className="flex flex-wrap items-center gap-3.5 rounded-card border border-line bg-surface p-3">
      <span className="h-18 w-13.5 shrink-0 overflow-hidden rounded-control bg-surface-2">
        {/* eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture */}
        {url && <img src={url} alt="" className="size-full object-cover" />}
      </span>
      <span className="min-w-0 flex-1">
        <span className="block text-body font-bold text-fg">{t('ph_photo_n', { n: photo.n })}</span>
        <span className="block text-body text-fg-muted">{photo.status === 'reading' ? t('ph_photo_reading') : failed ? t('ph_photo_failed') : t(`${words}_photo_done`, { n: found })}</span>
        <Problems list={picker.problems} />
      </span>
      {photo.status === 'reading' && <Spinner className="mr-1.5 size-6 shrink-0 text-brand" />}
      {photo.status === 'done' && (
        <span className="grid size-8 shrink-0 place-items-center rounded-full bg-success-soft text-success-soft-fg">
          <Check aria-hidden="true" className="size-5" />
        </span>
      )}
      {failed && (
        <>
          <TriangleAlert aria-hidden="true" className="mr-1.5 size-6 shrink-0 text-warning" />
          {picker.field(1)}
          <Button
            variant="secondary"
            icon={again ? RotateCcw : Camera}
            loading={work.busy || picker.waiting > 0}
            onClick={() => (again ? void work.readAgain([photo.n]) : picker.open())}
            className="max-sm:w-full"
          >
            {t(again ? 'ph_read_again' : 'ph_retake')}
          </Button>
        </>
      )}
    </li>
  );
}

// The photos are being read. Nobody has to wait here: the server goes on, the page it belongs to tells when it is done.
export function Reading<Import extends PhotoImport>({ kind, current, arrived, lost }: StepProps<Import> & { lost: boolean }) {
  const t = useT();
  const { urls } = usePhotoUrls(kind, current.id, numbersOf(current));
  const work = usePhotoWork(kind, current);
  return (
    <Frame
      kind={kind}
      bar={t('ph_start')}
      title={t(`${kind.words}_reading_title`)}
      text={t(`${kind.words}_reading_text`)}
      arrived={arrived}
      actions={
        <Link href={kind.home} className={buttonClasses({ variant: 'secondary', size: 'lg', className: 'min-h-13 bg-surface!' })}>
          {t(`${kind.words}_back`)}
        </Link>
      }
    >
      <Problems list={work.failure ? [work.failure] : lost ? [t('ph_reading_lost')] : []} />
      <ul aria-live="polite" className="flex max-w-2xl flex-col gap-2.5">
        {current.photos.map((photo) => (
          <PhotoRow key={photo.n} words={kind.words} found={kind.found(photo)} photo={photo} url={urls[photo.n]} work={work} />
        ))}
      </ul>
    </Frame>
  );
}

// A photo gave nothing. What the others gave is kept: it is taken again, or the work goes on without it.
export function FailedPhoto<Import extends PhotoImport>({ kind, current, arrived, onDiscarded }: StepProps<Import> & { onDiscarded: () => void }) {
  const t = useT();
  const api = useStaffApi();
  const { urls } = usePhotoUrls(kind, current.id, numbersOf(current));
  const work = usePhotoWork(kind, current);
  const failed = current.photos.filter((photo) => photo.status === 'failed');
  const done = current.photos.filter((photo) => photo.status === 'done');
  const photo = failed[0] as ImportPhoto;
  const picker = usePhotoPicker({ max: 1, onPhoto: (ready) => void work.replace(photo.n, ready.blob) });
  const again = photo.reason === 'unavailable';
  const found = done.reduce((sum, one) => sum + kind.found(one), 0);
  const only = done.length === 1 ? done[0] : undefined;
  const kept = found === 0 ? '' : only ? t(`${kind.words}_failed_kept`, { photo: only.n, n: found }) : t(`${kind.words}_failed_kept_rest`, { n: found });
  const busy = work.busy || picker.waiting > 0;
  return (
    <Frame
      kind={kind}
      bar={t('ph_start')}
      title={t('ph_failed_title', { n: photo.n })}
      text={[t(again ? 'ph_failed_unavailable' : `${kind.words}_failed_unreadable`), kept].filter(Boolean).join(' ')}
      arrived={arrived}
      actions={
        <>
          <Button
            size="lg"
            icon={again ? RotateCcw : Camera}
            loading={busy}
            className="min-h-13.5"
            onClick={() => (again ? void work.readAgain(failed.filter((one) => one.reason === 'unavailable').map((one) => one.n)) : picker.open())}
          >
            {t(again ? 'ph_read_again' : 'ph_retake')}
          </Button>
          <Button
            size="lg"
            variant="secondary"
            disabled={busy}
            className="bg-surface!"
            onClick={() => (done.length > 0 ? void work.removeAll(failed.map((one) => one.n)) : void work.run(() => kind.discard(api, current.id).then(onDiscarded)))}
          >
            {done.length === 0 ? t('ph_other_photos') : only ? t('ph_go_on_with', { n: only.n }) : t('ph_go_on_rest')}
          </Button>
        </>
      }
    >
      <Problems list={[...picker.problems, ...(work.failure ? [work.failure] : [])]} />
      {picker.field(1)}
      {urls[photo.n] && (
        // eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture
        <img src={urls[photo.n]} alt={t(`${kind.words}_photo_alt`, { n: photo.n })} className="h-82 w-full max-w-2xl rounded-card bg-surface-2 object-cover object-top lg:h-120" />
      )}
      {!again && <p className="text-body text-fg-muted">{t('ph_failed_hint')}</p>}
    </Frame>
  );
}
