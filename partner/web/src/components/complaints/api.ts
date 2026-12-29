import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { unwrap, useStaffApi, type StaffApi } from '@rizqim/staff';

// The store's complaints (docs/API.md "Shikoyatlar qutisi"): the endpoints the Mini App's staff screen uses, with the same
// permissions: orders.view reads, orders.manage answers. Called through the generated client's untyped door and read into the
// types below, so this area does not wait for the spec to be regenerated.

export type ComplaintStatus = 'pending' | 'owner_replied' | 'in_review' | 'closed';

export interface StoreComplaint {
  id: number;
  type: string;
  description: string;
  status: ComplaintStatus;
  reply: string | null;
  // How RIZQIM closed it
  resolution_comment: string | null;
  created_at: string;
  order?: { uuid: string; short_code: string } | null;
  user?: { name: string | null } | null;
}

interface Result {
  data?: unknown;
  error?: unknown;
  response: Response;
}
interface Door {
  GET(path: string, init?: { params?: { query?: Record<string, string> } }): Promise<Result>;
  POST(path: string, init?: { params?: { path?: Record<string, number> }; body?: unknown }): Promise<Result>;
}
const door = (api: StaffApi): Door => api.client as unknown as Door;

async function list(api: StaffApi, query: Record<string, string>): Promise<StoreComplaint[]> {
  const body = unwrap(await door(api).GET('/v1/complaints', { params: { query } })) as { data?: StoreComplaint[] } | undefined;
  return body?.data ?? [];
}

// Under ['owner', ...] like the other owner screens', so a sign-out clears them
const KEY = ['owner', 'complaints'] as const;
export const COMPLAINTS_POLL_MS = 60_000;

export function useComplaints() {
  const api = useStaffApi();
  return useQuery({ queryKey: [...KEY, 'all'], queryFn: () => list(api, {}), refetchInterval: COMPLAINTS_POLL_MS });
}

// The number at "Shikoyatlar": the ones that wait for the store's answer. Nothing while it cannot be read
export function useWaitingComplaints(enabled: boolean): number {
  const api = useStaffApi();
  const query = useQuery({ queryKey: [...KEY, 'waiting'], queryFn: () => list(api, { status: 'pending' }), enabled, refetchInterval: COMPLAINTS_POLL_MS, retry: false });
  // An older server does not know `status` and answers with all of them
  return (query.data ?? []).filter((complaint) => complaint.status === 'pending').length;
}

export function useAnswerComplaint(id: number) {
  const api = useStaffApi();
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: async (reply: string) => unwrap(await door(api).POST('/v1/complaints/{id}/reply', { params: { path: { id } }, body: { reply } })),
    // Refused too: the complaint moved on (409 complaint_not_open), the list then shows it as it is now
    onSettled: () => void queryClient.invalidateQueries({ queryKey: KEY }),
  });
}
