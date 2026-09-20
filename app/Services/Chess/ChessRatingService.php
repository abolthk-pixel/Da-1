<?php

namespace App\Services\Chess;

/**
 * Elo rating — real algorithm, applied only to ranked games.
 *
 * new = old + K × (score − expected), K = 32 (24 above 2100).
 * The outcome is always derived server-side from the game result; the
 * client only ever receives the before/after numbers.
 */
class ChessRatingService
{
    public const START_RATING = 1200;

    /** @return array{white:int, black:int, whiteDelta:int, blackDelta:int} */
    public function apply(int $whiteBefore, int $blackBefore, string $result): array
    {
        $scoreW = match ($result) {
            'white' => 1.0,
            'black' => 0.0,
            default => 0.5,
        };

        $expectedW = 1 / (1 + 10 ** (($blackBefore - $whiteBefore) / 400));
        $expectedB = 1 - $expectedW;

        $kW = $whiteBefore >= 2100 ? 24 : 32;
        $kB = $blackBefore >= 2100 ? 24 : 32;

        $whiteAfter = (int) round($whiteBefore + $kW * ($scoreW - $expectedW));
        $blackAfter = (int) round($blackBefore + $kB * ((1 - $scoreW) - $expectedB));

        return [
            'white' => $whiteAfter,
            'black' => $blackAfter,
            'whiteDelta' => $whiteAfter - $whiteBefore,
            'blackDelta' => $blackAfter - $blackBefore,
        ];
    }
}