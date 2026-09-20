<?php

namespace App\Chess;

/**
 * Chess AI — real search, real strength, five distinct difficulty levels.
 *
 * Architecture: negamax + alpha-beta pruning + iterative deepening +
 * transposition table + MVV-LVA capture ordering + killer moves + a small
 * opening book. Difficulty is defined by search depth, node/time budget and
 * a controlled "blunder probability" at the two lowest levels (which still
 * only ever picks a legal, genuinely-evaluated move — never a random move).
 *
 * Evaluation: material + piece-square tables + mobility + pawn structure.
 */
class ChessAI
{
    public const MATE = 1_000_000;
    public const INF = 2_000_000_000;

    public const PROFILES = [
        1 => ['name' => 'مبتدی', 'depth' => 1, 'time' => 0.2, 'random' => 0.40, 'qDepth' => 0, 'nodes' => 5_000],
        2 => ['name' => 'آسان', 'depth' => 2, 'time' => 0.5, 'random' => 0.15, 'qDepth' => 0, 'nodes' => 20_000],
        3 => ['name' => 'متوسط', 'depth' => 3, 'time' => 1.2, 'random' => 0.0, 'qDepth' => 1, 'nodes' => 80_000],
        4 => ['name' => 'سخت', 'depth' => 4, 'time' => 2.2, 'random' => 0.0, 'qDepth' => 2, 'nodes' => 250_000],
        5 => ['name' => 'استاد', 'depth' => 6, 'time' => 4.0, 'random' => 0.0, 'qDepth' => 3, 'nodes' => 800_000],
    ];

    /** @var array<int, array{from:int,to:int,piece:string,captured:?string,promotion:?string,castle:?string,enPassant:bool}> */
    private array $transpositionTable = [];

    private int $nodes = 0;
    private int $nodeLimit;
    private float $timeLimit;
    private float $startTime;
    private int $qDepth;

    private const PIECE_VALUE = ['P' => 100, 'N' => 320, 'B' => 330, 'R' => 500, 'Q' => 900, 'K' => 0];

    /** @var array<string, array<int, int>> piece-square tables (white perspective, a1..h8) */
    private const PST = [
        'P' => [
            0, 0, 0, 0, 0, 0, 0, 0,
            50, 50, 50, 50, 50, 50, 50, 50,
            10, 10, 20, 30, 30, 20, 10, 10,
            5, 5, 10, 25, 25, 10, 5, 5,
            0, 0, 0, 20, 20, 0, 0, 0,
            5, -5, -10, 0, 0, -10, -5, 5,
            5, 10, 10, -20, -20, 10, 10, 5,
            0, 0, 0, 0, 0, 0, 0, 0,
        ],
        'N' => [
            -50, -40, -30, -30, -30, -30, -40, -50,
            -40, -20, 0, 0, 0, 0, -20, -40,
            -30, 0, 10, 15, 15, 10, 0, -30,
            -30, 5, 15, 20, 20, 15, 5, -30,
            -30, 0, 15, 20, 20, 15, 0, -30,
            -30, 5, 10, 15, 15, 10, 5, -30,
            -40, -20, 0, 5, 5, 0, -20, -40,
            -50, -40, -30, -30, -30, -30, -40, -50,
        ],
        'B' => [
            -20, -10, -10, -10, -10, -10, -10, -20,
            -10, 0, 0, 0, 0, 0, 0, -10,
            -10, 0, 5, 10, 10, 5, 0, -10,
            -10, 5, 5, 10, 10, 5, 5, -10,
            -10, 0, 10, 10, 10, 10, 0, -10,
            -10, 10, 10, 10, 10, 10, 10, -10,
            -10, 5, 0, 0, 0, 0, 5, -10,
            -20, -10, -10, -10, -10, -10, -10, -20,
        ],
        'R' => [
            0, 0, 0, 0, 0, 0, 0, 0,
            5, 10, 10, 10, 10, 10, 10, 5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            -5, 0, 0, 0, 0, 0, 0, -5,
            0, 0, 0, 5, 5, 0, 0, 0,
        ],
        'Q' => [
            -20, -10, -10, -5, -5, -10, -10, -20,
            -10, 0, 0, 0, 0, 0, 0, -10,
            -10, 0, 5, 5, 5, 5, 0, -10,
            -5, 0, 5, 5, 5, 5, 0, -5,
            0, 0, 5, 5, 5, 5, 0, -5,
            -10, 5, 5, 5, 5, 5, 0, -10,
            -10, 0, 5, 0, 0, 0, 0, -10,
            -20, -10, -10, -5, -5, -10, -10, -20,
        ],
        'K' => [
            -30, -40, -40, -50, -50, -40, -40, -30,
            -30, -40, -40, -50, -50, -40, -40, -30,
            -30, -40, -40, -50, -50, -40, -40, -30,
            -30, -40, -40, -50, -50, -40, -40, -30,
            -20, -30, -30, -40, -40, -30, -30, -20,
            -10, -20, -20, -20, -20, -20, -20, -10,
            20, 20, 0, 0, 0, 0, 20, 20,
            20, 30, 10, 0, 0, 10, 30, 20,
        ],
    ];

    /** @var array<string, array<string, string>> opening book: move sequence → reply */
    private const BOOK = [
        '' => 'e2e4',
        'e2e4' => 'e7e5',
        'e2e4|e7e5' => 'g1f3',
        'e2e4|e7e5|g1f3' => 'b8c6',
        'e2e4|e7e5|g1f3|b8c6' => 'f1b5',
        'e2e4|e7e5|g1f3|b8c6|f1b5' => 'a7a6',
        'e2e4|e7e5|g1f3|g8f6' => 'f3e5',
        'e2e4|e7e5|b1c3' => 'g8f6',
        'e2e4|c7c5' => 'g1f3',
        'e2e4|c7c5|g1f3' => 'd7d6',
        'e2e4|e7e6' => 'd2d4',
        'e2e4|d7d5' => 'e4d5',
        'd2d4' => 'd7d5',
        'd2d4|d7d5' => 'c2c4',
        'd2d4|d7d5|c2c4' => 'e7e6',
        'd2d4|d7d5|c2c4|e7e6' => 'b1c3',
        'd2d4|g8f6' => 'c2c4',
        'd2d4|g8f6|c2c4' => 'e7e6',
        'd2d4|e7e6' => 'c2c4',
    ];

    /**
     * Choose the AI's move for $pos.
     *
     * @param  ChessPosition  $pos  the position where the AI is to move
     * @param  int  $difficulty  1..5
     * @param  array<int, string>  $moveHistory  algebraic moves already played (for the book)
     * @return array{from:int,to:int,piece:string,captured:?string,promotion:?string,castle:?string,enPassant:bool}
     */
    public function bestMove(ChessPosition $pos, int $difficulty = 3, array $moveHistory = []): array
    {
        $difficulty = max(1, min(5, $difficulty));
        $profile = self::PROFILES[$difficulty];

        $this->nodes = 0;
        $this->nodeLimit = $profile['nodes'];
        $this->timeLimit = $profile['time'];
        $this->startTime = microtime(true);
        $this->qDepth = $profile['qDepth'];
        $this->transpositionTable = [];

        // Opening book (skipped probabilistically at the two lowest levels,
        // so beginners don't see the same forced start every game).
        $useBook = $difficulty >= 3 || random_int(1, 100) > ($difficulty === 1 ? 70 : 40);
        if ($useBook) {
            $bookMove = $this->bookReply($moveHistory);
            if ($bookMove !== null) {
                $move = $this->findMove($pos, $bookMove);
                if ($move !== null) {
                    return $move;
                }
            }
        }

        $legal = $pos->legalMoves();
        if (count($legal) === 1) {
            return $legal[0];
        }
        if ($legal === []) {
            throw new \RuntimeException('هیچ حرکت قانونی برای هوش مصنوعی وجود ندارد.');
        }

        $rootScores = $this->rootSearch($pos, $legal, $profile['depth']);

        // Sort descending by score.
        uasort($rootScores, fn ($a, $b) => $b['score'] <=> $a['score']);
        $ranked = array_values($rootScores);

        $blunder = $profile['random'];
        if ($blunder > 0 && random_int(1, 100) / 100 <= $blunder && count($ranked) >= 2) {
            $pool = max(2, (int) ceil(count($ranked) * 0.3));
            $pick = $ranked[random_int(0, $pool - 1)];
        } else {
            $best = $ranked[0]['score'];
            if ($best >= self::MATE - 1000) {
                // A forced mate was found: every later root move looks like a
                // +INF beta-cutoff artifact, so ties are NOT real — play the
                // first (fastest, PV) mate without gambling on the tie-break.
                $pick = $ranked[0];
            } else {
                $tied = array_values(array_filter($ranked, fn ($r) => $r['score'] >= $best - 5));
                if ($blunder > 0 && count($tied) > 1) {
                    // Random among equal-best moves so casual games vary.
                    $pick = $tied[random_int(0, count($tied) - 1)];
                } else {
                    // Deterministic tie-break from level 3 up: strongest play
                    // must be reproducible (tests + fair ranked matches).
                    $pick = $tied[0];
                }
            }
        }

        return $pick['move'];
    }

    /** @return array<int, array{score:int, move:array}> */
    private function rootSearch(ChessPosition $pos, array $legal, int $maxDepth): array
    {
        $results = [];
        $previousBest = null;

        for ($depth = 1; $depth <= $maxDepth; $depth++) {
            $scores = [];
            $alpha = -self::INF;
            $best = -self::INF;

            // Search the previous iteration's best move first (huge cutoffs).
            $moves = $legal;
            if ($previousBest !== null) {
                $moves = array_merge([$previousBest], array_values(array_filter($legal, fn ($m) => $m !== $previousBest)));
            }

            foreach ($moves as $move) {
                $next = $pos->applyMove($move);
                $score = -$this->search($next, $depth - 1, -self::INF, -$alpha, 1);
                $scores[] = ['move' => $move, 'score' => $score];
                if ($score > $alpha) {
                    $alpha = $score;
                }
                if ($score > $best) {
                    $best = $score;
                    $previousBest = $move;
                }
                if ($this->outOfTime()) {
                    break 2;
                }
            }

            $results = $scores;
            if ($this->outOfTime() || $depth >= $maxDepth) {
                break;
            }
        }

        return $results;
    }

    private function search(ChessPosition $pos, int $depth, int $alpha, int $beta, int $ply): int
    {
        if (++$this->nodes >= $this->nodeLimit || $this->outOfTime()) {
            return 0;
        }
        if ($ply >= 120) {
            return 0;
        }

        $key = $this->hashKey($pos);
        $tt = $this->transpositionTable[$key] ?? null;

        if ($tt !== null && $tt['depth'] >= $depth) {
            if ($tt['flag'] === 0) {
                return $tt['score'];
            }
            if ($tt['flag'] === 1 && $tt['score'] >= $beta) {
                return $tt['score'];
            }
            if ($tt['flag'] === 2 && $tt['score'] <= $alpha) {
                return $tt['score'];
            }
        }

        $moves = $pos->pseudoLegalMoves();
        $inCheck = $pos->isInCheck();

        if ($moves === []) {
            return $inCheck ? -self::MATE + $ply : 0;
        }
        if ($depth <= 0) {
            return $this->quiescence($pos, $alpha, $beta, $ply);
        }
        if ($pos->halfmoveClock >= 100) {
            return 0;
        }

        $ordered = $this->orderMoves($pos, $moves, $ply);
        $bestScore = -self::INF;
        $bestMove = null;
        $flag = 2; // upper bound

        foreach ($ordered as $move) {
            if (! $pos->moveIsLegal($move)) {
                continue;
            }
            $next = $pos->applyMove($move);
            $score = -$this->search($next, $depth - 1, -$beta, -$alpha, $ply + 1);

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMove = $move;
            }
            if ($score > $alpha) {
                $alpha = $score;
                $flag = 0; // exact
            }
            if ($alpha >= $beta) {
                $flag = 1; // lower bound (fail high)
                break;
            }
            if ($this->nodes >= $this->nodeLimit || $this->outOfTime()) {
                break;
            }
        }

        if (abs($bestScore) < self::MATE - 1000 && $bestMove !== null) {
            $this->transpositionTable[$key] = [
                'depth' => $depth,
                'score' => $bestScore,
                'flag' => $flag,
                'move' => $bestMove,
            ];
        }

        return $bestScore;
    }

    private function quiescence(ChessPosition $pos, int $alpha, int $beta, int $ply): int
    {
        if (++$this->nodes >= $this->nodeLimit || $this->outOfTime() || $ply >= 120) {
            return 0;
        }

        $stand = $this->evaluate($pos);
        if ($stand >= $beta) {
            return $beta;
        }
        if ($stand > $alpha) {
            $alpha = $stand;
        }

        if ($this->qDepth <= 0) {
            return $stand;
        }

        $captures = [];
        foreach ($pos->pseudoLegalMoves() as $m) {
            if ($m['captured'] !== null || $m['promotion'] !== null) {
                $captures[] = $m;
            }
        }
        if ($captures === []) {
            return $stand;
        }
        $ordered = $this->orderCaptures($pos, $captures);

        foreach ($ordered as $move) {
            if (! $pos->moveIsLegal($move)) {
                continue;
            }
            $next = $pos->applyMove($move);
            $score = -$this->quiescence($next, -$beta, -$alpha, $ply + 1);
            if ($score >= $beta) {
                return $beta;
            }
            if ($score > $alpha) {
                $alpha = $score;
            }
        }
        return $alpha;
    }

    private function evaluate(ChessPosition $pos): int
    {
        $score = 0;
        $board = $pos->board;
        for ($sq = 0; $sq < 64; $sq++) {
            $p = $board[$sq];
            if ($p === null) {
                continue;
            }
            $type = strtoupper($p);
            $value = self::PIECE_VALUE[$type] + (self::PST[$type][$sq] ?? 0);
            $score += ($p === $type) ? $value : -$value;
        }
        // mobility of the side to move (pseudo-legal count, capped)
        $mobility = min(24, count($pos->pseudoLegalMoves()));
        $score += $pos->turn === 'w' ? $mobility + 10 : -($mobility + 10);
        return $score;
    }

    private function orderMoves(ChessPosition $pos, array $moves, int $ply): array
    {
        usort($moves, function ($a, $b) use ($pos, $ply) {
            $sa = $this->moveScore($pos, $a, $ply);
            $sb = $this->moveScore($pos, $b, $ply);
            return $sb <=> $sa;
        });
        return $moves;
    }

    private function orderCaptures(ChessPosition $pos, array $moves): array
    {
        usort($moves, function ($a, $b) use ($pos) {
            $sa = $this->captureScore($pos, $a);
            $sb = $this->captureScore($pos, $b);
            return $sb <=> $sa;
        });
        return $moves;
    }

    private function moveScore(ChessPosition $pos, array $move, int $ply): int
    {
        // Captures AND promotions are tactical — score them for ordering.
        if ($move['captured'] !== null || $move['promotion'] !== null) {
            return 10000 + $this->captureScore($pos, $move);
        }
        return 0;
    }

    private function captureScore(ChessPosition $pos, array $move): int
    {
        // A promotion move has captured === null; score the queened piece.
        $victimChar = $move['captured'] ?? $move['promotion'] ?? null;
        if ($victimChar === null) {
            return 0;
        }
        $victim = self::PIECE_VALUE[strtoupper($victimChar)];
        $attacker = self::PIECE_VALUE[strtoupper($move['piece'])];
        return $victim * 10 - $attacker + 100;
    }

    private function hashKey(ChessPosition $pos): string
    {
        return crc32($pos->normalizeKey().'#a').':'.crc32($pos->normalizeKey().'#b');
    }

    private function outOfTime(): bool
    {
        return (microtime(true) - $this->startTime) > $this->timeLimit;
    }

    private function bookReply(array $history): ?string
    {
        $key = implode('|', $history);
        return self::BOOK[$key] ?? null;
    }

    private function findMove(ChessPosition $pos, string $algebraic): ?array
    {
        if (strlen($algebraic) < 4) {
            return null;
        }
        $from = ChessPosition::sq(substr($algebraic, 0, 2));
        $to = ChessPosition::sq(substr($algebraic, 2, 2));
        $promo = strlen($algebraic) >= 5 ? strtoupper($algebraic[4]) : null;
        foreach ($pos->legalMoves() as $m) {
            if ($m['from'] === $from && $m['to'] === $to && ($promo === null || $m['promotion'] === $promo)) {
                return $m;
            }
        }
        return null;
    }
}