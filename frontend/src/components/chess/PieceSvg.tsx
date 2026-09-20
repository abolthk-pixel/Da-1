import { memo } from 'react';
import { PIECE_SVG } from './pieceSvgs';

/**
 * Renders a chess piece from the standard Cburnett SVG set (public domain —
 * the artwork lichess/chess.com-style boards use). Keyed by board char:
 * uppercase = white piece, lowercase = black piece.
 *
 * The 45×45 artwork has built-in margins, so sizing the svg to ~95% of the
 * square reads like a real board while keeping a little breathing room.
 */
export function PieceSvg({
  ch,
  className,
  style,
}: {
  ch: string;
  className?: string;
  style?: React.CSSProperties;
}) {
  const inner = PIECE_SVG[ch];
  if (!inner) return null;
  return (
    <svg
      viewBox="0 0 45 45"
      className={className}
      style={style}
      aria-hidden="true"
      focusable="false"
      dangerouslySetInnerHTML={{ __html: inner }}
    />
  );
}

/** Full standalone <svg> string for imperatively-created ghosts (drag/slide). */
export function pieceSvgHtml(ch: string, widthPx: number): string {
  const inner = PIECE_SVG[ch];
  if (!inner) return '';
  return `<svg viewBox="0 0 45 45" width="${widthPx}" height="${widthPx}" style="display:block" aria-hidden="true">${inner}</svg>`;
}

export const MemoPieceSvg = memo(PieceSvg);