'use client';

import { useCallback, useEffect, useRef, useState, type ComponentType } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, CheckCircle2, ImageOff } from 'lucide-react';
import { Button, buttonClasses, CardSkeletons, EmptyState, InlineError } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { ChoosePhotos } from './ChoosePhotos';
import type { Draft } from './draft';
import { Frame } from './Frame';
import { closeImport, useImport, useOpenImport } from './hooks';
import { photoKeys, stepOf, type PhotoImport, type PhotoKind } from './kind';
import { FailedPhoto, Reading } from './Reading';

// Our own request to apply an import: on its way, or its answer never came
export type OwnRequest = 'sending' | 'lost' | null;

export interface CheckProps<Import extends PhotoImport, Result> {
  kind: PhotoKind<Import>;
  current: Import;
  arrived: boolean;
  onRequest: (own: OwnRequest) => void;
  onDone: (result: Result) => void;
  // Thrown away: `again` starts with new photos, otherwise it is back to the page
  onDiscarded: (again: boolean) => void;
}

interface PhotoFlowProps<Import extends PhotoImport, Result> {
  kind: PhotoKind<Import>;
  draft: Pick<Draft<never>, 'id' | 'forget'>;
  // Whether this person may do it here; undefined: not known yet
  on: boolean | undefined;
  // What could not be found out about that
  failed?: { error: unknown; isFetching: boolean; refetch: () => unknown } | null;
  // A word more under the title of the first step
  note?: string;
  resultOf: (current: Import) => Result | null;
  Check: ComponentType<CheckProps<Import, Result>>;
}

// The way from photos of a paper to what is made of them. One address: the step follows from the open import, so a reload, a second
// phone or an hour later all go on where the work is.
export function PhotoFlow<Import extends PhotoImport, Result>({ on, failed, ...rest }: PhotoFlowProps<Import, Result>) {
  const t = useT();
  const { kind } = rest;
  const open = useOpenImport(kind, on === true);
  // One more life for the flow after an import that is over
  const [round, setRound] = useState(0);
  // Only where there is nothing to go on with: a second question that fails takes nothing off the screen
  const broken = failed ?? (open.isError && open.data === undefined ? open : null);

  if (broken || on === false) {
    return (
      <Frame kind={kind} bar={t('ph_start')} title={t('ph_start')}>
        {broken ? (
          <InlineError title={t('loadErrorTitle')} message={describeError(broken.error, t).message} retryLabel={t('retry')} retrying={broken.isFetching} onRetry={() => void broken.refetch()} />
        ) : (
          <EmptyState
            icon={ImageOff}
            title={t(`${kind.words}_off_title`)}
            text={t(`${kind.words}_off_text`)}
            action={
              <Link href={kind.home} className={buttonClasses()}>
                {t(`${kind.words}_back`)}
              </Link>
            }
          />
        )}
      </Frame>
    );
  }
  if (open.data === undefined || (!open.isFetchedAfterMount && round === 0)) {
    return (
      <Frame kind={kind} bar={t('ph_start')} title={t('ph_start')}>
        <CardSkeletons count={2} lines={2} label={t('loading')} />
      </Frame>
    );
  }
  return (
    <Flow
      key={round}
      {...rest}
      start={open.data}
      again={round > 0}
      onOver={() =>
        void open.refetch().then(() => {
          setRound((old) => old + 1);
        })
      }
    />
  );
}

function Flow<Import extends PhotoImport, Result>({ kind, draft, note, resultOf, Check, start, again, onOver }: Omit<PhotoFlowProps<Import, Result>, 'on' | 'failed'> & { start: Import | null; again: boolean; onOver: () => void }) {
  const t = useT();
  const router = useRouter();
  const queryClient = useQueryClient();
  // The import this page is about, once there is one: when it is no longer the open one, that is told. An import whose corrections
  // this browser still has, but which is not open, was applied meanwhile, or is gone.
  const [id, setId] = useState<number | null>(() => start?.id ?? draft.id());
  const [live, setLive] = useState(start !== null);
  const query = useImport(kind, id, start);
  const current = id === null ? null : query.data;
  // An import that turns out to be applied after the answer to our own request was lost was applied by it
  const [own, setOwn] = useState<OwnRequest>(null);
  const over = useRef(false);

  const finish = useCallback(
    (done?: Result) => {
      if (over.current) return;
      over.current = true;
      draft.forget();
      closeImport(kind, queryClient, done);
      router.replace(kind.home);
    },
    [draft, kind, queryClient, router],
  );
  const startOver = () => {
    draft.forget();
    closeImport(kind, queryClient);
    onOver();
  };

  useEffect(() => {
    if (own === 'lost' && current?.status === 'applied') finish(resultOf(current) ?? undefined);
  }, [own, current, finish, resultOf]);

  const gone = id !== null && (current === null || current?.status === 'discarded');
  const step = id === null || (gone && !live) ? 'choose' : current === undefined ? 'loading' : gone ? 'gone' : stepOf(current);
  // A step that came after another one says its name
  const [seen, setSeen] = useState({ step, arrived: again });
  if (seen.step !== step) setSeen({ step, arrived: seen.step !== 'loading' || again });
  const arrived = seen.arrived;

  if (step === 'loading') {
    return (
      <Frame kind={kind} bar={t('ph_start')} title={t('ph_start')}>
        {query.isError ? (
          <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
        ) : (
          <CardSkeletons count={2} lines={2} label={t('loading')} />
        )}
      </Frame>
    );
  }
  if (step === 'gone') {
    return (
      <Frame kind={kind} bar={t('ph_start')} title={t('ph_start')} arrived={arrived}>
        <EmptyState icon={Camera} title={t('ph_gone_title')} text={t('ph_gone_text')} action={<Button onClick={startOver}>{t('ph_start_over')}</Button>} />
      </Frame>
    );
  }
  if (step === 'choose' || !current) {
    return (
      <ChoosePhotos
        kind={kind}
        note={note}
        arrived={arrived}
        onOpen={(opened) => {
          draft.forget();
          queryClient.setQueryData(photoKeys.one(kind, opened.id), opened);
          queryClient.setQueryData(photoKeys.open(kind), opened);
          setLive(true);
          setId(opened.id);
        }}
      />
    );
  }
  if (step === 'closed') {
    if (own && current.status === 'applied') return null;
    return (
      <Frame kind={kind} bar={t('ph_start')} title={t('ph_start')} arrived={arrived}>
        <EmptyState icon={CheckCircle2} title={t(`${kind.words}_applied_title`)} text={t(`${kind.words}_applied_text`)} action={<Button onClick={() => finish()}>{t(`${kind.words}_back`)}</Button>} />
      </Frame>
    );
  }
  if (step === 'reading') return <Reading kind={kind} current={current} arrived={arrived} trouble={query.isRefetchError ? query.error : null} onDiscarded={finish} />;
  if (step === 'failed') return <FailedPhoto kind={kind} current={current} arrived={arrived} onDiscarded={startOver} />;
  return <Check kind={kind} current={current} arrived={arrived} onRequest={setOwn} onDone={finish} onDiscarded={(more) => (more ? startOver() : finish())} />;
}
