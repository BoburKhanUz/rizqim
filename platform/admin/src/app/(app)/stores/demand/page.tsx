import type { Metadata } from 'next';
import { DemandView } from '@/components/stores/DemandView';

export const metadata: Metadata = { title: 'Talab' };

// Wave X7: where customers wait for a store (open "Do'kon ochilsa xabar bering" requests by region and district)
export default function Page() {
  return <DemandView />;
}
