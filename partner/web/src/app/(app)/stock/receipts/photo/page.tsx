import type { Metadata } from 'next';
import { StockPhotoView } from '@/components/stockphoto/StockPhotoView';

export const metadata: Metadata = { title: 'Rasmdan kiritish' };

export default async function Page({ searchParams }: { searchParams: Promise<Partial<Record<'branch' | 'expense', string>>> }) {
  const { branch, expense } = await searchParams;
  return <StockPhotoView branch={branch && /^\d+$/.test(branch) ? Number(branch) : undefined} expense={expense} />;
}
