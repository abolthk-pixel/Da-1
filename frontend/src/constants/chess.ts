/**
 * Persian labels + shared display helpers for the Chess platform.
 *
 * The backend is the single source of truth for rules, clocks and results;
 * this file only holds *display* constants (labels, unicode piece glyphs,
 * FEN board rendering) and tiny pure helpers. No game logic lives here.
 */

/* ------------------------- Persian labels ------------------------- */

export const DIFFICULTY_LABEL: Record<number, string> = {
  1: 'مبتدی',
  2: 'آسان',
  3: 'متوسط',
  4: 'سخت',
  5: 'استاد',
};

export const RESULT_LABEL: Record<string, string> = {
  white: 'پیروزی سفید',
  black: 'پیروزی سیاه',
  draw: 'مساوی',
};

export const RESULT_REASON_LABEL: Record<string, string> = {
  checkmate: 'مات',
  stalemate: 'پات',
  threefold: 'تکرار سه‌باره',
  fifty_move: 'قانون ۵۰ حرکت',
  insufficient_material: 'کمبود مهره',
  agreement: 'توافق',
  resignation: 'انصراف',
  timeout: 'پایان زمان',
};

export const GAME_MODE_LABEL: Record<string, string> = {
  casual: 'آزاد',
  ranked: 'رتبه‌بندی',
};

export const INVITATION_STATUS_LABEL: Record<string, string> = {
  pending: 'در انتظار',
  accepted: 'پذیرفته‌شده',
  rejected: 'ردشده',
  cancelled: 'لغوشده',
  expired: 'منقضی‌شده',
};

export const REPORT_REASON_LABEL: Record<string, string> = {
  cheating: 'تقلب',
  abuse: 'رفتار نامناسب',
  offensive: 'توهین',
  technical: 'مشکل فنی',
};

/* ------------------------- Time control presets ------------------------- */

export const TIME_CONTROLS: { id: string; name: string }[] = [
  { id: '1+0', name: 'بولت (۱+۰)' },
  { id: '3+0', name: 'سریع (۳+۰)' },
  { id: '3+2', name: 'سریع (۳+۲)' },
  { id: '5+0', name: 'سریع (۵+۰)' },
  { id: '5+3', name: 'سریع (۵+۳)' },
  { id: '10+0', name: 'میان‌بر (۱۰+۰)' },
  { id: '10+5', name: 'میان‌بر (۱۰+۵)' },
  { id: '15+10', name: 'کلاسیک (۱۵+۱۰)' },
  { id: '30+0', name: 'کلاسیک (۳۰+۰)' },
];

/** Parse '10+5' → { base: 10*60*1000, inc: 5*1000 }. */
export function parseTimeControl(id: string): { baseMs: number; incMs: number } {
  const [b, i = '0'] = id.split('+');
  return { baseMs: (Number(b) || 0) * 60_000, incMs: (Number(i) || 0) * 1000 };
}

/**
 * Display label for a game clock ("10+0").
 *
 * Prefers the persisted base/increment seconds — the authoritative pair — so
 * legacy rows whose label was stored as raw seconds ("600+0") still render as
 * "10+0" without touching the database.
 */
export function timeControlLabel(game: {
  timeControl?: string | null;
  baseSeconds?: number | null;
  incrementSeconds?: number | null;
}): string {
  const base = Number(game.baseSeconds ?? 0);
  const inc = Number(game.incrementSeconds ?? 0);
  const raw = (game.timeControl ?? '').trim();

  if (base > 0) {
    return `${base % 60 === 0 ? base / 60 : `${base}s`}+${inc}`;
  }

  if (!raw) return '—';

  const [b, i = '0'] = raw.split('+');
  const seconds = Number(b);
  if (Number.isFinite(seconds) && seconds >= 60 && seconds % 60 === 0) {
    return `${seconds / 60}+${i}`;
  }

  return raw;
}

/* ------------------------- Unicode piece glyphs ------------------------- */

const GLYPH: Record<string, string> = {
  K: '♔', Q: '♕', R: '♖', B: '♗', N: '♘', P: '♙',
  k: '♚', q: '♛', r: '♜', b: '♝', n: '♞', p: '♟',
};

/** Uppercase FEN char = white piece, lowercase = black. */
export function isWhitePiece(char: string): boolean {
  return char === char.toUpperCase();
}

export function glyphFor(char: string): string {
  return GLYPH[char] ?? '';
}

/* ------------------------- FEN → board array ------------------------- */

export type BoardRow = (string | null)[]; // length 8, [0] = file 'a'
export type Board = BoardRow[]; // [0] = rank 8, [7] = rank 1

/**
 * Parse a FEN position into a rank-8-first array of 8x8, each cell the
 * piece char ('P'..'K' white, 'p'..'k' black) or null for empty.
 */
export function boardFromFen(fen: string): Board {
  const placement = fen.split(' ')[0] ?? 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR';
  const rows: Board = [];
  for (const part of placement.split('/')) {
    const row: BoardRow = [];
    for (const ch of part) {
      if (/[1-8]/.test(ch)) {
        for (let i = 0; i < Number(ch); i++) row.push(null);
      } else {
        row.push(ch);
      }
    }
    rows.push(row);
  }
  return rows;
}

/** Uppercase piece letter for move records ('P'..'K'). */
export const PIECE_LETTER: Record<string, string> = {
  '♔': 'K', '♕': 'Q', '♖': 'R', '♗': 'B', '♘': 'N', '♙': 'P',
  '♚': 'k', '♛': 'q', '♜': 'r', '♝': 'b', '♞': 'n', '♟': 'p',
};

/* ------------------------- Square helpers ------------------------- */

const FILES = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'];

/** algebraic square (e.g. 'e4') → [file, rank] with rank 8 = row 0. */
export function squareToCoords(sq: string): [number, number] {
  const file = FILES.indexOf(sq[0]);
  const rank = Number(sq[1]);
  return [file, 8 - rank];
}

export function coordsToSquare(file: number, rank: number): string {
  return FILES[file] + (8 - rank);
}

/** format milliseconds as m:ss or h:mm:ss */
export function formatMs(ms: number): string {
  const total = Math.max(0, Math.floor(ms / 1000));
  const s = total % 60;
  const m = Math.floor(total / 60) % 60;
  const h = Math.floor(total / 3600);
  const mm = String(m).padStart(2, '0');
  const ss = String(s).padStart(2, '0');
  return h > 0 ? `${h}:${mm}:${ss}` : `${m}:${ss}`;
}

/** format milliseconds compactly for a ticking clock */
export function formatClock(ms: number): string {
  return formatMs(ms);
}

/** ISO → Persian (Jalali) date string */
export function toJalali(iso?: string | null): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  try {
    return new Intl.DateTimeFormat('fa-IR', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
    }).format(d);
  } catch {
    return d.toLocaleDateString('fa-IR');
  }
}

/** ISO → Persian date + time */
export function toJalaliTime(iso?: string | null): string {
  if (!iso) return '—';
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return '—';
  try {
    return new Intl.DateTimeFormat('fa-IR', {
      year: 'numeric',
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    }).format(d);
  } catch {
    return d.toLocaleDateString('fa-IR');
  }
}

/* -------------------- optimistic display move -------------------- */

/**
 * Apply a single *already-validated* move to a FEN purely for instant local
 * display (drag/drop feedback) while the authoritative server round-trip is
 * in flight. This is NOT a rules engine — the move was approved by the
 * server's legal-move list; here we only shift the glyphs so the player
 * isn't left staring at a frozen board for seconds. The server response
 * immediately replaces this optimistic position.
 */
export function optimisticFen(fen: string, from: string, to: string, promo?: string): string {
  const rows = boardFromFen(fen);
  const [ff, fr] = squareToCoords(from);
  const [tf, tr] = squareToCoords(to);
  const moving = rows[fr]?.[ff];
  if (!moving) return fen;
  const isW = moving === moving.toUpperCase();
  const b = rows.map((r) => r.slice());

  b[fr][ff] = null;

  const upper = moving.toUpperCase();
  // en passant — a diagonal pawn step onto an empty square removes the pawn behind
  if (upper === 'P' && ff !== tf && !b[tr][tf]) {
    b[fr][tf] = null;
  }
  // castling — the king hops two files, so slide the rook too
  if (upper === 'K' && Math.abs(tf - ff) === 2) {
    if (tf === 6) {
      b[fr][5] = b[fr][7];
      b[fr][7] = null;
    } else if (tf === 2) {
      b[fr][3] = b[fr][0];
      b[fr][0] = null;
    }
  }

  let placed = moving;
  if (upper === 'P' && (tr === 0 || tr === 7)) {
    const p = (promo || 'q').toLowerCase();
    placed = isW ? p.toUpperCase() : p;
  }
  b[tr][tf] = placed;

  return boardToFenPlacement(b);
}

/** Serialize a Board (rank-8-first) back into a FEN placement string. */
function boardToFenPlacement(board: Board): string {
  return board
    .map((row) => {
      let out = '';
      let empty = 0;
      for (const cell of row) {
        if (!cell) {
          empty += 1;
        } else {
          if (empty) {
            out += String(empty);
            empty = 0;
          }
          out += cell;
        }
      }
      if (empty) out += String(empty);
      return out;
    })
    .join('/');
}