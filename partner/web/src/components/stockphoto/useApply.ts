'use client';

import { useRef, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { isStaffApiError, newIdempotencyKey, useStaffApi } from '@rizqim/staff';
import { useT } from '../I18nProvider';
import { describeError } from '../menu/serverError';
import { photoKeys, type PhotoKind } from '../photo/kind';
import { priceJumps, type ApplyBody, type ApplyResult, type StockImport } from './api';
import { applyBody, MAX_LINES, placeErrors, withJumps, type Edits, type Tally } from './check';
import { applyImport } from './kind';

// The messages of a line by its field
export type ByLine = Record<string, Record<string, string>>;

interface ApplyOptions {
  kind: PhotoKind<StockImport>;
  current: StockImport;
  tally: Tally;
  setEdits: (change: (edits: Edits) => Edits) => void;
  // A refusal came: the lines it is about, the first of which is shown
  onRefused: (lines: ByLine, first: string | null) => void;
  // Whether a request of ours may have applied the import
  onSending: (sent: boolean) => void;
  onDone: (result: ApplyResult) => void;
}

// Taking the lines into stock: once, however often the button is pressed, and with every refusal at the line it is about.
export function useApply({ kind, current, tally, setEdits, onRefused, onSending, onDone }: ApplyOptions) {
  const t = useT();
  const api = useStaffApi();
  const queryClient = useQueryClient();
  const [sending, setSending] = useState(false);
  const [problems, setProblems] = useState<string[]>([]);
  const busy = useRef(false);
  // The same lines sent again are the same request to the server; `lost`: an earlier one got no answer
  const last = useRef<{ body: string; key: string } | null>(null);
  const lost = useRef(false);
  const key = photoKeys.one(kind, current.id);

  function refuse(messages: string[], lines: ByLine = {}, first: string | null = Object.keys(lines)[0] ?? null) {
    setProblems(messages);
    onRefused(lines, first);
  }

  function failed(error: unknown, body: ApplyBody) {
    const jumps = priceJumps(error, body);
    const answered = isStaffApiError(error) && error.status < 500;
    if (!answered) {
      lost.current = true;
      refuse([t('sph_answer_lost')]);
    } else {
      last.current = null;
      if (jumps && jumps.length > 0) {
        setEdits((old) => withJumps(old, tally.rows, jumps));
        return refuse([t('sph_jump')], {}, jumps[0]?.key ?? null);
      }
      const view = describeError(error, t);
      const { byKey, rest } = placeErrors(view.fields, body);
      refuse([view.message, ...rest], byKey);
    }
    // No answer, or somebody else closed the import or takes a photo of it again: what became of it is the server's to say, and the
    // step follows from it
    if (!answered || error.status === 409 || error.status === 404) void queryClient.refetchQueries({ queryKey: key, exact: true });
  }

  async function send(body: ApplyBody) {
    if (!lost.current) {
      // Somebody else may have been quicker, on another phone: then the step says so and nothing is sent
      const now = await kind.fetchOne(api, current.id);
      queryClient.setQueryData(key, now);
      if (now?.status !== 'ready') return;
    }
    const json = JSON.stringify(body);
    if (last.current?.body !== json) last.current = { body: json, key: newIdempotencyKey() };
    onSending(true);
    const result = await applyImport(api, current.id, body, last.current.key);
    if (!result.already || lost.current) return onDone(result);
    // Not by us: the receipt that is written is somebody else's
    onSending(false);
    await queryClient.refetchQueries({ queryKey: key, exact: true });
  }

  async function apply() {
    if (busy.current) return;
    if (tally.rows.length > MAX_LINES) return refuse([t('sph_too_many_lines', { n: MAX_LINES })]);
    const body = applyBody(current, tally);
    busy.current = true;
    setSending(true);
    setProblems([]);
    onRefused({}, null);
    try {
      await send(body);
    } catch (error) {
      failed(error, body);
    }
    busy.current = false;
    setSending(false);
  }

  return { apply, sending, problems };
}
