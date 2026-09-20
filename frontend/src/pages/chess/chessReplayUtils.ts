import { boardFromFen, coordsToSquare } from '@/constants/chess';

/** Return the algebraic square of the king of the given color in a FEN. */
export function findKingFromFen(fen: string, color: 'w' | 'b'): string | null {
  const board = boardFromFen(fen);
  const target = color === 'w' ? 'K' : 'k';
  for (let r = 0; r < 8; r++) {
    for (let f = 0; f < 8; f++) {
      if (board[r][f] === target) return coordsToSquare(f, r);
    }
  }
  return null;
}
