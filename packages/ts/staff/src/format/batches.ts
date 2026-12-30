import type { Batch, LastYield } from '../api/menu';
import { roundQuantity } from './quantity';

// The pots ("qozon") as a screen lists them: the open pots of one dish (or variant) stand together under their sum,
// oldest first, as the backend sends them; a closed pot stands alone.
export interface BatchGroup {
  key: string;
  pots: [Batch, ...Batch[]];
  left: number;
  produced: number;
}

export function groupBatches(batches: readonly Batch[]): BatchGroup[] {
  const groups = new Map<string, BatchGroup>();
  for (const batch of batches) {
    const key = batch.is_open ? `${batch.product_id}/${batch.product_variant_id ?? 0}` : `closed-${batch.id}`;
    const left = Number(batch.quantity_left ?? 0);
    const produced = Number(batch.quantity_produced ?? 0);
    const group = groups.get(key);
    if (!group) {
      groups.set(key, { key, pots: [batch], left, produced });
      continue;
    }
    group.pots.push(batch);
    group.left = roundQuantity(group.left + left);
    group.produced = roundQuantity(group.produced + produced);
  }
  return [...groups.values()];
}

// Another open pot gives the same dish: after this one ends the dish stays on sale. A pot without a variant serves them all.
export function hasOtherPot(batches: readonly Batch[], pot: Batch): boolean {
  return batches.some(
    (other) =>
      other.is_open &&
      other.id !== pot.id &&
      other.product_id === pot.product_id &&
      ((other.product_variant_id ?? null) === null || other.product_variant_id === pot.product_variant_id),
  );
}

// What the last pot of a dish (or of its picked variant) really gave, null when there was none. A dish with one variant is
// one dish whether its pot was opened with the variant or without it.
export function lastYieldOf(yields: readonly LastYield[], productId: number, variantId: number | null, onlyVariantId: number | null = null): LastYield | null {
  const same = (id: number | null) => id === variantId || (onlyVariantId !== null && (id === null || id === onlyVariantId) && (variantId === null || variantId === onlyVariantId));
  const found = yields.filter((item) => item.product_id === productId && same(item.product_variant_id ?? null));
  return found.reduce<LastYield | null>((latest, item) => (latest === null || Date.parse(item.started_at ?? '') > Date.parse(latest.started_at ?? '') ? item : latest), null);
}
