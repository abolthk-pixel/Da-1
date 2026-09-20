import { useEffect, useRef } from 'react';
import { useQueryClient } from '@tanstack/react-query';
import { useAppSelector } from '@/store/hooks';
import { openChessStream } from '@/api/chess';

/**
 * Opens the durable SSE stream for the current user and routes events into
 * the React Query cache so chess state refreshes WITHOUT any refresh:
 *  - game.move / game.finished / game.draw_* / game.aborted / game.rematch
 *    invalidate ['chess','game',id] (the active play page's query).
 *  - invitation.* invalidates the invitations + hub queries.
 *  - achievement.unlocked / rating.updated invalidate stats + achievements.
 *
 * Mount once at the app root (same pattern as useRealtimeNotifications).
 * When the server isn't reachable, the stream is dropped quietly and the
 * page falls back to on-interaction refetches — never a spinner wall.
 */
export function useChessRealtime() {
  const accessToken = useAppSelector((s) => s.auth.accessToken);
  const queryClient = useQueryClient();
  const lastRef = useRef<number>(0);

  useEffect(() => {
    if (!accessToken) return;

    const invalids = {
      'game.move': (d: { game?: { id?: number } }) =>
        d.game?.id && queryClient.invalidateQueries({ queryKey: ['chess', 'game', d.game.id] }),
      'game.finished': (d: { game?: { id?: number } }) => {
        const id = d.game?.id;
        if (id) {
          queryClient.invalidateQueries({ queryKey: ['chess', 'game', id] });
          queryClient.invalidateQueries({ queryKey: ['chess', 'hub'] });
          queryClient.invalidateQueries({ queryKey: ['chess', 'history'] });
          queryClient.invalidateQueries({ queryKey: ['chess', 'stats'] });
        }
      },
      'game.started': (d: { game?: { id?: number } }) =>
        d.game?.id && queryClient.invalidateQueries({ queryKey: ['chess', 'game', d.game.id] }),
      'game.rematch': (d: { game?: { id?: number } }) => {
        const id = d.game?.id;
        if (id) queryClient.invalidateQueries({ queryKey: ['chess', 'game', id] });
      },
      'game.draw_offered': (d: { game?: { id?: number } }) =>
        d.game?.id && queryClient.invalidateQueries({ queryKey: ['chess', 'game', d.game.id] }),
      'game.draw_answered': (d: { game?: { id?: number } }) =>
        d.game?.id && queryClient.invalidateQueries({ queryKey: ['chess', 'game', d.game.id] }),
      'game.aborted': (d: { game?: { id?: number } }) => {
        const id = d.game?.id;
        if (id) {
          queryClient.invalidateQueries({ queryKey: ['chess', 'game', id] });
          queryClient.invalidateQueries({ queryKey: ['chess', 'hub'] });
        }
      },
      'invitation.received': () => {
        queryClient.invalidateQueries({ queryKey: ['chess', 'invitations'] });
        queryClient.invalidateQueries({ queryKey: ['chess', 'hub'] });
      },
      'invitation.updated': () => {
        queryClient.invalidateQueries({ queryKey: ['chess', 'invitations'] });
        queryClient.invalidateQueries({ queryKey: ['chess', 'hub'] });
      },
      'achievement.unlocked': () =>
        queryClient.invalidateQueries({ queryKey: ['chess', 'achievements'] }),
      'rating.updated': () => {
        queryClient.invalidateQueries({ queryKey: ['chess', 'stats'] });
        queryClient.invalidateQueries({ queryKey: ['chess', 'leaderboard'] });
      },
    } as Record<string, (d: { game?: { id?: number } }) => void>;

    const cleanup = openChessStream(accessToken, (event) => {
      if (event.id) lastRef.current = event.id;
      const handler = invalids[event.type];
      if (handler) handler(event.data as { game?: { id?: number } });
    }, () => {
      // no-op — EventSource auto-reconnects; page keeps working via refetch
    });

    return () => cleanup();
  }, [accessToken, queryClient]);
}