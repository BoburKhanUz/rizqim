import type { Metadata } from 'next';
import { WasteView } from '@/components/stock/waste/WasteView';

export const metadata: Metadata = { title: 'Hisobdan chiqarish' };

export default function Page() {
  return <WasteView />;
}
