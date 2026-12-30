import { useCourierApp, useLiveCouriers } from './dispatch';
import { useCouriers } from './orders';

// Delivery stage 1: which of the two ways out of a ready order without a courier a screen draws as the main one: giving it to a
// courier while one is at work, else "Yo'lga chiqdi" (whoever presses it carries the order). Both stay possible either way.

const REREAD_MS = 60_000;

// GET /couriers names managers and the owner too; the role stands only after the name, as the server words it. Should the
// words change, no more than the look of the two buttons does.
const isCourier = ({ name }: { name: string }): boolean => name.endsWith('(Kuryer)');

// Whether a courier could take an order now: on shift in a store with the courier app, on the list in one without it (nobody
// there says when they work). False while it is not known, and for a person who assigns nobody. `permissions` null: not known on
// this screen. `enabled`: there is an order to ask it for (`can_send_out`), so other stores ask nothing.
export function useCourierOnShift(permissions: readonly string[] | null, { enabled }: { enabled: boolean }): boolean {
  const asks = enabled && (permissions === null || permissions.includes('orders.assign_courier'));
  const app = useCourierApp(permissions, { enabled: asks }).on;
  const live = useLiveCouriers({ enabled: asks && app === true, refetchInterval: REREAD_MS });
  const listed = useCouriers(undefined, { enabled: asks && app === false, staleTime: REREAD_MS });
  if (!asks || app === undefined) return false;
  return app ? (live.data ?? []).some((one) => one.on_shift) : (listed.data ?? []).some(isCourier);
}
