'use client';

import { keepPreviousData, useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import type { ZonePolygon } from '@rizqim/ui/polygon';
import { get, post, put } from './client';
import type { Named } from './finance';
import { idempotencyKey } from './orders';

// Yetkazish (PHASE8 2D, docs/API.md "Yetkazish"): RIZQIM's own couriers. Typed by hand until the generated client is regenerated
// (the shapes follow AdminDelivery*Controller). Money is a decimal string ("14450.00"), days are YYYY-MM-DD of Tashkent.

// --- Bugun -------------------------------------------------------------------------------------------------------------

export interface DeliveryToday {
  couriers: { id: number; name: string; zone: string | null; since: string; state: 'free' | 'offered' | 'accepted' | 'carrying' | 'returning'; state_label: string }[];
  deliveries: { order: { uuid: string; short_code: string | null }; restaurant: string | null; courier: Named; state: string; state_label: string; since: string | null }[];
  // Of today's delivery orders: with a RIZQIM courier, with the restaurant's own, nobody yet
  counts: { orders: number; courier: number; restaurant: number; searching: number };
  // Why the restaurant carried it, the most frequent first
  reasons: { reason: string; label: string; count: number }[];
}

// --- Couriers ----------------------------------------------------------------------------------------------------------

export type CourierState = 'new' | 'approved' | 'blocked';

export interface CourierRow {
  id: number;
  name: string;
  // Masked without pii.view
  phone: string;
  state: CourierState;
  state_label: string;
  // Blocked among the customers (Mijozlar), which makes the state `blocked` too: only there it is undone
  account_blocked: boolean;
  zone: Named | null;
  on_shift: boolean;
  // Blocked with food in hand: finishes that delivery and is signed out then
  finishing: boolean;
  // The sums are null without finance.view or payouts.approve
  unpaid: string | null;
  created_at: string | null;
}

export interface CourierCard extends CourierRow {
  block_reason: string | null;
  earnings: { from: string; to: string; total: string | null; paid: string | null; unpaid: string | null; deliveries: number };
}

export interface CourierPage {
  data: CourierRow[];
  next_cursor: string | null;
  counts: Record<CourierState, number>;
}

export interface CourierFilters {
  q: string;
  state: CourierState | '';
}

export interface Period {
  from: string;
  to: string;
}

// --- Payouts -----------------------------------------------------------------------------------------------------------

export interface PayoutListRow {
  id: number;
  period_from: string;
  period_to: string;
  state: 'pending' | 'approved' | 'rejected';
  state_label: string;
  couriers: number;
  paid_couriers: number;
  amount: string;
  paid_amount: string;
  created_by: Named | null;
  created_at: string | null;
}

export type PayWay = 'card' | 'bank';

export interface CourierPayout {
  courier: Named;
  amount: string;
  deliveries: number;
  failed_trips: number;
  paid_at: string | null;
  paid_by: Named | null;
  paid_way: PayWay | null;
  paid_ref: string | null;
}

export interface PayoutListCard extends PayoutListRow {
  approved_by: Named | null;
  approved_at: string | null;
  rejected_by: Named | null;
  reject_reason: string | null;
  // Pending, and somebody else made it
  can_approve: boolean;
  payouts: CourierPayout[];
}

export interface PayoutListPage {
  // The week before this one, and what nobody has been paid of it and before it
  next: { period_from: string; period_to: string; couriers: number; amount: string; made: boolean };
  data: PayoutListRow[];
  next_cursor: string | null;
}

// --- Zones and tariffs ---------------------------------------------------------------------------------------------------

export interface BusyHours {
  from: string;
  to: string;
}

export interface FleetTariff {
  version: number;
  base_fee: string;
  included_km: string;
  per_km_fee: string;
  max_fee: string;
  busy_factor: string;
  busy_hours: BusyHours[];
  courier_share: string;
  created_at: string | null;
}

export interface FleetZone {
  id: number;
  name: string;
  is_open: boolean;
  // A circle, or a polygon
  center_lat: number | null;
  center_lng: number | null;
  radius_m: number | null;
  geometry: ZonePolygon | null;
  couriers: number;
  // Every version, the one in force first
  tariffs: FleetTariff[];
}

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
type ZonesAnswer = { zones: FleetZone[]; overlaps?: string[] };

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
