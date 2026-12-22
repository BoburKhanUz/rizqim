import { useMutation, useQuery } from '@tanstack/react-query';
import {
  fetchCostingMenu,
  fetchCostingPriceList,
  fetchCostingWhatIf,
  fetchProfitReport,
  type ProfitQuery,
  type WhatIfOverride,
} from '../api/costingReports';
import { useStaffApi } from './context';

export const costingReportKeys = {
  menu: ['owner', 'costing', 'menu'] as const,
  priceList: ['owner', 'costing', 'price-list'] as const,
  profit: (query: ProfitQuery) => ['owner', 'costing', 'profit', query] as const,
};

// `enabled` false: the person has no costs.view, nothing is requested. A refusal is an answer: no retry.
export function useCostingMenu(enabled = true) {
  const api = useStaffApi();
  return useQuery({ enabled, retry: false, refetchOnMount: 'always', queryKey: costingReportKeys.menu, queryFn: () => fetchCostingMenu(api) });
}

export function useCostingPriceList(enabled = true) {
  const api = useStaffApi();
  return useQuery({ enabled, retry: false, refetchOnMount: 'always', queryKey: costingReportKeys.priceList, queryFn: () => fetchCostingPriceList(api) });
}

export function useCostingWhatIf() {
  const api = useStaffApi();
  return useMutation({ mutationFn: (prices: WhatIfOverride[]) => fetchCostingWhatIf(api, prices) });
}

// Pass `null` while the period is not known or not valid: nothing is requested.
export function useProfitReport(query: ProfitQuery | null) {
  const api = useStaffApi();
  return useQuery({
    enabled: query !== null,
    retry: false,
    queryKey: costingReportKeys.profit(query ?? { from: '', to: '', group_by: 'dish', basis: 'recorded' }),
    queryFn: () => fetchProfitReport(api, query as ProfitQuery),
  });
}
