<?php

namespace App\Chess;

use RuntimeException;

/**
 * Complete chess rules engine (server-authoritative).
 *
 * Immutable-style: makeMove() returns a NEW position; nothing is ever
 * mutated in place, which makes legality filtering and AI search trivially
 * correct (no unmake bugs). Move generation uses precomputed attack tables
 * (rays, knights, kings, pawns) so the AI can search deep enough to be a
 * real opponent on modest hardware.
 *
 * Squares are integers 0..63: a1 = 0, h1 = 7, a8 = 56, h8 = 63
 * (index = rank * 8 + file, rank 0 = rank 1, file 0 = file a).
 * Pieces are single chars: uppercase = white, lowercase = black.
 */
class ChessPosition
{
    public const START_FEN = 'rnbqkbnr/pppppppp/8/8/8/8/PPPPPPPP/RNBQKBNR w KQkq - 0 1';

    /** @var array<int, string|null> 64 squares */
    public array $board;

    public string $turn; // 'w' | 'b'

    public string $castling; // subset of KQkq

    public ?int $ep; // en-passant target square or null

    public int $halfmoveClock;

    public int $fullmove;

    /** @var array<int, string> normalized position keys (for threefold) */
    public array $historyKeys;

    /** @var array<int, array<int, int>> */
    private static array $knightAttacks = [];

    /** @var array<int, array<int, int>> */
    private static array $kingAttacks = [];

    /** @var array<int, array<int, array<int, int>>> rays [dir][sq] = list of squares */
    private static array $rays = [];

    /** @var array<int, array<int, array<int, int>>> pawnAttacks [color][sq] */
    private static array $pawnAttacks = [];

    private const DIRS = [
        [1, 0], [-1, 0], [0, 1], [0, -1], // orthogonal
        [1, 1], [1, -1], [-1, 1], [-1, -1], // diagonal
    ];

    private const KNIGHT_OFFSETS = [
        [2, 1], [2, -1], [-2, 1], [-2, -1],
        [1, 2], [1, -2], [-1, 2], [-1, -2],
    ];

    private const KING_OFFSETS = [
        [1, 0], [-1, 0], [0, 1], [0, -1],
        [1, 1], [1, -1], [-1, 1], [-1, -1],
    ];

    public function __construct(?string $fen = null)
    {
        $fen ??= self::START_FEN;
        $this->parseFen($fen);
        $this->historyKeys = [$this->normalizeKey()];
    }

    /* ------------------------------------------------------------------ */
    /*  Construction / serialization                                       */
    /* ------------------------------------------------------------------ */

    public static function start(): self
    {
        return new self(self::START_FEN);
    }

    public static function fromFen(string $fen): self
    {
        return new self($fen);
    }

    private function parseFen(string $fen): void
    {
        $parts = preg_split('/\s+/', trim($fen));
        if (count($parts) < 4) {
            throw new RuntimeException('FEN نامعتبر است.');
        }
        $board = array_fill(0, 64, null);
        $rows = explode('/', $parts[0]);
        if (count($rows) !== 8) {
            throw new RuntimeException('FEN نامعتبر است.');
        }
        foreach ($rows as $ri => $row) {
            $rank = 7 - $ri; // row 0 = rank 8
            $file = 0;
            foreach (str_split($row) as $ch) {
                if (ctype_digit($ch)) {
                    $file += (int) $ch;
                } else {
                    $board[$rank * 8 + $file] = $ch;
                    $file++;
                }
            }
        }
        $this->board = $board;
        $this->turn = $parts[1] === 'b' ? 'b' : 'w';
        $this->castling = $parts[2] === '-' ? '' : preg_replace('/[^KQkq]/', '', $parts[2]);
        $this->ep = $parts[3] === '-' ? null : self::sq($parts[3]);
        $this->halfmoveClock = isset($parts[4]) ? (int) $parts[4] : 0;
        $this->fullmove = isset($parts[5]) ? (int) $parts[5] : 1;
    }

    public function toFen(): string
    {
        $rows = [];
        for ($rank = 7; $rank >= 0; $rank--) {
            $row = '';
            $empty = 0;
            for ($file = 0; $file < 8; $file++) {
                $p = $this->board[$rank * 8 + $file];
                if ($p === null) {
                    $empty++;
                } else {
                    if ($empty > 0) {
                        $row .= $empty;
                        $empty = 0;
                    }
                    $row .= $p;
                }
            }
            if ($empty > 0) {
                $row .= $empty;
            }
            $rows[] = $row;
        }
        return implode('/', $rows).' '.$this->turn.' '.($this->castling === '' ? '-' : $this->castling).' '.($this->ep === null ? '-' : self::name($this->ep))." {$this->halfmoveClock} {$this->fullmove}";
    }

    /** Position key used for threefold repetition (FIDE: same moves possible). */
    public function normalizeKey(): string
    {
        $ep = '-';
        if ($this->ep !== null && $this->enPassantCaptureExists($this->ep)) {
            $ep = self::name($this->ep);
        }
        return implode('|', $this->board).'|'.$this->turn.'|'.$this->castling.'|'.$ep;
    }

    /** @return array<int, string|null> */
    public function boardArray(): array
    {
        return $this->board;
    }

    /* ------------------------------------------------------------------ */
    /*  Squares                                                            */
    /* ------------------------------------------------------------------ */

    public static function sq(string $name): int
    {
        $f = ord($name[0]) - 97;
        $r = (int) $name[1] - 1;
        if ($f < 0 || $f > 7 || $r < 0 || $r > 7) {
            throw new RuntimeException("مربع نامعتبر: {$name}");
        }
        return $r * 8 + $f;
    }

    public static function name(int $sq): string
    {
        return chr(97 + ($sq % 8)).((intdiv($sq, 8)) + 1);
    }

    public static function file(int $sq): int
    {
        return $sq % 8;
    }

    public static function rank(int $sq): int
    {
        return intdiv($sq, 8);
    }

    public function pieceAt(int $sq): ?string
    {
        return $this->board[$sq] ?? null;
    }

    public function colorAt(int $sq): ?string
    {
        $p = $this->board[$sq] ?? null;
        if ($p === null) {
            return null;
        }
        return ctype_upper($p) ? 'w' : 'b';
    }

    public function turn(): string
    {
        return $this->turn;
    }

    public function findKing(string $color): int
    {
        $king = $color === 'w' ? 'K' : 'k';
        foreach ($this->board as $sq => $p) {
            if ($p === $king) {
                return $sq;
            }
        }
        throw new RuntimeException('شاه روی صفحه نیست — وضعیت نامعتبر است.');
    }

    /* ------------------------------------------------------------------ */
    /*  Precomputed attack tables                                          */
    /* ------------------------------------------------------------------ */

    private static function buildTables(): void
    {
        if (self::$kingAttacks !== []) {
            return;
        }
        $knight = [];
        $king = [];
        $rays = [];
        for ($i = 0; $i < 4; $i++) {
            $rays[$i] = [];
        }
        for ($sq = 0; $sq < 64; $sq++) {
            $f = self::file($sq);
            $r = self::rank($sq);
            $kn = [];
            foreach (self::KNIGHT_OFFSETS as [$df, $dr]) {
                $nf = $f + $df;
                $nr = $r + $dr;
                if ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8) {
                    $kn[] = $nr * 8 + $nf;
                }
            }
            $knight[$sq] = $kn;
            $kg = [];
            foreach (self::KING_OFFSETS as [$df, $dr]) {
                $nf = $f + $df;
                $nr = $r + $dr;
                if ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8) {
                    $kg[] = $nr * 8 + $nf;
                }
            }
            $king[$sq] = $kg;
            foreach (self::DIRS as $di => [$df, $dr]) {
                $list = [];
                $nf = $f + $df;
                $nr = $r + $dr;
                while ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8) {
                    $list[] = $nr * 8 + $nf;
                    $nf += $df;
                    $nr += $dr;
                }
                $rays[$di][$sq] = $list;
            }
        }
        self::$knightAttacks = $knight;
        self::$kingAttacks = $king;
        self::$rays = $rays;

        $pawn = [];
        foreach (['w', 'b'] as $color) {
            $pawn[$color] = [];
            for ($sq = 0; $sq < 64; $sq++) {
                $f = self::file($sq);
                $r = self::rank($sq);
                $dir = $color === 'w' ? 1 : -1;
                $list = [];
                foreach ([-1, 1] as $df) {
                    $nf = $f + $df;
                    $nr = $r + $dir;
                    if ($nf >= 0 && $nf < 8 && $nr >= 0 && $nr < 8) {
                        $list[] = $nr * 8 + $nf;
                    }
                }
                $pawn[$color][$sq] = $list;
            }
        }
        self::$pawnAttacks = $pawn;
    }

    /** Is $sq attacked by any piece of $byColor? */
    public function isSquareAttacked(int $sq, string $byColor): bool
    {
        self::buildTables();
        $opp = $byColor === 'w' ? 'b' : 'w';
        $board = $this->board;

        // Pawns of $byColor attack $sq from one rank "behind" it (arithmetic
        // is used here; the precomputed pawn table has move-gen semantics).
        $f = self::file($sq);
        if ($byColor === 'w') {
            if ($sq >= 8) {
                if ($f > 0 && ($board[$sq - 9] ?? null) === 'P') {
                    return true;
                }
                if ($f < 7 && ($board[$sq - 7] ?? null) === 'P') {
                    return true;
                }
            }
        } elseif ($sq <= 55) {
            if ($f > 0 && ($board[$sq + 7] ?? null) === 'p') {
                return true;
            }
            if ($f < 7 && ($board[$sq + 9] ?? null) === 'p') {
                return true;
            }
        }

        $knight = $byColor === 'w' ? 'N' : 'n';
        foreach (self::$knightAttacks[$sq] as $from) {
            if (($board[$from] ?? null) === $knight) {
                return true;
            }
        }

        $king = $byColor === 'w' ? 'K' : 'k';
        foreach (self::$kingAttacks[$sq] as $from) {
            if (($board[$from] ?? null) === $king) {
                return true;
            }
        }

        // Sliding pieces along rays.
        $rook = $byColor === 'w' ? 'R' : 'r';
        $bishop = $byColor === 'w' ? 'B' : 'b';
        $queen = $byColor === 'w' ? 'Q' : 'q';
        for ($di = 0; $di < 8; $di++) {
            $want = $di < 4 ? $rook : $bishop;
            foreach (self::$rays[$di][$sq] as $s) {
                $p = $board[$s] ?? null;
                if ($p !== null) {
                    if ($p === $want || $p === $queen) {
                        return true;
                    }
                    break;
                }
            }
        }

        return false;
    }

    public function isInCheck(?string $color = null): bool
    {
        $color ??= $this->turn;
        return $this->isSquareAttacked($this->findKing($color), $color === 'w' ? 'b' : 'w');
    }

    /* ------------------------------------------------------------------ */
    /*  Move generation                                                    */
    /* ------------------------------------------------------------------ */

    /** @return array<int, array{from:int,to:int,piece:string,captured:?string,promotion:?string,castle:?string,enPassant:bool}> */
    public function pseudoLegalMoves(?string $from = null): array
    {
        self::buildTables();
        $moves = [];
        $us = $this->turn;
        $opp = $us === 'w' ? 'b' : 'w';
        $board = $this->board;

        // $from may be a square name ('e2') or a raw index — normalize once.
        $fromSq = null;
        if ($from !== null && $from !== '') {
            $fromSq = ctype_digit($from) ? (int) $from : self::sq($from);
        }

        for ($sq = 0; $sq < 64; $sq++) {
            if ($fromSq !== null && $sq !== $fromSq) {
                continue;
            }
            $p = $board[$sq];
            if ($p === null || $this->colorAt($sq) !== $us) {
                continue;
            }
            $type = strtoupper($p);
            $f = self::file($sq);
            $r = self::rank($sq);

            switch ($type) {
                case 'P':
                    $dir = $us === 'w' ? 1 : -1;
                    $startRank = $us === 'w' ? 1 : 6;
                    $promoRank = $us === 'w' ? 7 : 0;
                    // forward push
                    $one = $sq + 8 * $dir;
                    if ($r + $dir >= 0 && $r + $dir <= 7 && ($board[$one] ?? null) === null) {
                        if ($r + $dir === $promoRank) {
                            foreach (['Q', 'R', 'B', 'N'] as $promo) {
                                $moves[] = ['from' => $sq, 'to' => $one, 'piece' => $p, 'captured' => null, 'promotion' => $promo, 'castle' => null, 'enPassant' => false];
                            }
                        } else {
                            $moves[] = ['from' => $sq, 'to' => $one, 'piece' => $p, 'captured' => null, 'promotion' => null, 'castle' => null, 'enPassant' => false];
                            $two = $sq + 16 * $dir;
                            if ($r === $startRank && ($board[$two] ?? null) === null) {
                                $moves[] = ['from' => $sq, 'to' => $two, 'piece' => $p, 'captured' => null, 'promotion' => null, 'castle' => null, 'enPassant' => false];
                            }
                        }
                    }
                    // captures
                    foreach (self::$pawnAttacks[$us][$sq] as $to) {
                        $target = $board[$to] ?? null;
                        if ($target !== null && $this->colorAt($to) === $opp) {
                            if (self::rank($to) === $promoRank) {
                                foreach (['Q', 'R', 'B', 'N'] as $promo) {
                                    $moves[] = ['from' => $sq, 'to' => $to, 'piece' => $p, 'captured' => $target, 'promotion' => $promo, 'castle' => null, 'enPassant' => false];
                                }
                            } else {
                                $moves[] = ['from' => $sq, 'to' => $to, 'piece' => $p, 'captured' => $target, 'promotion' => null, 'castle' => null, 'enPassant' => false];
                            }
                        } elseif ($to === $this->ep) {
                            $moves[] = ['from' => $sq, 'to' => $to, 'piece' => $p, 'captured' => $opp === 'w' ? 'P' : 'p', 'promotion' => null, 'castle' => null, 'enPassant' => true];
                        }
                    }
                    break;

                case 'N':
                    foreach (self::$knightAttacks[$sq] as $to) {
                        $target = $board[$to] ?? null;
                        if ($target === null || $this->colorAt($to) === $opp) {
                            $moves[] = ['from' => $sq, 'to' => $to, 'piece' => $p, 'captured' => $target, 'promotion' => null, 'castle' => null, 'enPassant' => false];
                        }
                    }
                    break;

                case 'K':
                    foreach (self::$kingAttacks[$sq] as $to) {
                        $target = $board[$to] ?? null;
                        if ($target === null || $this->colorAt($to) === $opp) {
                            $moves[] = ['from' => $sq, 'to' => $to, 'piece' => $p, 'captured' => $target, 'promotion' => null, 'castle' => null, 'enPassant' => false];
                        }
                    }
                    // castling
                    $home = $us === 'w' ? 4 : 60;
                    if ($sq === $home) {
                        $rookFile = 7;
                        $k = $us === 'w' ? 'K' : 'k';
                        $R = $us === 'w' ? 'R' : 'r';
                        if (str_contains($this->castling, $us === 'w' ? 'K' : 'k')
                            && ($board[$home + 1] ?? null) === null
                            && ($board[$home + 2] ?? null) === null
                            && ($board[$home + 3] ?? null) === $R) {
                            $moves[] = ['from' => $sq, 'to' => $home + 2, 'piece' => $p, 'captured' => null, 'promotion' => null, 'castle' => 'K', 'enPassant' => false];
                        }
                        if (str_contains($this->castling, $us === 'w' ? 'Q' : 'q')
                            && ($board[$home - 1] ?? null) === null
                            && ($board[$home - 2] ?? null) === null
                            && ($board[$home - 3] ?? null) === null
                            && ($board[$home - 4] ?? null) === $R) {
                            $moves[] = ['from' => $sq, 'to' => $home - 2, 'piece' => $p, 'captured' => null, 'promotion' => null, 'castle' => 'Q', 'enPassant' => false];
                        }
                    }
                    break;

                case 'B':
                case 'R':
                case 'Q':
                    $startDi = $type === 'B' ? 4 : ($type === 'R' ? 0 : 0);
                    $endDi = $type === 'B' ? 8 : ($type === 'R' ? 4 : 8);
                    for ($di = $startDi; $di < $endDi; $di++) {
                        foreach (self::$rays[$di][$sq] as $to) {
                            $target = $board[$to] ?? null;
                            if ($target === null) {
                                $moves[] = ['from' => $sq, 'to' => $to, 'piece' => $p, 'captured' => null, 'promotion' => null, 'castle' => null, 'enPassant' => false];
                            } else {
                                if ($this->colorAt($to) === $opp) {
                                    $moves[] = ['from' => $sq, 'to' => $to, 'piece' => $p, 'captured' => $target, 'promotion' => null, 'castle' => null, 'enPassant' => false];
                                }
                                break;
                            }
                        }
                    }
                    break;
            }
        }

        return $moves;
    }

    /** Fully legal moves for the side to move (self-check filtered). */
    public function legalMoves(?string $from = null): array
    {
        $pseudo = $this->pseudoLegalMoves($from);
        $legal = [];
        foreach ($pseudo as $move) {
            if ($this->moveIsLegal($move)) {
                $legal[] = $move;
            }
        }
        return $legal;
    }

    public function moveIsLegal(array $move): bool
    {
        $us = $this->turn;
        // Castling: the king's path squares must not be attacked.
        if (($move['castle'] ?? null) !== null) {
            $home = $us === 'w' ? 4 : 60;
            $dir = $move['castle'] === 'K' ? 1 : -1;
            $opp = $us === 'w' ? 'b' : 'w';
            foreach ([0, 1, 2] as $i) {
                if ($this->isSquareAttacked($home + $i * $dir, $opp)) {
                    return false;
                }
            }
            return true;
        }
        $next = $this->applyMove($move);
        return ! $next->isInCheck($us);
    }

    /** En-passant capture availability for the repetition key. */
    public function enPassantCaptureExists(int $epSq): bool
    {
        $us = $this->turn;
        $dir = $us === 'w' ? 1 : -1;
        $pawnRank = self::rank($epSq) - $dir;
        if ($pawnRank < 0 || $pawnRank > 7) {
            return false;
        }
        foreach ([$epSq - 1, $epSq + 1] as $sq) {
            if ($sq < 0 || $sq > 63 || self::rank($sq) !== $pawnRank) {
                continue;
            }
            $p = $this->board[$sq] ?? null;
            if ($p === ($us === 'w' ? 'P' : 'p')) {
                return true;
            }
        }
        return false;
    }

    /* ------------------------------------------------------------------ */
    /*  Making moves                                                       */
    /* ------------------------------------------------------------------ */

    public function makeMove(array $move): self
    {
        if (! $this->moveIsLegal($move)) {
            throw new RuntimeException('حرکت غیرقانونی است.');
        }
        return $this->applyMove($move);
    }

    /**
     * Apply a move without re-checking legality (search/AI use this after
     * their own legality filter). Callers MUST guarantee the move is legal.
     */
    public function applyMove(array $move): self
    {
        $copy = clone $this;
        $copy->board = $this->board;
        $from = $move['from'];
        $to = $move['to'];
        $piece = $this->board[$from];
        $captured = $move['captured'] ?? null;
        $promotion = $move['promotion'] ?? null;

        $copy->board[$from] = null;
        $copy->board[$to] = $promotion !== null
            ? ($this->turn === 'w' ? $promotion : strtolower($promotion))
            : $piece;

        if (($move['enPassant'] ?? false)) {
            // captured pawn sits on the square the moving pawn passed through
            $captureSq = $to - 8 * ($this->turn === 'w' ? 1 : -1);
            $copy->board[$captureSq] = null;
        }

        if (($move['castle'] ?? null) !== null) {
            $home = $this->turn === 'w' ? 4 : 60;
            $dir = $move['castle'] === 'K' ? 1 : -1;
            $rook = $this->turn === 'w' ? 'R' : 'r';
            // Kingside: rook from home+3 (h1/h8); queenside: rook from home-4 (a1/a8).
            $rookFrom = $move['castle'] === 'K' ? $home + 3 : $home - 4;
            $copy->board[$rookFrom] = null;
            $copy->board[$home + $dir] = $rook;
        }

        // En-passant target for the NEXT side.
        $isDoublePawn = strtoupper($piece) === 'P' && abs($to - $from) === 16;
        $copy->ep = $isDoublePawn ? ($from + $to) / 2 : null;

        // Castling rights are tracked explicitly — they are lost forever once
        // the king or a rook leaves its home square, even if it returns.
        $rights = $this->castling;
        $remove = '';
        if ($piece === 'K') {
            $remove .= 'KQ';
        } elseif ($piece === 'k') {
            $remove .= 'kq';
        }
        if ($piece === 'R' && $from === 7) {
            $remove .= 'K';
        } elseif ($piece === 'R' && $from === 0) {
            $remove .= 'Q';
        } elseif ($piece === 'r' && $from === 63) {
            $remove .= 'k';
        } elseif ($piece === 'r' && $from === 56) {
            $remove .= 'q';
        }
        if ($captured === 'R' && $to === 7) {
            $remove .= 'K';
        } elseif ($captured === 'R' && $to === 0) {
            $remove .= 'Q';
        } elseif ($captured === 'r' && $to === 63) {
            $remove .= 'k';
        } elseif ($captured === 'r' && $to === 56) {
            $remove .= 'q';
        }
        foreach (str_split($remove) as $ch) {
            $rights = str_replace($ch, '', $rights);
        }
        $copy->castling = $rights;

        $copy->halfmoveClock = (strtoupper($piece) === 'P' || $captured !== null) ? 0 : $this->halfmoveClock + 1;
        $copy->fullmove = $this->turn === 'b' ? $this->fullmove + 1 : $this->fullmove;
        $copy->turn = $this->turn === 'w' ? 'b' : 'w';
        $copy->historyKeys = $this->historyKeys;
        $copy->historyKeys[] = $copy->normalizeKey();

        return $copy;
    }

    /* ------------------------------------------------------------------ */
    /*  Game state                                                         */
    /* ------------------------------------------------------------------ */

    public function isCheckmate(): bool
    {
        return $this->isInCheck() && $this->legalMoves() === [];
    }

    /** Alias used by SAN generation. */
    public function isInCheckmate(): bool
    {
        return $this->isCheckmate();
    }

    public function isStalemate(): bool
    {
        return ! $this->isInCheck() && $this->legalMoves() === [];
    }

    public function isInsufficientMaterial(): bool
    {
        $pieces = [];
        foreach ($this->board as $p) {
            if ($p !== null) {
                $pieces[] = $p;
            }
        }
        $count = count($pieces);
        if ($count === 2) {
            return true; // K vs K
        }
        $pawns = 0;
        $rooks = 0;
        $queens = 0;
        $knights = [];
        $bishops = [];
        foreach ($pieces as $p) {
            $t = strtoupper($p);
            if ($t === 'P') {
                $pawns++;
            } elseif ($t === 'R') {
                $rooks++;
            } elseif ($t === 'Q') {
                $queens++;
            } elseif ($t === 'N') {
                $knights[] = $p;
            } elseif ($t === 'B') {
                $bishops[] = $p;
            }
        }
        if ($pawns > 0 || $rooks > 0 || $queens > 0) {
            return false;
        }
        $minors = count($knights) + count($bishops);
        if ($minors === 0) {
            return true; // K vs K already handled, but safe
        }
        if ($minors === 1) {
            return true; // K + single minor vs K (or K + minor vs K + minor? no — one minor total)
        }
        // Both sides have minors. Draw only when it's one bishop each on the
        // same color (KB vs KB). Everything else (KN vs KN, KB vs KN, ...)
        // keeps a theoretical mate, so play on.
        if (count($knights) === 0 && count($bishops) === 2) {
            $sqA = null;
            $sqB = null;
            foreach ($this->board as $sq => $p) {
                if ($p !== null && strtoupper($p) === 'B') {
                    if ($sqA === null) {
                        $sqA = $sq;
                    } else {
                        $sqB = $sq;
                    }
                }
            }
            if ($sqA !== null && $sqB !== null && (self::file($sqA) + self::rank($sqA)) % 2 === (self::file($sqB) + self::rank($sqB)) % 2) {
                return true;
            }
        }
        return false;
    }

    public function isThreefoldRepetition(): bool
    {
        $key = $this->normalizeKey();
        $count = 0;
        foreach ($this->historyKeys as $k) {
            if ($k === $key) {
                $count++;
            }
        }
        return $count >= 3;
    }

    public function isFiftyMoveDraw(): bool
    {
        return $this->halfmoveClock >= 100;
    }

    /** @return array{check:bool,checkmate:bool,stalemate:bool,insufficientMaterial:bool,threefold:bool,fiftyMove:bool,legalMoves:int} */
    public function gameState(): array
    {
        $check = $this->isInCheck();
        $legal = $this->legalMoves();
        return [
            'check' => $check,
            'checkmate' => $check && $legal === [],
            'stalemate' => ! $check && $legal === [],
            'insufficientMaterial' => $this->isInsufficientMaterial(),
            'threefold' => $this->isThreefoldRepetition(),
            'fiftyMove' => $this->isFiftyMoveDraw(),
            'legalMoves' => count($legal),
        ];
    }

    /* ------------------------------------------------------------------ */
    /*  SAN                                                                */
    /* ------------------------------------------------------------------ */

    public function sanFor(array $move): string
    {
        $piece = strtoupper($move['piece']);
        $to = self::name($move['to']);
        $captured = $move['captured'] ?? null;

        if (($move['castle'] ?? null) !== null) {
            $san = $move['castle'] === 'K' ? 'O-O' : 'O-O-O';
        } elseif ($piece === 'P') {
            if ($captured !== null) {
                $san = self::name($move['from'])[0].'x'.$to;
            } else {
                $san = $to;
            }
            if ($move['promotion'] ?? null) {
                $san .= '='.$move['promotion'];
            }
        } else {
            $san = $piece;
            // disambiguation
            $same = 0;
            $sameFile = false;
            $sameRank = false;
            foreach ($this->legalMoves() as $m) {
                if ($m['to'] === $move['to'] && $m['from'] !== $move['from'] && strtoupper($m['piece']) === $piece) {
                    $same++;
                    if (self::file($m['from']) === self::file($move['from'])) {
                        $sameFile = true;
                    }
                    if (self::rank($m['from']) === self::rank($move['from'])) {
                        $sameRank = true;
                    }
                }
            }
            if ($same > 0) {
                if (! $sameFile) {
                    $san .= self::name($move['from'])[0];
                } elseif (! $sameRank) {
                    $san .= self::name($move['from'])[1];
                } else {
                    $san .= self::name($move['from']);
                }
            }
            if ($captured !== null) {
                $san .= 'x';
            }
            $san .= $to;
        }

        // check / mate suffix
        $next = $this->makeMove($move);
        if ($next->isInCheckmate()) {
            $san .= '#';
        } elseif ($next->isInCheck()) {
            $san .= '+';
        }
        return $san;
    }

}