import { apiClient } from './client';
import type { ApiResponse } from '@/types';

/* ------------------------------ types ------------------------------ */

export type GameStatus = 'waiting' | 'active' | 'paused' | 'finished' | 'aborted';
export type GameResult = 'white' | 'black' | 'draw' | null;
export type GameColor = 'w' | 'b';

export interface ChessPlayer {
  id: number | null;
  name: string | null;
  avatar?: string | null;
  rating: number;
  isAi: boolean;
  type: 'user' | 'ai';
}

export interface ChessGame {
  id: number;
  whiteUserId: number | null;
  blackUserId: number | null;
  whiteType: 'user' | 'ai';
  blackType: 'user' | 'ai';
  aiDifficulty: number | null;
  mode: 'casual' | 'ranked';
  baseSeconds: number;
  incrementSeconds: number;
  timeControl: string;
  initialFen: string;
  currentFen: string;
  turn: GameColor;
  status: GameStatus;
  result: GameResult;
  resultReason: string | null;
  movesCount: number;
  moveNumber: number;
  whiteTimeMs: number;
  blackTimeMs: number;
  lastMoveAt: string | null;
  startedAt: string | null;
  finishedAt: string | null;
  winnerUserId: number | null;
  drawOfferedBy: { id: number; name?: string | null; firstName?: string | null; lastName?: string | null } | null;
  rematch_id?: number | null;
  rematch_of_id?: number | null;
  whiteRatingDelta?: number | null;
  blackRatingDelta?: number | null;
  pgn?: string | null;
  players: { white: ChessPlayer; black: ChessPlayer };
}

export interface ChessMove {
  id: number;
  gameId: number;
  moveNumber: number;
  color: GameColor;
  fromSquare: string;
  toSquare: string;
  piece: string;
  captured?: string | null;
  promotion?: string | null;
  san: string;
  fenAfter: string;
  whiteClockMs: number | null;
  blackClockMs: number | null;
  check?: boolean;
  checkmate?: boolean;
  createdAt?: string;
}

export type InvitationStatus = 'pending' | 'accepted' | 'rejected' | 'cancelled' | 'expired';

export interface ChessInvitation {
  id: number;
  senderId: number;
  receiverId: number;
  gameId?: number | null;
  mode: 'casual' | 'ranked';
  baseSeconds: number;
  incrementSeconds: number;
  timeControl: string;
  message?: string | null;
  status: InvitationStatus;
  expiresAt?: string | null;
  respondedAt?: string | null;
  createdAt?: string;
  sender?: { id: number; name?: string | null; firstName?: string | null; lastName?: string | null; avatar?: string | null } | null;
  incoming?: boolean;
  expired?: boolean;
}

export interface ChessStatistic {
  id: number;
  user_id: number;
  rating: number;
  highestRating: number;
  gamesPlayed: number;
  wins: number;
  losses: number;
  draws: number;
  winStreak: number;
  bestStreak: number;
  gamesVsAi: number;
  gamesVsPlayers: number;
  aiWins: number;
  checkmates: number;
  ratedGames: number;
  lastGameAt?: string | null;
}

export interface RatingHistoryEntry {
  id: number;
  user_id: number;
  gameId: number;
  ratingBefore: number;
  ratingAfter: number;
  delta: number;
  createdAt?: string;
  game?: { id: number; createdAt?: string };
}

export interface LeaderboardRow {
  id: number;
  name: string | null;
  avatar?: string | null;
  rating: number;
  highestRating: number;
  games: number;
  wins: number;
  losses: number;
  draws: number;
  winRate: number;
  periodWins?: number;
}

export interface ChessAchievement {
  id: number;
  key: string;
  title: string;
  description: string;
  icon: string;
  condition_type: string;
  condition_value: number;
  sort: number;
  unlocked: boolean;
  unlockedAt?: string | null;
  gameId?: number | null;
}

export interface HubGameDef {
  key: string;
  name: string;
  icon: string;
  route: string;
  category: string;
  enabled: boolean;
  rankedEnabled: boolean;
  sort: number;
}

export interface ChessHubData {
  games: HubGameDef[];
  chess: {
    enabled: boolean;
    rankedEnabled: boolean;
    difficulties: { level: number; name: string }[];
    timeControls: string[];
  };
  stats: ChessStatistic;
  incomingInvitations: ChessInvitation[];
  recentGames: ChessGame[];
  activeGame: ChessGame | null;
}

export interface HistoryRow {
  id: number;
  opponent: { name: string | null; avatar?: string | null; isAi: boolean };
  myColor: GameColor;
  result: 'win' | 'loss' | 'draw';
  resultReason: string;
  mode: 'casual' | 'ranked';
  timeControl: string;
  baseSeconds: number;
  incrementSeconds: number;
  ratingDelta: number | null;
  movesCount: number;
  durationSeconds: number | null;
  createdAt: string;
  pgn?: string | null;
}

export interface HistoryPage {
  items: HistoryRow[];
  total: number;
  page: number;
  perPage: number;
  hasMore: boolean;
}

export interface ChessStatsData {
  stats: ChessStatistic;
  rank: number;
  totalPlayers: number;
  ratingHistory: RatingHistoryEntry[];
  recentGames: ChessGame[];
}

export interface ChessAchievementsData {
  items: ChessAchievement[];
  unlockedCount: number;
  totalCount: number;
}

export interface LeaderboardData {
  period: 'global' | 'week' | 'month' | 'class';
  rows: LeaderboardRow[];
  myRank: number | null;
  myRating: number;
}

/* ------------------------------ client ------------------------------ */

export const chessApi = {
  hub: () => apiClient.get<ApiResponse<ChessHubData>>('/chess/hub').then((r) => r.data),
  statsMe: () => apiClient.get<ApiResponse<ChessStatsData>>('/chess/stats/me').then((r) => r.data),
  achievements: () => apiClient.get<ApiResponse<ChessAchievementsData>>('/chess/achievements').then((r) => r.data),
  leaderboard: (period: string) =>
    apiClient.get<ApiResponse<LeaderboardData>>('/chess/leaderboard', { params: { period } }).then((r) => r.data),

  createGame: (payload: {
    opponentType: 'ai' | 'friend';
    difficulty?: number;
    opponentId?: number;
    mode?: 'casual' | 'ranked';
    baseSeconds?: number;
    incrementSeconds?: number;
    color?: 'w' | 'b';
    message?: string;
  }) => apiClient.post<ApiResponse<{ game: ChessGame; invitation?: ChessInvitation }>>('/chess/games', payload).then((r) => r.data),

  game: (id: number) =>
    apiClient.get<ApiResponse<{ game: ChessGame; moves: ChessMove[]; youAre: GameColor; isYourTurn: boolean; drawOfferedToYou: boolean }>>(`/chess/games/${id}`).then((r) => r.data),
  legalMoves: (id: number) =>
    apiClient.get<ApiResponse<{ turn: GameColor; fen: string; inCheck: boolean; legalMoves: { from: string; to: string; piece: string; captured?: string | null; promotion?: string | null; san: string }[]; movesCount: number }>>(`/chess/games/${id}/legal-moves`).then((r) => r.data),
  // The AI reply is computed server-side inside this call, so it may take a
  // few seconds on the harder levels — give it room beyond the 15s default.
  move: (id: number, from: string, to: string, promotion?: string) =>
    apiClient
      .post<ApiResponse<{ game: ChessGame; moves: ChessMove[]; finished: boolean }>>(`/chess/games/${id}/move`, { from, to, promotion }, { timeout: 40_000 })
      .then((r) => r.data),
  resign: (id: number) => apiClient.post(`/chess/games/${id}/resign`).then((r) => r.data),
  offerDraw: (id: number) => apiClient.post(`/chess/games/${id}/draw`).then((r) => r.data),
  answerDraw: (id: number, accept: boolean) => apiClient.post(`/chess/games/${id}/draw-response`, { accept }).then((r) => r.data),
  abort: (id: number) => apiClient.post(`/chess/games/${id}/abort`).then((r) => r.data),
  rematch: (id: number) => apiClient.post<ApiResponse<{ game: ChessGame }>>(`/chess/games/${id}/rematch`).then((r) => r.data),
  replay: (id: number) =>
    apiClient.get<ApiResponse<{ game: ChessGame; moves: ChessMove[]; pgn: string }>>(`/chess/games/${id}/replay`).then((r) => r.data),
  pgn: (id: number) =>
    apiClient.get<ApiResponse<string>>(`/chess/games/${id}/pgn`).then((r) => r.data),

  history: (params: { type?: string; result?: string; mode?: string; page?: number; perPage?: number }) =>
    apiClient.get<ApiResponse<HistoryPage>>('/chess/games', { params }).then((r) => r.data),

  invitations: () => apiClient.get<ApiResponse<ChessInvitation[]>>('/chess/invitations').then((r) => r.data),
  sendInvitation: (payload: { opponentId: number; mode?: 'casual' | 'ranked'; baseSeconds?: number; incrementSeconds?: number; message?: string }) =>
    apiClient.post<ApiResponse<{ invitation: ChessInvitation }>>('/chess/invitations', payload).then((r) => r.data),
  acceptInvitation: (id: number) =>
    apiClient.post<ApiResponse<{ game: ChessGame }>>(`/chess/invitations/${id}/accept`).then((r) => r.data),
  rejectInvitation: (id: number) => apiClient.post(`/chess/invitations/${id}/reject`).then((r) => r.data),
  cancelInvitation: (id: number) => apiClient.post(`/chess/invitations/${id}/cancel`).then((r) => r.data),

  report: (gameId: number, reason: string, details?: string) =>
    apiClient.post<ApiResponse<{ report: unknown }>>('/chess/reports', { gameId, reason, details }).then((r) => r.data),
};

/* ------------------------------ SSE stream ------------------------------ */

export interface ChessEventEnvelope {
  id: number;
  type: string;
  data: unknown;
}

/**
 * Open an SSE stream to the durable chess_events outbox, starting at
 * lastEventId. Returns a cleanup function. The backend authenticates the
 * JWT from the query param (EventSource can't send headers).
 */
/**
 * Origin the chess SSE stream lives on.
 *
 * Default = the app's own origin (the normal production topology: Laravel
 * behind a concurrent web server streams in-process). The dev preview runs
 * PHP's single-threaded built-in server, where a long SSE hold would block
 * every other request — so in that topology only, the stream is served by
 * the dedicated php -S instance on port 8010 (see .freebuff run doc).
 */
function chessStreamOrigin(): string {
  const w = typeof window !== 'undefined' ? window : null;
  if (!w) return '';
  const port = w.location.port;
  return port === '8001' ? w.location.origin.replace(':8001', ':8010') : w.location.origin;
}

/*
 * Realtime stream health. Pages use this to avoid polling while SSE is live
 * (events are the trigger) and to fall back to a slow poll when it is down,
 * plus an immediate re-sync the moment the stream comes back.
 */
let streamHealthy = false;
const healthListeners = new Set<(healthy: boolean) => void>();

export function isChessStreamHealthy(): boolean {
  return streamHealthy;
}

/** Subscribe to stream health changes; returns an unsubscribe fn. */
export function onChessStreamHealth(cb: (healthy: boolean) => void): () => void {
  healthListeners.add(cb);
  cb(streamHealthy);
  return () => {
    healthListeners.delete(cb);
  };
}

function setStreamHealthy(healthy: boolean): void {
  if (streamHealthy === healthy) return;
  streamHealthy = healthy;
  healthListeners.forEach((cb) => {
    try {
      cb(healthy);
    } catch {
      /* listener errors never break the stream */
    }
  });
}

const CHESS_STREAM_EVENTS = [
  'game.move',
  'game.finished',
  'game.started',
  'game.aborted',
  'game.rematch',
  'game.draw_offered',
  'game.draw_answered',
  'invitation.received',
  'invitation.updated',
  'achievement.unlocked',
  'rating.updated',
  'chess.disabled',
];

export function openChessStream(
  token: string,
  onEvent: (event: ChessEventEnvelope) => void,
  onError: () => void
): () => void {
  let es: EventSource | null = null;
  let lastId = 0;
  let stopped = false;
  let reconnectTimer: ReturnType<typeof setTimeout> | null = null;

  // Parse each raw message (covers unnamed default events which carry type in data).
  const handle = (name: string) => (raw: Event) => {
    const ev = raw as MessageEvent<string>;
    // EventSource exposes the last event id on the event object, not the handler.
    const id = Number((raw as unknown as { lastEventId?: string }).lastEventId) || 0;
    if (id) lastId = id;
    let data: unknown;
    try {
      data = JSON.parse(ev.data);
    } catch {
      data = ev.data;
    }
    onEvent({ id, type: name, data });
  };

  const connect = () => {
    if (stopped) return;
    const origin = chessStreamOrigin();
    const url = `${origin}/api/chess/stream?token=${encodeURIComponent(token)}&lastEventId=${lastId}`;
    es = new EventSource(url);
    es.onopen = () => setStreamHealthy(true);
    for (const name of CHESS_STREAM_EVENTS) es.addEventListener(name, handle(name));
    es.onerror = () => {
      setStreamHealthy(false);
      onError?.();
      if (stopped) return;

      // EventSource's built-in retry reuses the *same* URL, so lastEventId
      // would stay frozen at its initial value. The server would then replay
      // everything it still holds (the last 15 minutes) on every reconnect —
      // a burst of duplicated events and refetches. Reopen explicitly with
      // the cursor we have been tracking instead.
      es?.close();
      es = null;
      if (reconnectTimer) clearTimeout(reconnectTimer);
      reconnectTimer = setTimeout(connect, 800);
    };
  };

  connect();

  return () => {
    stopped = true;
    if (reconnectTimer) clearTimeout(reconnectTimer);
    es?.close();
    es = null;
  };
}