import type { Metadata } from 'next';
import { PricesView } from '@/components/costing/ingredients/PricesView';

export const metadata: Metadata = { title: 'Bozor narxlari' };

export default function Page() {
  return <PricesView />;
}
