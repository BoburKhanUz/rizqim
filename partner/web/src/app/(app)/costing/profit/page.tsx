import type { Metadata } from 'next';
import { ProfitSection } from '@/components/reports/ProfitSection';

export const metadata: Metadata = { title: 'Foyda hisoboti' };

export default function Page() {
  return <ProfitSection />;
}
