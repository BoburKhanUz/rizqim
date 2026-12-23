import type { Metadata } from 'next';
import { MovementsView } from '@/components/stock/movements/MovementsView';

export const metadata: Metadata = { title: 'Ombor harakatlari' };

const id = (value: string | string[] | undefined): number | undefined => (typeof value === 'string' && /^[1-9]\d{0,14}$/.test(value) ? Number(value) : undefined);

export default async function Page({ searchParams }: { searchParams: Promise<Record<string, string | string[] | undefined>> }) {
  const params = await searchParams;
  return <MovementsView branch={id(params.branch)} ingredient={id(params.ingredient)} />;
}
