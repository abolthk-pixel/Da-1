<?php

namespace App\Services\Chess;

use App\Models\Chess\ChessEvent;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessStatistic;
use Illuminate\Support\Facades\DB;

/**
 * Durable realtime outbox + notifications for the chess platform.
 *
 * Every state change writes a row to chess_events (per recipient) so that
 * events survive restarts and any number of clients can replay missed
 * events by id — this is the "no refresh required" guarantee. The SSE
 * stream (ChessRealtimeController) delivers new rows to each user's open
 * connection; the durable table means a client that reconnects never
 * misses a move, a draw offer or a finished game.
 */
class ChessRealtimeService
{
    public const EVENT_TYPES = [
        'invitation.received',
        'invitation.updated',
        'game.started',
        'game.move',
        'game.draw_offered',
        'game.draw_answered',
        'game.finished',
        'game.aborted',
        'game.rematch',
        'achievement.unlocked',
        'rating.updated',
        'chess.disabled',
    ];

    /** Write an outbox event for one recipient. */
    public function push(int $userId, string $type, array $payload = [], ?int $gameId = null): void
    {
        if (! in_array($type, self::EVENT_TYPES, true)) {
            return;
        }
        // Guards the "no human on this side" case (the AI seat has a null
        // user id). Without this the insert violated the user_id foreign key
        // and the request died with a 422 instead of a real answer.
        if ($userId <= 0) {
            return;
        }
        ChessEvent::create([
            'user_id' => $userId,
            'game_id' => $gameId,
            'type' => $type,
            'payload' => $payload,
        ]);
    }

    /**
     * Delete outbox rows older than the retention window so a client that
     * reconnects from id 0 replays only recent events (state is always
     * re-fetched via GET anyway — the outbox is for live pushes, not
     * history). Called from the SSE stream maintenance tick.
     */
    public function pruneEvents(int $retentionDays = 1): int
    {
        return ChessEvent::where('created_at', '<', now()->subDays($retentionDays))->delete();
    }

    /** Push the same event to both players of a game. */
    public function pushToPlayers(ChessGame $game, string $type, array $payload = [], bool $includeAi = false): void
    {
        if ($includeAi || $game->white_type === 'user') {
            $this->push((int) $game->white_user_id, $type, $payload, $game->id);
        }
        if ($includeAi || $game->black_type === 'user') {
            $this->push((int) $game->black_user_id, $type, $payload, $game->id);
        }
    }

    /** Create the in-app notification row (existing notifications table). */
    public function notify(int $userId, string $title, string $message, ?int $relatedId = null): void
    {
        if ($userId <= 0) {
            return;
        }
        DB::table('notifications')->insert([
            'user_id' => $userId,
            'type' => 'chess',
            'title' => mb_substr($title, 0, 150),
            'message' => mb_substr($message, 0, 500),
            'related_entity_id' => $relatedId,
            'is_read' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Ensure (and return) the per-user statistics row. */
    public function ensureStats(int $userId): ChessStatistic
    {
        return ChessStatistic::firstOrCreate(
            ['user_id' => $userId],
            ['rating' => 1200, 'highest_rating' => 1200]
        );
    }

    /**
     * Full game snapshot for realtime payloads — eager-loaded, camelCase,
     * with the two players' names/avatars/ratings attached.
     *
     * @return array<string, mixed>
     */
    public function gameSnapshot(ChessGame $game): array
    {
        // A snapshot is taken more than once per request (e.g. the move event
        // pushed right after the human moved, then the response body after
        // the AI answered). The relation would otherwise stay cached from the
        // earlier call and the response would ship a move list missing the
        // opponent's reply — so always re-read it.
        $game->load('moves');
        $game->loadMissing(['whiteUser', 'blackUser', 'winner', 'drawOfferedBy']);

        $data = $game->toArray();

        // The loaded relations would otherwise serialize whole user rows —
        // including email and phone — to the opponent. Everything the clients
        // need is already in `players` (and a minimal card for the draw offer).
        unset($data['whiteUser'], $data['blackUser'], $data['winner']);
        $data['drawOfferedBy'] = $game->drawOfferedBy ? $game->drawOfferedBy->publicCard() : null;

        $data['players'] = [];
        foreach (['white', 'black'] as $color) {
            $uid = $color === 'white' ? $game->white_user_id : $game->black_user_id;
            $isAi = ($color === 'white' ? $game->white_type : $game->black_type) === 'ai';
            $rating = 1200;
            if (! $isAi && $uid) {
                // The ?? must wrap the access, not the cast: `(int) null ?? 1200`
                // evaluates to 0, so a player without a stats row showed a
                // rating of 0 until their first finished game.
                $rating = (int) (optional(ChessStatistic::where('user_id', $uid)->first())->rating ?? 1200);
                $rating = (int) ($game->rating_after[$color] ?? $rating);
            }
            $data['players'][$color] = [
                'id' => $isAi ? null : $uid,
                'name' => $isAi
                    ? 'کامپیوتر ('.$this->difficultyName((int) $game->ai_difficulty).')'
                    : optional($game->{$color.'User'})->name,
                'avatar' => $isAi ? null : optional($game->{$color.'User'})->avatar,
                'rating' => $rating,
                'isAi' => $isAi,
                'type' => $color === 'white' ? $game->white_type : $game->black_type,
            ];
        }

        return $data;
    }

    private function difficultyName(int $level): string
    {
        return ['مبتدی', 'آسان', 'متوسط', 'سخت', 'استاد'][max(0, $level - 1)] ?? 'متوسط';
    }
}