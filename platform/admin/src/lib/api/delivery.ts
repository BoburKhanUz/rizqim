'use client';

import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { ZonePolygon } from '@rizqim/ui/polygon';
import { get, post, put } from './client';
import { idempotencyKey } from './orders';
import type { Data } from './types';

// Yetkazish (PHASE8 2D, docs/API.md "Yetkazish"): RIZQIM's own couriers. The answers are the generated client's, what is sent is
// typed here. Money is a decimal string ("14450.00"), days are YYYY-MM-DD of Tashkent.

// --- Bugun -------------------------------------------------------------------------------------------------------------

// `counts`, of today's delivery orders: with a RIZQIM courier, with the restaurant's own, nobody yet. `reasons`: why the restaurant
// carried it
export type DeliveryToday = Data<'admin.delivery.today'>;

// --- Couriers ----------------------------------------------------------------------------------------------------------

// `counts`: by state
export type CourierPage = Data<'admin.delivery.couriers'>;
// `phone` is masked without pii.view. `account_blocked`: blocked among the customers (Mijozlar), which makes the state `blocked` too;
// only there it is undone. `finishing`: blocked with food in hand, signed out after that delivery. The sums are null without
// finance.view or payouts.approve
export type CourierRow = CourierPage['data'][number];
export type CourierState = CourierRow['state'];
export type CourierCard = Data<'admin.delivery.couriers.courier'>;

export interface CourierFilters {
  q: string;
  state: CourierState | '';
}

export interface Period {
  from: string;
  to: string;
}

// --- Payouts -----------------------------------------------------------------------------------------------------------

// `next`: the week before this one, and what nobody has been paid of it and before it
export type PayoutListPage = Data<'admin.delivery.payouts'>;
export type PayoutListRow = PayoutListPage['data'][number];
// `can_approve`: pending, and somebody else made it
export type PayoutListCard = Data<'admin.delivery.payouts.list'>;
export type CourierPayout = PayoutListCard['payouts'][number];
export type PayWay = 'card' | 'bank';

// --- Zones and tariffs ---------------------------------------------------------------------------------------------------

type ZoneRow = Data<'admin.delivery.zones'>['zones'][number];
// A circle, or a polygon (the spec leaves the GeoJSON loose). `tariffs`: every version, the one in force first
export type FleetZone = Omit<ZoneRow, 'geometry'> & { geometry: ZonePolygon | null };
export type FleetTariff = ZoneRow['tariffs'][number];
export type BusyHours = FleetTariff['busy_hours'][number];

export interface ZoneInput {
  name: string;
  geometry?: ZonePolygon;
  center_lat?: number;
  center_lng?: number;
  radius_m?: number;
}

export interface TariffInput {
  base_fee: number;
  included_km: number;
  per_km_fee: number;
  max_fee: number;
  busy_factor: number;
  busy_hours: BusyHours[];
  courier_share: number;
}

// --- Hooks -------------------------------------------------------------------------------------------------------------

const KEYS = {
  all: ['admin-delivery'] as const,
  today: ['admin-delivery', 'today'] as const,
  couriers: ['admin-delivery', 'couriers'] as const,
  payouts: ['admin-delivery', 'payouts'] as const,
  zones: ['admin-delivery', 'zones'] as const,
};

export const useDeliveryToday = () => useQuery({ queryKey: KEYS.today, queryFn: ({ signal }) => get<DeliveryToday>('/delivery/today', { signal }), refetchInterval: 20_000 });

export const useCouriers = (filters: CourierFilters) =>
  useInfiniteQuery({
    queryKey: [...KEYS.couriers, filters],
    queryFn: ({ pageParam, signal }) => get<CourierPage>('/delivery/couriers', { signal, query: { q: filters.q.trim(), state: filters.state, cursor: pageParam } }),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.next_cursor,
    placeholderData: keepPreviousData,
  });

export const useCourier = (id: number, period: Period) =>
  useQuery({
    queryKey: [...KEYS.couriers, 'card', id, period],
    queryFn: ({ signal }) => get<CourierCard>(`/delivery/couriers/${id}`, { signal, query: { from: period.from, to: period.to } }),
    placeholderData: keepPreviousData,
  });

export const usePayoutLists = () =>
  useInfiniteQuery({
    queryKey: [...KEYS.payouts, 'lists'],
    queryFn: ({ pageParam, signal }) => get<PayoutListPage>('/delivery/payouts', { signal, query: { cursor: pageParam } }),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.next_cursor,
  });

export const usePayoutList = (id: number) => useQuery({ queryKey: [...KEYS.payouts, 'list', id], queryFn: ({ signal }) => get<PayoutListCard>(`/delivery/payouts/${id}`, { signal }) });

export const useZones = (enabled = true) => useQuery({ queryKey: KEYS.zones, queryFn: ({ signal }) => get<{ zones: FleetZone[] }>('/delivery/zones', { signal }).then((data) => data.zones), enabled });

export type CourierChange =
  | { kind: 'add'; name: string; phone: string }
  // Without `phone`: it stays as it is
  | { kind: 'edit'; id: number; name: string; phone?: string }
  | { kind: 'approve'; id: number }
  | { kind: 'block'; id: number; reason: string }
  | { kind: 'zone'; id: number; zone_id: number | null };

// Every change answers the courier's card. Lists, cards and what is open today are read again
export function useChangeCourier() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (change: CourierChange) => {
      if (change.kind === 'add') return post<CourierCard>('/delivery/couriers', { name: change.name, phone: change.phone });
      if (change.kind === 'edit') return put<CourierCard>(`/delivery/couriers/${change.id}`, { name: change.name, phone: change.phone });
      if (change.kind === 'approve') return post<CourierCard>(`/delivery/couriers/${change.id}/approve`);
      if (change.kind === 'block') return post<CourierCard>(`/delivery/couriers/${change.id}/block`, { reason: change.reason });
      return put<CourierCard>(`/delivery/couriers/${change.id}/zone`, { zone_id: change.zone_id });
    },
    onSettled: () => client.invalidateQueries({ queryKey: KEYS.all }),
  });
}

export type PayoutChange =
  | { kind: 'make' }
  | { kind: 'approve'; id: number }
  | { kind: 'reject'; id: number; reason: string }
  | { kind: 'paid'; id: number; courier_id: number; way: PayWay; ref: string };

// `key`: one per decision, so a repeated press is the same request (lib/api/orders idempotencyKey)
export function useChangePayouts() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: ({ key = idempotencyKey(), ...change }: PayoutChange & { key?: string }) => {
      const headers = { 'Idempotency-Key': key };
      if (change.kind === 'make') return post<PayoutListCard>('/delivery/payouts', undefined, { headers });
      if (change.kind === 'approve') return post<PayoutListCard>(`/delivery/payouts/${change.id}/approve`, undefined, { headers });
      if (change.kind === 'reject') return post<PayoutListCard>(`/delivery/payouts/${change.id}/reject`, { reason: change.reason }, { headers });
      return post<PayoutListCard>(`/delivery/payouts/${change.id}/paid`, { courier_id: change.courier_id, way: change.way, ref: change.ref }, { headers });
    },
    onSuccess: (card) => client.setQueryData([...KEYS.payouts, 'list', card.id], card),
    onSettled: () => client.invalidateQueries({ queryKey: KEYS.all }),
  });
}

export type ZoneChange =
  | { kind: 'create'; input: ZoneInput }
  | { kind: 'update'; id: number; input: ZoneInput }
  | { kind: 'open'; id: number; is_open: boolean }
  | { kind: 'tariff'; id: number; input: TariffInput };

// Every change answers all the zones; a new shape also the names of the zones it lies over
type ZonesAnswer = { zones: FleetZone[] } & Partial<Pick<Data<'admin.delivery.zones.saved'>, 'overlaps'>>;

export function useChangeZone() {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (change: ZoneChange) => {
      if (change.kind === 'create') return post<ZonesAnswer>('/delivery/zones', change.input);
      if (change.kind === 'update') return put<ZonesAnswer>(`/delivery/zones/${change.id}`, change.input);
      if (change.kind === 'open') return put<ZonesAnswer>(`/delivery/zones/${change.id}/open`, { is_open: change.is_open });
      return post<ZonesAnswer>(`/delivery/zones/${change.id}/tariff`, change.input);
    },
    onSuccess: ({ zones }) => client.setQueryData(KEYS.zones, zones),
  });
}
