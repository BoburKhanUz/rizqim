'use client';

import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, X } from 'lucide-react';
import { Button, cx, Dialog, Spinner } from '@rizqim/ui';
import { isStaffApiError, newIdempotencyKey, useStaffApi } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { Frame } from './Frame';
import { photoKeys, type PhotoImport, type PhotoKind } from './kind';
import { usePhotoPicker } from './PhotoPicker';
import { Problems } from './Problems';
import type { ReadyPhoto } from './shrink';

interface Chosen extends ReadyPhoto {
  url: string;
}

// The first step: the pages of the paper, photographed or taken from the gallery.
export function ChoosePhotos<Import extends PhotoImport>({ kind, note, arrived, onOpen }: { kind: PhotoKind<Import>; note?: string; arrived: boolean; onOpen: (opened: Import) => void }) {
  const t = useT();
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const [photos, setPhotos] = useState<Chosen[]>([]);
  const [sending, setSending] = useState(false);
  const [failure, setFailure] = useState<string | null>(null);
  // Photos somebody added earlier and nobody checked: starting new ones drops them, so it is asked first
  const [other, setOther] = useState<Import | null>(null);
  // The same photos sent again (no answer came) are the same request to the server; `sent`: it may have arrived
  const attempt = useRef<{ key: string; sent: boolean } | null>(null);
  const busy = useRef(false);

  const picker = usePhotoPicker({
    max: kind.max,
    onPhoto: (photo) => {
      attempt.current = null;
      setPhotos((old) => (old.length < kind.max ? [...old, { ...photo, url: URL.createObjectURL(photo.blob) }] : old));
    },
  });

  const shown = useRef<Chosen[]>([]);
  useEffect(() => {
    shown.current = photos;
  }, [photos]);
  useEffect(() => () => shown.current.forEach((photo) => URL.revokeObjectURL(photo.url)), []);

  const remove = (photo: Chosen) => {
    attempt.current = null;
    URL.revokeObjectURL(photo.url);
    setPhotos((old) => old.filter((one) => one !== photo));
  };

  async function send(anyway = false) {
    if (busy.current) return;
    busy.current = true;
    setSending(true);
    setFailure(null);
    setOther(null);
    try {
      const mine = (attempt.current ??= { key: newIdempotencyKey(), sent: false });
      if (!anyway && !mine.sent) {
        const opened = await kind.fetchOpen(api);
        if (opened) {
          setOther(opened);
          return;
        }
      }
      mine.sent = true;
      const blobs = photos.map((photo) => photo.blob);
      const opened = await kind.create(api, blobs, mine.key);
      blobs.forEach((blob, index) => queryClient.setQueryData(photoKeys.photo(kind, opened.id, index + 1), blob));
      onOpen(opened);
    } catch (error) {
      // An answer that says no is an end: the next press is a new request
      if (isStaffApiError(error) && error.status < 500) attempt.current = null;
      setFailure(describe(error));
    } finally {
      busy.current = false;
      setSending(false);
    }
  }

  // The day's limit is said in the server's own words
  const describe = (error: unknown) => (isStaffApiError(error) && error.status === 429 && error.reason === kind.limit ? error.message : [describeError(error, t).message, ...Object.values(describeError(error, t).fields)].join(' '));

  const room = kind.max - photos.length - picker.waiting;
  return (
    <Frame
      kind={kind}
      bar={t('ph_start')}
      title={t(`${kind.words}_choose_title`)}
      text={[t(`${kind.words}_choose_text`), note].filter(Boolean).join(' ')}
      arrived={arrived}
      actions={
        photos.length > 0 && (
          <Button size="lg" fullWidth loading={sending} disabled={picker.waiting > 0} onClick={() => void send()} className="min-h-13.5">
            {t('ph_read')}
          </Button>
        )
      }
    >
      <Problems list={[...picker.problems, ...(failure ? [failure] : [])]} />
      {picker.field(room)}
      <ul className="grid grid-cols-2 gap-3 lg:grid-cols-[repeat(auto-fill,minmax(200px,240px))]">
        {photos.map((photo, index) => (
          <li key={photo.url} className="flex flex-col gap-1.5">
            <div className="relative aspect-3/4 overflow-hidden rounded-card bg-surface-2">
              {/* eslint-disable-next-line @next/next/no-img-element -- a photo that is only in this browser yet */}
              <img src={photo.url} alt={t(`${kind.words}_photo_alt`, { n: index + 1 })} className="size-full object-cover" />
              <button
                type="button"
                aria-label={t('ph_remove_photo', { n: index + 1 })}
                disabled={sending}
                onClick={() => remove(photo)}
                className="group absolute right-0 top-0 grid size-12 place-items-center outline-none"
              >
                <span className="grid size-8 place-items-center rounded-full bg-black/75 text-white group-focus-visible:outline-2 group-focus-visible:outline-offset-2 group-focus-visible:outline-white">
                  <X aria-hidden="true" className="size-4.5" />
                </span>
              </button>
            </div>
            {photo.small && <p className="text-footnote text-warning-soft-fg">{t('ph_photo_small')}</p>}
          </li>
        ))}
        {Array.from({ length: picker.waiting }, (_, index) => (
          <li key={`waiting-${index}`} role="status" aria-label={t('ph_preparing')} className="grid aspect-3/4 place-items-center rounded-card bg-surface text-brand">
            <Spinner className="size-7" />
          </li>
        ))}
        {room > 0 && (
          <li className={cx(photos.length + picker.waiting === 0 && 'max-lg:col-span-2')}>
            <button
              type="button"
              disabled={sending || picker.waiting > 0}
              onClick={picker.open}
              className={cx(
                'flex w-full flex-col items-center justify-center gap-2.5 rounded-card border-2 border-dashed border-fg-subtle p-3 text-body font-bold text-fg focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand',
                photos.length + picker.waiting === 0 ? 'min-h-75 lg:aspect-3/4' : 'aspect-3/4',
              )}
            >
              <Camera aria-hidden="true" className="size-7 text-brand" />
              {photos.length === 0 ? t('ph_add_photo') : t('ph_more_photo')}
            </button>
          </li>
        )}
      </ul>
      <Dialog
        open={other !== null}
        onClose={() => setOther(null)}
        variant="center"
        role="alertdialog"
        title={t('ph_other_title')}
        description={t(`${kind.words}_other_text`)}
        closeLabel={t('ph_close')}
        footer={
          <div className="flex flex-col gap-2">
            <Button data-autofocus onClick={() => other && onOpen(other)}>
              {t('ph_other_open')}
            </Button>
            <Button variant="secondary" onClick={() => void send(true)}>
              {t('ph_other_new')}
            </Button>
          </div>
        }
      />
    </Frame>
  );
}
