import type { Metadata } from 'next';
import { YesterdayView } from '@/components/daystory/YesterdayView';
import { askedDay } from '@/components/reports/period';

export const metadata: Metadata = { title: 'Kechagi kun' };

type Params = Promise<Record<string, string | string[] | undefined>>;

// /reports/yesterday, or another day: /reports/yesterday?date=2026-12-30
export default async function Page({ searchParams }: { searchParams: Params }) {
  return <YesterdayView date={askedDay((await searchParams).date)} />;
}
