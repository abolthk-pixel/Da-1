<?php

namespace App\Services\Chess;

use App\Chess\ChessAI;
use App\Chess\ChessPosition;
use App\Models\Chess\ChessGame;

/**
 * Wraps the pure ChessAI engine for the game context: picks the profile,
 * reconstructs the position + move history from persisted data, and returns
 * a move in the engine's move-array shape.
 */
class ChessAIService
{
    public function __construct(private ChessAI $ai = new ChessAI())
    {
    }

    /** @return array{from:int,to:int,piece:string,captured:?string,promotion:?string,castle:?string,enPassant:bool} */
    public function moveFor(ChessGame $game): array
    {
        $difficulty = max(1, min(5, (int) $game->ai_difficulty));
        $pos = ChessPosition::fromFen($game->current_fen);

        // Rebuild the algebraic history for the opening book.
        $history = [];
        foreach ($game->moves as $m) {
            $history[] = $m->from_square.$m->to_square;
        }

        return $this->ai->bestMove($pos, $difficulty, $history);
    }
}