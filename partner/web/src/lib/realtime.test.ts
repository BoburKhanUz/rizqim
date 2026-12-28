import { afterEach, describe, expect, it, vi } from 'vitest';
import { FakeEcho } from '@/test/fakeEcho';
import { boardChannelNames, channelAuthorizer, courierChannelName, isBoardRelevant, openBoardChannels, openCourierChannel, parseBoardEvent, realtimeConfigFromEnv, RESUBSCRIBE_BASE_MS } from './realtime';

afterEach(() => vi.useRealTimers());

describe('realtime config', () => {
  it('is off without a key, and fills the host, port and auth endpoint from the API address', () => {
    expect(realtimeConfigFromEnv({}, 'https://api.rizqim.uz/api')).toBeNull();
    expect(realtimeConfigFromEnv({ REVERB_APP_KEY: 'k' }, 'https://api.rizqim.uz/api/')).toEqual({
      key: 'k',
      host: 'api.rizqim.uz',
      port: 443,
      forceTLS: true,
      authEndpoint: 'https://api.rizqim.uz/api/broadcasting/auth',
    });
    expect(realtimeConfigFromEnv({ REVERB_APP_KEY: 'k', REVERB_HOST: 'ws.local', REVERB_PORT: '8080', REVERB_SCHEME: 'http' }, 'http://127.0.0.1:8000/api')).toMatchObject({
      host: 'ws.local',
      port: 8080,
      forceTLS: false,
    });
  });
});

describe('board channels', () => {
  const owner = { role: 'owner', storeId: 3, branchId: null, branchScoped: false };
  it('listens on the branch channel for one branch and on the store channel for all of them', () => {
    expect(boardChannelNames(owner, 5, [5, 6])).toEqual(['pos-branch.5']);
    expect(boardChannelNames(owner, null, [5, 6])).toEqual(['store.3']);
    expect(boardChannelNames({ role: 'manager', storeId: 3, branchId: null, branchScoped: false }, null, [5])).toEqual(['store.3']);
  });

  it('keeps branch staff on their branch, and store-wide cashiers on every branch channel', () => {
    expect(boardChannelNames({ role: 'cook', storeId: 3, branchId: 6, branchScoped: true }, null, [6])).toEqual(['pos-branch.6']);
    expect(boardChannelNames({ role: 'cashier', storeId: 3, branchId: null, branchScoped: false }, null, [5, 6, 5])).toEqual(['pos-branch.5', 'pos-branch.6']);
  });

  it('reads an event and tolerates a bad payload', () => {
    const payload = { order: { uuid: 'u', status: 'new', branch_id: 5 }, rev: { 'pos-branch.5': '12' } };
    expect(parseBoardEvent('order.created', payload, 'pos-branch.5')).toEqual({ name: 'order.created', uuid: 'u', status: 'new', branchId: 5, channel: 'pos-branch.5', payload });
    expect(parseBoardEvent('order.assigned', 'nonsense')).toEqual({ name: 'order.assigned', uuid: null, status: null, branchId: null, channel: '', payload: 'nonsense' });
  });
});

describe('openBoardChannels', () => {
  it('subscribes, reports the connection, and passes every event of the channel on (fix round 2)', () => {
    const echo = new FakeEcho();
    const onEvent = vi.fn();
    const onHeartbeat = vi.fn();
    const onConnectionChange = vi.fn();
    openBoardChannels(echo, ['pos-branch.5'], { onEvent, onHeartbeat, onConnectionChange, onResync: vi.fn() });
    const channel = echo.channel('pos-branch.5');
    expect(channel.globalListeners).toHaveLength(1);

    echo.connectAll();
    expect(onConnectionChange).toHaveBeenLastCalledWith(true);
    channel.emit('kitchen.item_status_changed', { order: { uuid: 'u1', status: 'preparing', branch_id: 5 }, item: { id: 1 } });
    expect(onEvent).toHaveBeenCalledWith(expect.objectContaining({ name: 'kitchen.item_status_changed', uuid: 'u1', status: 'preparing', branchId: 5, channel: 'pos-branch.5' }));
    // an event the board does not read for still reaches it (its rev counts), the heartbeat goes its own way, pusher's
    // own events not at all
    channel.emit('fiscal.receipt_updated', { rev: { 'pos-branch.5': '9' } });
    expect(onEvent).toHaveBeenLastCalledWith(expect.objectContaining({ name: 'fiscal.receipt_updated', uuid: null }));
    channel.emit('realtime.heartbeat', { rev: { 'pos-branch.5': '9' } });
    expect(onHeartbeat).toHaveBeenCalledWith('pos-branch.5', { rev: { 'pos-branch.5': '9' } });
    for (const listener of channel.globalListeners) listener('pusher:subscription_succeeded', {});
    expect(onEvent).toHaveBeenCalledTimes(2);
  });

  it('isBoardRelevant: order changes the board shows, bill changes only for a payment or a void', () => {
    for (const name of ['order.created', 'order.status_changed', 'order.assigned', 'order.items_changed']) expect(isBoardRelevant(name, {})).toBe(true);
    expect(isBoardRelevant('order.bill_changed', { change: 'payment' })).toBe(true);
    expect(isBoardRelevant('order.bill_changed', { change: 'voided' })).toBe(true);
    expect(isBoardRelevant('order.bill_changed', {})).toBe(true);
    for (const change of ['created', 'rebilled', 'printed', 'fiscal']) expect(isBoardRelevant('order.bill_changed', { change })).toBe(false);
    for (const name of ['kitchen.item_status_changed', 'kitchen.order_assembled', 'fiscal.receipt_updated', 'shift.changed', 'queue.ready', 'display.cart', 'order.bill_requested', 'menu.availability_changed']) {
      expect(isBoardRelevant(name, {})).toBe(false);
    }
  });

  it('says when the socket drops and asks for a full refetch after it is back', () => {
    const echo = new FakeEcho();
    const onConnectionChange = vi.fn();
    const onResync = vi.fn();
    openBoardChannels(echo, ['store.3'], { onEvent: vi.fn(), onConnectionChange, onResync });
    echo.connectAll();
    expect(onResync).not.toHaveBeenCalled();
    echo.setConnection('disconnected');
    expect(onConnectionChange).toHaveBeenLastCalledWith(false);
    echo.connectAll(); // pusher-js reconnects and subscribes again
    expect(onConnectionChange).toHaveBeenLastCalledWith(true);
    expect(onResync).toHaveBeenCalledTimes(1);
  });

  it('reports a socket that never opens as down (the page then shows its polling text), but not while it is connecting', () => {
    const echo = new FakeEcho();
    const onConnectionChange = vi.fn();
    openBoardChannels(echo, ['store.3'], { onEvent: vi.fn(), onConnectionChange, onResync: vi.fn() });
    echo.setConnection('connecting');
    expect(onConnectionChange).not.toHaveBeenCalled();
    echo.setConnection('failed');
    expect(onConnectionChange).toHaveBeenCalledTimes(1);
    expect(onConnectionChange).toHaveBeenLastCalledWith(false);
    echo.setConnection('connecting'); // pusher-js tries again: still down
    expect(onConnectionChange).toHaveBeenCalledTimes(1);
    echo.connectAll();
    expect(onConnectionChange).toHaveBeenLastCalledWith(true);
  });

  it('retries a refused subscription with a growing delay, and stops once closed', () => {
    vi.useFakeTimers();
    const echo = new FakeEcho();
    const session = openBoardChannels(echo, ['pos-branch.5'], { onEvent: vi.fn(), onConnectionChange: vi.fn(), onResync: vi.fn() });
    echo.channel('pos-branch.5').onError?.(new Error('403'));
    expect(echo.left).toEqual(['pos-branch.5']);
    vi.advanceTimersByTime(RESUBSCRIBE_BASE_MS);
    expect(echo.channels).toHaveLength(2);
    echo.channel('pos-branch.5').onError?.(new Error('403'));
    vi.advanceTimersByTime(RESUBSCRIBE_BASE_MS);
    expect(echo.channels).toHaveLength(2); // the second wait is twice as long
    vi.advanceTimersByTime(RESUBSCRIBE_BASE_MS);
    expect(echo.channels).toHaveLength(3);

    session.close();
    expect(echo.disconnected).toBe(true);
    echo.channel('pos-branch.5').onError?.(new Error('late'));
    vi.advanceTimersByTime(10 * RESUBSCRIBE_BASE_MS);
    expect(echo.channels).toHaveLength(3);
  });

  it('ignores events after closing', () => {
    const echo = new FakeEcho();
    const onEvent = vi.fn();
    const session = openBoardChannels(echo, ['pos-branch.5'], { onEvent, onConnectionChange: vi.fn(), onResync: vi.fn() });
    session.close();
    echo.channel('pos-branch.5').emit('order.created', { order: { uuid: 'x', status: 'new' } });
    expect(onEvent).not.toHaveBeenCalled();
  });
});

describe('channelAuthorizer', () => {
  it('signs the subscription through the session fetch', async () => {
    const send = vi.fn(async (request: Request) => {
      expect(request.method).toBe('POST');
      expect(await request.text()).toBe('socket_id=1.2&channel_name=private-pos-branch.5');
      return new Response(JSON.stringify({ auth: 'key:sig' }), { status: 200 });
    });
    const callback = vi.fn();
    channelAuthorizer('https://api.test/api/broadcasting/auth', send)({ socketId: '1.2', channelName: 'private-pos-branch.5' }, callback);
    await vi.waitFor(() => expect(callback).toHaveBeenCalledWith(null, { auth: 'key:sig' }));
  });

  it('reports a refusal as an error', async () => {
    const callback = vi.fn();
    channelAuthorizer('https://api.test/x', async () => new Response('', { status: 403 }))({ socketId: '1', channelName: 'c' }, callback);
    await vi.waitFor(() => expect(callback).toHaveBeenCalledWith(expect.any(Error), null));
  });
});

describe('courier events (Phase 7, K1)', () => {
  const manager = { role: 'manager', storeId: 3, branchId: null, branchScoped: false };

  it('come on a channel the person may open (routes/channels.php)', () => {
    const owner = { ...manager, role: 'owner' };
    expect(courierChannelName(owner, null)).toEqual({ name: null, onBoard: true });
    expect(courierChannelName(owner, 5)).toEqual({ name: 'branch.5', onBoard: false });
    expect(courierChannelName(manager, 5)).toEqual({ name: 'store.3', onBoard: false });
    expect(courierChannelName({ ...manager, branchId: 5, branchScoped: true }, null)).toEqual({ name: 'branch.5', onBoard: false });
    expect(courierChannelName({ ...manager, role: 'cashier', branchId: 5, branchScoped: true }, null)).toEqual({ name: null, onBoard: false });
  });

  it('are told apart from the others, and say when they cannot be heard', () => {
    const echo = new FakeEcho();
    const onEvent = vi.fn();
    const onHeard = vi.fn();
    const session = openCourierChannel(echo, 'branch.5', { onEvent, onHeard });
    const channel = echo.channel('branch.5');
    channel.onSubscribed?.();
    channel.emit('order.created', {});
    channel.emit('delivery.updated', {});
    channel.onError?.(new Error('403'));
    expect(onHeard.mock.calls).toEqual([[true], [false]]);
    expect(onEvent.mock.calls.map(([event]) => event.name)).toEqual(['delivery.updated']);
    session.close();
    channel.emit('delivery.updated', {});
    expect(onEvent).toHaveBeenCalledTimes(1);
    expect(echo.left).toEqual(['branch.5']);
    // The board's own connection is not touched
    expect(echo.disconnected).toBe(false);
  });
});
