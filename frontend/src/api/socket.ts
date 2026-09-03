import { io, type Socket } from 'socket.io-client';
import { store } from '@/store/store';
import { API_BASE_URL } from './client';

/**
 * Socket.io client for real-time pushes (notifications + messenger).
 *
 * The socket lives on the same host as the REST API but WITHOUT the
 * `/api` path prefix. With the default same-origin build (API_BASE_URL
 * '/api') SOCKET_URL is '' and io() targets the current page's origin,
 * e.g. http://127.0.0.1:8001/socket.io.
 *
 * NOT every deployment runs a Socket.io server (the Laravel backend
 * doesn't) — that's fine: when the handshake can't be established the
 * socket gives up QUIETLY and the app keeps working through the existing
 * REST polling fallbacks (notifications refetch ~20s, messenger lists
 * refetch on navigation). See the connect_error handling below.
 *
 * The access token is sent in the handshake (`auth.token`) and the
 * backend verifies it and joins the user to their own room — the client
 * never picks a room, so it can't eavesdrop on another user's events.
 */
export const SOCKET_URL =
  import.meta.env.VITE_SOCKET_URL || API_BASE_URL.replace(/\/api\/?$/, '');

let socket: Socket | null = null;

/**
 * Set once a connection attempt failed without EVER having connected.
 * The server doesn't speak Socket.io (or is unreachable): trying again
 * would only spam console errors and useless requests, so getSocket()
 * returns null for the rest of the page session.
 */
let socketUnavailable = false;

/** Returns the shared socket, connecting it if this is the first call. */
export function getSocket(): Socket | null {
  const token = store.getState().auth.accessToken;
  if (!token || socketUnavailable) return null;
  if (socket) return socket;

  const s = io(SOCKET_URL, {
    auth: { token },
    // Polling first: a missing socket.io route on the server answers the
    // polling request with a plain 200 (e.g. an SPA catch-all), which the
    // browser logs nothing for — a failed WebSocket upgrade, by contrast,
    // prints a scary net::ERR / handshake error to the console. When the
    // server DOES support socket.io, engine.io upgrades to websocket on
    // its own after the polling handshake, so nothing is lost.
    transports: ['polling', 'websocket'],
    reconnection: true, // only meaningful once a connection existed
  });
  socket = s;

  let everConnected = false;
  s.on('connect', () => {
    everConnected = true;
  });

  s.on('connect_error', () => {
    if (!everConnected) {
      // No socket.io server reachable — stop retrying silently.
      s.io.reconnection(false);
      s.disconnect();
      socket = null;
      socketUnavailable = true;
      return;
    }
    // We were connected before, so this is a transient drop (or a stale
    // token that expired while idle): refresh the handshake token and let
    // engine.io keep reconnecting with its own backoff.
    const freshToken = store.getState().auth.accessToken;
    if (freshToken) s.auth = { token: freshToken };
  });

  return socket;
}

/** Closes the connection and drops the singleton (e.g. on logout). */
export function disconnectSocket() {
  socket?.disconnect();
  socket = null;
}