<?php

namespace App\Services\Chess;

use App\Models\Chess\ChessAchievement;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessPlayerAchievement;
use App\Models\Chess\ChessStatistic;
use Illuminate\Support\Collection;

/**
 * Achievement evaluation — every unlock is computed from persisted game
 * data (statistics + the game that just finished), never from client input.
 */
class ChessAchievementService
{
    public function __construct(private ChessRealtimeService $realtime)
    {
    }

    /**
     * The user's current run of finished games without a loss (wins + draws),
     * counted newest-first from real matches. The previous formula returned 0
     * as soon as the player had drawn a single game anywhere in their history,
     * so the "unbeaten run" achievement was effectively unreachable for anyone
     * who had ever agreed a draw.
     */
    private function noLossStreak(int $userId): int
    {
        $games = ChessGame::where('status', 'finished')
            ->where(function ($q) use ($userId) {
                $q->where('white_user_id', $userId)->orWhere('black_user_id', $userId);
            })
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $streak = 0;
        foreach ($games as $game) {
            $color = $game->colorOf($userId);
            if ($color === null) {
                break;
            }
            $lost = $game->result !== 'draw' && $game->result !== ($color === 'w' ? 'white' : 'black');
            if ($lost) {
                break;
            }
            $streak++;
        }

        return $streak;
    }

    /**
     * Evaluate all achievements for a user after a finished game and push
     * 'achievement.unlocked' events + notifications for anything new.
     */
    public function evaluateFor(ChessGame $game, int $userId, string $color): void
    {
        $stats = ChessStatistic::where('user_id', $userId)->first();
        if (! $stats) {
            return;
        }

        $opponent = $color === 'w' ? $game->black_user_id : $game->white_user_id;
        $opponentRating = $opponent ? (int) optional(ChessStatistic::where('user_id', $opponent)->first())->rating : null;
        $beatStrong = false;
        $resultName = $color === 'w' ? 'white' : 'black';
        if ($game->result === $resultName && $opponentRating !== null && $opponentRating > $stats->rating) {
            $beatStrong = true;
        }

        $values = [
            'games_played' => $stats->games_played,
            'wins' => $stats->wins,
            'win_streak' => $stats->win_streak,
            'checkmates' => $stats->checkmates,
            'ai_wins' => $stats->ai_wins,
            'rated_games' => $stats->rated_games,
            'rating' => $stats->rating,
            'no_loss_streak' => $this->noLossStreak($userId),
            'beat_strong' => $beatStrong ? 1 : 0,
        ];

        $owned = ChessPlayerAchievement::where('user_id', $userId)->pluck('achievement_id')->all();

        /** @var Collection<int, ChessAchievement> $catalog */
        $catalog = ChessAchievement::all();

        foreach ($catalog as $achievement) {
            $current = $values[$achievement->condition_type] ?? 0;
            if ($current < (int) $achievement->condition_value) {
                continue;
            }
            if (in_array($achievement->id, $owned, true)) {
                continue;
            }

            ChessPlayerAchievement::create([
                'user_id' => $userId,
                'achievement_id' => $achievement->id,
                'game_id' => $game->id,
            ]);

            $this->realtime->push($userId, 'achievement.unlocked', [
                'achievement' => $achievement->toArray(),
            ], $game->id);
            $this->realtime->notify($userId, 'دستاورد جدید در شطرنج 🏆', $achievement->title.' — '.$achievement->description, $game->id);
        }
    }
}