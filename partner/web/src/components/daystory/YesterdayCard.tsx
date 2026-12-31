'use client';

import Link from 'next/link';
import { ChevronRight } from 'lucide-react';
import { Card, Skeleton } from '@rizqim/ui';
import { useI18n } from '../I18nProvider';
import { useBranchScope } from '../shell/BranchScope';
import { useDayStory } from './dayStoryApi';
import { Difference } from './Difference';
import { storyMoney } from './storyWords';

// The way into /reports/yesterday from the first page: yesterday's figure and its difference. A day without a sale has
// nothing to tell, so it has no card.
export function YesterdayCard() {
  const { t, language } = useI18n();
  const { branchId } = useBranchScope();
  const query = useDayStory(branchId ? { branch_id: branchId } : {});
  const story = query.data;

  if (query.isPending)
    return (
      <Card className="flex flex-col gap-2">
        <Skeleton className="h-4 w-1/3" />
        <Skeleton className="h-8 w-2/3" />
        <Skeleton className="h-5 w-1/2" />
      </Card>
    );
  if (story?.finished && !story.has_sales) return null;

  const told = story?.finished && story.value !== null;
  return (
    <Link
      href="/reports/yesterday"
      className="flex items-center justify-between gap-3 rounded-card border border-line bg-surface p-4 hover:bg-surface-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand"
    >
      <span className="min-w-0">
        <span className="block text-footnote font-bold text-fg-muted">{t(!told ? 'ds_title' : story.mode === 'profit' ? 'ds_cardProfit' : 'ds_cardRevenue')}</span>
        {told ? (
          <>
            <span className="block text-display font-extrabold text-fg">{storyMoney(story.value!, language)}</span>
            <Difference story={story} />
          </>
        ) : (
          story && <span className="block text-body text-fg">{t('ds_open')}</span>
        )}
      </span>
      <ChevronRight aria-hidden="true" className="size-6 shrink-0 text-fg-muted" />
    </Link>
  );
}
