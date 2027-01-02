import { Navigate, useParams } from 'react-router-dom';
import { Skeleton } from '@rizqim/ui';
import { sayRefusal } from '../api';
import { usePlace } from '../data';
import { missingIn, nextStep } from '../drafts/draft';
import { useDrafts, usePhoto } from '../drafts/store';
import { useMe } from '../session';
import { Failed, Screen } from '../ui';
import { GONE } from '../words';
import { AboutStep } from './AboutStep';
import { ConsentStep } from './ConsentStep';
import { MenuStep } from './MenuStep';
import { WorkStep } from './WorkStep';

const STEPS = { 1: AboutStep, 2: ConsentStep, 3: MenuStep, 4: WorkStep };

/** The four steps of writing a place down: /joylar/:uuid/1..4, and /davom for the first one with something left. */
export function Wizard() {
  const { uuid = '', step = '' } = useParams();
  const { error, refetch } = usePlace(uuid);
  const draft = useDrafts((state) => state.drafts[uuid]);
  const gone = useDrafts((state) => state.news[uuid]?.what === 'gone');
  const photo = usePhoto(uuid, 'outside');
  const me = useMe();
  const { data } = usePlace(uuid);

  // Sent, or taken back by the office: it is not written in any more
  if (data && !data.editable && !draft) return <Navigate to={`/joylar/${uuid}${data.step === 'in_review' ? '/yuborildi' : ''}`} replace />;
  if (!draft) {
    return (
      <Screen title="" back="/">
        {error ? (
          <Failed words={gone ? GONE : sayRefusal(error)} onRetry={() => void refetch()} />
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
