import { staffKeys, useCashKept } from '@rizqim/staff';
import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { renderHook, waitFor } from '@testing-library/react';
import type { ReactNode } from 'react';
import { expect, it } from 'vitest';
import { answerDispatch, makeFakeDispatch } from '../test/fakeDispatch';
import { reply, stubStaffApi } from '../test/staffFetch';
import { useDeliveryOfOrder } from './useDeliveryOfOrder';

// Phase 7 (K2): an order that is opened also teaches whether the couriers' cash is kept, with the one question asked anyway
it.each([
  ["somebody in charge of the couriers' cash", ['orders.assign_courier', 'orders.cancel', 'staff.manage', 'courier_cash.manage'], '/dispatch/couriers/live', true],
  ['somebody else, by the route they had', ['orders.assign_courier', 'orders.cancel', 'staff.manage'], '/dispatch/settings', undefined],
] as const)('asks one question for %s', async (_, permissions, route, kept) => {
  const dispatch = makeFakeDispatch();
  Object.assign(dispatch, { on: true, cash: true });
  dispatch.addCourier(41, 'Sardor Aliyev');
  const { calls } = stubStaffApi((call) => answerDispatch(dispatch, call, [...permissions]) ?? reply(404));
  const client = new QueryClient({ defaultOptions: { queries: { retry: false, staleTime: Infinity } } });
  client.setQueryData(staffKeys.permissions, { role: 'manager', store_id: 1, branch_id: 1, permissions: [...permissions] });
  const wrapper = ({ children }: { children: ReactNode }) => <QueryClientProvider client={client}>{children}</QueryClientProvider>;
  const { result } = renderHook(() => ({ order: useDeliveryOfOrder({ uuid: 'o-1', type: 'delivery', status: 'ready' }), kept: useCashKept() }), { wrapper });
  await waitFor(() => expect(result.current.order.on).toBe(true));
  expect(result.current.kept).toBe(kept);
  expect(calls.map((call) => call.path).filter((path) => path !== '/dispatch/deliveries')).toEqual([route]);
});
