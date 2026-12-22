import type { Metadata } from 'next';
import { MarginView } from '@/components/costing/menu/MarginView';

export const metadata: Metadata = { title: 'Taomlar foydasi' };

export default function Page() {
  return <MarginView />;
}
