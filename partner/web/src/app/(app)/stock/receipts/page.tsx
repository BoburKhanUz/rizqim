import type { Metadata } from 'next';
import { ReceiptsView } from '@/components/stock/receipts/ReceiptsView';

export const metadata: Metadata = { title: 'Kirim' };

type Params = Partial<Record<'expense' | 'branch' | 'day' | 'ingredient', string>>;

const id = (value: string | undefined) => (value && /^\d+$/.test(value) ? Number(value) : undefined);

export default async function Page({ searchParams }: { searchParams: Promise<Params> }) {
  const { expense, branch, day, ingredient } = await searchParams;
  const link = { expense, branch: id(branch), day: day && /^\d{4}-\d{2}-\d{2}$/.test(day) ? day : undefined, ingredient: id(ingredient) };
  return <ReceiptsView link={link} />;
}
