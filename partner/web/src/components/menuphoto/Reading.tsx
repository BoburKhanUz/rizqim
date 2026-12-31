'use client';

import { useState } from 'react';
import Link from 'next/link';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, Check, RotateCcw, TriangleAlert } from 'lucide-react';
import { Button, buttonClasses, Spinner } from '@rizqim/ui';
import { isStaffApiError, useStaffApi } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { discardImport, fetchPhoto, removePhoto, replacePhoto, type ImportPhoto, type MenuImport } from './api';
import { DiscardDialog } from './DiscardDialog';
import { Frame } from './Frame';
import { photoKeys, useDiscard, usePhotoUrls, usePreviewUrls } from './hooks';
import { usePhotoPicker } from './PhotoPicker';
import { Problems } from './Problems';
import type { ReadyPhoto } from './shrink';
import { photoTrouble } from './words';

interface StepProps {
  current: MenuImport;
  arrived: boolean;
  work: PhotoWork;
}

// What can be done about the photos of an open import; the import is asked again after each, so the step follows by itself. Kept
// over the steps: what was refused is said at its photo (`failure.n`; 0: at none), also when another one is being read by then.
export function usePhotoWork(id: number) {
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
        setFailure({ n, text: photoTrouble(error, t) });
        break;
      }
    }
    // Also after a refusal: somebody else may have been quicker
    await queryClient.refetchQueries({ queryKey: photoKeys.one(id), exact: true });
    setBusy(false);
  };
  return {
    busy,
    failure,
    replace: (n: number, photo: ReadyPhoto) =>
      run([n], async () => {
        await replacePhoto(api, id, n, photo.blob);
        queryClient.setQueryData(photoKeys.preview(id, n), photo.preview);
        queryClient.removeQueries({ queryKey: photoKeys.photo(id, n), exact: true });
      }),
    readAgain: (numbers: readonly number[]) => run(numbers, async (n) => replacePhoto(api, id, n, await fetchPhoto(api, id, n))),
    removeAll: (numbers: readonly number[]) => run(numbers, (n) => removePhoto(api, id, n)),
    discard: (onGone: () => void) => run([0], async () => (await discardImport(api, id)) && onGone()),
  };
}

type PhotoWork = ReturnType<typeof usePhotoWork>;
const refusedAt = ({ failure }: PhotoWork, n: number): string[] => (failure?.n === n ? [failure.text] : []);

const numbersOf = (current: MenuImport) => current.photos.map((photo) => photo.n);

// `why`: of a photo that failed it is said what went wrong; `together`: one button elsewhere reads all of them again
function PhotoRow({ photo, url, work, why = false, together = false }: { photo: ImportPhoto; url: string | undefined; work: PhotoWork; why?: boolean; together?: boolean }) {
  const t = useT();
  const picker = usePhotoPicker({ onPhoto: (ready) => void work.replace(photo.n, ready) });
  const failed = photo.status === 'failed';
  const again = photo.reason === 'unavailable';
  return (
    <li className="flex flex-wrap items-center gap-3.5 rounded-card border border-line bg-surface p-3">
      <span className="h-18 w-13.5 shrink-0 overflow-hidden rounded-control bg-surface-2">
        {/* eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture */}
        {url && <img src={url} alt="" className="size-full object-cover" />}
      </span>
      <span className="min-w-0 flex-1">
        <span className="block text-body font-bold text-fg">{t('mph_photo_n', { n: photo.n })}</span>
        <span className="block text-body text-fg-muted">{photo.status === 'reading' ? t('mph_photo_reading') : failed ? t(!why ? 'mph_photo_failed' : again ? 'mph_failed_unavailable' : 'mph_failed_unreadable') : t('mph_photo_done', { n: photo.dishes })}</span>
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
              {t(again ? 'mph_read_again' : 'mph_retake')}
            </Button>
          )}
        </>
      )}
    </li>
  );
}

// The photos are being read. Nobody has to wait here: the server goes on, the Menu page tells when it is done.
// `trouble`: why the last question about them failed.
export function Reading({ current, arrived, work, trouble, onDiscarded }: StepProps & { trouble: Error | null; onDiscarded: () => void }) {
  const t = useT();
  const urls = usePreviewUrls(current.id, numbersOf(current));
  const discard = useDiscard(current.id, () => onDiscarded());
  const [discarding, setDiscarding] = useState(false);
  const lost = trouble && (isStaffApiError(trouble) ? photoTrouble(trouble, t) : t('mph_reading_lost'));
  return (
    <Frame
      bar={t('mph_start')}
      title={t('mph_reading_title')}
      text={t('mph_reading_text')}
      arrived={arrived}
      actions={
        <Link href="/menu" className={buttonClasses({ variant: 'secondary', size: 'lg', className: 'min-h-13 bg-surface!' })}>
          {t('mph_back')}
        </Link>
      }
    >
      <Problems list={lost ? [lost] : []} />
      <ul aria-live="polite" className="flex max-w-2xl flex-col gap-2.5">
        {current.photos.map((photo) => (
          <PhotoRow key={photo.n} photo={photo} url={urls[photo.n]} work={work} />
        ))}
      </ul>
      {/* The server may be long about it, or never get to it */}
      <Button variant="ghost" className="self-start text-fg-muted!" onClick={() => setDiscarding(true)}>
        {t('mph_cancel')}
      </Button>
      {discarding && <DiscardDialog discard={discard} onClose={() => setDiscarding(false)} />}
    </Frame>
  );
}

// A photo gave nothing. What the others gave is kept: it is taken again, or the work goes on without it. Several: each in a row of
// its own.
export function FailedPhoto({ current, arrived, work, onDiscarded }: StepProps & { onDiscarded: () => void }) {
  const t = useT();
  const failed = current.photos.filter((photo) => photo.status === 'failed');
  const done = current.photos.filter((photo) => photo.status === 'done');
  const numbers = failed.map((one) => one.n);
  const photo = failed[0] as ImportPhoto;
  const several = failed.length > 1;
  // One photo is shown large, to see what is wrong with it
  const { urls } = usePhotoUrls(current.id, several ? [] : [photo.n]);
  const previews = usePreviewUrls(current.id, several ? numbers : []);
  const picker = usePhotoPicker({ onPhoto: (ready) => void work.replace(photo.n, ready) });
  const again = failed.every((one) => one.reason === 'unavailable');
  const dishes = done.reduce((sum, one) => sum + one.dishes, 0);
  const only = done.length === 1 ? done[0] : undefined;
  const kept = dishes === 0 ? '' : only ? t('mph_failed_kept', { photo: only.n, n: dishes }) : t('mph_failed_kept_rest', { n: dishes });
  const busy = work.busy || picker.waiting > 0;
  return (
    <Frame
      bar={t('mph_start')}
      title={
        several
          ? t('mph_failed_title_many', {
              first: numbers
                .slice(0, -1)
                .map((n) => t('mph_photo_nth', { n }))
                .join(', '),
              last: numbers.at(-1) ?? '',
            })
          : t('mph_failed_title', { n: photo.n })
      }
      text={[several && !again ? '' : t(again ? 'mph_failed_unavailable' : 'mph_failed_unreadable'), kept].filter(Boolean).join(' ')}
      arrived={arrived}
      actions={
        <>
          {(again || !several) && (
            <Button size="lg" icon={again ? RotateCcw : Camera} loading={busy} className="min-h-13.5" onClick={() => (again ? void work.readAgain(numbers) : picker.open())}>
              {t(again ? 'mph_read_again' : 'mph_retake')}
            </Button>
          )}
          <Button
            size="lg"
            variant="secondary"
            disabled={busy}
            className="bg-surface!"
            onClick={() => (done.length > 0 ? void work.removeAll(numbers) : void work.discard(onDiscarded))}
          >
            {done.length === 0 ? t('mph_other_photos') : only ? t('mph_go_on_with', { n: only.n }) : t('mph_go_on_rest')}
          </Button>
        </>
      }
    >
      <Problems list={[...picker.problems, ...refusedAt(work, 0), ...(several ? [] : refusedAt(work, photo.n))]} />
      {picker.field(1)}
      {several && (
        <ul className="flex max-w-2xl flex-col gap-2.5">
          {failed.map((one) => (
            <PhotoRow key={one.n} photo={one} url={previews[one.n]} work={work} why={!again} together={again} />
          ))}
        </ul>
      )}
      {urls[photo.n] && (
        // eslint-disable-next-line @next/next/no-img-element -- an object URL of an authenticated picture
        <img src={urls[photo.n]} alt={t('mph_photo_alt', { n: photo.n })} className="h-82 w-full max-w-2xl rounded-card bg-surface-2 object-cover object-top lg:h-120" />
      )}
      {!again && <p className="text-body text-fg-muted">{t('mph_failed_hint')}</p>}
    </Frame>
  );
}
