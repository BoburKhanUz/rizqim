import type { ReactNode } from 'react';
import { cx } from '@rizqim/ui';
import type { Draft, MissingKey } from '../drafts/draft';
import { Screen, Sun, Wrong } from '../ui';

export interface StepProps {
  draft: Draft;
  /** What is still to be done, by the office's list. */
  missing: MissingKey[];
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
