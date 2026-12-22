'use client';

import { useEffect, useState } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { createRefreshThrottle, refreshPosHall, refreshPosMenu, spreadFirstReconnect, type PusherLike } from '@rizqim/staff';
import { useRealtimeConfig } from '@/lib/apiConfig';
import { createEcho, openBoardChannels, type EchoLike, type RealtimeConfig } from '@/lib/realtime';
import { authFetch } from '@/lib/session/client';

export type ConnectWaiterEcho = (config: RealtimeConfig) => Promise<EchoLike>;
const defaultConnect: ConnectWaiterEcho = (config) => createEcho(config, authFetch);

// The events of the branch channel that change an order, a table or a booking
const HALL_EVENTS = new Set([
  'order.created',
  'order.status_changed',
  'order.items_changed',
  'order.bill_requested',
  'order.bill_changed',
  'order.transferred',
  'kitchen.item_status_changed',
  'table.state_changed',
  'booking.changed',
]);
const MENU_EVENT = 'menu.availability_changed';

// Listens on the waiter's one channel (pos-branch.{id}) and re-reads what an event touched. Real-time is never relied
// on: the screens also poll. Returns whether the channel is live (the polling is then slow).
export function useWaiterLive(branchId: number | null, connect?: ConnectWaiterEcho): boolean {
  // By value: the server renders the settings anew on a navigation, and the socket must not be opened again for that
  const configKey = JSON.stringify(useRealtimeConfig());
  const queryClient = useQueryClient();
  const [live, setLive] = useState(false);

  useEffect(() => {
    const config = JSON.parse(configKey) as RealtimeConfig | null;
    if (!config || branchId === null) return;
    let closed = false;
    let session: { close: () => void } | null = null;
    let stopSpread = () => {};
    // Events come in bursts (every kitchen line): one read per window, of the one order they name or of everything
    const touched = new Set<string | null>();
    const throttle = createRefreshThrottle(
      () => {
        const uuids = [...touched];
        touched.clear();
        const only = uuids.length === 1 ? uuids[0] : null;
        refreshPosHall(queryClient, only ?? undefined);
      },
      { windowMs: 1_000, spreadMs: 500 },
    );
    const rereadAll = () => {
      refreshPosHall(queryClient);
      refreshPosMenu(queryClient);
    };
    // Chosen here, not as a parameter default: the build inlines that, a new function on every render
    (connect ?? defaultConnect)(config)
      .then((echo) => {
        if (closed) {
          echo.disconnect();
          return;
        }
        stopSpread = spreadFirstReconnect(echo.connector.pusher as PusherLike | undefined);
        session = openBoardChannels(echo, [`pos-branch.${branchId}`], {
          onEvent: (event) => {
            if (event.name === MENU_EVENT) refreshPosMenu(queryClient);
            else if (HALL_EVENTS.has(event.name)) {
              touched.add(event.uuid);
              throttle.request();
            }
          },
          onConnectionChange: (connected) => {
            if (!closed) setLive(connected);
          },
          onResync: rereadAll,
        });
      })
      .catch(() => {
        // The libraries could not be loaded: the screens keep polling
      });
    return () => {
      closed = true;
      throttle.cancel();
      stopSpread();
      session?.close();
      setLive(false);
    };
  }, [configKey, branchId, connect, queryClient]);

  return live;
}
