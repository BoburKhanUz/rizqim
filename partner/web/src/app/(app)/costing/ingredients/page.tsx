import type { Metadata } from 'next';
import { IngredientsView } from '@/components/costing/ingredients/IngredientsView';

export const metadata: Metadata = { title: 'Masalliqlar' };

export default function Page() {
  return <IngredientsView />;
}
