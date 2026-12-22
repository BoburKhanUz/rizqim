'use client';

import { useParams } from 'next/navigation';
import { RecipeEditorView } from '@/components/costing/recipes/RecipeEditorView';

export default function Page() {
  const { target, id } = useParams<{ target: string; id: string }>();
  return <RecipeEditorView target={target} id={id} />;
}
