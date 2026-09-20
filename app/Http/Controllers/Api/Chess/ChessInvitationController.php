<?php

namespace App\Http\Controllers\Api\Chess;

use App\Http\Controllers\Api\ApiController;
use App\Models\Chess\ChessInvitation;
use App\Services\Chess\ChessInvitationService;
use App\Services\Chess\ChessRealtimeService;
use App\Support\AppError;
use Illuminate\Http\Request;

class ChessInvitationController extends ApiController
{
    public function __construct(
        private ChessInvitationService $invitations,
        private ChessRealtimeService $realtime,
    ) {
    }

    /** All invitations involving me, newest first. */
    public function index(Request $request)
    {
        $user = $request->user();
        $invitations = ChessInvitation::with('sender')
            ->where(function ($q) use ($user) {
                $q->where('sender_id', $user->id)->orWhere('receiver_id', $user->id);
            })
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        $rows = $invitations->map(function (ChessInvitation $inv) use ($user) {
            return array_merge($inv->toArray(), [
                // Only the sender's display fields — never the whole user row.
                'sender' => $inv->sender ? $inv->sender->publicCard() : null,
                'incoming' => (int) $inv->receiver_id === (int) $user->id,
                'expired' => $inv->status === 'pending' && $inv->expires_at?->isPast(),
            ]);
        });

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function send(Request $request)
    {
        $data = $this->body([
            'opponentId' => 'required|integer',
            'mode' => 'nullable|in:casual,ranked',
            'baseSeconds' => 'nullable|integer|between:1,3600',
            'incrementSeconds' => 'nullable|integer|between:0,60',
            'message' => 'nullable|string|max:500',
        ], $request);

        $invitation = $this->invitations->send(
            $request->user(),
            (int) $data['opponentId'],
            $data['mode'] ?? 'casual',
            (int) ($data['baseSeconds'] ?? 600),
            (int) ($data['incrementSeconds'] ?? 0),
            $data['message'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => 'دعوت بازی ارسال شد.',
            'data' => ['invitation' => $invitation->toArray()],
        ], 201);
    }

    public function accept(Request $request, int $id)
    {
        $invitation = $this->findInvitation($id);
        $result = $this->invitations->accept($invitation, $request->user());

        return response()->json([
            'success' => true,
            'message' => 'دعوت پذیرفته شد؛ بازی شروع شد.',
            'data' => [
                'game' => $this->realtime->gameSnapshot($result['game']),
            ],
        ]);
    }

    public function reject(Request $request, int $id)
    {
        $invitation = $this->findInvitation($id);
        $this->invitations->reject($invitation, $request->user());

        return response()->json(['success' => true, 'message' => 'دعوت رد شد.']);
    }

    public function cancel(Request $request, int $id)
    {
        $invitation = $this->findInvitation($id);
        $this->invitations->cancel($invitation, $request->user());

        return response()->json(['success' => true, 'message' => 'دعوت لغو شد.']);
    }

    private function findInvitation(int $id): ChessInvitation
    {
        $invitation = ChessInvitation::find($id);
        if (! $invitation) {
            throw new AppError('دعوت یافت نشد.', 404);
        }

        return $invitation;
    }
}