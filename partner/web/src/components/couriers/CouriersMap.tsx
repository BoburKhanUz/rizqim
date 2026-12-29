'use client';

import dynamic from 'next/dynamic';

// In the browser only, as ZoneMap (Leaflet touches `window` when it is imported)
export const CouriersMap = dynamic(() => import('./CouriersMapCanvas'), {
  ssr: false,
  loading: () => <div aria-busy="true" className="h-[320px] animate-pulse rounded-card border border-line bg-surface-2" />,
});
