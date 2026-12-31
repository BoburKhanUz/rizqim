'use client';

import { useCallback, useEffect, useRef, useState } from 'react';
import Link from 'next/link';
import { useRouter } from 'next/navigation';
import { useQueryClient } from '@tanstack/react-query';
import { Camera, CheckCircle2, ImageOff } from 'lucide-react';
import { Button, buttonClasses, CardSkeletons, EmptyState, InlineError } from '@rizqim/ui';
import { useT } from '../I18nProvider';
import { useMenuAccess } from '../menu/access';
import { describeError } from '../menu/serverError';
import type { ApplyResult, MenuImport } from './api';
import { isAllOnMenu, stepOf } from './check';
import { Checking } from './Checking';
import { ChoosePhotos } from './ChoosePhotos';
import { forgetEdits, keptImportId } from './draft';
import { Frame } from './Frame';
import { closeImport, photoKeys, useImport, useMenuNow, useMenuPhotoOn, useOpenImport } from './hooks';
import { FailedPhoto, Reading, usePhotoWork } from './Reading';
import type { OwnRequest } from './useApply';

// /menu/photo: entering the menu from photos of the paper one. One address: the step follows from the store's open import, so
// a reload, a second phone or an hour later all go on where the work is.
export function MenuPhotoView() {
  const t = useT();
  const access = useMenuAccess();
  const canManage = access.can('menu.manage');
  const on = useMenuPhotoOn(canManage);
  const open = useOpenImport(on.data === true);
  // One more life for the flow after an import that is over
  const [round, setRound] = useState(0);
  // What is known stays: a question that failed on the way back from the camera does not take the chosen photos away
  const failed = [on, open].find((query) => query.isError && query.data === undefined);

  if (failed || (!access.isPending && (!canManage || on.data === false))) {
    return (
      <Frame bar={t('mph_start')} title={t('mph_start')}>
        {failed ? (
          <InlineError title={t('loadErrorTitle')} message={describeError(failed.error, t).message} retryLabel={t('retry')} retrying={failed.isFetching} onRetry={() => void failed.refetch()} />
        ) : (
          <EmptyState icon={ImageOff} title={t('mph_off_title')} text={t('mph_off_text')} action={<BackToMenu />} />
        )}
      </Frame>
    );
  }
  if (open.data === undefined || (!open.isFetchedAfterMount && round === 0)) {
    return (
      <Frame bar={t('mph_start')} title={t('mph_start')}>
        <CardSkeletons count={2} lines={2} label={t('loading')} />
      </Frame>
    );
  }
  return (
    <Flow
      key={round}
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

function BackToMenu() {
  const t = useT();
  return (
    <Link href="/menu" className={buttonClasses()}>
      {t('mph_back')}
    </Link>
  );
}

function Flow({ start, again, onOver }: { start: MenuImport | null; again: boolean; onOver: () => void }) {
  const t = useT();
  const router = useRouter();
  const queryClient = useQueryClient();
  // The import this page is about, once there is one: when it is no longer the open one, that is told. An import whose corrections
  // this browser still has, but which is not open, was put on the menu meanwhile, or is gone.
  const [id, setId] = useState<number | null>(() => start?.id ?? keptImportId());
  const [live, setLive] = useState(start !== null);
  const query = useImport(id, start);
  const current = id === null ? null : query.data;
  // Our own request to add the dishes: an import that turns out to be applied after its answer was lost was applied by it
  const [own, setOwn] = useState<OwnRequest>(null);
  // ... but the menu does not have all that was asked for since
  const [partly, setPartly] = useState(false);
  const menuNow = useMenuNow();
  const work = usePhotoWork(id ?? 0);
  const over = useRef(false);

  const finish = useCallback(
    (done?: ApplyResult) => {
      if (over.current) return;
      over.current = true;
      forgetEdits();
      closeImport(queryClient, done);
      router.replace('/menu');
    },
    [queryClient, router],
  );
  const startOver = () => {
    forgetEdits();
    closeImport(queryClient);
    onOver();
  };

  useEffect(() => {
    if (own === null || own === 'sending' || current?.status !== 'applied') return;
    const settle = (all: boolean) => {
      if (all) return finish(current.result ?? undefined);
      setPartly(true);
      setOwn(null);
    };
    void menuNow().then(
      (menu) => settle(isAllOnMenu(own.asked, menu)),
      () => settle(false),
    );
  }, [own, current, finish, menuNow]);

  const gone = id !== null && (current === null || current?.status === 'discarded');
  const step = id === null || (gone && !live) ? 'choose' : current === undefined ? 'loading' : gone ? 'gone' : stepOf(current);
  // A step that came after another one says its name
  const [seen, setSeen] = useState({ step, arrived: again });
  if (seen.step !== step) setSeen({ step, arrived: seen.step !== 'loading' || again });
  const arrived = seen.arrived;

  if (step === 'loading' || (own && current?.status === 'applied')) {
    return (
      <Frame bar={t('mph_start')} title={t('mph_start')}>
        {query.isError ? (
          <InlineError title={t('loadErrorTitle')} message={describeError(query.error, t).message} retryLabel={t('retry')} retrying={query.isFetching} onRetry={() => void query.refetch()} />
        ) : (
          <CardSkeletons count={2} lines={2} label={t('loading')} />
        )}
      </Frame>
    );
  }
  if (step === 'choose' || !current) {
    if (step === 'gone') {
      return (
        <Frame bar={t('mph_start')} title={t('mph_start')} arrived={arrived}>
          <EmptyState icon={Camera} title={t('mph_gone_title')} text={t('mph_gone_text')} action={<Button onClick={startOver}>{t('mph_start_over')}</Button>} />
        </Frame>
      );
    }
    return (
      <ChoosePhotos
        arrived={arrived}
        onOpen={(opened) => {
          forgetEdits();
          queryClient.setQueryData(photoKeys.one(opened.id), opened);
          queryClient.setQueryData(photoKeys.open, opened);
          setLive(true);
          setId(opened.id);
        }}
      />
    );
  }
  if (step === 'gone' || step === 'closed') {
    const applied = current.status === 'applied';
    return (
      <Frame bar={t('mph_start')} title={t('mph_start')} arrived={arrived}>
        <EmptyState
          icon={applied ? CheckCircle2 : Camera}
          title={t(applied ? 'mph_applied_title' : 'mph_gone_title')}
          text={t(applied ? (partly ? 'mph_applied_partly' : 'mph_applied_text') : 'mph_gone_text')}
          action={<Button onClick={() => (applied ? finish() : startOver())}>{t(applied ? 'mph_back' : 'mph_start_over')}</Button>}
        />
      </Frame>
    );
  }
  if (step === 'reading') return <Reading current={current} arrived={arrived} work={work} trouble={query.isRefetchError ? query.error : null} onDiscarded={finish} />;
  if (step === 'failed') return <FailedPhoto current={current} arrived={arrived} work={work} onDiscarded={startOver} />;
  return <Checking current={current} arrived={arrived} onRequest={setOwn} onDone={finish} onDiscarded={(more) => (more ? startOver() : finish())} />;
}
