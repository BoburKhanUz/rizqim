import { ReportsView } from '@/components/reports/ReportsView';
import { askedDay } from '@/components/reports/period';

type Params = Promise<Record<string, string | string[] | undefined>>;

// /reports?day=2026-12-30 opens the report of that day
export default async function Page({ searchParams }: { searchParams: Params }) {
  return <ReportsView day={askedDay((await searchParams).day)} />;
}
