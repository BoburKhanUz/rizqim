import type { Metadata } from 'next';
import { NoRecipeView } from '@/components/stock/norecipe/NoRecipeView';

export const metadata: Metadata = { title: 'Retseptsiz taomlar' };

export default function Page() {
  return <NoRecipeView />;
}
