<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessEvent;
use App\Models\User;
use App\Services\Chess\ChessGameService;
use App\Services\Chess\ChessInvitationService;
use App\Services\Chess\ChessRealtimeService;
use App\Support\AppError;
use App\Support\JwtService;
use Illuminate\Http\Request;

/**
 * Server-Sent Events realtime stream.
 *
 * EventSource cannot set Authorization headers, so the JWT arrives as a
 * query parameter and is verified with the same JwtService the API guard
 * uses — never trusted blindly. The stream drains the durable chess_events
 * outbox by id, so a reconnecting client passes lastEventId and never
 * misses a move. While open, the stream also runs the timeout/invitation
 * sweeps so games finish on time even without other clients.
 */
class ChessRealtimeController extends ApiController
{
    public function stream(Request $request)
    {
        $token = (string) $request->query('token', '');
        if ($token === '') {
            throw new AppError('توکن احراز هویت ارسال نشده است.', 401);
        }

        try {
            $payload = JwtService::verify($token);
        } catch (\Throwable $e) {
            throw new AppError('نشست شما منقضی شده است، دوباره وارد شوید.', 401);
        }

        $user = User::find($payload['sub'] ?? null);
        if (! $user || ! $user->is_active) {
            throw new AppError('کاربر یافت نشد یا غیرفعال است.', 401);
        }

        $lastId = max(0, (int) $request->query('lastEventId', 0));

        // Initial maintenance so timeouts/expiry never wait for a tick.
        try {
            app(ChessGameService::class)->sweepTimeouts();
            app(ChessInvitationService::class)->sweepExpired();
        } catch (\Throwable) {
            // A sweep failure must not kill the stream.
        }

        set_time_limit(0);
        ignore_user_abort(false);

        // CORS for the streamed response: Laravel's HandleCors middleware can
        // only edit headers of an unsent response, but this loop sends headers
        // manually (header() + flush()), so the middleware never gets a chance.
        // Set the header here explicitly from the same config Laravel uses.
        $origin = $request->headers->get('Origin');
        if ($origin && in_array($origin, (array) config('cors.allowed_origins', []), true)) {
            header('Access-Control-Allow-Origin: '.$origin);
            header('Vary: Origin');
        }

        header('Content-Type: text/event-stream; charset=utf-8');
        header('Cache-Control: no-cache, no-transform');
        header('X-Accel-Buffering: no');
        header('Connection: keep-alive');
        if (ob_get_level() > 0) {
            ob_end_flush();
        }
        flush();

        echo ":connected\n\n";
        flush();

        $deadline = time() + 25; // reconnect periodically so proxies don't idle-kill
        $nextMaintenanceAt = microtime(true) + 6; // initial sweep already ran above

        while (true) {
            if (connection_aborted()) {
                break;
            }
            if (time() >= $deadline) {
                break;
            }

            $events = ChessEvent::where('user_id', $user->id)
                ->where('id', '>', $lastId)
                // A brand-new stream (lastEventId 0) must not replay the
                // whole outbox — only the last few minutes matter, because
                // every page re-fetches authoritative state on mount anyway.
                ->when($lastId === 0, fn ($q) => $q->where('created_at', '>', now()->subMinutes(15)))
                ->orderBy('id')
                ->limit(100)
                ->get();

            foreach ($events as $event) {
                echo 'id: '.$event->id."\n";
                echo 'event: '.$event->type."\n";
                echo 'data: '.json_encode($event->payload ?? [], JSON_UNESCAPED_UNICODE)."\n\n";
                $lastId = $event->id;
            }
            flush();

            // Maintenance every ~6 seconds (wall-clock, so the poll interval
            // below can change without changing the sweep cadence).
            if (microtime(true) >= $nextMaintenanceAt) {
                $nextMaintenanceAt = microtime(true) + 6;
                try {
                    app(ChessGameService::class)->sweepTimeouts();
                    app(ChessInvitationService::class)->sweepExpired();
                    app(ChessRealtimeService::class)->pruneEvents();
                } catch (\Throwable) {
                    // never kill the stream on maintenance errors
                }
            }

            // 300ms poll: a move made by the opponent lands almost instantly
            // instead of waiting up to a full second. The query is a single
            // indexed lookup on (user_id, id) so the extra ticks are cheap.
            usleep(300_000);
        }

        // Tell the browser to reconnect with the last seen id immediately.
        echo "retry: 500\n\n";
        flush();

        return response('', 200);
    }
}