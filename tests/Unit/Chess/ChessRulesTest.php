<?php

namespace Tests\Unit\Chess;

use App\Chess\ChessPosition;
use PHPUnit\Framework\TestCase;

class ChessRulesTest extends TestCase
{
    /* ---------------------------------------------------------------- */
    /*  perft — move-generator correctness against published node counts  */
    /* ---------------------------------------------------------------- */

    public function test_perft_start_position(): void
    {
        $pos = ChessPosition::start();
        $this->assertSame(20, $this->perft($pos, 1));
        $this->assertSame(400, $this->perft($pos, 2));
        $this->assertSame(8902, $this->perft($pos, 3));
        $this->assertSame(197281, $this->perft($pos, 4));
    }

    public function test_perft_kiwipete_castling_and_ep(): void
    {
        // r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 0 1
        $pos = ChessPosition::fromFen('r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 0 1');
        $this->assertSame(48, $this->perft($pos, 1));
        $this->assertSame(2039, $this->perft($pos, 2));
        $this->assertSame(97862, $this->perft($pos, 3));
    }

    public function test_perft_promotions(): void
    {
        // r3k2r/Pppp1ppp/1b3nbN/nP6/BBP1P3/q4N2/Pp1P2PP/R2Q1RK1 w kq - 0 1
        $pos = ChessPosition::fromFen('r3k2r/Pppp1ppp/1b3nbN/nP6/BBP1P3/q4N2/Pp1P2PP/R2Q1RK1 w kq - 0 1');
        $this->assertSame(6, $this->perft($pos, 1));
        $this->assertSame(264, $this->perft($pos, 2));
        $this->assertSame(9467, $this->perft($pos, 3));
    }

    public function test_perft_en_passant(): void
    {
        // rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ - 1 8
        $pos = ChessPosition::fromFen('rnbq1k1r/pp1Pbppp/2p5/8/2B5/8/PPP1NnPP/RNBQK2R w KQ - 1 8');
        $this->assertSame(44, $this->perft($pos, 1));
        $this->assertSame(1486, $this->perft($pos, 2));
        $this->assertSame(62379, $this->perft($pos, 3));
    }

    /* ---------------------------------------------------------------- */
    /*  Basics                                                            */
    /* ---------------------------------------------------------------- */

    public function test_initial_position_move_counts(): void
    {
        $pos = ChessPosition::start();
        $this->assertCount(20, $pos->legalMoves());
        $this->assertSame('w', $pos->turn());
        $this->assertFalse($pos->isInCheck());
        $this->assertFalse($pos->isCheckmate());
        $this->assertFalse($pos->isStalemate());
    }

    public function test_fen_roundtrip(): void
    {
        $pos = ChessPosition::start();
        $this->assertSame(ChessPosition::START_FEN, $pos->toFen());

        $fen = 'r3k2r/p1ppqpb1/bn2pnp1/3PN3/1p2P3/2N2Q1p/PPPBBPPP/R3K2R w KQkq - 0 1';
        $this->assertSame($fen, ChessPosition::fromFen($fen)->toFen());
    }

    public function test_king_cannot_move_into_attack(): void
    {
        // White king e1, black rook e8 attacking the e-file — king has no e-file moves.
        $pos = ChessPosition::fromFen('4r3/8/8/8/8/8/8/4K3 w - - 0 1');
        foreach ($pos->legalMoves() as $m) {
            $this->assertNotSame('e2', ChessPosition::name($m['to']));
        }
    }

    public function test_pinned_piece_cannot_move(): void
    {
        // White bishop e2 pinned by black rook on e-file: it may not move away.
        $pos = ChessPosition::fromFen('4r3/8/8/8/8/8/4B3/4K3 w - - 0 1');
        foreach ($pos->legalMoves() as $m) {
            $this->assertNotSame('e2', ChessPosition::name($m['from']));
        }
    }

    public function test_pawn_double_move_blocked_by_piece(): void
    {
        // d2 pawn with a piece on d4 — no double push.
        $pos = ChessPosition::fromFen('4k3/8/8/8/3p4/8/3P4/4K3 w - - 0 1');
        $moves = $pos->legalMoves('d2');
        foreach ($moves as $m) {
            $this->assertNotSame('d4', ChessPosition::name($m['to']));
        }
    }

    /* ---------------------------------------------------------------- */
    /*  Castling                                                          */
    /* ---------------------------------------------------------------- */

    public function test_castling_kingside_and_queenside(): void
    {
        $pos = ChessPosition::fromFen('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1');
        $moves = $pos->legalMoves('e1');
        $tos = array_map(fn ($m) => ChessPosition::name($m['to']), $moves);
        $this->assertContains('g1', $tos);
        $this->assertContains('c1', $tos);

        // After O-O the rook lands on f1.
        $castle = null;
        foreach ($moves as $m) {
            if (($m['castle'] ?? null) === 'K') {
                $castle = $m;
            }
        }
        $this->assertNotNull($castle);
        $after = $pos->applyMove($castle);
        $this->assertSame('K', $after->pieceAt(ChessPosition::sq('g1')));
        $this->assertSame('R', $after->pieceAt(ChessPosition::sq('f1')));
        $this->assertNull($after->pieceAt(ChessPosition::sq('h1')));
    }

    public function test_castling_blocked_when_squares_occupied(): void
    {
        // Bishop on f1 blocks O-O, but the king may still walk to g1 — so we
        // assert on the castle flag, not the destination square.
        $pos = ChessPosition::fromFen('r3k2r/8/8/8/8/8/8/R3KB1R w KQkq - 0 1'); // bishop on f1
        $hasCastleK = false;
        $hasCastleQ = false;
        foreach ($pos->legalMoves('e1') as $m) {
            if (($m['castle'] ?? null) === 'K') {
                $hasCastleK = true;
            }
            if (($m['castle'] ?? null) === 'Q') {
                $hasCastleQ = true;
            }
        }
        $this->assertFalse($hasCastleK);
        $this->assertTrue($hasCastleQ, 'queenside still free');
    }

    public function test_castling_illegal_when_king_in_check(): void
    {
        $pos = ChessPosition::fromFen('r3k2r/8/8/8/8/8/4r3/R3K2R w KQkq - 0 1'); // rook attacks e1
        $tos = array_map(fn ($m) => ChessPosition::name($m['to']), $pos->legalMoves('e1'));
        $this->assertNotContains('g1', $tos);
        $this->assertNotContains('c1', $tos);
    }

    public function test_castling_illegal_through_attacked_square(): void
    {
        // Black rook on f8 attacks f1 — kingside castling must be impossible.
        $pos = ChessPosition::fromFen('5r2/8/8/8/8/8/8/R3K2R w KQ - 0 1');
        $tos = array_map(fn ($m) => ChessPosition::name($m['to']), $pos->legalMoves('e1'));
        $this->assertNotContains('g1', $tos);
        $this->assertContains('c1', $tos);
    }

    public function test_castling_rights_lost_when_rook_returns(): void
    {
        // Rook leaves h1 and comes back — kingside right must stay lost.
        $pos = ChessPosition::fromFen('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1');
        $rookMove = $this->findMove($pos, 'h1', 'h2');
        $this->assertNotNull($rookMove);
        $after1 = $pos->applyMove($rookMove);
        $bm = $this->findMove($after1, 'e8', 'e7');
        $this->assertNotNull($bm);
        $after2 = $after1->applyMove($bm);
        $back = $this->findMove($after2, 'h2', 'h1');
        $this->assertNotNull($back);
        $after3 = $after2->applyMove($back);
        // It is black to move now; give black a quiet king move so white's
        // castling rights can be inspected.
        $bm2 = $this->findMove($after3, 'e7', 'e8');
        $this->assertNotNull($bm2);
        $after4 = $after3->applyMove($bm2);
        $hasK = false;
        $hasQ = false;
        foreach ($after4->legalMoves('e1') as $m) {
            if (($m['castle'] ?? null) === 'K') {
                $hasK = true;
            }
            if (($m['castle'] ?? null) === 'Q') {
                $hasQ = true;
            }
        }
        $this->assertFalse($hasK, 'kingside right must be lost forever');
        $this->assertTrue($hasQ, 'queenside right stays intact');
    }

    /* ---------------------------------------------------------------- */
    /*  En passant                                                        */
    /* ---------------------------------------------------------------- */

    public function test_en_passant_capture(): void
    {
        // White pawn e5, black just played d7-d5, ep target d6.
        $pos = ChessPosition::fromFen('rnbqkbnr/ppp1p1pp/8/3pPp2/8/8/PPPP1PPP/RNBQKBNR w KQkq f6 0 3');
        $moves = $pos->legalMoves('e5');
        $found = false;
        foreach ($moves as $m) {
            if (($m['enPassant'] ?? false) && ChessPosition::name($m['to']) === 'f6') {
                $found = true;
                $after = $pos->applyMove($m);
                $this->assertSame('P', $after->pieceAt(ChessPosition::sq('f6')));
                $this->assertNull($after->pieceAt(ChessPosition::sq('f5')), 'captured pawn must disappear');
            }
        }
        $this->assertTrue($found, 'en passant f6 must be available');
    }

    public function test_en_passant_expires_after_one_ply(): void
    {
        $pos = ChessPosition::fromFen('rnbqkbnr/ppp1p1pp/8/3pPp2/8/8/PPPP1PPP/RNBQKBNR w KQkq f6 0 3');
        // white plays a non-pawn move, ep target must disappear
        $moves = $pos->legalMoves('g1');
        $this->assertNotEmpty($moves);
        $after = $pos->applyMove($moves[0]);
        $this->assertNull($after->ep);
        // black replies, then white can no longer capture en passant
        $bmoves = $after->legalMoves();
        $this->assertNotEmpty($bmoves);
        $after2 = $after->applyMove($bmoves[0]);
        foreach ($after2->legalMoves('e5') as $m) {
            $this->assertFalse($m['enPassant'] ?? false);
        }
    }

    /* ---------------------------------------------------------------- */
    /*  Promotion                                                         */
    /* ---------------------------------------------------------------- */

    public function test_promotion_generates_four_choices(): void
    {
        // King on a8 so e8 is free for the promoting pawn.
        $pos = ChessPosition::fromFen('k7/4P3/8/8/8/8/8/4K3 w - - 0 1');
        $promos = array_filter($pos->legalMoves('e7'), fn ($m) => $m['promotion'] !== null);
        $this->assertCount(4, $promos);
        $pieces = array_map(fn ($m) => $m['promotion'], $promos);
        sort($pieces);
        $this->assertSame(['B', 'N', 'Q', 'R'], $pieces);
    }

    public function test_promotion_capture_with_check(): void
    {
        // Black rook on f8, king on h8: e7 captures f8=Q delivering check.
        $pos = ChessPosition::fromFen('5r1k/4P3/8/8/8/8/8/4K3 w - - 0 1');
        $moves = $pos->legalMoves('e7');
        $cap = null;
        foreach ($moves as $m) {
            if ($m['to'] === ChessPosition::sq('f8') && $m['captured'] !== null) {
                $cap = $m; // first generated promo is the queen
                break;
            }
        }
        $this->assertNotNull($cap);
        $after = $pos->applyMove($cap);
        $this->assertSame('Q', $after->pieceAt(ChessPosition::sq('f8')));
    }

    /* ---------------------------------------------------------------- */
    /*  Check / mate / stalemate                                         */
    /* ---------------------------------------------------------------- */

    public function test_fools_mate(): void
    {
        // 1.f3 e5 2.g4 Qh4# — black to move delivers checkmate.
        $pos = ChessPosition::start();
        $pos = $pos->applyMove($this->findMove($pos, 'f2', 'f3'));
        $pos = $pos->applyMove($this->findMove($pos, 'e7', 'e5'));
        $pos = $pos->applyMove($this->findMove($pos, 'g2', 'g4'));
        $this->assertFalse($pos->isInCheck('w')); // not yet — Qh4+ delivers the mate
        $this->assertFalse($pos->isCheckmate());
        $pos = $pos->applyMove($this->findMove($pos, 'd8', 'h4'));
        $this->assertTrue($pos->isCheckmate());
        $this->assertFalse($pos->isStalemate());
        $this->assertSame([], $pos->legalMoves());
    }

    public function test_back_rank_mate(): void
    {
        $pos = ChessPosition::fromFen('6k1/5ppp/8/8/8/8/8/R5K1 w - - 0 1');
        $this->assertFalse($pos->isCheckmate());
        // Ra8# — king boxed by own pawns
        $moves = $pos->legalMoves('a1');
        $mate = null;
        foreach ($moves as $m) {
            if ($m['to'] === ChessPosition::sq('a8')) {
                $mate = $m;
            }
        }
        $this->assertNotNull($mate);
        $after = $pos->applyMove($mate);
        $this->assertTrue($after->isCheckmate());
        $this->assertSame('Ra8#', $pos->sanFor($mate));
    }

    public function test_stalemate(): void
    {
        // Black king h8, white queen f7 + king g6 — black to move is stalemate.
        $pos = ChessPosition::fromFen('7k/5Q2/6K1/8/8/8/8/8 b - - 0 1');
        $this->assertTrue($pos->isStalemate());
        $this->assertFalse($pos->isCheckmate());
        $this->assertSame([], $pos->legalMoves());
    }

    /* ---------------------------------------------------------------- */
    /*  Draws                                                            */
    /* ---------------------------------------------------------------- */

    public function test_threefold_repetition(): void
    {
        $pos = ChessPosition::fromFen('4k3/8/8/8/8/8/8/4K3 w - - 0 1');
        $loop = [
            ['e1', 'e2'], ['e8', 'e7'],
            ['e2', 'e1'], ['e7', 'e8'],
            ['e1', 'e2'], ['e8', 'e7'],
            ['e2', 'e1'], ['e7', 'e8'],
        ];
        foreach ($loop as [$from, $to]) {
            $m = $this->findMove($pos, $from, $to);
            $this->assertNotNull($m, "$from-$to should be legal");
            $pos = $pos->applyMove($m);
        }
        $this->assertTrue($pos->isThreefoldRepetition());
    }

    public function test_fifty_move_rule(): void
    {
        $pos = ChessPosition::fromFen('4k3/8/8/8/8/8/8/4K3 w - - 100 1');
        $this->assertTrue($pos->isFiftyMoveDraw());
        $pos2 = ChessPosition::fromFen('4k3/8/8/8/8/8/8/4K3 w - - 99 1');
        $this->assertFalse($pos2->isFiftyMoveDraw());
    }

    public function test_insufficient_material(): void
    {
        $this->assertTrue(ChessPosition::fromFen('4k3/8/8/8/8/8/8/4K3 w - - 0 1')->isInsufficientMaterial());
        $this->assertTrue(ChessPosition::fromFen('4k3/8/8/8/8/8/2B5/4K3 w - - 0 1')->isInsufficientMaterial());
        $this->assertTrue(ChessPosition::fromFen('4k3/8/8/8/8/8/2b5/4K3 w - - 0 1')->isInsufficientMaterial());
        // Same-color bishops (b2 black + c1 white) are a dead draw.
        $this->assertTrue(ChessPosition::fromFen('4k3/8/8/8/8/8/1b6/2B1K3 w - - 0 1')->isInsufficientMaterial());
        // Opposite-colored bishops (e2 black + c1 white) keep theoretical mate.
        $this->assertFalse(ChessPosition::fromFen('4k3/8/8/8/8/8/4b3/2B1K3 w - - 0 1')->isInsufficientMaterial());
    }

    /* ---------------------------------------------------------------- */
    /*  SAN                                                               */
    /* ---------------------------------------------------------------- */

    public function test_san_basic_moves(): void
    {
        $pos = ChessPosition::start();
        $this->assertSame('e4', $pos->sanFor($this->findMove($pos, 'e2', 'e4')));
        $this->assertSame('Nf3', $pos->sanFor($this->findMove($pos, 'g1', 'f3')));
    }

    public function test_san_castling_and_disambiguation(): void
    {
        $pos = ChessPosition::fromFen('r3k2r/8/8/8/8/8/8/R3K2R w KQkq - 0 1');
        foreach ($pos->legalMoves('e1') as $m) {
            if (($m['castle'] ?? null) === 'K') {
                $this->assertSame('O-O', $pos->sanFor($m));
            }
            if (($m['castle'] ?? null) === 'Q') {
                $this->assertSame('O-O-O', $pos->sanFor($m));
            }
        }

        // Knights on b1 and d1 both reach c3 — disambiguation by file.
        $pos2 = ChessPosition::fromFen('4k3/8/8/8/8/8/8/1N1N2K1 w - - 0 1');
        $found = 0;
        foreach ($pos2->legalMoves() as $m) {
            if (strtoupper($m['piece']) === 'N' && ChessPosition::name($m['to']) === 'c3') {
                $found++;
                $san = $pos2->sanFor($m);
                $this->assertMatchesRegularExpression('/^N[bd]c3$/', $san);
            }
        }
        $this->assertSame(2, $found);
    }

    public function test_san_promotion(): void
    {
        // King on a5: e8=Q delivers no check, so SAN is exactly 'e8=Q'.
        $pos = ChessPosition::fromFen('8/4P3/8/k7/8/8/8/4K3 w - - 0 1');
        foreach ($pos->legalMoves('e7') as $m) {
            if ($m['promotion'] === 'Q') {
                $this->assertSame('e8=Q', $pos->sanFor($m));
            }
        }
    }

    /* ---------------------------------------------------------------- */
    /*  Helpers                                                           */
    /* ---------------------------------------------------------------- */

    private function perft(ChessPosition $pos, int $depth): int
    {
        if ($depth === 0) {
            return 1;
        }
        $moves = $pos->legalMoves();
        if ($depth === 1) {
            return count($moves);
        }
        $total = 0;
        foreach ($moves as $m) {
            $total += $this->perft($pos->applyMove($m), $depth - 1);
        }
        return $total;
    }

    private function findMove(ChessPosition $pos, string $from, string $to): ?array
    {
        $f = ChessPosition::sq($from);
        $t = ChessPosition::sq($to);
        foreach ($pos->legalMoves($from) as $m) {
            if ($m['to'] === $t) {
                return $m;
            }
        }
        return null;
    }
}