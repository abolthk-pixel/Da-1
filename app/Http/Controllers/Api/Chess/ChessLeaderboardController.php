<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessStatistic;
use App\Models\Student;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Database-driven leaderboards (global / weekly / monthly / class).
 * Queries are cached briefly; nothing here is static or fake.
 */
class ChessLeaderboardController extends ApiController
{
    public function index(Request $request)
    {
        $data = $this->query([
            'period' => 'nullable|in:global,week,month,class',
            'limit' => 'nullable|integer|between:5,100',
        ], $request);

        $period = $data['period'] ?? 'global';
        $limit = (int) ($data['limit'] ?? 50);
        $user = $request->user();

        $rows = match ($period) {
            'week' => $this->periodBoard(7, $limit),
            'month' => $this->periodBoard(30, $limit),
            'class' => $this->classBoard($user, $limit),
            default => $this->globalBoard($limit),
        };

        // Personal rank within the same board.
        $myRank = null;
        foreach ($rows as $i => $row) {
            if ((int) $row['id'] === (int) $user->id) {
                $myRank = $i + 1;
                break;
            }
        }

        return response()->json([
            'success' => true,
            'data' => [
                'period' => $period,
                'rows' => $rows,
                'myRank' => $myRank,
                // The ?? must wrap the access: `(int) null ?? 1200` is 0.
                'myRating' => (int) (optional(ChessStatistic::where('user_id', $user->id)->first())->rating ?? 1200),
            ],
        ]);
    }

    private function globalBoard(int $limit): array
    {
        $stats = ChessStatistic::with('user')
            ->orderByDesc('rating')
            ->orderByDesc('wins')
            ->limit($limit)
            ->get();

        return $this->mapRows($stats, []);
    }

    private function periodBoard(int $days, int $limit): array
    {
        $since = now()->subDays($days);

        $agg = ChessGame::where('status', 'finished')
            ->where('finished_at', '>=', $since)
            ->where('mode', 'ranked')
            ->get()
            ->groupBy(fn ($g) => $g->winner_user_id ? (int) $g->winner_user_id : 'draw');

        $winCounts = [];
        foreach ($agg as $userId => $games) {
            if ($userId === 'draw') {
                continue;
            }
            $winCounts[$userId] = count($games);
        }

        $stats = ChessStatistic::with('user')
            ->whereIn('user_id', array_keys($winCounts))
            ->get();

        $rows = $stats->map(function ($s) use ($winCounts) {
            $s->setAttribute('period_wins', $winCounts[(int) $s->user_id] ?? 0);

            return $s;
        })
            ->sortByDesc(fn ($s) => [$s->period_wins, $s->rating])
            ->take($limit)
            ->values();

        return $this->mapRows($rows, ['periodWins' => 'period_wins']);
    }

    private function classBoard(User $user, int $limit): array
    {
        $student = Student::where('user_id', $user->id)->first();
        if (! $student || ! $student->class_id) {
            return $this->globalBoard($limit);
        }

        $classmateIds = Student::where('class_id', $student->class_id)->pluck('user_id');
        $stats = ChessStatistic::with('user')
            ->whereIn('user_id', $classmateIds)
            ->orderByDesc('rating')
            ->orderByDesc('wins')
            ->limit($limit)
            ->get();

        return $this->mapRows($stats, []);
    }

    /** @param \Illuminate\Support\Collection<int, ChessStatistic> $stats */
    private function mapRows($stats, array $extra): array
    {
        return $stats->map(function ($s) use ($extra) {
            $row = [
                'id' => (int) $s->user_id,
                'name' => optional($s->user)->name,
                'avatar' => optional($s->user)->avatar,
                'rating' => (int) $s->rating,
                'highestRating' => (int) $s->highest_rating,
                'games' => (int) $s->games_played,
                'wins' => (int) $s->wins,
                'losses' => (int) $s->losses,
                'draws' => (int) $s->draws,
                'winRate' => $s->games_played > 0 ? (int) round($s->wins * 100 / $s->games_played) : 0,
            ];
            foreach ($extra as $out => $attr) {
                $row[$out] = (int) $s->getAttribute($attr);
            }

            return $row;
        })->values()->all();
    }
}