import { useQuery } from '@tanstack/react-query';
import { fetchUnpaidWork } from '../api/unpaidWork';
import { useStaffApi } from './context';

// Asked each time the removal is: a sum of an hour ago is not what is owed now. An older server or a lost connection holds no
// removal back, so it is tried once.
export function useUnpaidWork(employeeId: number) {
  const api = useStaffApi();
  return useQuery({ queryKey: ['owner', 'staff', employeeId, 'unpaid'], queryFn: () => fetchUnpaidWork(api, employeeId), staleTime: 0, gcTime: 0, retry: false });
}
