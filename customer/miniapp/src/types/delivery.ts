import type { Decimal } from './api';

// GET /delivery/quote (App\Domain\Delivery\DeliveryQuote::toArray, docs/ZONES.md). Money is a two-decimal string.
export interface DeliveryQuote {
  // null when the store prices by the kilometre: there is no zone, and no time either
  zone: {
    id: number;
    name: string;
    delivery_price: Decimal; // the zone's own price; `delivery_price` below is what the customer pays
    min_order_amount: Decimal;
    free_delivery_from: Decimal | null;
    eta_minutes: number | null;
  } | null;
  // Only of a price by the kilometre (docs/ZONES.md "Km bo'yicha narx"): the road it was counted for, about
  pricing?: 'distance';
  distance_km?: number;
  branch: { id: number; name: string; distance_km: number };
  delivery_price: Decimal; // "0.00" when the free-delivery rule applies
  min_order_amount: Decimal;
  free_delivery_applies: boolean;
  meets_min_order: boolean | null; // null when no subtotal was sent
  eta: { minutes: number } | null;
}

// `data.reason` of a refused quote (422) or a refused order: a stable code the app branches on.
export type DeliveryRefusalReason =
  | 'outside_zone'
  | 'zones_not_configured'
  | 'branch_closed'
  | 'branch_outside_zone'
  | 'below_minimum_order';
