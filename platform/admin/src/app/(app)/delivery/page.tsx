import type { Metadata } from 'next';
import { DELIVERY_TABS, type DeliveryTab } from '@/components/delivery/deliveryModel';
import { DeliveryView } from '@/components/delivery/DeliveryView';
import { mapConfig } from '@/lib/config';

export const metadata: Metadata = { title: 'Yetkazish' };

type SearchParams = Promise<Record<string, string | string[] | undefined>>;

const first = (value: string | string[] | undefined) => (Array.isArray(value) ? value[0] : value);

// PHASE8 2D: Yetkazish. Bugun's row of a list that waits for its second person opens it: ?tab=payouts&list=3
export default async function Page({ searchParams }: { searchParams: SearchParams }) {
  const params = await searchParams;
  const tab = first(params.tab);
  const list = first(params.list);
  return (
    <DeliveryView
      initial={{ tab: (DELIVERY_TABS as readonly string[]).includes(tab ?? '') ? (tab as DeliveryTab) : null, list: list && /^[1-9]\d{0,17}$/.test(list) ? Number(list) : null }}
      tiles={mapConfig()}
    />
  );
}
