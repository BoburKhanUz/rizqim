'use client';

import { useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { fetchOwnerProducts, isStaffApiError, newIdempotencyKey, useStaffApi, type StaffApi } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { photoKeys } from '../photo/kind';
import { applyImport, MENU_PHOTO, type ApplyBody, type ApplyResult, type MenuImport } from './api';
import { applyBody, editOf, nameOf, placeErrors, withEdit, type Edits } from './check';

export const MAX_DISHES = 300;

// The messages of a dish by its field; `changed`: the price the menu has now
export type ByDish = Record<string, Record<string, string>>;

// The prices the menu has now, of the variants that were to be changed
async function pricesNow(api: StaffApi, error: unknown, body: ApplyBody): Promise<Record<number, number>> {
  const told = isStaffApiError(error) ? (error.body as { data?: { prices?: ApplyBody['prices'] } | null }).data?.prices : undefined;
  if (Array.isArray(told) && told.length > 0) return Object.fromEntries(told.map((one) => [one.variant_id, Number(one.price)]));
  const variants = (await fetchOwnerProducts(api)).flatMap((product) => product.variants ?? []);
  return Object.fromEntries(variants.filter((variant) => body.prices.some((one) => one.variant_id === variant.id)).map((variant) => [variant.id, Number(variant.price)]));
}

// Putting the dishes on the menu: once, however often the button is pressed, and with every refusal at the dish it is about.
export function useApply({ current, edits, setEdits, known, onRefused, onSending, onDone }: { current: MenuImport; edits: Edits; setEdits: (change: (edits: Edits) => Edits) => void; known: ReadonlySet<number>; onRefused: (dishes: ByDish) => void; onSending: (sent: boolean) => void; onDone: (result: ApplyResult) => void }) {
  const t = useT();
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const [sending, setSending] = useState(false);
  const [problems, setProblems] = useState<string[]>([]);
  const busy = useRef(false);
  // The same dishes sent again are the same request to the server
  const last = useRef<{ body: string; key: string } | null>(null);

  const refuse = (messages: string[], dishes: ByDish = {}) => {
    setProblems(messages);
    onRefused(dishes);
  };

  async function failed(error: unknown, body: ApplyBody) {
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
    const answered = isStaffApiError(error) && error.status < 500;
    if (answered) last.current = null;
    refuse(answered ? [view.message, ...rest] : [t('mph_answer_lost')], byKey);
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
    const json = JSON.stringify(body);
    if (last.current?.body !== json) last.current = { body: json, key: newIdempotencyKey() };
    onSending(true);
    try {
      onDone(await applyImport(api, current.id, body, last.current.key));
    } catch (error) {
      await failed(error, body).catch(() => refuse([t('mph_answer_lost')]));
      busy.current = false;
      setSending(false);
    }
  }

  return { apply, sending, problems };
}
