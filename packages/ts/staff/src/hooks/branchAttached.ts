import { useQuery } from '@tanstack/react-query';
import { fetchBranchAttached } from '../api/branchAttached';
import { useStaffApi } from './context';

// Asked each time: an order of a minute ago counts. An older server or a lost connection holds nothing back, so it is tried once.
export function useBranchAttached(id: number) {
  const api = useStaffApi();
  return useQuery({ queryKey: ['owner', 'branch', id, 'attached'], queryFn: () => fetchBranchAttached(api, id), staleTime: 0, gcTime: 0, retry: false });
}
