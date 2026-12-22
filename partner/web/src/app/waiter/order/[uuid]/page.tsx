'use client';

import { useParams } from 'next/navigation';
import { OrderScreen } from '@/components/waiter/OrderScreen';

export default function Page() {
  const { uuid } = useParams<{ uuid: string }>();
  return <OrderScreen key={uuid} uuid={uuid} />;
}
