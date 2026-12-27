import { cleanup, renderHook, waitFor } from '@testing-library/react';
import { afterEach, describe, expect, it, vi } from 'vitest';
import { makeQueryClient, mockFetch, ok, wrapperFor } from '../test/helpers';
import { tillSyncErrorKeys, useTillSyncErrors } from './syncErrors';

afterEach(() => {
  cleanup();
  vi.unstubAllGlobals();
});

describe('useTillSyncErrors', () => {
  it('reads a page of a branch under a key of the query', async () => {
    const { fetchMock } = mockFetch({
      'GET /api/v1/pos/sync/errors': () => ok({ errors: [{ op_id: 'op-1' }], meta: { current_page: 2, last_page: 2, per_page: 50, total: 51 } }),
    });
    const queryClient = makeQueryClient();
    const query = { branch_id: 3, page: 2 };
    const { result } = renderHook(() => useTillSyncErrors(query), { wrapper: wrapperFor(queryClient) });
    await waitFor(() => expect(result.current.isSuccess).toBe(true));
    expect(result.current.data?.meta.total).toBe(51);
    expect(result.current.data?.errors[0]?.op_id).toBe('op-1');
    const url = new URL((fetchMock.mock.calls[0]?.[0] as Request).url);
    expect(url.searchParams.get('branch_id')).toBe('3');
    expect(url.searchParams.get('page')).toBe('2');
    expect(url.searchParams.has('all')).toBe(false);
    expect(queryClient.getQueryData(tillSyncErrorKeys.page(query))).toBeDefined();
  });
});
