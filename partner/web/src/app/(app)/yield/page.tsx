import type { Metadata } from 'next';
import { YieldView } from '@/components/dailymenu/YieldView';

export const metadata: Metadata = { title: 'Qozondan qancha chiqdi' };

export default function Page() {
  return <YieldView />;
}
