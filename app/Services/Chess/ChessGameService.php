<?php

namespace App\Services\Chess;

use App\Chess\ChessPosition;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessMove;
use App\Models\Chess\ChessStatistic;
use App\Models\User;
use App\Support\AppError;
use Illuminate\Support\Facades\DB;

/**
 * Server-authoritative game logic.
 *
 * Every rule decision — legality, clocks, results, ratings — happens here
 * inside transactions with row locks. The browser only ever submits
 * from/to/promotion; everything else is derived from persisted state.
 */
class ChessGameService
{
    public function __construct(
        private ChessRealtimeService $realtime,
        private ChessRatingService $rating,
        private ChessAchievementService $achievements,
        private ChessAIService $ai,
    ) {
    }

    /* ------------------------------------------------------------------ */
    /*  Creation                                                           */
    /* ------------------------------------------------------------------ */

    /** Game vs the computer. The AI's opening move (when white) is computed inline. */
    public function createVsAi(User $user, int $difficulty, string $color, string $mode, int $base, int $inc): ChessGame
    {
        $this->assertEnabled();
        if ($mode === 'ranked') {
            $this->assertRankedEnabled();
        }
        $this->realtime->ensureStats($user->id);

        return DB::transaction(function () use ($user, $difficulty, $color, $mode, $base, $inc) {
            $aiWhite = $color === 'b';
            $game = ChessGame::create([
                'white_user_id' => $aiWhite ? null : $user->id,
                'black_user_id' => $aiWhite ? $user->id : null,
                'white_type' => $aiWhite ? 'ai' : 'user',
                'black_type' => $aiWhite ? 'user' : 'ai',
                'ai_difficulty' => $difficulty,
                'mode' => $mode,
                'base_seconds' => $base,
                'increment_seconds' => $inc,
                'time_control' => ChessGame::clockLabel($base, $inc),
                'initial_fen' => ChessPosition::START_FEN,
                'current_fen' => ChessPosition::START_FEN,
                'turn' => 'w',
                'status' => 'active',
                'white_time_ms' => $base * 1000,
                'black_time_ms' => $base * 1000,
                'started_at' => now(),
                'last_move_at' => now(),
            ]);

            $this->realtime->push($user->id, 'game.started', ['game' => $this->realtime->gameSnapshot($game)], $game->id);

            if ($aiWhite) {
                $this->makeAiMove($game);
            }

            return $game->refresh();
        });
    }

    /** Create a live game from an accepted invitation (sender = white). */
    public function createFromInvitation(array $inv, User $accepter): ChessGame
    {
        return DB::transaction(function () use ($inv, $accepter) {
            // Model serialization in this codebase emits camelCase keys
            // (senderId, baseSeconds …), so accept both spellings.
            $sender = $inv['sender_id'] ?? $inv['senderId'] ?? null;
            $receiver = $inv['receiver_id'] ?? $inv['receiverId'] ?? null;
            $base = (int) ($inv['base_seconds'] ?? $inv['baseSeconds'] ?? 600);
            $inc = (int) ($inv['increment_seconds'] ?? $inv['incrementSeconds'] ?? 0);
            $mode = $inv['mode'] ?? 'casual';
            // Always derive the label from seconds: legacy invitations stored
            // the raw seconds ("600+0") instead of the canonical "10+0".
            $timeControl = ChessGame::clockLabel($base, $inc);

            $game = ChessGame::create([
                'white_user_id' => $sender,
                'black_user_id' => $receiver,
                'white_type' => 'user',
                'black_type' => 'user',
                'mode' => $mode,
                'base_seconds' => $base,
                'increment_seconds' => $inc,
                'time_control' => $timeControl,
                'initial_fen' => ChessPosition::START_FEN,
                'current_fen' => ChessPosition::START_FEN,
                'turn' => 'w',
                'status' => 'active',
                'white_time_ms' => $base * 1000,
                'black_time_ms' => $base * 1000,
                'started_at' => now(),
                'last_move_at' => now(),
            ]);

            $payload = ['game' => $this->realtime->gameSnapshot($game)];
            $this->realtime->push((int) $sender, 'game.started', $payload, $game->id);
            $this->realtime->push((int) $receiver, 'game.started', $payload, $game->id);

            return $game->refresh();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Moves                                                              */
    /* ------------------------------------------------------------------ */

    /**
     * Validate + apply a move from the browser. Also drives the AI reply in
     * human-vs-computer games and returns the resulting game.
     *
     * @return array{game: ChessGame, moves: array<int, array<string, mixed>>, finished: bool}
     */
    public function playMove(ChessGame $game, User $user, string $from, string $to, ?string $promotion = null): array
    {
        $result = DB::transaction(function () use ($game, $user, $from, $to, $promotion) {
            /** @var ChessGame $locked */
            $locked = ChessGame::lockForUpdate()->find($game->id);

            $this->assertPlayable($locked, $user);

            // ---- clock: charge the side to move ----
            $color = $locked->colorOf((int) $user->id);
            $remaining = $this->chargeClock($locked);
            if ($remaining <= 0) {
                $this->finish($locked, $color === 'w' ? 'black' : 'white', 'timeout');

                return ['game' => $locked, 'moves' => [], 'finished' => true];
            }

            $moves = [];
            $moves[] = $this->applyMove($locked, $user, $from, $to, $promotion);

            return ['game' => $locked, 'moves' => $moves];
        });

        // Human vs AI — the reply is computed in its OWN transaction, never
        // inside the human move's one. The search can run for seconds (up to
        // the level's time budget) and SQLite only allows a single writer: a
        // long transaction here would hold the write lock and stall every
        // other write in the app (other tables, notifications, other games)
        // for the whole search. The human move is committed first, so the
        // lock is released before the AI starts thinking.
        if ($result['game']->status !== 'finished') {
            $result['game'] = $this->playAiTurn($result['game']);
        }

        $result['finished'] = $result['game']->status === 'finished';

        return $result;
    }

    /**
     * Let the AI answer in its own transaction (so the lock is held only for
     * the short write, never for the multi-second search). Returns the fresh
     * model so callers snapshot the authoritative state.
     */
    private function playAiTurn(ChessGame $game): ChessGame
    {
        return DB::transaction(function () use ($game) {
            /** @var ChessGame $locked */
            $locked = ChessGame::lockForUpdate()->find($game->id);

            // Re-check under the lock: the game could have been resigned,
            // aborted or already finished while the AI was thinking.
            $this->makeAiMove($locked);

            return $locked;
        });
    }

    /**
     * Apply one move (already charge-checked). Caller holds the lock.
     *
     * @return array<string, mixed> persisted move (camelCase + san)
     */
    private function applyMove(ChessGame $game, User $user, string $from, string $to, ?string $promotion = null): array
    {
        $color = $game->colorOf((int) $user->id);
        $pos = $this->loadPosition($game);

        $candidates = array_values(array_filter(
            $pos->legalMoves($from),
            fn ($m) => ChessPosition::name($m['to']) === $to
                && ($promotion === null || ($m['promotion'] ?? null) === $promotion)
        ));
        if ($candidates === []) {
            throw new AppError('حرکت غیرقانونی است.', 422);
        }

        $move = $candidates[0];
        $san = $pos->sanFor($move);
        $next = $pos->makeMove($move);
        $fen = $next->toFen();
        $halfmove = (strtoupper($move['piece']) === 'P' || ($move['captured'] ?? null) !== null) ? 0 : $game->halfmove_clock + 1;

        $clockMs = $color === 'w' ? $game->white_time_ms : $game->black_time_ms;
        $incMs = $game->increment_seconds * 1000;
        $newClock = $clockMs + $incMs;

        $row = ChessMove::create([
            'game_id' => $game->id,
            'move_number' => $game->moves_count + 1, // per-ply index (unique per game)
            'color' => $color,
            'from_square' => $from,
            'to_square' => $to,
            'piece' => $move['piece'],
            'captured' => $move['captured'] ?? null,
            'promotion' => $move['promotion'] ?? null,
            'san' => $san,
            'fen_after' => $fen,
            'white_clock_ms' => $color === 'w' ? $newClock : $game->white_time_ms,
            'black_clock_ms' => $color === 'b' ? $newClock : $game->black_time_ms,
        ]);

        $game->current_fen = $fen;
        $game->turn = $next->turn;
        $game->halfmove_clock = $halfmove;
        $game->moves_count = $game->moves_count + 1;
        $game->move_number = $game->moves_count; // plies so far (1-based)
        if ($color === 'w') {
            $game->white_time_ms = $newClock;
        } else {
            $game->black_time_ms = $newClock;
        }
        $game->last_move_at = now();
        $game->save();

        // Game-end rules from the authoritative engine.
        $state = $next->gameState();
        $winner = $color === 'w' ? 'white' : 'black';
        if ($state['checkmate']) {
            $this->finish($game, $winner, 'checkmate');
        } elseif ($state['stalemate']) {
            $this->finish($game, 'draw', 'stalemate');
        } elseif ($state['threefold']) {
            $this->finish($game, 'draw', 'threefold');
        } elseif ($state['fiftyMove']) {
            $this->finish($game, 'draw', 'fifty_move');
        } elseif ($state['insufficientMaterial']) {
            $this->finish($game, 'draw', 'insufficient_material');
        }

        $eventMove = $row->toArray();
        $eventMove['check'] = $state['check'];
        $eventMove['checkmate'] = $state['checkmate'];

        $payload = ['game' => $this->realtime->gameSnapshot($game), 'move' => $eventMove];
        $this->realtime->pushToPlayers($game, 'game.move', $payload, includeAi: false);

        return $eventMove;
    }

    /** Run the AI's reply move (inline, difficulty-budgeted). Caller holds the lock. */
    private function makeAiMove(ChessGame $game): void
    {
        $aiColor = $game->turn === 'w' ? 'w' : 'b';
        $isAiSide = ($aiColor === 'w' ? $game->white_type : $game->black_type) === 'ai';
        if ($game->status !== 'active' || ! $isAiSide) {
            return;
        }

        // Charge the AI's clock too — a slow reply can still lose on time.
        $remaining = $this->chargeClock($game);
        if ($remaining <= 0) {
            $this->finish($game, $aiColor === 'w' ? 'black' : 'white', 'timeout');

            return;
        }

        $pos = $this->loadPosition($game);
        $move = $this->ai->moveFor($game);

        if (! $pos->moveIsLegal($move)) {
            // Engine bug guard: never let an illegal AI move through.
            throw new AppError('خطای داخلی هوش مصنوعی.', 500);
        }

        $san = $pos->sanFor($move);
        $next = $pos->makeMove($move);
        $fen = $next->toFen();
        $fromName = ChessPosition::name($move['from']);
        $toName = ChessPosition::name($move['to']);
        $halfmove = (strtoupper($move['piece']) === 'P' || ($move['captured'] ?? null) !== null) ? 0 : $game->halfmove_clock + 1;

        $incMs = $game->increment_seconds * 1000;
        if ($aiColor === 'w') {
            $newClock = $game->white_time_ms + $incMs;
            $game->white_time_ms = $newClock;
        } else {
            $newClock = $game->black_time_ms + $incMs;
            $game->black_time_ms = $newClock;
        }

        ChessMove::create([
            'game_id' => $game->id,
            'move_number' => $game->moves_count + 1, // per-ply index
            'color' => $aiColor,
            'from_square' => $fromName,
            'to_square' => $toName,
            'piece' => $move['piece'],
            'captured' => $move['captured'] ?? null,
            'promotion' => $move['promotion'] ?? null,
            'san' => $san,
            'fen_after' => $fen,
            'white_clock_ms' => $game->white_time_ms,
            'black_clock_ms' => $game->black_time_ms,
        ]);

        $game->current_fen = $fen;
        $game->turn = $next->turn;
        $game->halfmove_clock = $halfmove;
        $game->moves_count = $game->moves_count + 1;
        $game->move_number = $game->moves_count; // plies so far (1-based)
        $game->last_move_at = now();
        $game->save();

        $state = $next->gameState();
        $winner = $aiColor === 'w' ? 'white' : 'black';
        if ($state['checkmate']) {
            $this->finish($game, $winner, 'checkmate');
        } elseif ($state['stalemate']) {
            $this->finish($game, 'draw', 'stalemate');
        } elseif ($state['threefold']) {
            $this->finish($game, 'draw', 'threefold');
        } elseif ($state['fiftyMove']) {
            $this->finish($game, 'draw', 'fifty_move');
        } elseif ($state['insufficientMaterial']) {
            $this->finish($game, 'draw', 'insufficient_material');
        }

        $payload = ['game' => $this->realtime->gameSnapshot($game), 'move' => [
            'from' => $fromName,
            'to' => $toName,
            'color' => $aiColor,
            'san' => $san,
            'check' => $state['check'],
            'checkmate' => $state['checkmate'],
        ]];
        $this->realtime->pushToPlayers($game, 'game.move', $payload, includeAi: false);
    }

    /* ------------------------------------------------------------------ */
    /*  Draw / resign / abort / rematch                                    */
    /* ------------------------------------------------------------------ */

    public function offerDraw(ChessGame $game, User $user): ChessGame
    {
        return DB::transaction(function () use ($game, $user) {
            /** @var ChessGame $locked */
            $locked = ChessGame::lockForUpdate()->find($game->id);
            $color = $this->assertPlayable($locked, $user);

            // The opponent must be a human: there is nobody to answer an AI.
            $oppColor = $color === 'w' ? 'black' : 'white';
            if ($locked->{$oppColor.'_type'} !== 'user') {
                throw new AppError('کامپیوتر پیشنهاد مساوی نمیپذیرد.', 422);
            }

            if ($locked->draw_offered_by !== null) {
                throw new AppError('پیشنهاد مساوی قبلاً ثبت شده است.', 422);
            }
            if ($locked->moves_count === 0) {
                throw new AppError('پیشنهاد مساوی قبل از اولین حرکت مجاز نیست.', 422);
            }

            $locked->draw_offered_by = $user->id;
            $locked->save();

            $opponent = (int) ($color === 'w' ? $locked->black_user_id : $locked->white_user_id);
            $payload = ['game' => $this->realtime->gameSnapshot($locked)];
            $this->realtime->push($opponent, 'game.draw_offered', $payload, $locked->id);
            $this->realtime->notify($opponent, 'پیشنهاد مساوی ♞', 'حریف پیشنهاد مساوی داده است.');

            return $locked;
        });
    }

    /**
     * Answer an outstanding draw offer.
     *
     * Deliberately NOT guarded by assertPlayable(): by definition the
     * answering player is the one who is NOT on move (the offerer keeps the
     * turn until it is answered), so requiring it to be their turn made
     * every draw unanswerable. Any live game member may answer, and only
     * once — the offer is consumed either way.
     */
    public function answerDraw(ChessGame $game, User $user, bool $accept): ChessGame
    {
        return DB::transaction(function () use ($game, $user, $accept) {
            /** @var ChessGame $locked */
            $locked = ChessGame::lockForUpdate()->find($game->id);
            $this->assertLiveMember($locked, $user);

            if ($locked->draw_offered_by === null) {
                throw new AppError('پیشنهاد مساوی فعالی وجود ندارد.', 422);
            }
            if ((int) $locked->draw_offered_by === (int) $user->id) {
                throw new AppError('پیشنهاد مساوی خودتان را نمیپذیرید.', 422);
            }

            if ($accept) {
                $this->finish($locked, 'draw', 'agreement');
            } else {
                $locked->draw_offered_by = null;
                $locked->save();
                $payload = ['game' => $this->realtime->gameSnapshot($locked), 'accepted' => false];
                $this->realtime->pushToPlayers($locked, 'game.draw_answered', $payload);
            }

            return $locked;
        });
    }

    /** Resigning is always allowed while a game is live — turn is irrelevant. */
    public function resign(ChessGame $game, User $user): ChessGame
    {
        return DB::transaction(function () use ($game, $user) {
            /** @var ChessGame $locked */
            $locked = ChessGame::lockForUpdate()->find($game->id);
            $color = $this->assertLiveMember($locked, $user);
            $this->finish($locked, $color === 'w' ? 'black' : 'white', 'resignation');

            return $locked;
        });
    }

    public function abort(ChessGame $game, User $user): ChessGame
    {
        return DB::transaction(function () use ($game, $user) {
            /** @var ChessGame $locked */
            $locked = ChessGame::lockForUpdate()->find($game->id);
            $this->assertPlayable($locked, $user);

            if ($locked->moves_count > 0 || $locked->status === 'finished') {
                throw new AppError('بازی شروع شده است و قابل لغو نیست.', 422);
            }

            $locked->status = 'aborted';
            $locked->finished_at = now();
            $locked->save();

            $payload = ['game' => $this->realtime->gameSnapshot($locked)];
            $this->realtime->pushToPlayers($locked, 'game.aborted', $payload);

            return $locked;
        });
    }

    /** Rematch: fresh game, colors swapped, same mode + clock. */
    public function rematch(ChessGame $game, User $user): ChessGame
    {
        return DB::transaction(function () use ($game, $user) {
            if ($game->status !== 'finished') {
                throw new AppError('بازی هنوز تمام نشده است.', 422);
            }
            if (! $game->hasUser((int) $user->id)) {
                throw new AppError('دسترسی ندارید.', 403);
            }
            $recent = ChessGame::where('rematch_of_id', $game->id)
                ->where('created_at', '>', now()->subMinutes(2))
                ->first();
            if ($recent) {
                throw new AppError('درخواست بازی مجدد قبلاً ثبت شده است.', 422);
            }

            $whiteId = (int) $game->black_user_id === (int) $user->id ? (int) $game->black_user_id : (int) $game->white_user_id;
            $blackId = (int) $game->white_user_id === (int) $user->id ? (int) $game->white_user_id : (int) $game->black_user_id;

            $newGame = ChessGame::create([
                'white_user_id' => $game->black_user_id !== null ? $game->black_user_id : null,
                'black_user_id' => $game->white_user_id !== null ? $game->white_user_id : null,
                'white_type' => $game->black_type,
                'black_type' => $game->white_type,
                'ai_difficulty' => $game->ai_difficulty,
                'mode' => $game->mode,
                'base_seconds' => $game->base_seconds,
                'increment_seconds' => $game->increment_seconds,
                'time_control' => ChessGame::clockLabel((int) $game->base_seconds, (int) $game->increment_seconds),
                'initial_fen' => ChessPosition::START_FEN,
                'current_fen' => ChessPosition::START_FEN,
                'turn' => 'w',
                'status' => 'active',
                'white_time_ms' => $game->base_seconds * 1000,
                'black_time_ms' => $game->base_seconds * 1000,
                'started_at' => now(),
                'last_move_at' => now(),
                'rematch_of_id' => $game->id,
            ]);
            $game->rematch_id = $newGame->id;
            $game->save();

            $payload = ['game' => $this->realtime->gameSnapshot($newGame)];
            $this->realtime->pushToPlayers($newGame, 'game.rematch', $payload);
            $this->realtime->pushToPlayers($newGame, 'game.started', $payload);

            if (($newGame->white_type === 'ai' && $newGame->white_user_id === null)
                || ($newGame->black_type === 'ai' && $newGame->black_user_id === null)) {
                $this->makeAiMove($newGame);
            }

            return $newGame->refresh();
        });
    }

    /* ------------------------------------------------------------------ */
    /*  Timeout sweep                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Finish any active game whose side-to-move clock has run out, and
     * recover AI replies that were interrupted. Returns games finished.
     */
    public function sweepTimeouts(): int
    {
        $now = now();
        // Only check games that haven't had activity in 30+ seconds
        // to avoid loading fresh games into memory unnecessarily.
        $games = ChessGame::where('status', 'active')
            ->whereNotNull('last_move_at')
            ->where('last_move_at', '<', $now->copy()->subSeconds(30))
            ->limit(50)
            ->get();
        $finished = 0;

        foreach ($games as $game) {
            $side = $game->turn;
            $isAiSide = ($side === 'w' ? $game->white_type : $game->black_type) === 'ai';

            if ($isAiSide) {
                // AI due? It should have moved inline; if the request died,
                // recover it here so games never stall.
                if ($now->diffInMilliseconds($game->last_move_at, false) > 120_000) {
                    DB::transaction(function () use ($game) {
                        $fresh = ChessGame::lockForUpdate()->find($game->id);
                        if ($fresh && $fresh->status === 'active') {
                            $this->makeAiMove($fresh);
                        }
                    });
                }
                continue;
            }

            $remaining = $side === 'w' ? $game->white_time_ms : $game->black_time_ms;
            $deadline = $game->last_move_at->copy()->addMilliseconds($remaining);
            if ($now->lessThan($deadline)) {
                continue;
            }

            DB::transaction(function () use ($game, $side) {
                $fresh = ChessGame::lockForUpdate()->find($game->id);
                if (! $fresh || $fresh->status !== 'active') {
                    return;
                }
                $this->finish($fresh, $side === 'w' ? 'black' : 'white', 'timeout');
            });
            $finished++;
        }

        return $finished;
    }

    /* ------------------------------------------------------------------ */
    /*  Finish / rating / stats / pgn                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Finish a game and settle everything: status/result, statistics,
     * Elo (ranked only), PGN, achievements, events, notifications.
     * Must be called inside a transaction (callers hold the lock).
     */
    private function finish(ChessGame $game, string $result, string $reason): void
    {
        if ($game->status !== 'active' && $game->status !== 'paused') {
            return;
        }

        $game->status = 'finished';
        $game->result = $result;
        $game->result_reason = $reason;
        $game->finished_at = now();
        if ($result === 'white' && $game->white_user_id !== null) {
            $game->winner_user_id = $game->white_user_id;
        } elseif ($result === 'black' && $game->black_user_id !== null) {
            $game->winner_user_id = $game->black_user_id;
        }
        $game->pgn = $this->buildPgn($game, $result);
        $game->save();

        $humans = [];
        foreach (['w' => 'white', 'b' => 'black'] as $color => $col) {
            $type = $game->{$col.'_type'};
            $uid = $game->{$col.'_user_id'};
            if ($type === 'user' && $uid !== null) {
                $humans[$color] = (int) $uid;
            }
        }

        // Statistics + ratings (before achievements, which read them).
        $ratings = [];
        foreach ($humans as $color => $uid) {
            $stats = $this->realtime->ensureStats($uid);
            $ratings[$color] = (int) $stats->rating;
            $this->updateStats($game, $stats, $color, $result, $reason);
        }

        if ($game->mode === 'ranked' && count($humans) === 2) {
            $before = [
                'white' => $ratings['w'] ?? 1200,
                'black' => $ratings['b'] ?? 1200,
            ];
            $delta = $this->rating->apply($before['white'], $before['black'], $result);
            $game->rating_before = $before;
            $game->rating_after = ['white' => $delta['white'], 'black' => $delta['black']];
            $game->white_rating_delta = $delta['whiteDelta'];
            $game->black_rating_delta = $delta['blackDelta'];
            $game->save();

            foreach (['w' => 'white', 'b' => 'black'] as $color => $col) {
                if (! isset($humans[$color])) {
                    continue;
                }
                $uid = $humans[$color];
                $stats = $this->realtime->ensureStats($uid);
                $stats->rating = $delta[$col];
                $stats->highest_rating = max($stats->highest_rating, $delta[$col]);
                $stats->save();

                DB::table('chess_rating_history')->insert([
                    'user_id' => $uid,
                    'game_id' => $game->id,
                    'rating_before' => $before[$col],
                    'rating_after' => $delta[$col],
                    'delta' => $delta[$col === 'white' ? 'whiteDelta' : 'blackDelta'],
                    'created_at' => now(),
                ]);

                $this->realtime->push($uid, 'rating.updated', [
                    'ratingBefore' => $before[$col],
                    'ratingAfter' => $delta[$col],
                    'delta' => $delta[$col === 'white' ? 'whiteDelta' : 'blackDelta'],
                ], $game->id);
            }
        }

        // Events + notifications.
        $snapshot = $this->realtime->gameSnapshot($game);
        $this->realtime->pushToPlayers($game, 'game.finished', ['game' => $snapshot], includeAi: false);

        foreach ($humans as $color => $uid) {
            // $color is 'w'/'b' while $result is 'white'/'black'/'draw' —
            // comparing them directly marked every win as a loss.
            $won = $result === ($color === 'w' ? 'white' : 'black');
            $lost = $result !== 'draw' && ! $won;
            $oppColor = $color === 'w' ? 'black' : 'white';
            $oppType = $game->{$oppColor.'_type'};
            $title = $won ? 'برد در شطرنج 🏆' : ($lost ? 'باخت در شطرنج' : 'مساوی در شطرنج');
            $msg = $oppType === 'ai'
                ? 'بازی با کامپیوتر به پایان رسید.'
                : 'بازی شما با حریف به پایان رسید.';
            $this->realtime->notify($uid, $title, $msg, $game->id);

            $this->achievements->evaluateFor($game, $uid, $color);
        }
    }

    private function updateStats(ChessGame $game, ChessStatistic $stats, string $color, string $result, string $reason): void
    {
        $won = ($color === 'w' && $result === 'white') || ($color === 'b' && $result === 'black');
        $lost = $result !== 'draw' && ! $won;
        $oppColor = $color === 'w' ? 'black' : 'white';
        $oppType = $game->{$oppColor.'_type'};

        if ($won) {
            $stats->wins++;
            $stats->win_streak++;
            $stats->best_streak = max($stats->best_streak, $stats->win_streak);
            if ($reason === 'checkmate') {
                $stats->checkmates++;
            }
            if ($oppType === 'ai') {
                $stats->ai_wins++;
            }
        } elseif ($lost) {
            $stats->losses++;
            $stats->win_streak = 0;
        } else {
            $stats->draws++;
        }

        $stats->games_played++;
        if ($oppType === 'ai') {
            $stats->games_vs_ai++;
        } else {
            $stats->games_vs_players++;
        }
        if ($game->mode === 'ranked') {
            $stats->rated_games++;
        }
        $stats->last_game_at = now();
        $stats->save();
    }

    private function buildPgn(ChessGame $game, string $result): string
    {
        $resultPgn = match ($result) {
            'white' => '1-0',
            'black' => '0-1',
            default => '1/2-1/2',
        };

        $white = $game->white_type === 'ai' ? 'Computer' : (string) optional($game->whiteUser)->name;
        $black = $game->black_type === 'ai' ? 'Computer' : (string) optional($game->blackUser)->name;

        $lines = [
            '[Event "شطرنج مدرسه"]',
            '[Site "Games Hub"]',
            '[Date "'.now()->format('Y.m.d').'"]',
            '[White "'.$white.'"]',
            '[Black "'.$black.'"]',
            '[Result "'.$resultPgn.'"]',
            '[TimeControl "'.$game->time_control.'"]',
            '',
        ];

        $moves = ChessMove::where('game_id', $game->id)->orderBy('move_number')->orderBy('id')->get();
        $san = [];
        foreach ($moves as $i => $m) {
            $num = intdiv($i, 2) + 1;
            $prefix = $m->color === 'w' ? "{$num}. " : '';
            $san[] = $prefix.$m->san;
        }
        $lines[] = implode(' ', $san).' '.$resultPgn;

        return implode("\n", $lines);
    }

    /* ------------------------------------------------------------------ */
    /*  Clock helpers                                                      */
    /* ------------------------------------------------------------------ */

    /**
     * Charge elapsed time to the side to move. Returns the side's remaining
     * milliseconds after charging (≤ 0 means timeout). Caller holds lock.
     */
    private function chargeClock(ChessGame $game): int
    {
        $side = $game->turn;
        $remaining = $side === 'w' ? $game->white_time_ms : $game->black_time_ms;

        $elapsed = now()->diffInMilliseconds($game->last_move_at, false);
        if ($elapsed > 0) {
            $remaining -= (int) $elapsed;
            $remaining = max(0, $remaining);
            if ($side === 'w') {
                $game->white_time_ms = $remaining;
            } else {
                $game->black_time_ms = $remaining;
            }
            $game->last_move_at = now();
            $game->save();
        }

        return $remaining;
    }

    /* ------------------------------------------------------------------ */
    /*  Guards                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Membership + live-game guard. Returns the caller's color ('w'|'b').
     * Used for actions that are legal on either player's turn (answering a
     * draw offer, resigning, aborting).
     */
    private function assertLiveMember(ChessGame $game, User $user): string
    {
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }
        $color = $game->colorOf((int) $user->id);
        if ($color === null) {
            throw new AppError('شما عضو این بازی نیستید.', 403);
        }
        if ($game->status === 'finished' || $game->status === 'aborted') {
            throw new AppError('بازی به پایان رسیده است.', 422);
        }

        return $color;
    }

    /**
     * Turn guard for actions that require the caller to be on move.
     * Returns the caller's color ('w'|'b').
     */
    private function assertPlayable(ChessGame $game, User $user): string
    {
        $color = $this->assertLiveMember($game, $user);

        $isAiSide = ($color === 'w' ? $game->white_type : $game->black_type) === 'ai';
        if ($isAiSide) {
            throw new AppError('نوبت کامپیوتر است.', 422);
        }
        if ($game->turn !== $color) {
            throw new AppError('نوبت شما نیست.', 422);
        }

        return $color;
    }

    private function assertEnabled(): void
    {
        $setting = cache()->remember('chess.enabled', 300, fn () =>
            \App\Models\Chess\ChessSetting::where('game_key', 'chess')->first()
        );
        if ($setting && ! $setting->enabled) {
            throw new AppError('بخش شطرنج موقتاً غیرفعال است.', 403);
        }
    }

    private function assertRankedEnabled(): void
    {
        $setting = cache()->remember('chess.ranked_enabled', 300, fn () =>
            \App\Models\Chess\ChessSetting::where('game_key', 'chess')->first()
        );
        if ($setting && ! $setting->ranked_enabled) {
            throw new AppError('بازی رتبهبندیشده موقتاً غیرفعال است.', 403);
        }
    }

    /** Reconstruct the position from current_fen (fast path) or by replaying. */
    public function loadPosition(ChessGame $game): ChessPosition
    {
        // Fast path: use the cached FEN if available (avoids replaying all moves)
        if ($game->current_fen && $game->current_fen !== ChessPosition::START_FEN) {
            return ChessPosition::fromFen($game->current_fen);
        }

        // Fallback: replay from initial position
        $pos = ChessPosition::fromFen($game->initial_fen ?: ChessPosition::START_FEN);
        $moves = ChessMove::where('game_id', $game->id)->orderBy('move_number')->orderBy('id')->get();

        foreach ($moves as $m) {
            $found = null;
            foreach ($pos->legalMoves($m->from_square) as $cand) {
                if (ChessPosition::name($cand['to']) === $m->to_square
                    && ($m->promotion === null || ($cand['promotion'] ?? null) === $m->promotion)) {
                    $found = $cand;
                    break;
                }
            }
            if ($found === null) {
                break; // corrupt row — stop replay
            }
            $pos = $pos->applyMove($found);
        }

        return $pos;
    }
}