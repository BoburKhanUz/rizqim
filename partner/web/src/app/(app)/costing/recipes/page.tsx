import type { Metadata } from 'next';
import { RecipePickerView } from '@/components/costing/recipes/RecipePickerView';

export const metadata: Metadata = { title: 'Retseptlar' };

export default function Page() {
  return <RecipePickerView />;
}
