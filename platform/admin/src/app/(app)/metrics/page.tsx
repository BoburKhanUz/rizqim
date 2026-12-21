import type { Metadata } from 'next';
import { MetricsView } from '@/components/metrics/MetricsView';
import { isMetricsTab } from '@/components/metrics/tabs';

export const metadata: Metadata = { title: "Ko'rsatkichlar" };

type SearchParams = Promise<Record<string, string | string[] | undefined>>;

// P4-31: MRR, churn, the application funnel and GMV by month (finance.view or stores.view); T4: ?tab=customers|cohorts|funnel
export default async function Page({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const raw = params.tab;
  const tab = Array.isArray(raw) ? raw[0] : raw;
  const initialTab = isMetricsTab(tab) ? tab : undefined;
  // A new address (a link to another tab) starts the page afresh
  return <MetricsView key={initialTab ?? 'overview'} initialTab={initialTab} />;
}
