import type { Metadata } from 'next';
import { BalancesView } from '@/components/stock/balances/BalancesView';

export const metadata: Metadata = { title: 'Ombor qoldig\'i' };

export default function Page() {
  return <BalancesView />;
}
