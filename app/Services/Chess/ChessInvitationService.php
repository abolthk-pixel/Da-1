<?php

namespace App\Services\Chess;

use App\Models\Chess\ChessGame;
use App\Models\Chess\ChessInvitation;
use App\Models\User;
use App\Support\AppError;
use Illuminate\Support\Facades\DB;

/**
 * Friend-vs-friend challenge lifecycle: send → pending → accepted (creates
 * the game) / rejected / cancelled / expired. All transitions are pushed
 * through the realtime outbox so both sides see them without polling.
 */
class ChessInvitationService
{
    public const TTL_MINUTES = 10;

    public function __construct(private ChessRealtimeService $realtime)
    {
    }

    public function send(User $sender, int $receiverId, string $mode, int $base, int $inc, ?string $message = null): ChessInvitation
    {
        if ($receiverId === (int) $sender->id) {
            throw new AppError('نمیتوانید با خودتان بازی کنید.', 422);
        }
        $receiver = User::find($receiverId);
        if (! $receiver || ! $receiver->is_active) {
            throw new AppError('کاربر موردنظر یافت نشد.', 404);
        }
        $blocked = DB::table('blocked_users')
            ->where('blocker_id', $receiverId)
            ->where('blocked_id', $sender->id)
            ->exists();
        if ($blocked) {
            throw new AppError('ارسال دعوت ممکن نیست.', 403);
        }
        $open = ChessInvitation::where('sender_id', $sender->id)
            ->where('status', 'pending')
            ->where('created_at', '>', now()->subMinutes(20))
            ->count();
        if ($open >= 5) {
            throw new AppError('تعداد دعوتهای در انتظار شما زیاد است.', 422);
        }

        $invitation = ChessInvitation::create([
            'sender_id' => $sender->id,
            'receiver_id' => $receiverId,
            'mode' => $mode,
            'base_seconds' => $base,
            'increment_seconds' => $inc,
            'time_control' => ChessGame::clockLabel($base, $inc),
            'message' => $message ? mb_substr($message, 0, 500) : null,
            'status' => 'pending',
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        $payload = ['invitation' => $invitation->toArray()];
        $this->realtime->push($receiverId, 'invitation.received', $payload);
        $this->realtime->notify($receiverId, 'دعوت شطرنج ♞', (string) $sender->name.' شما را به بازی دعوت کرده است.');

        return $invitation;
    }

    /** Sender cancels a pending invitation. */
    public function cancel(ChessInvitation $invitation, User $user): void
    {
        if ((int) $invitation->sender_id !== (int) $user->id) {
            throw new AppError('دسترسی ندارید.', 403);
        }
        if ($invitation->status !== 'pending') {
            throw new AppError('این دعوت دیگر در حالت در انتظار نیست.', 422);
        }
        $this->updateStatus($invitation, 'cancelled');
    }

    /**
     * Receiver accepts → the game is created and starts immediately.
     *
     * @return array{invitation: ChessInvitation, game: ChessGame}
     */
    public function accept(ChessInvitation $invitation, User $user): array
    {
        if ((int) $invitation->receiver_id !== (int) $user->id) {
            throw new AppError('این دعوت برای شما نیست.', 403);
        }
        if ($invitation->status !== 'pending') {
            throw new AppError('این دعوت دیگر معتبر نیست.', 422);
        }
        if ($invitation->expires_at && $invitation->expires_at->isPast()) {
            $this->updateStatus($invitation, 'expired');
            throw new AppError('دعوت منقضی شده است.', 410);
        }

        return DB::transaction(function () use ($invitation, $user) {
            $locked = ChessInvitation::lockForUpdate()->find($invitation->id);
            if (! $locked || $locked->status !== 'pending') {
                throw new AppError('این دعوت دیگر معتبر نیست.', 422);
            }
            if ($locked->expires_at && $locked->expires_at->isPast()) {
                $this->updateStatus($locked, 'expired');
                throw new AppError('دعوت منقضی شده است.', 410);
            }

            $service = app(ChessGameService::class);
            $game = $service->createFromInvitation($locked->toArray(), $user);

            $this->updateStatus($locked, 'accepted', $game->id);
            $this->realtime->notify((int) $locked->sender_id, 'دعوت شطرنج پذیرفته شد ♞', (string) $user->name.' دعوت شما را پذیرفت و بازی شروع شد.', $game->id);

            return ['invitation' => $locked, 'game' => $game];
        });
    }

    public function reject(ChessInvitation $invitation, User $user): void
    {
        if ((int) $invitation->receiver_id !== (int) $user->id) {
            throw new AppError('این دعوت برای شما نیست.', 403);
        }
        if ($invitation->status !== 'pending') {
            throw new AppError('این دعوت دیگر در حالت در انتظار نیست.', 422);
        }
        $this->updateStatus($invitation, 'rejected');
        $this->realtime->notify((int) $invitation->sender_id, 'دعوت شطرنج رد شد', (string) $user->name.' دعوت شما را رد کرد.');
    }

    /** Mark stale pending invitations expired (called by the SSE sweep). */
    public function sweepExpired(): int
    {
        $count = 0;
        foreach (ChessInvitation::where('status', 'pending')->where('expires_at', '<', now())->get() as $inv) {
            $this->updateStatus($inv, 'expired');
            $count++;
        }

        return $count;
    }

    private function updateStatus(ChessInvitation $invitation, string $status, ?int $gameId = null): void
    {
        $invitation->status = $status;
        $invitation->responded_at = now();
        if ($gameId !== null) {
            $invitation->game_id = $gameId;
        }
        $invitation->save();

        $payload = ['invitation' => $invitation->toArray()];
        $this->realtime->push((int) $invitation->sender_id, 'invitation.updated', $payload);
        $this->realtime->push((int) $invitation->receiver_id, 'invitation.updated', $payload);
    }
}