import type { ReactNode } from 'react';
import { Navigate, useParams } from 'react-router-dom';
import { cx, Skeleton } from '@rizqim/ui';
import { sayRefusal } from '../api';
import { usePlace } from '../data';
import { missingIn, nextStep, type Draft } from '../drafts/draft';
import { useDrafts, usePhoto } from '../drafts/store';
import { useMe } from '../session';
import { Failed, Screen, Sun, Wrong } from '../ui';
import { AboutStep } from './AboutStep';
import { ConsentStep } from './ConsentStep';
import { MenuStep } from './MenuStep';
import { WorkStep } from './WorkStep';

export interface StepProps {
  draft: Draft;
  /** What is still to be done, by the office's list. */
  missing: ReturnType<typeof missingIn>;
}

const STEPS = { 1: AboutStep, 2: ConsentStep, 3: MenuStep, 4: WorkStep };

/** The four steps of writing a place down: /joylar/:uuid/1..4, and /davom for the first one with something left. */
export function Wizard() {
  const { uuid = '', step = '' } = useParams();
  const { error, refetch } = usePlace(uuid);
  const draft = useDrafts((state) => state.drafts[uuid]);
  const photo = usePhoto(uuid, 'outside');
  const me = useMe();
  const { data } = usePlace(uuid);

  // Sent, or taken back by the office: it is not written in any more
  if (data && !data.editable && !draft) return <Navigate to={`/joylar/${uuid}${data.step === 'in_review' ? '/yuborildi' : ''}`} replace />;
  if (!draft) {
    return (
      <Screen title="" back="/">
        {error ? (
          <Failed words={sayRefusal(error)} onRetry={() => void refetch()} />
        ) : (
          <div aria-busy="true" role="status" aria-label="Yuklanmoqda" className="space-y-4">
            <Skeleton className="h-8 w-2/3" />
            <Skeleton className="h-12 w-full rounded-field" />
            <Skeleton className="h-40 w-full rounded-button" />
          </div>
        )}
      </Screen>
    );
  }
  const rule = { minDishes: me.texts.min_dishes, photo: Boolean(photo?.url) };
  const Step = STEPS[Number(step) as 1 | 2 | 3 | 4];
  if (!Step) return <Navigate to={`/joylar/${uuid}/${nextStep(draft, rule)}`} replace />;
  return <Step key={step} draft={draft} missing={missingIn(draft, rule)} />;
}

interface StepScreenProps {
  draft: Draft;
  step: 1 | 2 | 3 | 4;
  title: string;
  sub: string;
  gap?: string;
  foot: ReactNode;
  children: ReactNode;
}

export function StepScreen({ draft, step, title, sub, gap, foot, children }: StepScreenProps) {
  const { place, refused } = draft;
  const back = step > 1 ? `/joylar/${draft.uuid}/${step - 1}` : '/';
  return (
    <Screen title={draft.fields.name || 'Yangi joy'} back={back} foot={foot} gap={gap}>
      <div role="img" aria-label={`${step}-qadam, jami 4 ta`} className="-mt-0.5 flex gap-1.5">
        {[1, 2, 3, 4].map((place) => (
          <span key={place} className={cx('h-1.25 flex-1 rounded-[3px]', place <= step ? 'bg-action' : 'bg-quiet')} />
        ))}
      </div>
      {place?.step === 'returned' && <Sun title="RIZQIM qaytardi">{place.return_reason ?? "To'g'rilab, qayta yuboring."}</Sun>}
      <div>
        <h2 className="text-step font-extrabold tracking-[-0.3px]">{title}</h2>
        <p className="text-lead text-fg-muted">{sub}</p>
      </div>
      {refused && <Wrong>{refused}</Wrong>}
      {children}
    </Screen>
  );
}
