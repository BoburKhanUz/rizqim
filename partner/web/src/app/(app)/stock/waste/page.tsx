import type { Metadata } from 'next';
import { WasteView } from '@/components/stock/waste/WasteView';

export const metadata: Metadata = { title: 'Ombor chiqiti' };

export default function Page() {
  return <WasteView />;
}
