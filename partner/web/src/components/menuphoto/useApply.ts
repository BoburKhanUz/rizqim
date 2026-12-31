'use client';

import { useCallback, useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { fetchOwnerProducts, isStaffApiError, newIdempotencyKey, useStaffApi, type StaffApi } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import type { CheckProps } from '../photo/PhotoFlow';
import { photoKeys } from '../photo/kind';
import { applyImport, MENU_PHOTO, type ApplyBody, type ApplyResult, type ImportItem, type MenuImport } from './api';
import { applyBody, byName, editOf, isAllOnMenu, nameOf, onMenu, placeErrors, withEdit, type Edits, type Existing } from './check';
import { useMenuNow } from './useMenuNow';

export const MAX_DISHES = 300;

// The messages of a dish by its field; `changed`: the price the menu has now
export type ByDish = Record<string, Record<string, string>>;

// The dishes as they were read, without what the menu has of them
const asRead = (items: readonly ImportItem[]) => JSON.stringify(items.map((item) => ({ ...item, existing: null })));

// The prices the menu has now, of the variants that were to be changed
async function pricesNow(api: StaffApi, error: unknown, body: ApplyBody): Promise<Record<number, number>> {
  const told = isStaffApiError(error) ? (error.body as { data?: { prices?: ApplyBody['prices'] } | null }).data?.prices : undefined;
  if (Array.isArray(told) && told.length > 0) return Object.fromEntries(told.map((one) => [one.variant_id, Number(one.price)]));
  const variants = (await fetchOwnerProducts(api)).flatMap((product) => product.variants ?? []);
  return Object.fromEntries(variants.filter((variant) => body.prices.some((one) => one.variant_id === variant.id)).map((variant) => [variant.id, Number(variant.price)]));
}

// Putting the dishes on the menu: once, however often the button is pressed, and with every refusal at the dish it is about.
// `onFound`: dishes that are on the menu by now under the name they were given here.
export function useApply({ current, edits, setEdits, known, onFound, onRefused, onRequest, onDone }: { current: MenuImport; edits: Edits; setEdits: (change: (edits: Edits) => Edits) => void; known: ReadonlySet<number>; onFound: (found: ReadonlyMap<string, Existing>) => void; onRefused: (dishes: ByDish) => void; onRequest: CheckProps<MenuImport, ApplyResult>['onRequest']; onDone: (result: ApplyResult) => void }) {
  const t = useT();
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const menuNow = useMenuNow();
  const [sending, setSending] = useState(false);
  const [problems, setProblems] = useState<string[]>([]);
  const busy = useRef(false);
  // The same dishes sent again are the same request to the server
  const last = useRef<{ body: string; key: string } | null>(null);
  // A request of ours went out and nobody knows what became of it
  const lost = useRef(false);
  // Then `asked` is what the person wants on the menu by now
  const wait = useCallback(
    (asked: ApplyBody) =>
      onRequest('lost', () =>
        menuNow().then(
          (menu) => isAllOnMenu(asked, menu),
          () => false,
        ),
      ),
    [menuNow, onRequest],
  );
  useEffect(() => {
    if (lost.current) wait(applyBody(current.items, edits, known));
  }, [current.items, edits, known, wait]);

  const refuse = (messages: string[], dishes: ByDish = {}) => {
    setProblems(messages);
    onRefused(dishes);
  };

  const ask = () => queryClient.fetchQuery({ queryKey: photoKeys.one(MENU_PHOTO, current.id), queryFn: () => MENU_PHOTO.fetchOne(api, current.id), staleTime: 0 });

  async function failed(error: unknown, body: ApplyBody) {
    const answered = isStaffApiError(error) && error.status < 500;
    lost.current = !answered;
    if (answered) onRequest(null);
    else wait(body);
    if (answered) last.current = null;
    if (isStaffApiError(error) && error.reason === 'price_changed') {
      const now = await pricesNow(api, error, body);
      const changed = current.items.filter((item) => {
        const price = body.prices.find((one) => one.variant_id === item.existing?.variant_id);
        return price !== undefined && now[price.variant_id] !== undefined && now[price.variant_id] !== price.was;
      });
      setEdits((old) => changed.reduce((next, item) => withEdit(next, item, { reprice: false }), { ...old, prices: { ...old.prices, ...now } }));
      refuse(changed.length > 0 ? [] : [describeError(error, t).message], Object.fromEntries(changed.map((item) => [item.key, { changed: String(now[item.existing?.variant_id ?? 0]) }])));
      return;
    }
    const view = describeError(error, t);
    const { byKey, rest } = placeErrors(view.fields, body, current.items);
    // A photo was taken again while this was on its way: its dishes have other names now
    if (Object.values(byKey).some((fields) => 'key' in fields)) return refuse([await ask().then(() => t('ph_list_changed'), (failure: unknown) => describeError(failure, t).message)]);
    refuse(answered ? [view.message, ...rest] : [t(isStaffApiError(error) ? 'mph_answer_broken' : 'mph_answer_lost')], byKey);
    // No answer, or the import is closed or a photo of it is taken again elsewhere: what became of it is the server's to say, and the
    // step follows from it
    if (!answered || error.reason === 'menu_import_closed' || error.reason === 'menu_import_reading') void queryClient.refetchQueries({ queryKey: photoKeys.one(MENU_PHOTO, current.id), exact: true });
  }

  async function apply() {
    if (busy.current) return;
    const nameless = current.items.filter((item) => !item.existing && !editOf(item, edits)?.skip && nameOf(item, editOf(item, edits)).trim() === '');
    const body = applyBody(current.items, edits, known);
    if (nameless.length > 0) return refuse([], Object.fromEntries(nameless.map((item) => [item.key, { name: t('mph_name_needed') }])));
    if (body.items.length > MAX_DISHES) return refuse([t('mph_too_many_dishes', { n: MAX_DISHES })]);
    busy.current = true;
    setSending(true);
    refuse([]);
    const stop = (...messages: string[]) => {
      refuse(messages);
      busy.current = false;
      setSending(false);
    };
    // Before every sending: somebody else may have been quicker, or our own lost request got there. Then the step follows from the
    // import, and nothing is sent.
    try {
      const [now, menu] = await Promise.all([ask(), menuNow()]);
      if (now?.status !== 'ready') return stop();
      if (asRead(now.items) !== asRead(current.items)) return stop(t('ph_list_changed'));
      // What somebody put on the menu by hand meanwhile leaves the list first, and is seen to (Checking says which)
      const dishes = byName(menu);
      const found = new Map<string, Existing>();
      for (const item of now.items) {
        const existing = body.items.some((one) => one.key === item.key) && onMenu(item, editOf(item, edits), dishes);
        if (existing) found.set(item.key, existing);
      }
      if (found.size > 0) {
        onFound(found);
        return stop();
      }
    } catch (error) {
      return stop(describeError(error, t).message);
    }
    const json = JSON.stringify(body);
    if (last.current?.body !== json) last.current = { body: json, key: newIdempotencyKey() };
    onRequest('sending');
    try {
      const result = await applyImport(api, current.id, body, last.current.key);
      if (!result.already) return onDone(result);
      // It was on the menu before we came: by our lost request, or somebody else's work
      if (lost.current) wait(body);
      else onRequest(null);
      await ask().then(
        () => stop(),
        (error: unknown) => stop(describeError(error, t).message),
      );
    } catch (error) {
      await failed(error, body).catch(() => refuse([t('mph_answer_lost')]));
      busy.current = false;
      setSending(false);
    }
  }

  return { apply, sending, problems };
}
