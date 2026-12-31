import { useQuery } from '@tanstack/react-query';
import api from '../../services/api';
import type { ApiResponse, Complaint } from '../../types';

export const COMPLAINTS_KEY = ['complaints'];

/** GET /complaints: the customer's own, or the ones about the store of an owner or a manager. */
export const useComplaints = () =>
  useQuery({
    queryKey: COMPLAINTS_KEY,
    queryFn: async () => {
      const res = await api.get<ApiResponse<Complaint[]>>('/complaints');
      return res.data?.data || [];
    },
  });
