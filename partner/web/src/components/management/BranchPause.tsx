'use client';

import { useRef, useState, type FormEvent } from 'react';
import { CirclePause } from 'lucide-react';
import { Button, Dialog, FormError } from '@rizqim/ui';
import { branchTime, canPause, ignoreSecondPress, PAUSE_MINUTES, pauseLeftText, pauseLengthLabel, pauseOutcome, pauseText, useBranchPause, useServerNow, type ManagedBranch, type PauseLength } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';

// Phase 8 (H2-W): a branch's pause ("Band") on its card: until when it is closed to new online orders, and the buttons for who
// has branches.manage. A store without the partner app has no `pause` in its branches, and nothing of this.

// What is left of a pause; nothing while the time at the server is not known
export function PauseLeft({ until, permissions }: { until: string; permissions: readonly string[] }) {
  const { language } = useI18n();
  const text = pauseLeftText(until, useServerNow(permissions), language);
  return text && <span className="text-footnote">{text}</span>;
}

const stateOf = ({ status, pause }: Pick<ManagedBranch, 'status' | 'pause'>) => `${status} ${pause?.until}`;

interface BranchPauseProps {
  branch: ManagedBranch;
  permissions: readonly string[];
  // Asks for how long (PauseDialog)
  onStart: () => void;
  onOpened: (text: string) => void;
}

export function BranchPause({ branch, permissions, onStart, onOpened }: BranchPauseProps) {
  const { language } = useI18n();
  const move = useBranchPause();
  const startRef = useRef<HTMLButtonElement>(null);
  const [failed, setFailed] = useState<{ text: string; state: string } | null>(null);
  const { name, pause } = branch;
  // What was said of a state goes with it
  const error = failed?.state === stateOf(branch) ? failed.text : null;
  const may = permissions.includes('branches.manage');
  if (!pause && !(may && canPause(branch)) && !error) return null;

  const end = async () => {
    setFailed(null);
    const request = { branchId: branch.id, length: null };
    const outcome = await move.mutateAsync(request);
    const { ok, text } = pauseOutcome(outcome, request, branch, language);
    if (!ok) {
      setFailed({ text, state: stateOf(outcome.kind === 'done' ? outcome.answer : ((outcome.kind === 'unanswered' && outcome.branch) || branch)) });
      return;
    }
    onOpened(text);
    // The button that was pressed is gone
    startRef.current?.focus();
  };

  return (
    <div className={pause ? 'flex flex-col gap-3 rounded-control bg-warning-soft p-3 text-warning-soft-fg' : 'flex flex-col gap-3'}>
      {pause && (
        <div className="flex items-start gap-2">
          <CirclePause aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
          <p className="flex min-w-0 flex-col">
            <span className="text-body font-bold">{pauseText('until', language, { time: branchTime(pause.until, branch.working_hours) })}</span>
            <PauseLeft until={pause.until} permissions={permissions} />
          </p>
        </div>
      )}
      <FormError message={error} />
      {may && canPause(branch) && (
        <div className="flex flex-wrap gap-2">
          {pause && (
            <Button
              key="end"
              aria-label={pauseText('endOf', language, { name })}
              loading={move.isPending}
              onClick={(event) => {
                ignoreSecondPress(event.nativeEvent, null);
                void end();
              }}
            >
              {pauseText('end', language)}
            </Button>
          )}
          <Button key="start" ref={startRef} variant="secondary" icon={pause ? undefined : CirclePause} aria-label={pauseText(pause ? 'changeOf' : 'startOf', language, { name })} disabled={move.isPending} onClick={onStart}>
            {pauseText(pause ? 'change' : 'start', language)}
          </Button>
        </div>
      )}
    </div>
  );
}

// For how long: 15, 30, 60 or 120 minutes, or until the branch closes. `branch` is the one of the list as it is now, so that a
// refusal is read next to what has changed.
export function PauseDialog({ branch, onClose, onPaused }: { branch: ManagedBranch; onClose: () => void; onPaused: (text: string) => void }) {
  const { t, language } = useI18n();
  const move = useBranchPause();
  const [chosen, setChosen] = useState<PauseLength>(30);
  const [error, setError] = useState<string | null>(null);
  const lengths: readonly PauseLength[] = branch.working_hours.all_day ? PAUSE_MINUTES : [...PAUSE_MINUTES, 'until_close'];
  const length = lengths.includes(chosen) ? chosen : 30;

  const submit = async (event: FormEvent) => {
    event.preventDefault();
    setError(null);
    const request = { branchId: branch.id, length };
    const { ok, text } = pauseOutcome(await move.mutateAsync(request), request, branch, language);
    if (ok) onPaused(text);
    else setError(text);
  };

  return (
    <Dialog open title={pauseText('title', language, { name: branch.name })} description={pauseText('about', language)} busy={move.isPending} closeLabel={t('mgmt_close')} onClose={onClose}>
      <form onSubmit={(event) => void submit(event)} className="flex flex-col gap-4">
        <fieldset className="flex flex-col gap-1">
          <legend className="mb-1 text-footnote font-bold text-fg-muted">{pauseText('howLong', language)}</legend>
          {lengths.map((value) => (
            <label key={value} className="flex min-h-11 cursor-pointer items-center gap-3 rounded-control px-2 text-body text-fg hover:bg-surface-2">
              <input
                type="radio"
                name="pause_length"
                value={value}
                checked={length === value}
                data-autofocus={length === value || undefined}
                onChange={() => {
                  setChosen(value);
                  setError(null);
                }}
                className="size-5 shrink-0 accent-[var(--rz-brand)]"
              />
              {pauseLengthLabel(value, branch.working_hours, language)}
            </label>
          ))}
        </fieldset>
        {branch.pause && <p className="text-footnote text-fg-muted">{pauseText('replaces', language)}</p>}
        <FormError message={error} />
        <div className="flex flex-wrap gap-2 [&>*]:grow">
          <Button variant="secondary" onClick={onClose} disabled={move.isPending}>
            {t('mgmt_cancel')}
          </Button>
          <Button type="submit" loading={move.isPending} disabled={!canPause(branch)}>
            {pauseText(branch.pause ? 'change' : 'start', language)}
          </Button>
        </div>
      </form>
    </Dialog>
  );
}
