<?php

namespace App\Http\Controllers\Api\Chess;

use App\Chess\ChessPosition;
use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessMove;
use App\Services\Chess\ChessGameService;
use App\Services\Chess\ChessInvitationService;
use App\Services\Chess\ChessRealtimeService;
use App\Support\AppError;
use Illuminate\Http\Request;

class ChessGameController extends ApiController
{
    public function __construct(
        private ChessGameService $games,
        private ChessInvitationService $invitations,
        private ChessRealtimeService $realtime,
    ) {
    }

    /** Create a game vs the computer, or challenge a friend (invitation). */
    public function store(Request $request)
    {
        $data = $this->body([
            'opponentType' => 'required|in:ai,friend',
            'difficulty' => 'nullable|integer|between:1,5',
            'opponentId' => 'nullable|integer',
            'mode' => 'nullable|in:casual,ranked',
            'baseSeconds' => 'nullable|integer|between:1,3600',
            'incrementSeconds' => 'nullable|integer|between:0,60',
            'message' => 'nullable|string|max:500',
        ], $request);

        $base = (int) ($data['baseSeconds'] ?? 600);
        $inc = (int) ($data['incrementSeconds'] ?? 0);
        $mode = $data['mode'] ?? 'casual';

        if ($data['opponentType'] === 'ai') {
            $difficulty = (int) ($data['difficulty'] ?? 3);
            $color = $request->input('color') === 'b' ? 'b' : 'w';
            $game = $this->games->createVsAi($request->user(), $difficulty, $color, $mode, $base, $inc);

            return response()->json([
                'success' => true,
                'message' => 'بازی با کامپیوتر شروع شد.',
                'data' => ['game' => $this->realtime->gameSnapshot($game)],
            ], 201);
        }

        $invitation = $this->invitations->send(
            $request->user(),
            (int) $data['opponentId'],
            $mode,
            $base,
            $inc,
            $data['message'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'دعوت بازی ارسال شد.',
            'data' => ['invitation' => $invitation->toArray()],
        ], 201);
    }

    /**
     * Legal moves for the current position (side to move). The server is
     * the only authority on legality — the browser asks, never assumes.
     */
    public function legalMoves(Request $request, int $id)
    {
        $game = ChessGame::find($id);
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }
        if (! $game->hasUser((int) $request->user()->id)) {
            throw new AppError('شما عضو این بازی نیستید.', 403);
        }

        $pos = $this->games->loadPosition($game);
        $list = [];
        foreach ($pos->legalMoves() as $m) {
            $list[] = [
                'from' => ChessPosition::name($m['from']),
                'to' => ChessPosition::name($m['to']),
                'piece' => $m['piece'],
                'captured' => $m['captured'] ?? null,
                'promotion' => $m['promotion'] ?? null,
                'castle' => $m['castle'] ?? null,
                'san' => $pos->sanFor($m),
            ];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'turn' => $pos->turn,
                'fen' => $pos->toFen(),
                'inCheck' => $pos->isInCheck(),
                'legalMoves' => $list,
                'movesCount' => $game->moves_count,
            ],
        ]);
    }

    /** Full authoritative state — a refresh rebuilds the game from here. */
    public function show(Request $request, int $id)
    {
        $game = ChessGame::with('moves')->find($id);
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }
        if (! $game->hasUser((int) $request->user()->id)) {
            throw new AppError('شما عضو این بازی نیستید.', 403);
        }

        // Recover an interrupted AI reply when the page re-opens.
        $this->games->sweepTimeouts();

        $snapshot = $this->realtime->gameSnapshot($game->refresh());
        $color = $game->colorOf((int) $request->user()->id);

        return response()->json([
            'success' => true,
            'data' => [
                'game' => $snapshot,
                'moves' => $game->moves->map(fn ($m) => $m->toArray())->values(),
                'youAre' => $color,
                'isYourTurn' => $game->status === 'active' && $game->turn === $color
                    && ($color === 'w' ? $game->white_type : $game->black_type) === 'user',
                'drawOfferedToYou' => $game->draw_offered_by !== null && (int) $game->draw_offered_by !== (int) $request->user()->id,
            ],
        ]);
    }

    public function move(Request $request, int $id)
    {
        $data = $this->body([
            'from' => 'required|string|max:2',
            'to' => 'required|string|max:2',
            'promotion' => 'nullable|in:q,r,b,n',
        ], $request);

        $game = ChessGame::find($id);
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }

        $result = $this->games->playMove(
            $game,
            $request->user(),
            strtolower((string) $data['from']),
            strtolower((string) $data['to']),
            isset($data['promotion']) ? strtoupper($data['promotion']) : null
        );

        return response()->json([
            'success' => true,
            'message' => 'حرکت ثبت شد.',
            'data' => [
                'game' => $this->realtime->gameSnapshot($result['game']),
                'moves' => $result['moves'],
                'finished' => $result['finished'],
            ],
        ]);
    }

    public function resign(Request $request, int $id)
    {
        $game = $this->findMemberGame($id, $request->user()->id);
        $this->games->resign($game, $request->user());

        return response()->json(['success' => true, 'message' => 'شما از بازی انصراف دادید.']);
    }

    public function offerDraw(Request $request, int $id)
    {
        $game = $this->findMemberGame($id, $request->user()->id);
        $this->games->offerDraw($game, $request->user());

        return response()->json(['success' => true, 'message' => 'پیشنهاد مساوی ارسال شد.']);
    }

    public function answerDraw(Request $request, int $id)
    {
        $data = $this->body(['accept' => 'required|boolean'], $request);
        $game = $this->findMemberGame($id, $request->user()->id);
        $this->games->answerDraw($game, $request->user(), (bool) $data['accept']);

        return response()->json([
            'success' => true,
            'message' => $data['accept'] ? 'مساوی قبول شد.' : 'پیشنهاد مساوی رد شد.',
        ]);
    }

    public function abort(Request $request, int $id)
    {
        $game = $this->findMemberGame($id, $request->user()->id);
        $this->games->abort($game, $request->user());

        return response()->json(['success' => true, 'message' => 'بازی لغو شد.']);
    }

    public function rematch(Request $request, int $id)
    {
        $game = ChessGame::find($id);
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }
        $newGame = $this->games->rematch($game, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'بازی مجدد شروع شد.',
            'data' => ['game' => $this->realtime->gameSnapshot($newGame)],
        ], 201);
    }

    /** History with filters: opponent type, result, mode, date. */
    public function history(Request $request)
    {
        $data = $this->query([
            'type' => 'nullable|in:ai,friend',
            'result' => 'nullable|in:win,loss,draw',
            'mode' => 'nullable|in:casual,ranked',
            'dateFrom' => 'nullable|date',
            'dateTo' => 'nullable|date',
            'page' => 'nullable|integer|min:1',
            'perPage' => 'nullable|integer|between:5,50',
        ], $request);

        $user = $request->user();
        $q = ChessGame::with(['whiteUser', 'blackUser'])
            ->where(function ($w) use ($user) {
                $w->where('white_user_id', $user->id)->orWhere('black_user_id', $user->id);
            })
            ->where('status', 'finished');

        if (($data['type'] ?? null) === 'ai') {
            $q->where(function ($w) use ($user) {
                $w->where('white_type', 'ai')->orWhere('black_type', 'ai');
            });
        } elseif (($data['type'] ?? null) === 'friend') {
            $q->where('white_type', 'user')->where('black_type', 'user');
        }

        if (($data['mode'] ?? null) !== null) {
            $q->where('mode', $data['mode']);
        }
        if (($data['dateFrom'] ?? null) !== null) {
            $q->whereDate('created_at', '>=', $data['dateFrom']);
        }
        if (($data['dateTo'] ?? null) !== null) {
            $q->whereDate('created_at', '<=', $data['dateTo']);
        }

        // The result is per-user ("my win" = my color's name in `result`), so it
        // is filtered in SQL with bound parameters. Doing it after pagination
        // (as before) made the totals wrong and could return empty pages, and
        // the old comparison tested 'white' against 'w' — so every single game
        // in the history was reported as a loss.
        // COALESCE keeps the expression non-null: the AI seat has a NULL user
        // id, and `NOT (NULL OR false)` is NULL in SQL — which silently
        // dropped almost every game from the "loss" filter.
        $wonSql = '(COALESCE(white_user_id = ? AND result = \'white\', 0) '
            ."OR COALESCE(black_user_id = ? AND result = 'black', 0))";
        match ($data['result'] ?? null) {
            'win' => $q->whereRaw($wonSql, [$user->id, $user->id]),
            'loss' => $q->whereRaw("result IN ('white', 'black') AND NOT {$wonSql}", [$user->id, $user->id]),
            'draw' => $q->where('result', 'draw'),
            default => null,
        };

        $perPage = (int) ($data['perPage'] ?? 15);
        $page = (int) ($data['page'] ?? 1);
        $paginator = $q->orderByDesc('id')->paginate($perPage, ['*'], 'page', $page);
        $rows = collect($paginator->items())->values();

        $items = $rows->map(function (ChessGame $g) use ($user) {
            $color = $g->colorOf((int) $user->id);
            $oppColor = $color === 'w' ? 'black' : 'white';
            $oppType = $g->{$oppColor.'_type'};
            $opponent = $oppType === 'ai'
                ? ['name' => 'کامپیوتر', 'avatar' => null, 'isAi' => true]
                : ['name' => optional($g->{$oppColor.'User'})->name, 'avatar' => optional($g->{$oppColor.'User'})->avatar, 'isAi' => false];

            return [
                'id' => $g->id,
                'opponent' => $opponent,
                'myColor' => $color,
                'result' => $this->myResult($g, (string) $color),
                'resultReason' => $g->result_reason,
                'mode' => $g->mode,
                'timeControl' => $g->time_control,
                'baseSeconds' => (int) $g->base_seconds,
                'incrementSeconds' => (int) $g->increment_seconds,
                'ratingDelta' => $color === 'w' ? $g->white_rating_delta : $g->black_rating_delta,
                'movesCount' => $g->moves_count,
                'durationSeconds' => $g->started_at && $g->finished_at
                    ? max(0, $g->finished_at->diffInSeconds($g->started_at))
                    : null,
                'createdAt' => $g->created_at?->toIso8601String(),
                'pgn' => $g->pgn,
            ];
        });

        return response()->json([
            'success' => true,
            'data' => [
                'items' => $items,
                'total' => $paginator->total(),
                'page' => $paginator->currentPage(),
                'perPage' => $paginator->perPage(),
                'hasMore' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /** Full replay: every move with FEN + clocks, plus PGN. */
    public function replay(Request $request, int $id)
    {
        $game = ChessGame::with('moves')->find($id);
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }
        if (! $game->hasUser((int) $request->user()->id)) {
            throw new AppError('شما عضو این بازی نیستید.', 403);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'game' => $this->realtime->gameSnapshot($game),
                'moves' => $game->moves->map(fn ($m) => $m->toArray())->values(),
                'pgn' => $game->pgn,
            ],
        ]);
    }

    public function pgn(Request $request, int $id)
    {
        $game = ChessGame::find($id);
        if (! $game || ! $game->hasUser((int) $request->user()->id)) {
            throw new AppError('بازی یافت نشد.', 404);
        }

        return response($game->pgn, 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="game-'.$game->id.'.pgn"',
        ]);
    }

    /**
     * The caller's result in a finished game: 'win' | 'loss' | 'draw'.
     * `result` holds 'white'/'black'/'draw' while a player's color is 'w'/'b'.
     */
    private function myResult(ChessGame $game, string $color): string
    {
        if ($game->result === 'draw' || $game->result === null) {
            return 'draw';
        }

        return $game->result === ($color === 'w' ? 'white' : 'black') ? 'win' : 'loss';
    }

    private function findMemberGame(int $id, int $userId): ChessGame
    {
        $game = ChessGame::find($id);
        if (! $game) {
            throw new AppError('بازی یافت نشد.', 404);
        }
        if (! $game->hasUser($userId)) {
            throw new AppError('شما عضو این بازی نیستید.', 403);
        }

        return $game;
    }
}