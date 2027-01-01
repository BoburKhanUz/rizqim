'use client';

import { useEffect, useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { isStaffApiError, newIdempotencyKey, stockIngredientsQuery, unwrap, useStaffApi } from '@rizqim/staff';
import { useI18n } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { photoKeys, type PhotoKind } from '../photo/kind';
import type { CheckProps } from '../photo/PhotoFlow';
import { OTHER_QUANTITY, priceJumps, samePaper, type ApplyBody, type ApplyResult, type SameAs, type StockImport } from './api';
import { applyBody, isKept, placeErrors, withJumps, withTargets, type Edits, type Tally } from './check';
import { applyImport } from './kind';
import { sameAsText } from './words';

// The messages of a line by its field
export type ByLine = Record<string, Record<string, string>>;

// The lines as they were read, without what the store room knows of them
const asRead = ({ lines }: StockImport) => JSON.stringify(lines.map(({ key, printed, quantity, unit, amount, ask }) => [key, printed, quantity, unit, amount, ask]));

interface ApplyOptions {
  kind: PhotoKind<StockImport>;
  current: StockImport;
  tally: Tally;
  timezone: string;
  setEdits: (change: (edits: Edits) => Edits) => void;
  // A refusal came: the lines it is about, the first of which is shown
  onRefused: (lines: ByLine, first: string | null) => void;
  onRequest: CheckProps<StockImport, ApplyResult>['onRequest'];
  onDone: (result: ApplyResult) => void;
}

// Taking the lines into stock: once, however often the button is pressed, and with every refusal at the line it is about.
export function useApply({ kind, current, tally, timezone, setEdits, onRefused, onRequest, onDone }: ApplyOptions) {
  const words = useI18n();
  const { t } = words;
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const [sending, setSending] = useState(false);
  const [problems, setProblems] = useState<string[]>([]);
  const busy = useRef(false);
  // The same lines sent again are the same request to the server; `lost`: an earlier one got no answer
  const last = useRef<{ body: string; key: string } | null>(null);
  const lost = useRef(false);
  // Somebody booked this very paper meanwhile, and the person was told
  const told = useRef<SameAs | null>(null);
  const latest = useRef(tally);
  useEffect(() => {
    latest.current = tally;
  }, [tally]);
  // The list became another one while it was looked at: said, whoever asked for it
  const [seen, setSeen] = useState(() => asRead(current));
  if (seen !== asRead(current)) {
    setSeen(asRead(current));
    setProblems([t('ph_list_changed')]);
  }
  const key = photoKeys.one(kind, current.id);

  function refuse(messages: string[], lines: ByLine = {}, first: string | null = Object.keys(lines)[0] ?? null) {
    setProblems(messages);
    onRefused(lines, first);
  }

  // No answer came, and the import is applied: by our request only if the receipt has what stood in the list
  async function isOurs({ result }: StockImport): Promise<boolean> {
    if (!result) return false;
    const receipt = unwrap(await api.client.GET('/v1/owner/stock/receipts/{uuid}', { params: { path: { uuid: result.receipt_uuid } } })).data;
    return isKept(latest.current.rows, receipt.lines);
  }

  async function failed(error: unknown, body: ApplyBody) {
    const jumps = priceJumps(error, body);
    const answered = isStaffApiError(error) && error.status < 500;
    lost.current = !answered;
    onRequest(answered ? null : 'lost', isOurs);
    if (!answered) {
      refuse([t(isStaffApiError(error) ? 'sph_answer_broken' : 'sph_answer_lost')]);
    } else {
      last.current = null;
      if (jumps && jumps.length > 0) {
        setEdits((old) => withJumps(old, tally.rows, jumps));
        return refuse([t('sph_jump')], {}, jumps[0]?.key ?? null);
      }
      const same = samePaper(error);
      if (same) {
        told.current = same;
        return refuse([`${sameAsText(same, timezone, words)} ${t('sph_same_again')}`]);
      }
      const view = describeError(error, t);
      const { byKey, rest } = placeErrors(view.fields, body);
      // A photo was taken again while this was on its way: its lines have other names now
      if (Object.values(byKey).some((fields) => 'key' in fields)) return refuse([await ask().then(() => t('ph_list_changed'), (failure: unknown) => describeError(failure, t).message)]);
      // What the store room knows of it changed since the list came: the row shows the new number, and is looked at again
      const [other] = Object.keys(byKey).filter((line) => byKey[line]?.quantity === OTHER_QUANTITY);
      if (other !== undefined) {
        const name = tally.rows.find((row) => row.line.key === other)?.target.name ?? '';
        await readIngredients();
        return refuse([await ask().then(() => t('sph_other_quantity', { name }), (failure: unknown) => describeError(failure, t).message)], {}, other);
      }
      // The message is the sentence of the first field: said once
      refuse([view.message, ...rest.filter((one) => !view.message.startsWith(one))], byKey);
    }
    // No answer, or somebody else closed the import or takes a photo of it again: what became
    // of it is the server's to say, and the list or the step follows from it
    if (!answered || error.status === 409 || error.status === 404) void queryClient.refetchQueries({ queryKey: key, exact: true });
  }

  const ask = () => queryClient.fetchQuery({ queryKey: key, queryFn: () => kind.fetchOne(api, current.id), staleTime: 0 });

  // Without them the old ones stay, until a line is opened
  async function readIngredients() {
    const query = stockIngredientsQuery(api, current.branch_id);
    await queryClient.invalidateQueries({ queryKey: query.queryKey, refetchType: 'none' });
    const now = await queryClient.fetchQuery(query).catch(() => []);
    setEdits((old) => withTargets(old, now));
  }

  async function send(body: ApplyBody) {
    // Somebody else may have been quicker, on another phone, or our own request before this one arrived after all: then the step says
    // so and nothing is sent
    let now: StockImport | null;
    try {
      now = await ask();
    } catch (error) {
      return refuse([describeError(error, t).message]);
    }
    if (now?.status !== 'ready') return;
    if (asRead(now) !== asRead(current)) return refuse([t('ph_list_changed')]);
    const json = JSON.stringify(body);
    if (last.current?.body !== json) last.current = { body: json, key: newIdempotencyKey() };
    onRequest('sending');
    let result: Awaited<ReturnType<typeof applyImport>>;
    try {
      result = await applyImport(api, current.id, body, last.current.key);
    } catch (error) {
      return failed(error, body);
    }
    if (!result.already) return onDone(result);
    // Written before this request came: by somebody else, or by one of ours that got no answer
    onRequest(lost.current ? 'lost' : null, isOurs);
    await ask().catch((error: unknown) => refuse([describeError(error, t).message]));
  }

  async function apply() {
    if (busy.current) return;
    if (tally.rows.length > current.lines_max) return refuse([t('sph_too_many_lines', { n: current.lines_max })]);
    const body = applyBody(current, tally, told.current);
    busy.current = true;
    setSending(true);
    setProblems([]);
    onRefused({}, null);
    await send(body);
    busy.current = false;
    setSending(false);
  }

  return { apply, sending, problems };
}
