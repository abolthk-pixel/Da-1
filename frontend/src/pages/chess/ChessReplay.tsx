import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useQuery } from '@tanstack/react-query';
import { chessApi } from '@/api/chess';
import { ChessBoard } from '@/components/chess/ChessBoard';
import { Button } from '@/components/ui/Button';
import { Icon } from '@/components/icons/Icon';
import { GAME_MODE_LABEL, RESULT_LABEL, RESULT_REASON_LABEL, timeControlLabel, toJalaliTime } from '@/constants/chess';
import { findKingFromFen } from '@/pages/chess/chessReplayUtils';
import clsx from 'clsx';

export default function ChessReplay() {
  const { id } = useParams();
  const navigate = useNavigate();
  const gameId = Number(id);
  const [step, setStep] = useState(0); // 0 = start, n = after n plies
  const [playing, setPlaying] = useState(false);
  const timerRef = useRef<number | null>(null);

  const { data, isLoading } = useQuery({
    queryKey: ['chess', 'replay', gameId],
    queryFn: () => chessApi.replay(gameId),
    enabled: Number.isFinite(gameId),
  });

  const game = data?.data.game;
  const moves = data?.data.moves ?? [];
  const pgn = data?.data.pgn ?? '';
  const totalPlies = moves.length;

  useEffect(() => {
    setStep(0);
    setPlaying(false);
  }, [gameId, totalPlies]);

  useEffect(() => {
    if (playing) {
      timerRef.current = window.setInterval(() => {
        setStep((s) => {
          if (s >= totalPlies) {
            setPlaying(false);
            return s;
          }
          return s + 1;
        });
      }, 700);
    }
    return () => {
      if (timerRef.current) window.clearInterval(timerRef.current);
    };
  }, [playing, totalPlies]);

  const atStart = step === 0;
  const atEnd = step >= totalPlies;

  const fen = useMemo(() => {
    if (!moves.length) return game?.initialFen ?? game?.currentFen ?? '';
    if (step === 0) return game?.initialFen ?? moves[0].fenAfter ?? '';
    return moves[Math.min(step, totalPlies) - 1].fenAfter ?? game?.currentFen ?? '';
  }, [moves, step, totalPlies, game]);

  const lastMove = useMemo(() => {
    if (step === 0 || !moves.length) return null;
    const m = moves[step - 1];
    return { from: m.fromSquare, to: m.toSquare };
  }, [moves, step]);

  // side to move at this step, for the check highlight
  const turnAtStep = useMemo(() => {
    if (!game) return 'w';
    if (step === 0) return game.turn === 'w' ? 'w' : 'b';
    const afterFen = moves[Math.min(step, totalPlies) - 1].fenAfter;
    return (afterFen?.split(' ')[1] ?? 'w') as 'w' | 'b';
  }, [game, moves, step, totalPlies]);

  const checkSq = useMemo(() => {
    // a king is highlighted only if a move was made that gives check AND we
    // are standing after that move
    if (step > 0) {
      const m = moves[step - 1];
      if (m.check) return findKingFromFen(m.fenAfter, m.color === 'w' ? 'b' : 'w');
    }
    return null;
  }, [moves, step]);

  const pairs = useMemo(() => {
    const out: { n: number; w?: (typeof moves)[number]; b?: (typeof moves)[number] }[] = [];
    moves.forEach((m, i) => {
      const idx = Math.floor(i / 2);
      if (!out[idx]) out[idx] = { n: idx + 1 };
      if (m.color === 'w') out[idx].w = m;
      else out[idx].b = m;
    });
    return out;
  }, [moves]);

  const jump = useCallback((to: number) => setStep(Math.max(0, Math.min(to, totalPlies))), [totalPlies]);

  if (isLoading || !game) {
    return (
      <div className="flex min-h-[60vh] items-center justify-center">
        <div className="flex items-center gap-3 text-slate-400">
          <span className="h-6 w-6 animate-spin rounded-full border-2 border-slate-300 border-t-secondary" />
          <span>در حال بارگذاری بازپخش…</span>
        </div>
      </div>
    );
  }

  return (
    <div className="mx-auto max-w-5xl">
      <button onClick={() => navigate('/games/chess/history')} className="mb-1 flex items-center gap-1 text-xs font-bold text-secondary hover:underline">
        <Icon name="chevronRight" size={14} /> بازگشت به تاریخچه
      </button>
      <h1 className="mb-1 text-lg font-black sm:text-xl">بازپخش بازی #{game.id}</h1>
      <p className="mb-4 text-xs text-slate-500">
        {game.players.white.name} (سفید) در برابر {game.players.black.name} (سیاه) · {GAME_MODE_LABEL[game.mode]} · {timeControlLabel(game)} · {toJalaliTime(game.finishedAt)}
        {game.result && <span className="font-black"> · {RESULT_LABEL[game.result]} ({RESULT_REASON_LABEL[game.resultReason ?? ''] ?? game.resultReason})</span>}
      </p>

      <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_340px]">
        <div>
          <ChessBoard
            fen={fen}
            flipped={false}
            lastMove={lastMove}
            checkSquare={checkSq}
            className="mx-auto"
            size={Math.min(540, typeof window !== 'undefined' ? window.innerWidth - 48 : 540)}
          />

          {/* replay controls */}
          <div className="mt-4 flex items-center justify-center gap-1.5">
            <Button variant="secondary" size="sm" onClick={() => jump(0)} disabled={atStart} title="اولین حرکت"><Icon name="chevronsUp" size={14} /></Button>
            <Button variant="secondary" size="sm" onClick={() => jump(step - 1)} disabled={atStart} title="قبلی"><Icon name="chevronRight" size={14} /></Button>
            <Button
              size="sm"
              onClick={() => {
                if (atEnd) jump(0);
                setPlaying((p) => !p);
              }}
              title={playing ? 'توقف' : 'پخش خودکار'}
            >
              <Icon name={playing ? 'pause' : atEnd ? 'refresh' : 'play'} size={14} />
            </Button>
            <Button variant="secondary" size="sm" onClick={() => jump(step + 1)} disabled={atEnd} title="بعدی"><Icon name="chevronLeft" size={14} /></Button>
            <Button variant="secondary" size="sm" onClick={() => jump(totalPlies)} disabled={atEnd} title="آخرین حرکت"><Icon name="arrowDown" size={14} className="rotate-180" /></Button>
            <span className="mr-2 rounded-lg bg-slate-100 px-2 py-1 text-[11px] font-mono font-bold text-slate-500 dark:bg-white/10">
              {step} / {totalPlies}
            </span>
          </div>
        </div>

        <div className="space-y-3">
          {/* move list */}
          <div className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
            <h3 className="mb-2 text-sm font-black">حرکت‌ها</h3>
            <div dir="ltr" className="h-72 overflow-y-auto rounded-lg bg-slate-50 p-2 font-mono text-xs dark:bg-black/30">
              {pairs.length === 0 ? (
                <div className="py-10 text-center text-slate-400">حرکتی ثبت نشده</div>
              ) : (
                <table className="w-full">
                  <tbody>
                    {pairs.map((p) => {
                      const donePlies = p.w ? (p.w.moveNumber ?? 0) : 0;
                      const activePair = step >= donePlies - (p.b ? 1 : 0) && step <= donePlies;
                      return (
                        <tr
                          key={p.n}
                          className={clsx('cursor-pointer rounded odd:bg-slate-100/60 dark:odd:bg-white/5', activePair && 'bg-secondary/10')}
                          onClick={() => {
                            if (p.b) jump(p.b.moveNumber);
                            else if (p.w) jump(p.w.moveNumber);
                          }}
                        >
                          <td className="w-8 px-1 py-1 text-slate-400">{p.n}.</td>
                          <td className={clsx('px-1 py-1 font-bold', p.w?.check || p.w?.checkmate ? 'text-red-500' : 'text-slate-700 dark:text-slate-200')}>{p.w?.san ?? ''}</td>
                          <td className={clsx('px-1 py-1 font-bold', p.b?.check || p.b?.checkmate ? 'text-red-500' : 'text-slate-700 dark:text-slate-200')}>{p.b?.san ?? ''}</td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              )}
            </div>
          </div>

          {/* PGN */}
          <details className="rounded-2xl border border-slate-200 bg-white p-4 dark:border-white/10 dark:bg-white/5">
            <summary className="flex cursor-pointer items-center gap-2 text-sm font-black">
              <Icon name="copy" size={14} /> PGN
            </summary>
            <textarea
              dir="ltr"
              readOnly
              value={pgn}
              onFocus={(e) => e.target.select()}
              className="mt-3 h-40 w-full resize-none rounded-lg bg-slate-50 p-2 font-mono text-[10px] leading-4 text-slate-600 outline-none dark:bg-black/30 dark:text-slate-300"
            />
          </details>
        </div>
      </div>
    </div>
  );
}