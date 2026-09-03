import { useEffect } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useAppSelector } from '@/store/hooks';
import { getSocket, disconnectSocket } from '@/api/socket';

/**
 * Wires live Socket.io pushes into the notifications React Query cache.
 *
 * Whenever the backend creates a notification it emits `notification:new`
 * to that user's room; whenever a notification is marked read it emits
 * `notification:read`. Both invalidate the shared ['notifications'] query
 * key, so the bell dropdown AND the standalone notifications page refetch
 * instantly — instead of waiting for the 20s polling fallback.
 *
 * Mounted once at the app root; safe to leave mounted because it no-ops
 * when there's no access token (logged out).
 */
export function useRealtimeNotifications() {
  const accessToken = useAppSelector((s) => s.auth.accessToken);
  const queryClient = useQueryClient();

  useEffect(() => {
    if (!accessToken) return; // not logged in — nothing to listen for

    const socket = getSocket();
    if (!socket) return;

    const invalidate = () => queryClient.invalidateQueries({ queryKey: ['notifications'] });
    socket.on('notification:new', invalidate);
    socket.on('notification:read', invalidate);

    return () => {
      socket.off('notification:new', invalidate);
      socket.off('notification:read', invalidate);
      disconnectSocket();
    };
  }, [accessToken, queryClient]);
}
