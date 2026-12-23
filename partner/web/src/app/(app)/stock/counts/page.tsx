import type { Metadata } from 'next';
import { CountsView } from '@/components/stock/counts/CountsView';

export const metadata: Metadata = { title: 'Sanoq' };

export default function Page() {
  return <CountsView />;
}
