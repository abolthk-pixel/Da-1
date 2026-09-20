<?php

namespace Tests\Unit\Chess;

use App\Chess\ChessAI;
use App\Chess\ChessPosition;
use PHPUnit\Framework\TestCase;

class ChessAITest extends TestCase
{
    public function test_all_difficulties_return_legal_moves(): void
    {
        $ai = new ChessAI();
        foreach (array_keys(ChessAI::PROFILES) as $level) {
            $pos = ChessPosition::start();
            $move = $ai->bestMove($pos, $level);
            $this->assertTrue($pos->moveIsLegal($move), "level {$level} must play a legal move");
        }
    }

    public function test_difficulties_have_distinct_profiles(): void
    {
        $depths = array_column(ChessAI::PROFILES, 'depth');
        $this->assertSame([1, 2, 3, 4, 6], array_values($depths));
        $randomness = array_column(ChessAI::PROFILES, 'random');
        $this->assertGreaterThan($randomness[3], $randomness[0], 'beginner must blunder more than medium');
        $this->assertSame(0.0, $randomness[4], 'master must never blunder randomly');
    }

    public function test_ai_finds_mate_in_one(): void
    {
        // Ra8# available — every decent level must find it.
        $ai = new ChessAI();
        $pos = ChessPosition::fromFen('6k1/5ppp/8/8/8/8/8/R5K1 w - - 0 1');
        $move = $ai->bestMove($pos, 3);
        $after = $pos->applyMove($move);
        $this->assertTrue($after->isCheckmate(), 'medium AI must deliver mate in one');
    }

    public function test_ai_avoids_blundering_queen(): void
    {
        // Queen a4 is en prise: Qxa5 hangs it to the b5 pawn, and squares
        // c4/a4 are also attacked by that pawn. The AI must escape to a safe
        // square rather than leave the queen hanging.
        $ai = new ChessAI();
        $pos = ChessPosition::fromFen('4k3/8/8/rp6/Q7/8/8/4K3 w - - 0 1');
        $move = $ai->bestMove($pos, 3);
        $after = $pos->applyMove($move);
        $qsq = null;
        foreach ($after->board as $sq => $p) {
            if ($p === 'Q') {
                $qsq = $sq;
            }
        }
        $this->assertNotNull($qsq, 'queen stays on the board');
        $this->assertFalse($after->isSquareAttacked($qsq, 'b'), 'queen must not end on an attacked square');
    }

    public function test_ai_handles_queening_threat_without_warnings(): void
    {
        // Regression: quiescence used to run captureScore on promotion moves
        // (captured === null), crashing with "Undefined array key \"\"" and
        // rejecting the human move that triggered the AI reply.
        set_error_handler(fn ($severity, $message) => throw new \ErrorException($message));
        try {
            $ai = new ChessAI();
            $pos = ChessPosition::fromFen('4k3/P6K/8/8/8/8/8/8 b - - 0 1');
            $move = $ai->bestMove($pos, 3);
            $this->assertTrue($pos->moveIsLegal($move), 'AI must reply legally next to a queening pawn');
        } finally {
            restore_error_handler();
        }
    }

    public function test_opening_book_plays_e4(): void
    {
        $ai = new ChessAI();
        $pos = ChessPosition::start();
        $move = $ai->bestMove($pos, 3, []);
        $this->assertSame('e2', ChessPosition::name($move['from']));
        $this->assertSame('e4', ChessPosition::name($move['to']));
    }

    public function test_ai_vs_ai_games_stay_legal(): void
    {
        $ai = new ChessAI();
        foreach ([1, 2] as $whiteLevel) {
            $pos = ChessPosition::start();
            $history = [];
            for ($ply = 0; $ply < 600; $ply++) {
                $level = $pos->turn() === 'w' ? $whiteLevel : 2;
                $move = $ai->bestMove($pos, $level, $history);
                $this->assertTrue($pos->moveIsLegal($move), "ply {$ply}: AI must only play legal moves");
                $history[] = ChessPosition::name($move['from']).ChessPosition::name($move['to']);
                $pos = $pos->applyMove($move);
                $state = $pos->gameState();
                if ($state['checkmate'] || $state['stalemate']) {
                    break;
                }
            }
            $state = $pos->gameState();
            $this->assertTrue(
                $state['checkmate'] || $state['stalemate'] || $state['insufficientMaterial'] || $state['threefold'] || $state['fiftyMove'],
                'AI game should reach a legal end condition'
            );
        }
    }
}