'use client';

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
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

const KEYS = {
  all: ['admin-agents'] as const,
  list: ['admin-agents', 'list'] as const,
  queue: (queue: PlaceQueue) => ['admin-agents', 'queue', queue] as const,
  place: (uuid: string) => ['admin-agents', 'place', uuid] as const,
  // Apart from `all`: a change does not fetch the pictures again
  photo: (uuid: string, kind: PhotoKind) => ['admin-agent-photo', uuid, kind] as const,
};

export const useAgents = (enabled = true) => useQuery({ queryKey: KEYS.list, queryFn: ({ signal }) => get<AgentList>('/agents', { signal }), enabled, refetchInterval: 60_000 });

export const usePlaceQueue = (queue: PlaceQueue) =>
  useQuery({ queryKey: KEYS.queue(queue), queryFn: ({ signal }) => get<PlaceQueuePage>('/agent-places', { signal, query: { queue } }), refetchInterval: 60_000 });

export const usePlace = (uuid: string) => useQuery({ queryKey: KEYS.place(uuid), queryFn: ({ signal }) => get<PlaceReview>(`/agent-places/${encodeURIComponent(uuid)}`, { signal }) });

export const usePlacePhoto = (uuid: string, kind: PhotoKind) =>
  useQuery({ queryKey: KEYS.photo(uuid, kind), queryFn: () => download(`/agent-places/${encodeURIComponent(uuid)}/photo/${kind}`, undefined, kind), staleTime: Infinity, gcTime: 0 });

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
function useAgentChange<Input, Answer>(path: (input: Input) => string, body: (input: Input) => unknown, key?: (input: Input) => string) {
  const client = useQueryClient();
  return useMutation({
    mutationFn: async (input: Input) => {
      const headers = key ? { 'Idempotency-Key': key(input) } : undefined;
      const answer = await call('POST', path(input), { body: body(input), headers });
      return { data: answer.data as Answer, message: answer.message };
    },
    onSettled: () => client.invalidateQueries({ queryKey: KEYS.all }),
  });
}

export const useInviteAgent = () => useAgentChange<AgentInput, AgentInvited>(() => '/agents', (input) => input);
export const useInviteAgain = () => useAgentChange<{ id: number }, AgentInvited>(({ id }) => `/agents/${id}/invite`, () => ({}));
export const useBlockAgent = () => useAgentChange<{ id: number; reason: string }, Agent>(({ id }) => `/agents/${id}/block`, ({ reason }) => ({ reason }));
export const useUnblockAgent = () => useAgentChange<{ id: number; reason: string }, AgentInvited>(({ id }) => `/agents/${id}/unblock`, ({ reason }) => ({ reason }));

// `place`: that one alone; without it every place that is not open yet
export const useMovePlaces = () =>
  useAgentChange<{ id: number; to: number; place?: string; key: string }, { moved: number }>(
    ({ id }) => `/agents/${id}/move-places`,
    ({ to, place }) => ({ to_agent_id: to, ...(place ? { place_uuids: [place] } : { all: true }) }),
    ({ key }) => key,
  );

export const useApprovePlace = (uuid: string) =>
  useAgentChange<{ input: ApproveInput; key: string }, Data<'admin.agents.place_approved'>>(() => `/agent-places/${uuid}/approve`, ({ input }) => input, ({ key }) => key);

export const useReturnPlace = (uuid: string) => useAgentChange<{ reason: string }, Data<'admin.agents.place_returned'>>(() => `/agent-places/${uuid}/return`, (input) => input);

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
