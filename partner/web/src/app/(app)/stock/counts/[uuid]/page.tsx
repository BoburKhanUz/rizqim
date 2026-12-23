'use client';

import { useParams } from 'next/navigation';
import { CountView } from '@/components/stock/counts/CountView';

export default function Page() {
  const { uuid } = useParams<{ uuid: string }>();
  return <CountView uuid={uuid} />;
}
