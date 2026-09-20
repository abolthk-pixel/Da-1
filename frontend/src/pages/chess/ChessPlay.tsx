import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { chessApi, isChessStreamHealthy, onChessStreamHealth, type ChessGame, type ChessInvitation, type ChessMove } from '@/api/chess';
import { messengerApi, type MessengerParticipant } from '@/api/messenger';
import { ChessBoard, type LegalTarget } from '@/components/chess/ChessBoard';
import { PieceSvg } from '@/components/chess/PieceSvg';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useChessSounds } from '@/hooks/useChessSounds';
import { useAppSelector } from '@/store/hooks';
import {
  DIFFICULTY_LABEL,
  GAME_MODE_LABEL,
  RESULT_LABEL,
  RESULT_REASON_LABEL,
  TIME_CONTROLS,
  INVITATION_STATUS_LABEL,
  formatClock,
  squareToCoords,
  coordsToSquare,
  optimisticFen,
  timeControlLabel,
  type Board,
} from '@/constants/chess';
import { boardFromFen } from '@/constants/chess';
import { ROLE_LABEL } from '@/constants/roles';
import clsx from 'clsx';

/* ------------------------------------------------------------------ */
/*  Small shared bits                                                  */
/* ------------------------------------------------------------------ */

/** invitation sender display name (backend serializes users as first/last) */
function invSenderName(inv: { sender?: { name?: string | null; firstName?: string | null; lastName?: string | null } | null }): string {
  const s = inv.sender;
  if (!s) return '؟';
  if (s.name) return s.name;
  return `${s.firstName ?? ''} ${s.lastName ?? ''}`.trim() || 'کاربر';
}

/** glyphs of opponent pieces captured BY the given color */
function capturedBy(moves: ChessMove[], byColor: 'w' | 'b'): string[] {
  const out: string[] = [];
  for (const m of moves) {
    if (m.captured && m.color === byColor) {
      out.push(m.captured);
    }
  }
  return out;
}

function movePairs(moves: ChessMove[]): { n: number; w?: ChessMove; b?: ChessMove }[] {
  const pairs: { n: number; w?: ChessMove; b?: ChessMove }[] = [];
  moves.forEach((m, i) => {
    const idx = Math.floor(i / 2);
    if (!pairs[idx]) pairs[idx] = { n: idx + 1 };
    if (m.color === 'w') pairs[idx].w = m;
    else pairs[idx].b = m;
  });
  return pairs;
}

function findKing(board: Board, color: 'w' | 'b'): string | null {
  const target = color === 'w' ? 'K' : 'k';
  for (let r = 0; r < 8; r++) {
    for (let f = 0; f < 8; f++) {
      if (board[r][f] === target) return coordsToSquare(f, r);
    }
  }
  return null;
}

/* ------------------------------------------------------------------ */
/*  Player strip                                                       */
/* ------------------------------------------------------------------ */

function PlayerStrip({
  color,
  game,
  myColor,
  ms,
  active,
  captured,
  check,
}: {
  color: 'white' | 'black';
  game: ChessGame;
  myColor: 'w' | 'b';
  ms: number;
  active: boolean;
  captured: string[];
  check: boolean;
}) {
  const p = game.players[color];
  const mine = (color === 'white' ? 'w' : 'b') === myColor;
  return (
    <div
      dir="ltr"
      className={clsx(
        'flex items-center gap-2.5 rounded-xl border px-3 py-2 transition-all',
        active
          ? 'border-secondary/60 bg-secondary/10 dark:bg-secondary/10'
          : 'border-slate-200 dark:border-white/10 bg-white dark:bg-white/5'
      )}
    >
      <div className="relative">
        <div className={clsx('h-9 w-9 shrink-0 rounded-full overflow-hidden ring-2', active ? 'ring-secondary' : 'ring-slate-200 dark:ring-white/15')}>
          {p.avatar ? (
            <img src={p.avatar} alt={p.name ?? ''} className="h-full w-full object-cover" />
          ) : (
            <div className={clsx('flex h-full w-full items-center justify-center text-sm font-black', p.isAi ? 'bg-indigo-100 text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-300' : mine ? 'bg-primary/15 text-primary' : 'bg-slate-200 text-slate-500 dark:bg-white/10 dark:text-slate-300')}>
              {p.isAi ? 'AI' : (p.name?.[0] ?? '؟')}
            </div>
          )}
        </div>
        {check && (
          <span className="absolute -bottom-0.5 -right-0.5 flex h-3.5 w-3.5 items-center justify-center rounded-full bg-red-500 text-[8px] text-white" title="شاه">
            !
          </span>
        )}
      </div>
      <div className="min-w-0 flex-1">
        <div className="flex items-center gap-1.5 truncate text-sm font-extrabold">
          <span className="truncate">{p.name ?? '—'}</span>
          {mine && <span className="text-[10px] font-bold text-secondary">(شما)</span>}
        </div>
        <div className="flex items-center gap-1.5 text-[11px] text-slate-400">
          <Icon name="star" size={11} />
          <span>{p.rating ?? 1200}</span>
          {p.isAi && <span className="rounded bg-indigo-100 px-1 text-[9px] font-bold text-indigo-600 dark:bg-indigo-500/20 dark:text-indigo-300">{game.aiDifficulty ? DIFFICULTY_LABEL[game.aiDifficulty] : ''}</span>}
        </div>
        <div className="flex h-3 items-center gap-0.5 text-[11px] text-slate-400">
          {captured.map((c, i) => (
            <PieceSvg key={i} ch={c} style={{ width: 12, height: 12, display: 'inline-block', marginInlineStart: 1 }} />
          ))}
        </div>
      </div>
      <div
        dir="ltr"
        className={clsx(
          'rounded-lg px-2.5 py-1 font-mono text-base font-black tabular-nums',
          active
            ? ms < 30_000 ? 'bg-red-500 text-white animate-pulse' : 'bg-secondary/20 text-secondary dark:text-white'
            : 'bg-slate-100 text-slate-600 dark:bg-white/5 dark:text-slate-300'
        )}
      >
        {formatClock(ms)}
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/*  Game screen                                                        */
/* ------------------------------------------------------------------ */

function GameScreen({ gameId }: { gameId: number }) {
  const navigate = useNavigate();
  const qc = useQueryClient();
  const toast = useToast();
  const meId = useAppSelector((s) => s.auth.user?.id);

  // The server session is the source of truth. SSE pushes refresh the cache
  // instantly when the stream is up; we only poll (and at a low rate) while
  // the stream is down, so nothing goes stale and nothing is wasted.
  const gameQ = useQuery({
    queryKey: ['chess', 'game', gameId],
    queryFn: () => chessApi.game(gameId),
    refetchOnWindowFocus: true,
    refetchInterval: (q) => {
      const status = q.state.data?.data.game.status;
      if (status === 'finished' || status === 'aborted' || isChessStreamHealthy()) return false;
      return 10_000;
    },
  });

  // When the realtime stream reconnects, re-sync authoritative state at once
  // (events that arrived during the outage are replayed by the stream, but
  // an immediate fetch removes any doubt).
  useEffect(() => {
    return onChessStreamHealth((healthy) => {
      if (healthy) {
        qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] });
        qc.invalidateQueries({ queryKey: ['chess', 'legal', gameId] });
      }
    });
  }, [qc, gameId]);

  const game = gameQ.data?.data.game;
  const moves = gameQ.data?.data.moves ?? [];
  const myColor = gameQ.data?.data.youAre ?? null;
  const drawOfferedToYou = gameQ.data?.data.drawOfferedToYou ?? false;
  const drawOfferMine = game?.drawOfferedBy ? game.drawOfferedBy.id === meId : false;

  // Optimistic display: when we submit a move the server may take seconds
  // (the AI reply is computed inside the same request), so we immediately
  // show the resulting position locally and reconcile with the authoritative
  // snapshot the moment the server data advances past our submission.
  const [optimistic, setOptimistic] = useState<{ fen: string; count: number } | null>(null);
  const [noAnim, setNoAnim] = useState<{ from: string; to: string } | null>(null);
  useEffect(() => {
    const serverCount = gameQ.data?.data.game.movesCount ?? 0;
    if (optimistic && serverCount > optimistic.count) {
      setOptimistic(null);
      setNoAnim(null);
    }
  }, [gameQ.data, optimistic]);

  // subtle sounds for moves / captures / checks (mute persisted)
  const { muted, toggle, playMove } = useChessSounds();
  const lastPlayedMoveId = useRef<number | null>(null);
  const initialMovesRef = useRef<number | null>(null);
  useEffect(() => {
    if (!game) return;
    // First sight of the game: snapshot how many moves exist so a later join /
    // reconnect stays silent — but a brand-new game (0 moves) must still sound
    // on its very first move.
    if (initialMovesRef.current === null) {
      initialMovesRef.current = moves.length;
      lastPlayedMoveId.current = moves.length ? moves[moves.length - 1].id : 0;
      return;
    }
    // sound EVERY new move: the move response often bundles the player's move
    // AND the AI reply in one update, so both must beep, in order.
    const fresh = moves.slice(initialMovesRef.current).filter((m) => m.id > lastPlayedMoveId.current!);
    if (fresh.length === 0) return;
    lastPlayedMoveId.current = moves[moves.length - 1].id;
    fresh.forEach(playMove);
  }, [game, moves, playMove]);

  const [flipped, setFlipped] = useState(false);
  const [selected, setSelected] = useState<string | null>(null);
  const [now, setNow] = useState(() => Date.now());
  const [confirmResign, setConfirmResign] = useState(false);
  const [confirmAbort, setConfirmAbort] = useState(false);
  const [promotion, setPromotion] = useState<{ from: string; to: string } | null>(null);
  const [drawReqId, setDrawReqId] = useState<number | null>(null);

  // ticking clock
  useEffect(() => {
    if (!game || game.status !== 'active') return;
    const t = setInterval(() => setNow(Date.now()), 250);
    return () => clearInterval(t);
  }, [game?.id, game?.status, game?.turn]);

  const legalQ = useQuery({
    queryKey: ['chess', 'legal', gameId, game?.movesCount ?? 0, game?.status],
    queryFn: () => chessApi.legalMoves(gameId),
    enabled: !!game && game.status === 'active',
    staleTime: 0,
  });
  const legalMoves = legalQ.data?.data.legalMoves ?? [];

  const board: Board = useMemo(() => boardFromFen(optimistic?.fen ?? game?.currentFen ?? ''), [optimistic?.fen, game?.currentFen]);
  const lastMove = useMemo(() => {
    const last = moves[moves.length - 1];
    if (!last) return null;
    return { from: last.fromSquare, to: last.toSquare };
  }, [moves]);

  const legalTargets: LegalTarget[] = useMemo(() => {
    if (!legalMoves.length) return [];
    return legalMoves.map((m) => ({
      from: m.from,
      to: m.to,
      capture: !!m.captured,
      promotion: !!m.promotion,
    }));
  }, [legalMoves]);

  /** Live clock for a side: authoritative stored ms minus elapsed since the
   *  last move (only ticks down for the side whose turn it is). While a move
   *  request is in flight the local clock freezes on the stored values — the
   *  authoritative snapshot with updated times arrives with the response. */
  function liveMs(color: 'white' | 'black'): number {
    if (!game) return 0;
    const stored = color === 'white' ? game.whiteTimeMs : game.blackTimeMs;
    if (mutation.isPending) return stored;
    if (game.status !== 'active') return stored;
    const side = color === 'white' ? 'w' : 'b';
    if (game.turn !== side) return stored;
    const base = game.lastMoveAt ? new Date(game.lastMoveAt).getTime() : now;
    return Math.max(0, stored - (now - base));
  }

  const isMyTurn =
    !!game &&
    game.status === 'active' &&
    !!myColor &&
    game.turn === myColor &&
    (myColor === 'w' ? game.whiteType : game.blackType) === 'user';

  const inCheck = legalQ.data?.data.inCheck ?? false;
  const myKingSq = inCheck && isMyTurn && myColor ? findKing(board, myColor) : null;

  const mutation = useMutation({
    mutationFn: (payload: { from: string; to: string; promotion?: string }) =>
      chessApi.move(gameId, payload.from, payload.to, payload.promotion),
    onSuccess: (res) => {
      // update cache immediately with authoritative response, then refetch so
      // the move list/board converge even if the SSE push is delayed.
      qc.setQueryData(['chess', 'game', gameId], res);
      setSelected(null);
      qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] });
      qc.invalidateQueries({ queryKey: ['chess', 'legal', gameId] });
    },
    onError: (err) => {
      // Distinguish a server verdict from a network stall; either way, pull
      // the authoritative state so the board reflects reality, not guesses.
      const axiosErr = err as { response?: { data?: { message?: string } }; code?: string };
      const serverMsg = axiosErr.response?.data?.message;
      if (serverMsg) {
        toast.show(serverMsg, 'error');
      } else if (axiosErr.code === 'ECONNABORTED') {
        toast.show('سرور دیر پاسخ داد — وضعیت بازی همگام‌سازی شد.', 'error');
      } else {
        toast.show('ارسال حرکت ناموفق بود — دوباره تلاش کنید.', 'error');
      }
      qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] });
      qc.invalidateQueries({ queryKey: ['chess', 'legal', gameId] });
      setSelected(null);
      setOptimistic(null);
      setNoAnim(null);
    },
  });

  const resignMut = useMutation({
    mutationFn: () => chessApi.resign(gameId),
    onSuccess: () => { toast.show('شما انصراف دادید.'); qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] }); },
  });
  const drawMut = useMutation({
    mutationFn: () => chessApi.offerDraw(gameId),
    onSuccess: () => {
      toast.show('پیشنهاد مساوی ارسال شد.');
      qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] });
    },
    onError: (e) => toast.show((e as Error).message || 'امکان ارسال پیشنهاد نیست.', 'error'),
  });
  const drawAnswerMut = useMutation({
    mutationFn: (accept: boolean) => chessApi.answerDraw(gameId, accept),
    onSuccess: () => {
      toast.show('پاسخ ثبت شد.');
      qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] });
      qc.invalidateQueries({ queryKey: ['chess', 'legal', gameId] });
    },
  });
  const abortMut = useMutation({
    mutationFn: () => chessApi.abort(gameId),
    onSuccess: () => { toast.show('بازی لغو شد.'); qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] }); },
  });
  const rematchMut = useMutation({
    mutationFn: () => chessApi.rematch(gameId),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['chess', 'game', gameId] }),
  });

  /** Submit a move with an instant local preview (dragged?: no glide). */
  function doMove(from: string, to: string, promo?: string, dragged = false) {
    if (!isMyTurn || !game || mutation.isPending) return;
    if (dragged) setNoAnim({ from, to });
    setOptimistic({
      fen: optimisticFen(game.currentFen, from, to, promo),
      count: game.movesCount,
    });
    mutation.mutate({ from, to, promotion: promo });
  }

  function onSquareClick(sq: string) {
    if (!isMyTurn || !game || mutation.isPending) return;

    // 1) clicking a target square → attempt move
    if (selected) {
      const targets = legalMoves.filter((m) => m.from === selected && m.to === sq);
      if (targets.length) {
        const hasPromo = targets.some((t) => t.promotion);
        if (hasPromo) {
          setPromotion({ from: selected, to: sq });
        } else {
          doMove(selected, sq);
        }
        return;
      }
    }

    // 2) selecting one of my pieces
    const [f, r] = squareToCoords(sq);
    const cell = board[r]?.[f];
    if (cell && myColor && (cell === cell.toUpperCase()) === (myColor === 'w')) {
      setSelected(selected === sq ? null : sq);
    } else {
      setSelected(null);
    }
  }

  /** drag & drop endpoint (ChessBoard has already validated the target) */
  function onDragMove(from: string, to: string) {
    if (!isMyTurn || !game || mutation.isPending) return;
    const targets = legalMoves.filter((m) => m.from === from && m.to === to);
    if (!targets.length) return;
    if (targets.some((t) => t.promotion)) {
      setPromotion({ from, to });
      setSelected(from);
      return;
    }
    doMove(from, to, undefined, true);
  }

  function choosePromotion(letter: string) {
    if (!promotion) return;
    doMove(promotion.from, promotion.to, letter);
    setPromotion(null);
  }

  // finished summary — personalized: "شما X را شکست دادید!" (green) when you
  // win, "شما از X شکست خوردید!" (red) when the opponent wins.
  const finished = game?.status === 'finished';
  const aborted = game?.status === 'aborted';
  const mySide = myColor === 'w' ? 'white' : myColor === 'b' ? 'black' : null;
  const theirSide = mySide === 'white' ? 'black' : mySide === 'black' ? 'white' : null;
  const opponentName = theirSide ? game?.players?.[theirSide]?.name ?? 'حریف' : '';
  const iWon =
    finished && mySide !== null && theirSide !== null &&
    game?.result !== 'draw' && game?.result === mySide;
  const iLost =
    finished && mySide !== null && theirSide !== null &&
    (game?.result === 'white' || game?.result === 'black') && game?.result !== mySide;
  const winnerLabel = useMemo(() => {
    if (!game || !finished) return null;
    return RESULT_LABEL[game.result ?? 'draw'] ?? 'پایان';
  }, [game, finished]);

  // finished banner color: green on win, red on loss, amber on draw
  const finishedTone = iLost
    ? 'border-red-300/50 bg-red-50 text-red-700 dark:bg-red-500/15 dark:text-red-300'
    : iWon
      ? 'border-emerald-300/40 bg-emerald-50 text-emerald-700 dark:bg-emerald-500/10 dark:text-emerald-300'
      : 'border-amber-300/40 bg-amber-50 text-amber-700 dark:bg-amber-500/10 dark:text-amber-300';

  // Is the other side the computer? While a move is in flight that means the
  // wait is the engine's own think time (up to its level's budget), not a
  // stuck upload — the banner should say so instead of looking frozen.
  const opponentIsAi = !!(game && myColor && (myColor === 'w' ? game.blackType : game.whiteType) === 'ai');

  // live status text
  const statusText = useMemo(() => {
    if (!game) return '';
    if (mutation.isPending) return opponentIsAi ? 'کامپیوتر در حال فکر کردن…' : 'در حال ثبت حرکت…';
    if (aborted) return 'بازی لغو شد';
    if (finished) {
      const reason = game.resultReason ? RESULT_REASON_LABEL[game.resultReason] ?? game.resultReason : '';
      const suffix = reason ? ` (${reason})` : '';
      let msg: string;
      if (iWon && opponentName) msg = `شما ${opponentName} را شکست دادید!`;
      else if (iLost && opponentName) msg = `شما از ${opponentName} شکست خوردید!`;
      else if (game.result === 'draw') msg = 'بازی مساوی شد';
      else msg = winnerLabel ?? 'پایان';
      return `${msg}${suffix}`;
    }
    if (game.status === 'active') {
      if (drawOfferMine) return 'در انتظار پاسخ حریف به پیشنهاد مساوی…';
      if (inCheck) return isMyTurn ? 'شاه! باید حرکت کنید' : 'شاه!';
      return isMyTurn ? 'نوبت شماست' : `نوبت ${game.turn === 'w' ? 'سفید' : 'سیاه'}`;
    }
    if (game.status === 'waiting') return 'در انتظار حریف…';
    if (game.status === 'paused') return 'اتصال حریف قطع شده — در انتظار بازگشت…';
    return 'در حال همگام‌سازی…';
  }, [game, finished, aborted, inCheck, isMyTurn, winnerLabel, iWon, iLost, opponentName, drawOfferMine, mutation.isPending, opponentIsAi]);

  if (gameQ.isLoading || !game) {
    return (
      <div className="flex min-h-[60vh] items-center justify-center">
        <div className="flex items-center gap-3 text-slate-400">
          <span className="h-6 w-6 animate-spin rounded-full border-2 border-slate-300 border-t-secondary" />
          <span>در حال بارگذاری بازی…</span>
        </div>
      </div>
    );
  }

  const capturedByWhite = capturedBy(moves, 'w'); // pieces white captured
  const capturedByBlack = capturedBy(moves, 'b');

  return (
    <div className="mx-auto max-w-6xl">
      {/* header */}
      <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
        <div>
          <button onClick={() => navigate('/games')} className="mb-1 flex items-center gap-1 text-xs font-bold text-secondary hover:underline">
            <Icon name="chevronRight" size={14} /> بازگشت به مرکز بازی
          </button>
          <h1 className="text-lg font-black sm:text-xl">
            بازی شماره {game.id}
            <span className="mr-2 text-xs font-bold text-slate-400">
              {GAME_MODE_LABEL[game.mode]} · {timeControlLabel(game)}
            </span>
          </h1>
        </div>
        <div className="flex flex-wrap items-center gap-1.5">
          <Button variant="ghost" size="sm" onClick={toggle} title={muted ? 'فعال کردن صدا' : 'قطع صدا'}>
            <Icon name={muted ? 'volumeOff' : 'volume'} size={15} />
            {muted ? 'بی‌صدا' : 'صدا'}
          </Button>
          <Button variant="ghost" size="sm" onClick={() => setFlipped(!flipped)} title="چرخش تخته">
            <Icon name="flip" size={15} /> چرخش
          </Button>
          {game.status === 'active' && isMyTurn && (
            <Button variant="secondary" size="sm" onClick={() => setConfirmAbort(true)} disabled={moves.length > 0} title="لغو بازی (فقط پیش از اولین حرکت)">
              <Icon name="ban" size={15} /> لغو
            </Button>
          )}
          {game.status === 'active' && (
            <>
              {game.movesCount > 0 && drawOfferMine && (
                <Button variant="secondary" size="sm" disabled title="در انتظار پاسخ حریف…">
                  <Icon name="clock" size={15} /> در انتظار پاسخ مساوی
                </Button>
              )}
              {/* A draw must be answered by a human, so it is only offered in
                  friend games, on your own turn. */}
              {game.movesCount > 0 && !game.drawOfferedBy && !opponentIsAi && (
                <Button
                  variant="secondary"
                  size="sm"
                  onClick={() => drawMut.mutate()}
                  disabled={drawMut.isPending || !isMyTurn}
                  title="پیشنهاد مساوی (نوبت شما)"
                >
                  <Icon name="minus" size={15} /> پیشنهاد مساوی
                </Button>
              )}
              <Button variant="danger" size="sm" onClick={() => setConfirmResign(true)}>
                <Icon name="flag" size={15} /> انصراف
              </Button>
            </>
          )}
          {finished && (
            <>
              <Button size="sm" variant="secondary" onClick={() => navigate(`/games/chess/replay/${game.id}`)}>
                <Icon name="play" size={15} /> مشاهده بازپخش
              </Button>
              {!rematchMut.isPending && !gameQ.data?.data.game.rematch_id && (
                <Button size="sm" onClick={() => rematchMut.mutate()}>
                  <Icon name="refresh" size={15} /> بازی مجدد
                </Button>
              )}
            </>
          )}
        </div>
      </div>

      {/* status banner */}
      <div
        className={clsx(
          'mb-3 flex flex-wrap items-center justify-between gap-2 rounded-xl border px-4 py-2 text-sm font-extrabold',
          finished
            ? finishedTone
            : aborted
              ? 'border-slate-300 bg-slate-100 text-slate-500 dark:bg-white/5 dark:text-slate-400'
              : inCheck
                ? 'border-red-300/50 bg-red-50 text-red-600 dark:bg-red-500/10 dark:text-red-400'
                : isMyTurn
                  ? 'border-secondary/40 bg-secondary/5 text-secondary dark:text-secondary'
                  : 'border-slate-200 bg-white text-slate-500 dark:bg-white/5 dark:text-slate-300'
        )}
      >
        <span className="flex items-center gap-2">
          {game.status === 'active' && <span className={clsx('h-2 w-2 rounded-full', isMyTurn ? 'bg-secondary animate-pulse' : 'bg-slate-300')} />}
          <Icon name={finished ? 'trophy' : inCheck ? 'warning' : 'target'} size={16} />
          {statusText}
        </span>
        {drawOfferedToYou && game.status === 'active' && (
          <span className="flex flex-wrap items-center gap-2">
            <span className="text-xs">حریف پیشنهاد مساوی داده است</span>
            <Button size="sm" variant="secondary" onClick={() => drawAnswerMut.mutate(true)} disabled={drawAnswerMut.isPending}>قبول</Button>
            <Button size="sm" variant="ghost" onClick={() => drawAnswerMut.mutate(false)} disabled={drawAnswerMut.isPending}>رد</Button>
          </span>
        )}
        {finished && (
          <span className="flex items-center gap-1.5 text-xs font-bold">
            <Icon name="clock" size={14} />
            {moves.length} حرکت
          </span>
        )}
      </div>

      <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
        {/* board column */}
        <div className="mx-auto w-full max-w-[560px] lg:max-w-none">
          <div className="mb-2">
            <PlayerStrip color="black" game={game} myColor={myColor ?? 'w'} ms={liveMs('black')} active={game.status === 'active' && game.turn === 'b'} captured={capturedByBlack} check={inCheck && game.turn === 'b' && !isMyTurn} />
          </div>
          <ChessBoard
            fen={optimistic?.fen ?? game.currentFen}
            flipped={myColor === 'b' ? !flipped : flipped}
            interactive={isMyTurn && !mutation.isPending}
            selected={selected}
            legalTargets={isMyTurn && !mutation.isPending ? legalTargets : []}
            lastMove={lastMove}
            checkSquare={myKingSq}
            onSquareClick={onSquareClick}
            onMove={onDragMove}
            noAnimate={noAnim}
            className="mx-auto"
            size={560}
          />
          <div className="mt-2">
            <PlayerStrip color="white" game={game} myColor={myColor ?? 'w'} ms={liveMs('white')} active={game.status === 'active' && game.turn === 'w'} captured={capturedByWhite} check={inCheck && game.turn === 'w' && !isMyTurn} />
          </div>
        </div>

        {/* side column: moves */}
        <div className="flex flex-col gap-3">
          <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
            <h3 className="mb-2 flex items-center gap-2 text-sm font-black">
              <Icon name="list" size={15} /> حرکت‌ها
            </h3>
            <div dir="ltr" className="h-64 overflow-y-auto rounded-lg bg-slate-50 p-2 font-mono text-xs dark:bg-black/30 lg:h-72">
              {moves.length === 0 ? (
                <div className="py-10 text-center text-slate-400">هنوز حرکتی انجام نشده</div>
              ) : (
                <table className="w-full">
                  <tbody>
                    {movePairs(moves).map((p) => (
                      <tr key={p.n} className="odd:bg-slate-100/50 dark:odd:bg-white/5">
                        <td className="w-8 px-1 py-0.5 text-slate-400">{p.n}.</td>
                        <td className={clsx('px-1 py-0.5 font-bold', p.w?.check || p.w?.checkmate ? 'text-red-500' : 'text-slate-700 dark:text-slate-200')}>{p.w?.san ?? ''}</td>
                        <td className={clsx('px-1 py-0.5 font-bold', p.b?.check || p.b?.checkmate ? 'text-red-500' : 'text-slate-700 dark:text-slate-200')}>{p.b?.san ?? ''}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </div>
          </div>
        </div>
      </div>

      {/* confirm resign */}
      <Modal open={confirmResign} onClose={() => setConfirmResign(false)} title="انصراف از بازی" size="md">
        <p className="mb-4 text-sm leading-6 text-slate-600 dark:text-slate-300">از بازی منصرف می‌شوید؟ این یعنی تسلیم شدن و حریف برنده می‌شود.</p>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setConfirmResign(false)}>بازگشت</Button>
          <Button variant="danger" onClick={() => { resignMut.mutate(); setConfirmResign(false); }}>انصراف</Button>
        </div>
      </Modal>

      {/* confirm abort */}
      <Modal open={confirmAbort} onClose={() => setConfirmAbort(false)} title="لغو بازی" size="md">
        <p className="mb-4 text-sm leading-6 text-slate-600 dark:text-slate-300">بازی لغو می‌شود (فقط پیش از اولین حرکت ممکن است).</p>
        <div className="flex justify-end gap-2">
          <Button variant="secondary" onClick={() => setConfirmAbort(false)}>بازگشت</Button>
          <Button variant="danger" onClick={() => { abortMut.mutate(); setConfirmAbort(false); }}>لغو بازی</Button>
        </div>
      </Modal>

      {/* promotion picker */}
      <Modal open={!!promotion} onClose={() => setPromotion(null)} title="ترفیع پیاده (انتخاب مهره)" size="md">
        <div className="grid grid-cols-4 gap-3">
          {(['q', 'r', 'b', 'n'] as const).map((letter) => (
            <button
              key={letter}
              onClick={() => choosePromotion(letter)}
              className="flex flex-col items-center gap-1 rounded-xl border border-slate-200 py-4 transition hover:border-secondary hover:bg-secondary/5 dark:border-white/10"
            >
              <PieceSvg ch={myColor === 'w' ? letter.toUpperCase() : letter} style={{ width: 40, height: 40, display: 'block' }} />
              <span className="mt-1 text-xs font-bold text-slate-500">
                {letter === 'q' ? 'وزیر' : letter === 'r' ? 'رخ' : letter === 'b' ? 'فیل' : 'اسب'}
              </span>
            </button>
          ))}
        </div>
      </Modal>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/*  Lobby (new game setup)                                             */
/* ------------------------------------------------------------------ */

function Lobby({ initialMode = 'ai' }: { initialMode?: 'ai' | 'friend' }) {
  const navigate = useNavigate();
  const toast = useToast();
  const qc = useQueryClient();
  const me = useAppSelector((s) => s.auth.user);
  const [mode, setMode] = useState<'ai' | 'friend'>(initialMode);
  const [difficulty, setDifficulty] = useState(3);
  const [aiColor, setAiColor] = useState<'w' | 'b'>('w');
  const [timeControl, setTimeControl] = useState('10+0');
  const [ranked, setRanked] = useState(false);
  const [friendQuery, setFriendQuery] = useState('');
  const [opponent, setOpponent] = useState<MessengerParticipant | null>(null);
  const [friendResults, setFriendResults] = useState<MessengerParticipant[] | null>(null);

  const hubQ = useQuery({ queryKey: ['chess', 'hub'], queryFn: chessApi.hub, staleTime: 30_000 });
  const invQ = useQuery({ queryKey: ['chess', 'invitations'], queryFn: chessApi.invitations, staleTime: 5_000 });

  const hub = hubQ.data?.data;

  // search friend (existing messenger users — same people everywhere)
  useEffect(() => {
    if (!friendQuery.trim() || mode !== 'friend') { setFriendResults(null); return; }
    const t = setTimeout(() => {
      messengerApi.searchUsers(friendQuery).then((r) => {
        const data = (r as unknown as { data: MessengerParticipant[] }).data ?? [];
        setFriendResults(data.filter((u) => u.id !== me?.id).slice(0, 8));
      }).catch(() => setFriendResults([]));
    }, 300);
    return () => clearTimeout(t);
  }, [friendQuery, mode, me?.id]);

  const createMut = useMutation({
    mutationFn: () => {
      const [base, inc] = timeControl.split('+');
      return chessApi.createGame({
        opponentType: mode,
        difficulty: mode === 'ai' ? difficulty : undefined,
        color: mode === 'ai' ? aiColor : undefined,
        opponentId: mode === 'friend' ? opponent?.id : undefined,
        mode: ranked ? 'ranked' : 'casual',
        baseSeconds: Number(base) * 60,
        incrementSeconds: Number(inc),
      });
    },
    onSuccess: (res) => {
      const game = res.data?.game;
      if (game?.id) {
        qc.invalidateQueries({ queryKey: ['chess', 'hub'] });
        navigate(`/games/chess?id=${game.id}`);
      }
      const inv = (res.data as { invitation?: ChessInvitation })?.invitation;
      if (inv) {
        toast.show(`دعوت برای ${opponent ? `${opponent.firstName} ${opponent.lastName}` : 'حریف'} ارسال شد.`);
        qc.invalidateQueries({ queryKey: ['chess', 'invitations'] });
      }
    },
    onError: (e) => toast.show((e as Error).message || 'خطا در شروع بازی.', 'error'),
  });

  const acceptMut = useMutation({
    mutationFn: (id: number) => chessApi.acceptInvitation(id),
    onSuccess: (res) => {
      const game = res.data?.game;
      qc.invalidateQueries({ queryKey: ['chess', 'invitations'] });
      qc.invalidateQueries({ queryKey: ['chess', 'hub'] });
      if (game?.id) navigate(`/games/chess?id=${game.id}`);
    },
    onError: (e) => toast.show((e as Error).message || 'خطا.', 'error'),
  });
  const rejectMut = useMutation({
    mutationFn: (id: number) => chessApi.rejectInvitation(id),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['chess', 'invitations'] }),
  });
  const cancelMut = useMutation({
    mutationFn: (id: number) => chessApi.cancelInvitation(id),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['chess', 'invitations'] }),
  });

  const pending = (invQ.data?.data ?? []).filter((i) => i.status === 'pending');
  const incoming = pending.filter((i) => i.incoming);

  return (
    <div className="mx-auto max-w-5xl">
      <h1 className="mb-1 text-xl font-black sm:text-2xl">شطرنج</h1>
      <p className="mb-6 text-sm text-slate-500 dark:text-slate-400">یک بازی زنده — قوانین، ساعت و نتیجه همگی روی سرور محاسبه می‌شوند.</p>

      <div className="grid gap-5 lg:grid-cols-[1fr_360px]">
        <div className="rounded-2xl border border-slate-200 bg-white p-5 dark:border-white/10 dark:bg-white/5">
          {/* tabs */}
          <div className="mb-5 grid grid-cols-2 gap-1 rounded-xl bg-slate-100 p-1 dark:bg-black/30">
            <button
              onClick={() => { setMode('ai'); setOpponent(null); }}
              className={clsx('flex items-center justify-center gap-2 rounded-lg py-2 text-sm font-extrabold transition', mode === 'ai' ? 'bg-white text-primary shadow dark:bg-white/10 dark:text-white' : 'text-slate-500')}
            >
              <Icon name="chess" size={16} /> بازی با کامپیوتر
            </button>
            <button
              onClick={() => { setMode('friend'); }}
              className={clsx('flex items-center justify-center gap-2 rounded-lg py-2 text-sm font-extrabold transition', mode === 'friend' ? 'bg-white text-primary shadow dark:bg-white/10 dark:text-white' : 'text-slate-500')}
            >
              <Icon name="users" size={16} /> بازی با دوستان
            </button>
          </div>

          {mode === 'ai' && (
            <div className="space-y-5">
              <div>
                <div className="mb-2 text-xs font-black text-slate-400">سطح دشواری</div>
                <div className="grid grid-cols-5 gap-1.5">
                  {[1, 2, 3, 4, 5].map((lvl) => (
                    <button
                      key={lvl}
                      onClick={() => setDifficulty(lvl)}
                      className={clsx('rounded-xl border px-1 py-2.5 text-center text-[11px] font-extrabold transition', difficulty === lvl ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 hover:border-secondary/40 dark:border-white/10 dark:text-slate-400')}
                    >
                      {DIFFICULTY_LABEL[lvl]}
                    </button>
                  ))}
                </div>
              </div>

              <div>
                <div className="mb-2 text-xs font-black text-slate-400">رنگ مهره شما</div>
                <div className="grid grid-cols-2 gap-1.5">
                  <button onClick={() => setAiColor('w')} className={clsx('rounded-xl border px-3 py-2 text-sm font-bold', aiColor === 'w' ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 dark:border-white/10')}>
                    ⚪ سفید (شروع‌کننده)
                  </button>
                  <button onClick={() => setAiColor('b')} className={clsx('rounded-xl border px-3 py-2 text-sm font-bold', aiColor === 'b' ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 dark:border-white/10')}>
                    ⚫ سیاه
                  </button>
                </div>
              </div>
            </div>
          )}

          {mode === 'friend' && (
            <div className="space-y-4">
              <div>
                <div className="mb-2 text-xs font-black text-slate-400">انتخاب حریف (از کاربران سامانه)</div>
                <div className="relative">
                  <Icon name="search" size={16} className="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-slate-400" />
                  <input
                    value={friendQuery}
                    onChange={(e) => setFriendQuery(e.target.value)}
                    placeholder="نام، نام خانوادگی یا نام کاربری…"
                    className="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-3 pr-9 text-sm outline-none focus:border-secondary dark:border-white/10 dark:bg-white/5"
                  />
                </div>
                {friendResults && friendResults.length > 0 && (
                  <div className="mt-2 max-h-56 space-y-1 overflow-y-auto rounded-xl border border-slate-100 p-1.5 dark:border-white/10">
                    {friendResults.map((u) => (
                      <button
                        key={u.id}
                        onClick={() => { setOpponent(u); setFriendResults(null); }}
                        className="flex w-full items-center gap-2.5 rounded-lg px-2 py-2 text-right hover:bg-slate-50 dark:hover:bg-white/5"
                      >
                        <span className="flex h-8 w-8 items-center justify-center rounded-full bg-secondary/15 text-xs font-black text-secondary">{u.firstName?.[0]}</span>
                        <span className="text-sm font-bold">{u.firstName} {u.lastName}</span>
                        <span className="mr-auto text-[10px] text-slate-400">{(ROLE_LABEL as Record<string, string>)[u.role] ?? u.role}</span>
                      </button>
                    ))}
                  </div>
                )}
                {opponent && (
                  <div className="mt-3 flex items-center justify-between rounded-xl bg-secondary/10 px-3 py-2">
                    <span className="text-sm font-bold">حریف: {opponent.firstName} {opponent.lastName}</span>
                    <button onClick={() => setOpponent(null)} className="text-xs text-red-400 hover:underline">حذف</button>
                  </div>
                )}
              </div>
            </div>
          )}

          {/* time control */}
          <div className="mt-5">
            <div className="mb-2 text-xs font-black text-slate-400">زمان بازی</div>
            <div className="grid grid-cols-3 gap-1.5 sm:grid-cols-4">
              {TIME_CONTROLS.map((tc) => (
                <button
                  key={tc.id}
                  onClick={() => setTimeControl(tc.id)}
                  title={tc.name}
                  className={clsx('rounded-lg border px-1 py-2 text-xs font-extrabold', timeControl === tc.id ? 'border-secondary bg-secondary/10 text-secondary' : 'border-slate-200 text-slate-500 hover:border-secondary/30 dark:border-white/10')}
                >
                  {tc.id}
                </button>
              ))}
            </div>
          </div>

          {/* mode + start */}
          <div className="mt-5 flex flex-wrap items-center justify-between gap-3">
            <div className="flex items-center gap-2">
              <input
                type="checkbox"
                id="ranked"
                checked={ranked}
                onChange={(e) => setRanked(e.target.checked)}
                disabled={!hub?.chess.rankedEnabled}
                className="h-4 w-4 accent-secondary"
              />
              <label htmlFor="ranked" className="text-xs font-bold text-slate-500">
                بازی رتبه‌بندی (تغییر امتیاز الو)
              </label>
            </div>
            <Button
              onClick={() => createMut.mutate()}
              loading={createMut.isPending}
              disabled={(mode === 'friend' && !opponent) || (ranked && !hub?.chess.rankedEnabled)}
            >
              {mode === 'ai' ? (
                <>شروع بازی با کامپیوتر <Icon name="chess" size={16} /></>
              ) : (
                <>ارسال دعوت بازی <Icon name="send" size={15} /></>
              )}
            </Button>
          </div>
        </div>

        {/* invitations + active */}
        <div className="space-y-4">
          {incoming.length > 0 && (
            <div className="rounded-2xl border border-secondary/30 bg-secondary/5 p-4">
              <h3 className="mb-2 flex items-center gap-2 text-sm font-black text-secondary">
                <Icon name="bell" size={15} /> دعوت‌های دریافتی
              </h3>
              <div className="space-y-2">
                {incoming.map((inv) => (
                  <div key={inv.id} className="rounded-xl border border-slate-200 bg-white p-3 dark:border-white/10 dark:bg-white/5">
                    <div className="mb-1 flex items-center gap-2 text-sm font-extrabold">
                      <span className="flex h-7 w-7 items-center justify-center rounded-full bg-secondary/15 text-[11px] text-secondary">{invSenderName(inv)?.[0] ?? '؟'}</span>
                      {invSenderName(inv)}
                    </div>
                    <div className="mb-2 text-[11px] text-slate-400">
                      {GAME_MODE_LABEL[inv.mode]} · {timeControlLabel(inv)}
                      {inv.message ? <div className="mt-0.5 text-slate-500">{inv.message}</div> : null}
                    </div>
                    <div className="flex gap-1.5">
                      <Button size="sm" onClick={() => acceptMut.mutate(inv.id)} disabled={acceptMut.isPending}>
                        <Icon name="check" size={13} /> پذیرش
                      </Button>
                      <Button size="sm" variant="ghost" onClick={() => rejectMut.mutate(inv.id)}>رد</Button>
                    </div>
                  </div>
                ))}
              </div>
            </div>
          )}

          {pending.filter((i) => !i.incoming).length > 0 && (
            <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
              <h3 className="mb-2 flex items-center gap-2 text-sm font-black">
                <Icon name="clock" size={15} /> دعوت‌های ارسال‌شده
              </h3>
              <div className="space-y-2">
                {pending.filter((i) => !i.incoming).map((inv) => (
                  <div key={inv.id} className="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-xs dark:bg-black/20">
                    <span className="font-bold">{invSenderName(inv)} ← {INVITATION_STATUS_LABEL.pending}</span>
                    <button onClick={() => cancelMut.mutate(inv.id)} className="flex items-center gap-1 text-red-400 hover:underline">
                      <Icon name="x" size={12} /> لغو
                    </button>
                  </div>
                ))}
              </div>
            </div>
          )}

          <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
            <h3 className="mb-2 flex items-center gap-2 text-sm font-black">
              <Icon name="award" size={15} /> بازی‌های اخیر شما
            </h3>
            {hub && hub.recentGames.length === 0 ? (
              <p className="py-6 text-center text-xs text-slate-400">هنوز بازی‌ای انجام نداده‌اید.</p>
            ) : (
              <div className="space-y-2">
                {hub?.recentGames.slice(0, 4).map((g) => (
                  <button
                    key={g.id}
                    onClick={() => navigate(`/games/chess/replay/${g.id}`)}
                    className="flex w-full items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-left text-xs dark:bg-black/20 hover:bg-slate-100 dark:hover:bg-white/5"
                  >
                    <span className="font-bold text-slate-600 dark:text-slate-300">#{g.id} · {g.players.white.name} vs {g.players.black.name}</span>
                    <span className="text-slate-400">{RESULT_LABEL[g.result ?? ''] ?? g.result} · {g.movesCount}m</span>
                  </button>
                ))}
              </div>
            )}
          </div>

          <div className="flex flex-wrap gap-2">
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/history')}><Icon name="clock" size={14} /> تاریخچه</Button>
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/leaderboard')}><Icon name="trophy" size={14} /> رتبه‌بندی</Button>
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/profile')}><Icon name="chart" size={14} /> پروفایل من</Button>
            <Button variant="secondary" size="sm" onClick={() => navigate('/games/chess/achievements')}><Icon name="award" size={14} /> دستاوردها</Button>
          </div>
        </div>
      </div>
    </div>
  );
}

/* ------------------------------------------------------------------ */
/*  Play page                                                          */
/* ------------------------------------------------------------------ */

export default function ChessPlay() {
  const [params] = useSearchParams();
  const rawId = params.get('id');
  const gameId = rawId ? Number(rawId) : null;

  if (gameId && Number.isFinite(gameId)) {
    return <GameScreen key={gameId} gameId={gameId} />;
  }
  return <Lobby key={params.get('tab') ?? 'ai'} initialMode={params.get('tab') === 'friend' ? 'friend' : 'ai'} />;
}