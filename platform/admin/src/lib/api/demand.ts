'use client';

import { useQuery } from '@tanstack/react-query';
import { get } from './client';

// Wave X7 (docs/API.md "Yetkazilmaydigan manzil"): Ovqatxonalar → Talab. GET /admin/store-demand: the open "Do'kon
// ochilsa xabar bering" requests counted by the geocoder's region and district names, the biggest first. Counts only:
// no customer and no point. Typed by hand until the generated client is regenerated (AdminAreaDemandController).

export interface DemandRow {
  // null: the geocoder gave no name for the point
  region: string | null;
  district: string | null;
  open: number;
  last_30_days: number;
}

export interface Demand {
  total: number;
  last_30_days: number;
  rows: DemandRow[];
}

export const getDemand = (signal?: AbortSignal): Promise<Demand> => get<Demand>('/store-demand', { signal });

export const useDemand = (enabled = true) => useQuery({ queryKey: ['admin-stores', 'demand'] as const, queryFn: ({ signal }) => getDemand(signal), enabled });
