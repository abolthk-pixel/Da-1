import { memo, useEffect, useLayoutEffect, useMemo, useRef, useState } from 'react';
import clsx from 'clsx';
import { boardFromFen, squareToCoords, coordsToSquare } from '@/constants/chess';
import { PieceSvg, pieceSvgHtml } from './PieceSvg';

export interface LegalTarget {
  from: string;
  to: string;
  capture: boolean;
  promotion: boolean;
}

interface ChessBoardProps {
  fen: string;
  /** true = black at the bottom (board flipped 180°) */
  flipped?: boolean;
  interactive?: boolean;
  selected?: string | null;
  legalTargets?: LegalTarget[];
  lastMove?: { from: string; to: string } | null;
  /** square of the king in check (highlighted red) */
  checkSquare?: string | null;
  onSquareClick?: (sq: string) => void;
  /** fires on drag&drop release over a legal destination (skips selection flow) */
  onMove?: (from: string, to: string) => void;
  /**
   * One-shot: when the next FEN diff contains this exact from→to move, apply it
   * instantly instead of gliding (the user already dragged the piece there).
   * Cleared internally as soon as it has been consumed or replaced.
   */
  noAnimate?: { from: string; to: string } | null;
  className?: string;
  /** upper bound for the board width (px); the board fits its container and is capped at this */
  size?: number;
  coordinates?: boolean;
  /** how long pieces take to glide (ms). 0 disables. */
  moveDuration?: number;
}

const FILE_LABELS = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];

interface DragState {
  pointerId: number;
  from: string;
  piece: string;
  startX: number;
  startY: number;
  moved: boolean;
  ghost: HTMLElement | null;
  fromCell: HTMLElement | null;
}

/**
 * Pure chessboard renderer (no rules inside — legality always comes from the
 * server and is passed in as `legalTargets`). RTL-safe: the board wrapper is
 * dir=ltr so files run a→h exactly as a physical board.
 *
 * - Fits its container (aspect-square, measured live) so it never overflows
 *   or needs horizontal scrolling on any viewport.
 * - Move animation: on FEN changes previous and next boards are diffed;
 *   clearly-moved pieces replay as gliding "ghost" boxes over the new board
 *   via the Web Animations API — no layout jank, works at any size & under
 *   flip. Captured pieces fade + shrink in place; castling slides both king
 *   and rook; multi-piece jumps (new game / replay jump) are skipped.
 * - Drag & drop: hold the LEFT button on one of your pieces (any piece that
 *   has legal targets) and release over a destination; a ghost follows the
 *   pointer and the move is submitted through `onMove`. Tap/click still does
 *   select-then-move. A move that was *dragged* is placed instantly (no
 *   glide) — pass the same pair via `noAnimate`.
 */
function ChessBoardBase({
  fen,
  flipped = false,
  interactive = false,
  selected,
  legalTargets = [],
  lastMove,
  checkSquare,
  onSquareClick,
  onMove,
  noAnimate,
  className,
  size = 560,
  coordinates = true,
  moveDuration = 260,
}: ChessBoardProps) {
  const wrapRef = useRef<HTMLDivElement>(null);

  /* Live-measured width so all glyph/dot sizes track the real container. */
  const [box, setBox] = useState(size);
  useLayoutEffect(() => {
    const el = wrapRef.current;
    if (!el) return;
    const measure = () => setBox(el.clientWidth || size);
    measure();
    const ro = new ResizeObserver(measure);
    ro.observe(el);
    return () => ro.disconnect();
  }, [size]);

  const board = useMemo(() => boardFromFen(fen), [fen]);
  const sq = box / 8;

  const cells = useMemo(() => {
    const out: { file: number; rankIndex: number; sq: string; piece: string | null; color: 'light' | 'dark' }[] = [];
    for (let row = 0; row < 8; row++) {
      for (let col = 0; col < 8; col++) {
        const file = flipped ? 7 - col : col;
        const rankIndex = flipped ? 7 - row : row;
        const sqName = coordsToSquare(file, rankIndex);
        const piece = board[rankIndex]?.[file] ?? null;
        out.push({ file, rankIndex, sq: sqName, piece, color: (file + (8 - rankIndex)) % 2 === 1 ? 'dark' : 'light' });
      }
    }
    return out;
  }, [board, flipped]);

  const targetsByFrom = useMemo(() => {
    const map = new Map<string, Map<string, LegalTarget>>();
    for (const t of legalTargets) {
      if (!map.has(t.from)) map.set(t.from, new Map());
      map.get(t.from)!.set(t.to, t);
    }
    return map;
  }, [legalTargets]);

  /* ------------------------------------------------------------------ */
  /*  Piece slide animation (FLIP via Web Animations API)                */
  /* ------------------------------------------------------------------ */
  const prevFlatRef = useRef<string[] | null>(null);
  const animPairsRef = useRef<{ from: string; to: string; piece: string }[]>([]);
  const animCapturedRef = useRef<{ sq: string; ch: string }[]>([]);
  const animIdRef = useRef(0);
  const [hiddenTo, setHiddenTo] = useState<Set<string>>(() => new Set());

  const flat = useMemo(() => {
    const out: string[] = [];
    for (let r = 0; r < 8; r++) {
      for (let f = 0; f < 8; f++) out.push(board[r]?.[f] ?? '');
    }
    return out;
  }, [board]);

  /* one-shot drag-suppression mirror */
  const noAnimateRef = useRef<{ from: string; to: string } | null>(null);
  const prevNoAnimateRef = useRef<{ from: string; to: string } | null>(null);
  if (noAnimate !== prevNoAnimateRef.current) {
    prevNoAnimateRef.current = noAnimate ?? null;
    if (noAnimate) noAnimateRef.current = noAnimate;
  }

  /* Render-phase detection (before paint): when the FEN changes we pair the
     moved pieces BEFORE the browser draws the new board, so the arriving
     piece's icon is hidden from the very first frame and only becomes visible
     when its ghost finishes gliding. */
  if (prevFlatRef.current !== flat) {
    const prev = prevFlatRef.current;
    prevFlatRef.current = flat;
    if (prev && moveDuration > 0) {
      const diff = diffMovingPieces(prev, flat);
      let pairs = diff.pairs;
      // A move the user just dragged: apply instantly, no glide.
      const skip = noAnimateRef.current;
      if (skip) {
        noAnimateRef.current = null;
        pairs = pairs.filter((p) => !(p.from === skip.from && p.to === skip.to));
      }
      animPairsRef.current = pairs;
      animCapturedRef.current = diff.captured;
      animIdRef.current += 1;
      if (pairs.length > 0 && pairs.length <= 2) {
        setHiddenTo(new Set(pairs.map((p) => p.to)));
      } else if (pairs.length > 2) {
        // multi-piece jump (new game / replay jump) — nothing to animate
        setHiddenTo(new Set());
      }
    }
  }

  useEffect(() => {
    const host = wrapRef.current;
    if (!host) return;

    const pairs = animPairsRef.current;
    const captured = animCapturedRef.current;
    animPairsRef.current = [];
    animCapturedRef.current = [];
    if ((pairs.length === 0 && captured.length === 0) || moveDuration <= 0) return;

    const token = animIdRef.current;
    const sqEl = (s: string) => host.querySelector<HTMLElement>(`[aria-label="${s}"]`);
    const hostRect = host.getBoundingClientRect();
    const fromCell = sqEl(coordsToSquare(0, 0));
    const cellW = fromCell ? fromCell.getBoundingClientRect().width : box / 8;
    const cellH = fromCell ? fromCell.getBoundingClientRect().height : box / 8;

    let remaining = pairs.length;
    const done = () => {
      remaining -= 1;
      // reveal the real piece exactly when the last ghost lands
      if (remaining === 0 && token === animIdRef.current) setHiddenTo(new Set());
    };

    for (const p of pairs) {
      const a = sqEl(p.from);
      const b = sqEl(p.to);
      if (!a || !b) {
        done();
        continue;
      }
      const ar = a.getBoundingClientRect();
      const br = b.getBoundingClientRect();
      const ghost = document.createElement('span');
      ghost.innerHTML = pieceSvgHtml(p.piece, Math.round(cellW * 0.95));
      ghost.style.cssText = pieceGhostStyle(cellW, cellH);
      host.appendChild(ghost);
      // The ghost box sits exactly over the source cell and glides to the
      // target cell; its glyph is flex-centered like the real pieces, so the
      // glide is pixel-aligned with both the departure and the landing.
      const x0 = ar.left - hostRect.left;
      const y0 = ar.top - hostRect.top;
      const dx = br.left - ar.left;
      const dy = br.top - ar.top;
      ghost.animate(
        [
          { transform: `translate(${x0}px, ${y0}px)` },
          { transform: `translate(${x0 + dx}px, ${y0 + dy}px)` },
        ],
        { duration: moveDuration, easing: 'cubic-bezier(.35,.2,.25,1)' }
      ).finished
        .then(() => {
          ghost.remove();
          done();
        })
        .catch(() => {
          ghost.remove();
          done();
        });
    }

    // Captured pieces: fade + shrink where they stood.
    const capDur = Math.max(120, Math.round(moveDuration * 0.8));
    for (const cap of captured) {
      const cell = sqEl(cap.sq);
      if (!cell) continue;
      const cr = cell.getBoundingClientRect();
      const ghost = document.createElement('span');
      ghost.innerHTML = pieceSvgHtml(cap.ch, Math.round(cellW * 0.95));
      ghost.style.cssText = pieceGhostStyle(cellW, cellH);
      host.appendChild(ghost);
      const x = cr.left - hostRect.left;
      const y = cr.top - hostRect.top;
      ghost.animate(
        [
          { transform: `translate(${x}px, ${y}px) scale(1)`, opacity: 1 },
          { transform: `translate(${x}px, ${y}px) scale(0.25)`, opacity: 0 },
        ],
        { duration: capDur, easing: 'cubic-bezier(.4,0,1,1)', fill: 'forwards' }
      ).finished.then(() => ghost.remove()).catch(() => ghost.remove());
    }
  }, [flat, box, moveDuration]);

  /* ------------------------------------------------------------------ */
  /*  Drag & drop (pointer events — left button / touch / pen)          */
  /* ------------------------------------------------------------------ */
  const dragRef = useRef<DragState | null>(null);
  const suppressClickRef = useRef(false);

  const cellFromPoint = (clientX: number, clientY: number): string | null => {
    const host = wrapRef.current;
    if (!host) return null;
    const el = document.elementFromPoint(clientX, clientY);
    const cell = el?.closest?.('[aria-label]');
    return cell?.getAttribute('aria-label') ?? null;
  };

  const makeGhost = (piece: string): HTMLElement => {
    const host = wrapRef.current!;
    const rect = host.getBoundingClientRect();
    const cw = rect.width / 8;
    const el = document.createElement('span');
    el.innerHTML = pieceSvgHtml(piece, Math.round(cw * 0.95));
    el.style.cssText = pieceGhostStyle(cw, cw);
    host.appendChild(el);
    return el;
  };

  const placeGhost = (el: HTMLElement | null, clientX: number, clientY: number) => {
    if (!el) return;
    const host = wrapRef.current;
    if (!host) return;
    const rect = host.getBoundingClientRect();
    const cw = rect.width / 8;
    el.style.transform = `translate(${clientX - rect.left - cw / 2}px, ${clientY - rect.top - cw / 2}px)`;
  };

  const cleanupDrag = (d: DragState) => {
    d.ghost?.remove();
    if (d.fromCell) {
      const span = d.fromCell.querySelector('span');
      if (span) span.style.opacity = '';
    }
    if (d.fromCell && d.fromCell.hasPointerCapture?.(d.pointerId)) {
      try {
        d.fromCell.releasePointerCapture(d.pointerId);
      } catch {
        /* already released */
      }
    }
  };

  const startDrag = (cell: HTMLElement, sqName: string, piece: string, e: React.PointerEvent) => {
    if (dragRef.current) cleanupDrag(dragRef.current);
    dragRef.current = {
      pointerId: e.pointerId,
      from: sqName,
      piece,
      startX: e.clientX,
      startY: e.clientY,
      moved: false,
      ghost: null,
      fromCell: cell,
    };
    try {
      cell.setPointerCapture(e.pointerId);
    } catch {
      /* capture is a nicety */
    }
    // Legal dots are shown from the local targets map while dragging — no
    // need to round-trip a selection through the parent here.
  };

  const endDrag = (e: React.PointerEvent) => {
    const d = dragRef.current;
    if (!d || d.pointerId !== e.pointerId) return;
    dragRef.current = null;
    const wasMoved = d.moved;
    cleanupDrag(d);

    if (!wasMoved) return; // plain click → normal onClick path handles it
    suppressClickRef.current = true;

    const target = cellFromPoint(e.clientX, e.clientY);
    if (target && target !== d.from && targetsByFrom.get(d.from)?.has(target)) {
      if (onMove) {
        onMove(d.from, target);
      } else {
        // fallback: drive through the click flow by selecting the source first
        onSquareClick?.(d.from);
        onSquareClick?.(target);
      }
    }
    // A drag may or may not produce a synthetic click afterwards; make sure the
    // suppression flag cannot swallow a later legitimate tap.
    window.setTimeout(() => {
      suppressClickRef.current = false;
    }, 300);
  };

  const handleClick = (sqName: string) => {
    if (suppressClickRef.current) {
      suppressClickRef.current = false;
      return;
    }
    if (!interactive) return;
    onSquareClick?.(sqName);
  };

  return (
    <div
      dir="ltr"
      ref={wrapRef}
      className={clsx('select-none relative rounded-xl overflow-hidden shadow-xl ring-1 ring-slate-900/10 dark:ring-white/10', className)}
      style={{ width: '100%', maxWidth: size, aspectRatio: '1 / 1' }}
    >
      <div className="grid h-full w-full grid-cols-8 grid-rows-8">
        {cells.map((c) => {
          const from = dragRef.current?.from ?? selected ?? '';
          const targets = targetsByFrom.get(from)?.get(c.sq);
          const isTarget = !!targets;
          const isSelected = selected === c.sq || dragRef.current?.from === c.sq;
          const isLast = lastMove && (lastMove.from === c.sq || lastMove.to === c.sq);
          const isCheck = checkSquare === c.sq;
          const draggable = interactive && !!c.piece && targetsByFrom.has(c.sq);
          const clickable = interactive && (c.piece !== null || isTarget);

          return (
            <div
              key={c.sq}
              role={clickable ? 'button' : undefined}
              aria-label={c.sq}
              tabIndex={clickable ? 0 : undefined}
              onClick={() => handleClick(c.sq)}
              onKeyDown={(e) => {
                if (clickable && (e.key === 'Enter' || e.key === ' ')) {
                  e.preventDefault();
                  handleClick(c.sq);
                }
              }}
              onPointerDown={(e) => {
                if (!draggable) return;
                if (e.pointerType === 'mouse' && e.button !== 0) return;
                startDrag(e.currentTarget, c.sq, c.piece!, e);
              }}
              onPointerMove={(e) => {
                const d = dragRef.current;
                if (!d || d.pointerId !== e.pointerId) return;
                const dx = e.clientX - d.startX;
                const dy = e.clientY - d.startY;
                if (!d.moved && Math.hypot(dx, dy) < 5) return;
                if (!d.moved) {
                  d.moved = true;
                  d.ghost = makeGhost(d.piece);
                  const span = e.currentTarget.querySelector('span');
                  if (span) span.style.opacity = '0';
                }
                placeGhost(d.ghost, e.clientX, e.clientY);
              }}
              onPointerUp={endDrag}
              onPointerCancel={(e) => {
                const d = dragRef.current;
                if (d && d.pointerId === e.pointerId) {
                  dragRef.current = null;
                  cleanupDrag(d);
                }
              }}
              style={{ touchAction: draggable ? 'none' : undefined }}
              className={clsx(
                'relative flex items-center justify-center',
                c.color === 'light'
                  ? 'bg-[#f0d9b5]'
                  : 'bg-[#b58863]',
                isSelected && 'after:absolute after:inset-0 after:bg-yellow-300/40',
                isLast && 'after:absolute after:inset-0 after:bg-yellow-300/25',
                isCheck && 'ring-4 ring-inset ring-red-500/80 animate-[checkPulse_1s_ease-in-out_infinite]',
                interactive && clickable && 'cursor-pointer',
                interactive && (c.piece !== null || isTarget) && 'hover:brightness-105'
              )}
            >
              {c.piece && (
                <span
                  className="block leading-none"
                  style={{
                    // Hidden while its ghost is still gliding to this square.
                    visibility: hiddenTo.has(c.sq) ? 'hidden' : undefined,
                  }}
                >
                  <PieceSvg ch={c.piece} style={{ width: sq * 0.95, height: sq * 0.95, display: 'block' }} />
                </span>
              )}

              {/* legal-move hints */}
              {isTarget && !targets.capture && (
                <span className="pointer-events-none absolute rounded-full bg-black/20 dark:bg-white/30" style={{ width: sq * 0.3, height: sq * 0.3 }} />
              )}
              {isTarget && targets.capture && (
                <span className="pointer-events-none absolute rounded-full border-4 border-black/25 dark:border-white/40" style={{ width: sq * 0.95, height: sq * 0.95 }} />
              )}

              {/* coordinates */}
              {coordinates && (
                <>
                  {c.rankIndex === 7 && (
                    <span
                      dir="ltr"
                      className={clsx(
                        'pointer-events-none absolute bottom-0.5 font-mono text-[10px] font-bold leading-none',
                        c.color === 'light' ? 'text-[#b58863]' : 'text-[#f0d9b5]',
                        c.file === 0 ? 'left-1' : c.file === 7 ? 'right-1' : 'hidden'
                      )}
                    >
                      {FILE_LABELS[c.file]}
                    </span>
                  )}
                  {c.file === 0 && (
                    <span
                      dir="ltr"
                      className={clsx(
                        'pointer-events-none absolute top-0.5 font-mono text-[10px] font-bold leading-none',
                        c.color === 'light' ? 'text-[#b58863]' : 'text-[#f0d9b5]',
                        c.rankIndex === 0 ? 'hidden' : ''
                      )}
                    >
                      {8 - c.rankIndex}
                    </span>
                  )}
                </>
              )}
            </div>
          );
        })}
      </div>
    </div>
  );
}

/** Shared ghost styling (absolute flex-centered box over a square). */
function pieceGhostStyle(cellW: number, cellH: number): string {
  return [
    'position:absolute',
    'left:0',
    'top:0',
    `width:${cellW}px`,
    `height:${cellH}px`,
    'z-index:30',
    'pointer-events:none',
    'display:flex',
    'align-items:center',
    'justify-content:center',
    'will-change:transform',
  ].join(';');
}

/**
 * Diff two flat 64-cell boards (row-major, char or '') and return the clear
 * piece transfers plus the captured pieces (vanished without a mover).
 * Matches same-piece-type by nearest distance first, which handles captures,
 * castling and en passant correctly; promotions pair the vanished pawn with
 * the new piece of the same colour.
 */
function diffMovingPieces(prev: string[], cur: string[]): { pairs: { from: string; to: string; piece: string }[]; captured: { sq: string; ch: string }[] } {
  const removed: { idx: number; ch: string }[] = [];
  const added: { idx: number; ch: string }[] = [];
  for (let i = 0; i < 64; i++) {
    if (prev[i] && prev[i] !== cur[i]) removed.push({ idx: i, ch: prev[i] });
    if (cur[i] && cur[i] !== prev[i]) added.push({ idx: i, ch: cur[i] });
  }
  if (removed.length === 0 || added.length === 0) return { pairs: [], captured: [] };

  const idxToSq = (i: number) => {
    const file = i % 8;
    const rank = Math.floor(i / 8); // 0 = rank 8 (matches boardFromFen + coordsToSquare)
    return coordsToSquare(file, rank);
  };
  const dist = (a: number, b: number) => Math.abs((a % 8) - (b % 8)) + Math.abs(Math.floor(a / 8) - Math.floor(b / 8));

  const pairs: { from: string; to: string; piece: string }[] = [];
  const usedA = new Set<number>();
  const usedB = new Set<number>();

  // 1) same char transfers, nearest first
  for (const r of removed) {
    let best: number | null = null;
    let bestD = Infinity;
    for (const a of added) {
      if (usedA.has(a.idx) || usedB.has(r.idx)) continue;
      if (a.ch !== r.ch) continue;
      const d = dist(r.idx, a.idx);
      if (d < bestD) {
        bestD = d;
        best = a.idx;
      }
    }
    if (best !== null) {
      pairs.push({ from: idxToSq(r.idx), to: idxToSq(best), piece: r.ch });
      usedA.add(best);
      usedB.add(r.idx);
    }
  }

  // 2) promotions: an unmoved pawn left and a same-colour piece appeared
  const pawnLeft = removed.filter((r) => !usedB.has(r.idx) && (r.ch === 'P' || r.ch === 'p'));
  const promoArrived = added.filter((a) => !usedA.has(a.idx));
  for (const p of pawnLeft) {
    let best: number | null = null;
    let bestD = Infinity;
    for (const a of promoArrived) {
      const sameColor = (a.ch === a.ch.toUpperCase()) === (p.ch === p.ch.toUpperCase());
      if (!sameColor) continue;
      const d = dist(p.idx, a.idx);
      if (d < bestD) {
        bestD = d;
        best = a.idx;
      }
    }
    if (best !== null) {
      pairs.push({ from: idxToSq(p.idx), to: idxToSq(best), piece: p.ch });
      usedB.add(p.idx);
      usedA.add(best);
    }
  }

  // 3) whatever vanished without a matching arrival is a captured piece
  const captured = removed
    .filter((r) => !usedB.has(r.idx))
    .map((r) => ({ sq: idxToSq(r.idx), ch: r.ch }));

  return { pairs, captured };
}

export const ChessBoard = memo(ChessBoardBase);
