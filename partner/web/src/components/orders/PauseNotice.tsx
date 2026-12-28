'use client';

import { useId } from 'react';
import { CirclePause } from 'lucide-react';
import { Button } from '@rizqim/ui';
import { branchTime, ignoreSecondPress, pauseOutcome, pauseText, useBranchPause, usePausedBranches, type BranchListItem } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { PauseLeft } from '../management/BranchPause';
import { useBranchScope } from '../shell/BranchScope';

// Phase 8 (H2-W): why no new online orders come: the paused branches of the person, whichever one is on the screen, each with its
// end and, for who has branches.manage, the button that opens it.
export function PauseNotice({ updatedAt, permissions, onDone }: { updatedAt: number; permissions: readonly string[]; onDone: (ok: boolean, text: string) => void }) {
  const { language } = useI18n();
  const titleId = useId();
  const { branches, stale } = usePausedBranches(useBranchScope().branches, updatedAt);
  const move = useBranchPause();
  if (branches.length === 0) return null;

  const end = async (branch: BranchListItem) => {
    const request = { branchId: branch.id, length: null };
    const { ok, text } = pauseOutcome(await move.mutateAsync(request), request, branch, language);
    onDone(ok, text);
  };

  return (
    <section aria-labelledby={titleId} className="mb-4 flex items-start gap-3 rounded-card bg-warning-soft p-3 text-body text-warning-soft-fg">
      <CirclePause aria-hidden="true" className="mt-0.5 size-5 shrink-0" />
      <div className="flex min-w-0 flex-1 flex-col gap-2 [overflow-wrap:anywhere]">
        <h2 id={titleId} className="font-bold">
          {pauseText(branches.length === 1 ? 'boardTitle' : 'boardTitleMany', language)}
        </h2>
        <ul className="flex flex-col gap-2">
          {branches.map((branch) => (
            <li key={branch.id} className="flex flex-wrap items-center gap-x-4 gap-y-2">
              <p className="flex min-w-0 flex-col">
                <span className="font-bold">{branch.name}</span>
                <span>{pauseText('until', language, { time: branchTime(branch.pause!.until, branch.working_hours) })}</span>
                <PauseLeft until={branch.pause!.until} permissions={permissions} />
              </p>
              {permissions.includes('branches.manage') && (
                <Button
                  variant="secondary"
                  aria-label={pauseText('endOf', language, { name: branch.name })}
                  loading={move.isPending && move.variables.branchId === branch.id}
                  disabled={move.isPending}
                  onClick={(event) => {
                    // The next branch moves into the place of this one: a double press would open both
                    ignoreSecondPress(event.nativeEvent, null);
                    void end(branch);
                  }}
                >
                  {pauseText('end', language)}
                </Button>
              )}
            </li>
          ))}
        </ul>
        {stale && <p className="text-footnote">{pauseText('stale', language)}</p>}
      </div>
    </section>
  );
}
