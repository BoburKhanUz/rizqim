'use client';

import { useInfiniteQuery, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ApiError, call, download, get } from './client';
import { idempotencyKey } from './orders';
import { STORE_KEYS } from './stores';
import type { Data } from './types';

// Agentlar (docs/AGENTS.md): RIZQIM's field agents and the places they bring. The answers are the generated client's. Phones are
// masked without pii.view. All of it answers 404 while agents are switched off (AdminMe.agents).

// `totals.waiting`: places to check; `totals.unassigned`: places not open yet whose agent is blocked. `areas`: where an agent can work
export type AgentList = Data<'admin.agents'>;
export type Agent = AgentList['agents'][number];
// The one-time link is in this answer alone
// `store_staff`: the phone has an account at a restaurant (of the generated client when it is made again)
export type AgentInvited = Data<'admin.agents.invited', 201> & { store_staff: boolean };

export type PlaceQueue = 'check' | 'unassigned';
export type PlaceQueuePage = Data<'admin.agents.places'>;
export type PlaceRow = PlaceQueuePage['places'][number];
// `facts.*.ok` false: something to look at, never a refusal
export type PlaceReview = Data<'admin.agents.place'> & {
  // In the server's answer already; of the generated client when it is made again
  // `applicant`: who wrote on the site, when it is not who agreed; `asked_name`: the place's name then, when it is another now
  facts: { staff: { is_agent: boolean }; consent: { applicant: { name: string; phone: string } | null; asked_name: string | null; is_agent: boolean } };
};
export type ApplicationAgent = Data<'admin.agents.application_given'>;
export type PhotoKind = 'outside' | 'stand';

// --- To'lov ------------------------------------------------------------------------------------------------------------

// `next`: the period a list can be made of, or the one that runs; `why_not`: why no list can be made of it now. A sum after tax is
// null while the tax is not set
export type AgentPayPage = Data<'admin.agents.payouts'>;
export type PayListRow = AgentPayPage['lists'][number];
export type PayTotals = PayListRow['totals'];
// Of one agent and one contract: an agent with two contracts has two
export type Payout = NonNullable<AgentPayPage['next']>['payouts'][number];
export type PayList = Data<'admin.agents.payouts.list'>;
export type ListPayout = PayList['payouts'][number];
export type PayEntry = ListPayout['entries'][number];
export type PayWay = NonNullable<Payout['paid']>['way'];
// `pay`: what the agent sees
export type AgentMonth = Data<'admin.agents.month'>;
// `locked`: something was paid by it, its kind and number stay; `earned_from`: it cannot begin later than that
export type AgentContract = AgentMonth['contracts'][number];
export type AgentDispute = Data<'admin.agents.disputes'>['disputes'][number];

const KEYS = {
  all: ['admin-agents'] as const,
  list: ['admin-agents', 'list'] as const,
  queue: (queue: PlaceQueue) => ['admin-agents', 'queue', queue] as const,
  place: (uuid: string) => ['admin-agents', 'place', uuid] as const,
  pay: ['admin-agents', 'pay'] as const,
  payList: (id: number) => ['admin-agents', 'pay-list', id] as const,
  month: (id: number) => ['admin-agents', 'month', id] as const,
  disputes: ['admin-agents', 'disputes'] as const,
  // Apart from `all`: a change does not fetch the pictures again
  photo: (uuid: string, kind: PhotoKind) => ['admin-agent-photo', uuid, kind] as const,
};

export const useAgents = (enabled = true) => useQuery({ queryKey: KEYS.list, queryFn: ({ signal }) => get<AgentList>('/agents', { signal }), enabled, refetchInterval: 60_000 });

export const usePlaceQueue = (queue: PlaceQueue) =>
  useQuery({ queryKey: KEYS.queue(queue), queryFn: ({ signal }) => get<PlaceQueuePage>('/agent-places', { signal, query: { queue } }), refetchInterval: 60_000 });

export const usePlace = (uuid: string) => useQuery({ queryKey: KEYS.place(uuid), queryFn: ({ signal }) => get<PlaceReview>(`/agent-places/${encodeURIComponent(uuid)}`, { signal }) });

export const usePlacePhoto = (uuid: string, kind: PhotoKind) =>
  useQuery({ queryKey: KEYS.photo(uuid, kind), queryFn: () => download(`/agent-places/${encodeURIComponent(uuid)}/photo/${kind}`, undefined, kind), staleTime: Infinity, gcTime: 0 });

export const useAgentPay = () =>
  useInfiniteQuery({
    queryKey: KEYS.pay,
    queryFn: ({ pageParam, signal }) => get<AgentPayPage>('/agent-pay', { signal, query: { cursor: pageParam } }),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.next_cursor,
  });

export const usePayList = (id: number) => useQuery({ queryKey: KEYS.payList(id), queryFn: ({ signal }) => get<PayList>(`/agent-pay/lists/${id}`, { signal }) });

export const useAgentMonth = (id: number, month = '') =>
  useQuery({ queryKey: [...KEYS.month(id), month], queryFn: ({ signal }) => get<AgentMonth>(`/agents/${id}/pay`, { signal, query: { month } }) });

// The open ones first
export const useAgentDisputes = (enabled: boolean) =>
  useInfiniteQuery({
    queryKey: KEYS.disputes,
    queryFn: ({ pageParam, signal }) => get<Data<'admin.agents.disputes'>>('/agent-disputes', { signal, query: { cursor: pageParam } }),
    initialPageParam: null as string | null,
    getNextPageParam: (page) => page.next_cursor,
    enabled,
    refetchInterval: 60_000,
  });

export interface AgentInput {
  name: string;
  phone: string;
  region_id: number;
  // Null: the whole region
  district_id: number | null;
}

export interface ApproveInput {
  // Of the place the office has looked at
  version: number;
  called: true;
  tin: string;
  legal_name: string;
  owner_is_employee?: true;
}

// A change of the section: what the server said for it, and everything read again, also after a refusal (somebody else may have been first)
function useAgentChange<Input, Answer>(path: (input: Input) => string, body: (input: Input) => unknown, key?: (input: Input) => string, method: (input: Input) => 'POST' | 'PUT' = () => 'POST') {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (input: Input) => {
      const headers = key ? { 'Idempotency-Key': key(input) } : undefined;
      const answer = await call(method(input), path(input), { body: body(input), headers });
      return { data: answer.data as Answer, message: answer.message };
    },
    onSettled: () => client.invalidateQueries({ queryKey: KEYS.all }),
  });
}

export const useInviteAgent = () => useAgentChange<AgentInput, AgentInvited>(() => '/agents', (input) => input);
export const useInviteAgain = () => useAgentChange<{ id: number }, AgentInvited>(({ id }) => `/agents/${id}/invite`, () => ({}));
export const useBlockAgent = () => useAgentChange<{ id: number; reason: string }, Agent>(({ id }) => `/agents/${id}/block`, ({ reason }) => ({ reason }));
export const useUnblockAgent = () => useAgentChange<{ id: number; reason: string }, AgentInvited>(({ id }) => `/agents/${id}/unblock`, ({ reason }) => ({ reason }));

// `place`: that one alone; without it every place, the open ones too
export const useMovePlaces = () =>
  useAgentChange<{ id: number; to: number; place?: string; key: string }, { moved: number }>(
    ({ id }) => `/agents/${id}/move-places`,
    ({ to, place }) => ({ to_agent_id: to, ...(place ? { place_uuids: [place] } : { all: true }) }),
    ({ key }) => key,
  );

export const useApprovePlace = (uuid: string) =>
  useAgentChange<{ input: ApproveInput; key: string }, Data<'admin.agents.place_approved'>>(() => `/agent-places/${uuid}/approve`, ({ input }) => input, ({ key }) => key);

export const useReturnPlace = (uuid: string) => useAgentChange<{ reason: string }, Data<'admin.agents.place_returned'>>(() => `/agent-places/${uuid}/return`, (input) => input);

export const useMakePayList = () => useAgentChange<{ key: string }, PayList>(() => '/agent-pay/lists', () => undefined, ({ key }) => key);
export const useApprovePayList = (id: number) => useAgentChange<{ key: string }, PayList>(() => `/agent-pay/lists/${id}/approve`, () => undefined, ({ key }) => key);
export const useRejectPayList = (id: number) => useAgentChange<{ reason: string; key: string }, PayList>(() => `/agent-pay/lists/${id}/reject`, ({ reason }) => ({ reason }), ({ key }) => key);
export const useMarkPaid = (id: number) =>
  useAgentChange<{ payout_id: number; way: PayWay; ref: string; key: string }, PayList>(() => `/agent-pay/lists/${id}/paid`, ({ payout_id, way, ref }) => ({ payout_id, way, ref }), ({ key }) => key);

export interface CorrectionInput {
  // Below zero: taken off
  amount: string;
  reason: string;
  place_uuid: string | null;
  dispute_uuid: string | null;
}
export const useCorrectPay = (agentId: number) => useAgentChange<{ input: CorrectionInput; key: string }, { entry: PayEntry }>(() => `/agents/${agentId}/pay/corrections`, ({ input }) => input, ({ key }) => key);

export interface ContractInput {
  kind: AgentContract['kind'];
  number: string;
  starts_on: string;
  ends_on: string | null;
  cancel?: true;
}
// Without `id` a new one
export const useSaveContract = (agentId: number) =>
  useAgentChange<{ id?: number; input: ContractInput }, { contracts: AgentContract[] }>(({ id }) => `/agents/${agentId}/contracts${id ? `/${id}` : ''}`, ({ input }) => input, undefined, ({ id }) => (id ? 'PUT' : 'POST'));

export const useAnswerDispute = (uuid: string) => useAgentChange<{ answer: string }, AgentDispute>(() => `/agent-disputes/${uuid}/answer`, (input) => input);

// An application from the site to an agent: its card is read again
export function useGiveApplication(uuid: string) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: (agentId: number) => call('POST', `/store-applications/${encodeURIComponent(uuid)}/agent`, { body: { agent_id: agentId } }),
    onSettled: () => Promise.all([client.invalidateQueries({ queryKey: STORE_KEYS.application(uuid) }), client.invalidateQueries({ queryKey: KEYS.all })]),
  });
}

// The key of one decision: kept while the server's answer is unknown, so a repeated press is the same request; a refusal is an answer
export const keyAfter = (key: string, error: unknown): string => (error instanceof ApiError && error.status >= 400 && error.status < 500 ? idempotencyKey() : key);
