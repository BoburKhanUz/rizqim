'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, Check, RotateCcw, TriangleAlert } from 'lucide-react';
import { Button, buttonClasses, Spinner } from '@rizqim/ui';
import { isStaffApiError, useStaffApi } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { DiscardDialog } from './DiscardDialog';
import { Frame } from './Frame';
import { useDiscard, usePhotoUrls, usePreviewUrls } from './hooks';
import { photoKeys, type ImportPhoto, type PhotoImport, type PhotoKind } from './kind';
import { usePhotoPicker } from './PhotoPicker';
import { Problems } from './Problems';
import type { ReadyPhoto } from './shrink';
import { photoTrouble } from './words';

interface StepProps<Import extends PhotoImport> {
  kind: PhotoKind<Import>;
  current: Import;
  arrived: boolean;
  work: PhotoWork;
}

// What can be done about the photos of an open import; the import is asked again after each, so the step follows by itself. Kept
// over the steps: what was refused is said at its photo (`failure.n`; 0: at none), also when another one is being read by then.
export function usePhotoWork<Import extends PhotoImport>(kind: PhotoKind<Import>, id: number) {
  const t = useT();
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const [busy, setBusy] = useState(false);
  const [failure, setFailure] = useState<{ n: number; text: string } | null>(null);
  const run = async (numbers: readonly number[], work: (n: number) => Promise<unknown>) => {
    setBusy(true);
    setFailure(null);
    for (const n of numbers) {
      try {
        await work(n);
      } catch (error) {
        setFailure({ n, text: photoTrouble(kind, error, t) });
        break;
      }
    }
    // Also after a refusal: somebody else may have been quicker
    await queryClient.refetchQueries({ queryKey: photoKeys.one(kind, id), exact: true });
    setBusy(false);
  };
  return {
    busy,
    failure,
    replace: (n: number, photo: ReadyPhoto) =>
      run([n], async () => {
        await kind.replacePhoto(api, id, n, photo.blob);
        queryClient.setQueryData(photoKeys.preview(kind, id, n), photo.preview);
        queryClient.removeQueries({ queryKey: photoKeys.photo(kind, id, n), exact: true });
      }),
    readAgain: (numbers: readonly number[]) => run(numbers, async (n) => kind.replacePhoto(api, id, n, await kind.fetchPhoto(api, id, n))),
    removeAll: (numbers: readonly number[]) => run(numbers, (n) => kind.removePhoto(api, id, n)),
    discard: (onGone: () => void) => run([0], async () => (await kind.discard(api, id)) && onGone()),
  };
}

type PhotoWork = ReturnType<typeof usePhotoWork>;
const refusedAt = ({ failure }: PhotoWork, n: number): string[] => (failure?.n === n ? [failure.text] : []);

const numbersOf = (current: PhotoImport) => current.photos.map((photo) => photo.n);

// `why`: of a photo that failed it is said what went wrong; `together`: one button elsewhere reads all of them again
function PhotoRow({ words, found, photo, url, work, why = false, together = false }: { words: PhotoKind['words']; found: number; photo: ImportPhoto; url: string | undefined; work: PhotoWork; why?: boolean; together?: boolean }) {
  const t = useT();
  const picker = usePhotoPicker({ max: 1, onPhoto: (ready) => void work.replace(photo.n, ready) });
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
        <span className="block text-body text-fg-muted">{photo.status === 'reading' ? t('ph_photo_reading') : failed ? t(!why ? 'ph_photo_failed' : again ? 'ph_failed_unavailable' : `${words}_failed_unreadable`) : t(`${words}_photo_done`, { n: found })}</span>
        <Problems list={[...picker.problems, ...(failed ? refusedAt(work, photo.n) : [])]} />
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
          {!together && (
            <Button
              variant="secondary"
              icon={again ? RotateCcw : Camera}
              loading={work.busy || picker.waiting > 0}
              onClick={() => (again ? void work.readAgain([photo.n]) : picker.open())}
              className="max-sm:w-full"
            >
              {t(again ? 'ph_read_again' : 'ph_retake')}
            </Button>
          )}
        </>
      )}
    </li>
  );
}

// The photos are being read. Nobody has to wait here: the server goes on, the page it belongs to tells when it is done.
// `trouble`: why the last question about them failed.
export function Reading<Import extends PhotoImport>({ kind, current, arrived, work, trouble, onDiscarded }: StepProps<Import> & { trouble: Error | null; onDiscarded: () => void }) {
  const t = useT();
  const urls = usePreviewUrls(kind, current.id, numbersOf(current));
  const discard = useDiscard(kind, current.id, () => onDiscarded());
  const [discarding, setDiscarding] = useState(false);
  const lost = trouble && (isStaffApiError(trouble) ? photoTrouble(kind, trouble, t) : t('ph_reading_lost'));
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
      <Problems list={lost ? [lost] : []} />
      <ul aria-live="polite" className="flex max-w-2xl flex-col gap-2.5">
        {current.photos.map((photo) => (
          <PhotoRow key={photo.n} words={kind.words} found={kind.found(photo)} photo={photo} url={urls[photo.n]} work={work} />
        ))}
      </ul>
      {/* The server may be long about it, or never get to it */}
      <Button variant="ghost" className="self-start text-fg-muted!" onClick={() => setDiscarding(true)}>
        {t('ph_cancel')}
      </Button>
      {discarding && <DiscardDialog words={kind.words} discard={discard} onClose={() => setDiscarding(false)} />}
    </Frame>
  );
}

// A photo gave nothing. What the others gave is kept: it is taken again, or the work goes on without it. Several: each in a row of
// its own.
export function FailedPhoto<Import extends PhotoImport>({ kind, current, arrived, work, onDiscarded }: StepProps<Import> & { onDiscarded: () => void }) {
  const t = useT();
  const failed = current.photos.filter((photo) => photo.status === 'failed');
  const done = current.photos.filter((photo) => photo.status === 'done');
  const numbers = failed.map((one) => one.n);
  const photo = failed[0] as ImportPhoto;
  const several = failed.length > 1;
  // One photo is shown large, to see what is wrong with it
  const { urls } = usePhotoUrls(kind, current.id, several ? [] : [photo.n]);
  const previews = usePreviewUrls(kind, current.id, several ? numbers : []);
  const picker = usePhotoPicker({ max: 1, onPhoto: (ready) => void work.replace(photo.n, ready) });
  const again = failed.every((one) => one.reason === 'unavailable');
  const found = done.reduce((sum, one) => sum + kind.found(one), 0);
  const only = done.length === 1 ? done[0] : undefined;
  const kept = found === 0 ? '' : only ? t(`${kind.words}_failed_kept`, { photo: only.n, n: found }) : t(`${kind.words}_failed_kept_rest`, { n: found });
  const busy = work.busy || picker.waiting > 0;
  return (
    <Frame
      kind={kind}
      bar={t('ph_start')}
      title={
        several
          ? t('ph_failed_title_many', {
              first: numbers
                .slice(0, -1)
                .map((n) => t('ph_photo_nth', { n }))
                .join(', '),
              last: numbers.at(-1) ?? '',
            })
          : t('ph_failed_title', { n: photo.n })
      }
      text={[several && !again ? '' : t(again ? 'ph_failed_unavailable' : `${kind.words}_failed_unreadable`), kept].filter(Boolean).join(' ')}
      arrived={arrived}
      actions={
        <>
          {(again || !several) && (
            <Button size="lg" icon={again ? RotateCcw : Camera} loading={busy} className="min-h-13.5" onClick={() => (again ? void work.readAgain(numbers) : picker.open())}>
              {t(again ? 'ph_read_again' : 'ph_retake')}
            </Button>
          )}
          <Button
            size="lg"
            variant="secondary"
            disabled={busy}
            className="bg-surface!"
            onClick={() => (done.length > 0 ? void work.removeAll(numbers) : void work.discard(onDiscarded))}
          >
            {done.length === 0 ? t('ph_other_photos') : only ? t('ph_go_on_with', { n: only.n }) : t('ph_go_on_rest')}
          </Button>
        </>
      }
    >
      <Problems list={[...picker.problems, ...refusedAt(work, 0), ...(several ? [] : refusedAt(work, photo.n))]} />
      {picker.field(1)}
      {several && (
        <ul className="flex max-w-2xl flex-col gap-2.5">
          {failed.map((one) => (
            <PhotoRow key={one.n} words={kind.words} found={0} photo={one} url={previews[one.n]} work={work} why={!again} together={again} />
          ))}
        </ul>
      )}
      {urls[photo.n] && (
        // eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture
        <img src={urls[photo.n]} alt={t(`${kind.words}_photo_alt`, { n: photo.n })} className="h-82 w-full max-w-2xl rounded-card bg-surface-2 object-cover object-top lg:h-120" />
      )}
      {!again && <p className="text-body text-fg-muted">{t('ph_failed_hint')}</p>}
    </Frame>
  );
}
