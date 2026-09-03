<?php

namespace App\Http\Controllers\Api;

use App\Models\BlockedUser;
use App\Models\ClassSubject;
use App\Models\ClassTeacher;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\ConversationMessage;
use App\Models\ConversationPinnedMessage;
use App\Models\ConversationReaction;
use App\Models\Draft;
use App\Models\MessageReport;
use App\Models\Notification;
use App\Models\Poll;
use App\Models\PollOption;
use App\Models\PollVote;
use App\Models\ScheduledMessage;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Models\UserPrivacy;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use App\Support\UploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Messenger — port of backend/src/controllers/messengerController.js +
 * services/messengerService.js. Same endpoints, same Persian messages, same
 * authorization model (conversation membership is always asserted server-side;
 * never rely on id obscurity).
 *
 * Realtime (Socket.io) broadcasts are omitted in this port — the frontend's
 * polling fallback picks up new messages/notifications automatically.
 */
class MessengerController extends ApiController
{
    /* ------------------------------------------------------------------ */
    /*  Serialization helpers                                              */
    /* ------------------------------------------------------------------ */

    /** User summary — same USER_ATTRS the Node backend exposed. */
    protected function userSummary(User $u): array
    {
        return [
            'id' => $u->id,
            'firstName' => $u->first_name,
            'lastName' => $u->last_name,
            'username' => $u->username,
            'role' => $u->role,
            'avatarUrl' => $u->avatar_url,
            'phone' => $u->phone,
        ];
    }

    /** Minimal preview text for the conversation list / reply bubbles. */
    protected function previewOf(?ConversationMessage $message): ?string
    {
        if (! $message) {
            return null;
        }
        $content = $message->content ?: '';
        $attachments = $message->attachments ?: [];
        $kind = $message->kind ?: 'text';

        if ($content) {
            return $content;
        }
        if ($kind === 'poll') {
            return '📊 نظرخواهی';
        }
        if ($kind === 'sticker') {
            return 'استیکر';
        }
        if ($kind === 'gif') {
            return 'GIF';
        }
        if ($kind === 'voice') {
            return 'پیام صوتی';
        }
        if (count($attachments)) {
            $first = $attachments[0];
            if (($first['type'] ?? '') === 'image') {
                return '🖼 عکس';
            }
            if (($first['type'] ?? '') === 'video') {
                return '🎬 ویدیو';
            }

            return '📎 '.($first['name'] ?? 'فایل');
        }

        return '';
    }

    /** Read positions of every member — for per-message read receipts. */
    protected function loadReadMembers(int $conversationId): array
    {
        return ConversationMember::where('conversation_id', $conversationId)
            ->get(['user_id', 'last_read_at'])
            ->map(fn ($m) => [
                'userId' => $m->user_id,
                'lastReadAt' => $m->last_read_at ? $m->last_read_at->getTimestampMs() : null,
            ])
            ->all();
    }

    /** Telegram-style read receipts: readCount / recipientCount. */
    protected function attachReadInfo(array &$json, array $readMembers): void
    {
        $msgTs = strtotime($json['createdAt']) * 1000;
        $others = array_values(array_filter($readMembers, fn ($m) => (int) $m['userId'] !== (int) $json['senderId']));
        $recipientCount = count($others);
        $readCount = count(array_filter($others, fn ($m) => $m['lastReadAt'] !== null && $m['lastReadAt'] >= $msgTs));
        $json['readCount'] = $recipientCount ? $readCount : 1; // self/saved chats count as read
        $json['recipientCount'] = $recipientCount;
    }

    /** Serializes one message row into the exact client shape. */
    protected function serializeMessage(ConversationMessage $message): array
    {
        $json = $message->toArray();

        // Sender — compact summary under the 'sender' key.
        if (isset($json['sender']) && is_array($json['sender'])) {
            $json['sender'] = $this->userSummary($message->sender);
        }

        $this->attachReadInfo($json, $this->loadReadMembers((int) $json['conversationId']));

        // Reply / forward targets.
        $replyTo = $message->reply_to_id ? ConversationMessage::with('sender')->find($message->reply_to_id) : null;
        $json['replyTo'] = $replyTo
            ? [
                'id' => $replyTo->id,
                'sender' => $replyTo->sender ? [
                    'id' => $replyTo->sender->id,
                    'firstName' => $replyTo->sender->first_name,
                    'lastName' => $replyTo->sender->last_name,
                ] : null,
                'preview' => $this->previewOf($replyTo),
            ]
            : null;

        $forwardedFrom = $message->forwarded_from_id ? ConversationMessage::with('sender')->find($message->forwarded_from_id) : null;
        $json['forwardedFrom'] = $forwardedFrom
            ? [
                'id' => $forwardedFrom->id,
                'senderName' => $forwardedFrom->sender ? trim($forwardedFrom->sender->first_name.' '.$forwardedFrom->sender->last_name) : '',
                'preview' => $this->previewOf($forwardedFrom),
            ]
            : null;

        // Poll payload — voter identity hidden for anonymous polls.
        $poll = $message->poll_id ? Poll::with('options.votes')->find($message->poll_id) : null;
        if ($poll) {
            $options = [];
            $totalVotes = 0;
            foreach ($poll->options as $o) {
                $votes = $o->votes ?? collect();
                $totalVotes += $votes->count();
                $options[] = [
                    'id' => $o->id,
                    'text' => $o->text,
                    'votes' => $votes->count(),
                    'voters' => $poll->is_anonymous ? [] : $votes->pluck('user_id')->all(),
                ];
            }
            $json['poll'] = [
                'id' => $poll->id,
                'conversationId' => $poll->conversation_id,
                'createdBy' => $poll->created_by,
                'question' => $poll->question,
                'isAnonymous' => (bool) $poll->is_anonymous,
                'multipleChoice' => (bool) $poll->multiple_choice,
                'isClosed' => (bool) $poll->is_closed,
                'closesAt' => $poll->closes_at ? $poll->closes_at->format('Y-m-d\TH:i:s.v\Z') : null,
                'createdAt' => $poll->created_at->format('Y-m-d\TH:i:s.v\Z'),
                'options' => $options,
                'totalVotes' => $totalVotes,
            ];
        } else {
            $json['poll'] = null;
        }

        // Reactions: count per emoji + who reacted (ids only).
        $reactions = ConversationReaction::where('message_id', $message->id)->get();
        $counts = [];
        foreach ($reactions as $r) {
            $counts[$r->emoji][] = $r->user_id;
        }
        $json['reactionCounts'] = (object) $counts;
        unset($json['reactions']);

        return $json;
    }

    /** Batch serialization with shared read members (single query). */
    protected function serializeMessages($rows): array
    {
        if (! $rows->count()) {
            return [];
        }
        $readMembers = $this->loadReadMembers((int) $rows->first()->conversation_id);
        $out = [];
        foreach ($rows as $row) {
            $json = $row->toArray();
            if (isset($json['sender']) && is_array($json['sender']) && $row->sender) {
                $json['sender'] = $this->userSummary($row->sender);
            }
            $this->attachReadInfo($json, $readMembers);

            $replyTo = $row->reply_to_id ? ConversationMessage::with('sender')->find($row->reply_to_id) : null;
            $json['replyTo'] = $replyTo
                ? [
                    'id' => $replyTo->id,
                    'sender' => $replyTo->sender ? ['id' => $replyTo->sender->id, 'firstName' => $replyTo->sender->first_name, 'lastName' => $replyTo->sender->last_name] : null,
                    'preview' => $this->previewOf($replyTo),
                ]
                : null;

            $forwardedFrom = $row->forwarded_from_id ? ConversationMessage::with('sender')->find($row->forwarded_from_id) : null;
            $json['forwardedFrom'] = $forwardedFrom
                ? [
                    'id' => $forwardedFrom->id,
                    'senderName' => $forwardedFrom->sender ? trim($forwardedFrom->sender->first_name.' '.$forwardedFrom->sender->last_name) : '',
                    'preview' => $this->previewOf($forwardedFrom),
                ]
                : null;

            $poll = $row->poll_id ? Poll::with('options.votes')->find($row->poll_id) : null;
            if ($poll) {
                $options = [];
                $totalVotes = 0;
                foreach ($poll->options as $o) {
                    $votes = $o->votes ?? collect();
                    $totalVotes += $votes->count();
                    $options[] = [
                        'id' => $o->id, 'text' => $o->text, 'votes' => $votes->count(),
                        'voters' => $poll->is_anonymous ? [] : $votes->pluck('user_id')->all(),
                    ];
                }
                $json['poll'] = [
                    'id' => $poll->id, 'conversationId' => $poll->conversation_id, 'createdBy' => $poll->created_by,
                    'question' => $poll->question, 'isAnonymous' => (bool) $poll->is_anonymous,
                    'multipleChoice' => (bool) $poll->multiple_choice, 'isClosed' => (bool) $poll->is_closed,
                    'closesAt' => $poll->closes_at ? $poll->closes_at->format('Y-m-d\TH:i:s.v\Z') : null,
                    'createdAt' => $poll->created_at->format('Y-m-d\TH:i:s.v\Z'),
                    'options' => $options, 'totalVotes' => $totalVotes,
                ];
            } else {
                $json['poll'] = null;
            }

            $reactions = ConversationReaction::where('message_id', $row->id)->get();
            $counts = [];
            foreach ($reactions as $r) {
                $counts[$r->emoji][] = $r->user_id;
            }
            $json['reactionCounts'] = (object) $counts;
            unset($json['reactions']);

            $out[] = $json;
        }

        return $out;
    }

    /** Enriched conversation for the sidebar/detail. */
    protected function serializeConversation(Conversation $conversation, int $myId): array
    {
        $members = $conversation->members->load('user');
        $myRow = $members->first(fn ($m) => (int) $m->user_id === (int) $myId);
        $participants = $members->map(fn ($m) => $m->user ? $this->userSummary($m->user) : null)
            ->filter()->values()->all();
        $other = null;
        if ($conversation->type === 'direct') {
            foreach ($participants as $p) {
                if ((int) $p['id'] !== (int) $myId) {
                    $other = $p;
                    break;
                }
            }
        }

        $last = ConversationMessage::with('sender')
            ->where('conversation_id', $conversation->id)
            ->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereNull('deleted_for_user_id')->orWhere('deleted_for_user_id', '!=', $myId))
            ->orderBy('id', 'DESC')
            ->first();

        $unread = ConversationMessage::where('conversation_id', $conversation->id)
            ->whereNull('deleted_at')
            ->where('sender_id', '!=', $myId)
            ->where(fn ($q) => $q->whereNull('deleted_for_user_id')->orWhere('deleted_for_user_id', '!=', $myId));
        if ($myRow && $myRow->last_read_at) {
            $unread->where('created_at', '>', $myRow->last_read_at);
        }
        $unreadCount = $unread->count();

        $pins = ConversationPinnedMessage::with('message')
            ->where('conversation_id', $conversation->id)
            ->orderBy('created_at', 'DESC')
            ->limit(5)
            ->get();

        return [
            'id' => $conversation->id,
            'type' => $conversation->type,
            'name' => $conversation->name,
            'avatarUrl' => $conversation->avatar_url,
            'description' => $conversation->description,
            'isPublic' => (bool) $conversation->is_public,
            'sourceType' => $conversation->source_type,
            'sourceId' => $conversation->source_id,
            'settings' => $conversation->settings ?: (object) [],
            'createdBy' => $conversation->created_by,
            'createdAt' => $conversation->created_at ? $conversation->created_at->format('Y-m-d\TH:i:s.v\Z') : null,
            'updatedAt' => $conversation->updated_at ? $conversation->updated_at->format('Y-m-d\TH:i:s.v\Z') : null,
            'participants' => $participants,
            'memberCount' => count($participants),
            'memberRoles' => (object) $members->mapWithKeys(fn ($m) => [(string) $m->user_id => $m->role])->all(),
            'other' => $other,
            'myRole' => $myRow ? $myRow->role : null,
            'myState' => $myRow
                ? [
                    'isMuted' => (bool) $myRow->is_muted,
                    'mutedUntil' => $myRow->muted_until ? $myRow->muted_until->format('Y-m-d\TH:i:s.v\Z') : null,
                    'isArchived' => (bool) $myRow->is_archived,
                    'isPinned' => (bool) $myRow->is_pinned,
                    'pinOrder' => (int) ($myRow->pin_order ?: 0),
                    'notifySettings' => $myRow->notify_settings ?: (object) [],
                    'lastReadAt' => $myRow->last_read_at ? $myRow->last_read_at->format('Y-m-d\TH:i:s.v\Z') : null,
                ]
                : null,
            'lastMessage' => $last
                ? array_merge($last->toArray(), ['preview' => $this->previewOf($last)])
                : null,
            'unreadCount' => $unreadCount,
            'pinnedMessages' => $pins->map(fn ($p) => [
                'id' => $p->id,
                'messageId' => $p->message_id,
                'preview' => $this->previewOf($p->message),
            ])->all(),
        ];
    }

    protected function serializeConversationList($conversations, int $myId): array
    {
        return $conversations->map(fn ($c) => $this->serializeConversation($c, $myId))->all();
    }

    /* ------------------------------------------------------------------ */
    /*  Authorization helpers                                              */
    /* ------------------------------------------------------------------ */

    /** Throws 404 unless $userId is a member; returns the member row. */
    protected function assertMember(int $conversationId, int $userId): ConversationMember
    {
        $member = ConversationMember::where('conversation_id', $conversationId)
            ->where('user_id', $userId)
            ->first();
        if (! $member) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }

        return $member;
    }

    /** Throws 404 unless member; returns [conversation, me]. */
    protected function assertMemberOfConversation(int $conversationId, int $userId): array
    {
        $conversation = Conversation::find($conversationId);
        if (! $conversation) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }
        $me = $this->assertMember($conversationId, $userId);

        return [$conversation, $me];
    }

    protected function isAdminMember(ConversationMember $member, string $userRole): bool
    {
        return $userRole === Constants::ROLES['admin']
            || $member->role === 'owner'
            || $member->role === 'admin';
    }

    /** Persisted privacy row (created with defaults when missing). */
    protected function getPrivacy(int $userId): UserPrivacy
    {
        return UserPrivacy::firstOrCreate(['user_id' => $userId]);
    }

    /** True if either user blocked the other. */
    protected function isBlockedPair(?int $a, ?int $b): bool
    {
        if (! $a || ! $b) {
            return false;
        }

        return BlockedUser::where(fn ($q) => $q->where('blocker_id', $a)->where('blocked_id', $b))
            ->orWhere(fn ($q) => $q->where('blocker_id', $b)->where('blocked_id', $a))
            ->exists();
    }

    /** Full send-permission check — runs on every send AND conversation create. */
    protected function assertCanSend(Conversation $conversation, ConversationMember $me, User $senderUser): void
    {
        if ($conversation->type === 'saved') {
            if ((int) $me->user_id !== (int) $conversation->created_by) {
                throw new AppError('این گفتگو فقط مخصوص شماست.', 403);
            }

            return;
        }

        if ($conversation->type === 'direct') {
            $other = ConversationMember::where('conversation_id', $conversation->id)
                ->where('user_id', '!=', $me->user_id)
                ->first(['user_id']);
            if ($other) {
                if ($this->isBlockedPair($me->user_id, (int) $other->user_id)) {
                    throw new AppError('امکان ارسال پیام به این کاربر وجود ندارد.', 403);
                }
                $privacy = $this->getPrivacy((int) $other->user_id);
                if ($privacy->message_from === 'nobody') {
                    throw new AppError('این کاربر اجازه‌ی دریافت پیام مستقیم را ندارد.', 403);
                }
            }

            return;
        }

        if ($conversation->type === 'channel') {
            if (! $this->isAdminMember($me, $senderUser->role)) {
                throw new AppError('فقط مدیران کانال می‌توانند پست بفرستند.', 403);
            }

            return;
        }

        $settings = $conversation->settings ?: [];
        if (($settings['whoCanPost'] ?? '') === 'admins' && ! $this->isAdminMember($me, $senderUser->role)) {
            throw new AppError('فقط مدیران گروه می‌توانند پیام بفرستند.', 403);
        }
        if (($settings['slowModeSeconds'] ?? 0) > 0) {
            $recent = ConversationMessage::where('conversation_id', $conversation->id)
                ->where('sender_id', $me->user_id)
                ->orderBy('id', 'DESC')
                ->first(['created_at']);
            $slow = (int) $settings['slowModeSeconds'];
            if ($recent && (microtime(true) - $recent->created_at->getTimestamp()) < $slow) {
                throw new AppError("حالت آهسته فعال است؛ هر {$slow} ثانیه یک پیام می‌توانید بفرستید.", 429);
            }
        }
    }

    /* ------------------------------------------------------------------ */
    /*  Delivery                                                           */
    /* ------------------------------------------------------------------ */

    /** The single authoritative "message was created" path. */
    protected function deliverMessage(
        Conversation $conversation,
        int $senderId,
        User $senderUser,
        string $content = '',
        array $attachments = [],
        ?int $replyToId = null,
        string $kind = 'text',
        ?int $pollId = null,
        ?int $forwardedFromId = null,
        bool $silent = false,
        ?string $clientKey = null
    ): array {
        if ($clientKey) {
            $existing = ConversationMessage::where('sender_id', $senderId)
                ->where('client_key', $clientKey)
                ->first();
            if ($existing) {
                return ['message' => $existing, 'duplicated' => true];
            }
        }

        $message = ConversationMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $senderId,
            'reply_to_id' => $replyToId,
            'forwarded_from_id' => $forwardedFromId,
            'poll_id' => $pollId,
            'client_key' => $clientKey,
            'kind' => $kind,
            'content' => $content,
            'attachments' => $attachments ?: null,
            'silent' => $silent,
        ]);

        $conversation->touch();

        // My own read position moves with my message.
        ConversationMember::where('conversation_id', $conversation->id)
            ->where('user_id', $senderId)
            ->update(['last_read_at' => now()]);

        // Notifications for everyone else (unless muted / silent / self).
        if (! $silent) {
            try {
                $members = ConversationMember::where('conversation_id', $conversation->id)
                    ->where('user_id', '!=', $senderId)
                    ->get(['user_id', 'is_muted', 'muted_until']);
                $title = $conversation->type === 'direct'
                    ? 'پیام جدید از '.$senderUser->first_name.' '.$senderUser->last_name
                    : ($conversation->type === 'channel'
                        ? 'پست جدید در «'.$conversation->name.'»'
                        : 'پیام جدید در «'.$conversation->name.'»');
                $preview = mb_substr($this->previewOf($message) ?: (count($attachments) ? count($attachments).' پیوست' : 'پیام'), 0, 150);
                $rows = [];
                foreach ($members as $m) {
                    if ($m->is_muted) {
                        continue;
                    }
                    if ($m->muted_until && $m->muted_until->getTimestamp() > time()) {
                        continue;
                    }
                    $rows[] = [
                        'user_id' => $m->user_id,
                        'type' => 'message',
                        'title' => $title,
                        'message' => $preview,
                        'related_entity_id' => $message->id,
                    ];
                }
                if ($rows) {
                    Notification::insert($rows);
                }
            } catch (\Throwable $e) {
                Log::error('ساخت اعلان پیام ناموفق بود: '.$e->getMessage());
            }
        }

        return ['message' => $message, 'duplicated' => false];
    }

    /* ------------------------- rate limiting ------------------------- */

    /** In-memory per-user anti-spam window (10s / 20 msgs) — same as Node. */
    protected static array $sendWindow = [];

    protected function rateLimitSend(int $userId): void
    {
        $now = microtime(true);
        $bucket = array_values(array_filter(self::$sendWindow[$userId] ?? [], fn ($t) => ($now - $t) < 10));
        if (count($bucket) >= 20) {
            self::$sendWindow[$userId] = $bucket;
            throw new AppError('ارسال پیام‌ها خیلی سریع است؛ کمی صبر کنید.', 429);
        }
        $bucket[] = $now;
        self::$sendWindow[$userId] = $bucket;
    }

    /* ------------------------- user search scope ------------------------- */

    /** Who may $requester start a chat with? admin = null (unrestricted). */
    protected function allowedPeerIds(User $requester): ?array
    {
        if ($requester->role === Constants::ROLES['admin']) {
            return null;
        }

        $ids = [];
        $admins = User::where('role', Constants::ROLES['admin'])->pluck('id')->all();
        foreach ($admins as $a) {
            $ids[(int) $a] = true;
        }

        if ($requester->role === Constants::ROLES['teacher']) {
            $teacher = Teacher::where('user_id', $requester->id)->first();
            if (! $teacher) {
                return array_keys($ids);
            }
            $homeroomIds = SchoolClass::where('class_teacher_id', $teacher->id)->pluck('id')->all();
            $classIds = array_merge(
                $homeroomIds,
                ClassSubject::where('teacher_id', $teacher->id)->pluck('class_id')->all(),
                ClassTeacher::where('teacher_id', $teacher->id)->pluck('class_id')->all()
            );
            $students = Student::whereIn('class_id', array_unique($classIds))->get(['user_id', 'parent_id']);
            foreach ($students as $s) {
                $ids[(int) $s->user_id] = true;
                if ($s->parent_id) {
                    $ids[(int) $s->parent_id] = true;
                }
            }
            foreach (Teacher::pluck('user_id')->all() as $t) {
                $ids[(int) $t] = true;
            }

            return array_keys($ids);
        }

        if ($requester->role === Constants::ROLES['student']) {
            $self = Student::where('user_id', $requester->id)->first();
            if ($self) {
                foreach (Student::where('class_id', $self->class_id)->pluck('user_id')->all() as $c) {
                    $ids[(int) $c] = true;
                }
                foreach (ClassSubject::where('class_id', $self->class_id)->pluck('teacher_id')->all() as $t) {
                    $tr = Teacher::find($t, ['user_id']);
                    if ($tr) {
                        $ids[(int) $tr->user_id] = true;
                    }
                }
            }

            return array_keys($ids);
        }

        if ($requester->role === Constants::ROLES['parent']) {
            $classIds = Student::where('parent_id', $requester->id)->pluck('class_id')->all();
            if (count($classIds)) {
                foreach (Student::whereIn('class_id', $classIds)->pluck('user_id')->all() as $c) {
                    $ids[(int) $c] = true;
                }
                foreach (ClassSubject::whereIn('class_id', $classIds)->pluck('teacher_id')->all() as $t) {
                    $tr = Teacher::find($t, ['user_id']);
                    if ($tr) {
                        $ids[(int) $tr->user_id] = true;
                    }
                }
            }

            return array_keys($ids);
        }

        return array_keys($ids);
    }

    protected function searchAllowedUsers(User $requester, string $q, int $limit = 30): array
    {
        $allowed = $this->allowedPeerIds($requester);
        $query = User::where('is_active', true);
        if ($q !== '') {
            $query->where(fn ($w) => $w->where('first_name', 'like', "%{$q}%")
                ->orWhere('last_name', 'like', "%{$q}%")
                ->orWhere('username', 'like', "%{$q}%"));
        }
        if ($allowed !== null) {
            $query->whereIn('id', $allowed);
        }

        return $query->orderBy('first_name', 'ASC')->limit($limit)->get()->all();
    }

    /* ------------------------------------------------------------------ */
    /*  Conversations                                                      */
    /* ------------------------------------------------------------------ */

    public function listConversations(Request $request)
    {
        $memberships = ConversationMember::where('user_id', $request->user()->id)->pluck('conversation_id');
        if (! $memberships->count()) {
            return response()->json(['success' => true, 'data' => []]);
        }
        $conversations = Conversation::with('members')
            ->whereIn('id', $memberships)
            ->orderBy('updated_at', 'DESC')
            ->get();
        $data = $this->serializeConversationList($conversations, (int) $request->user()->id);

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function getConversation(Request $request, $id)
    {
        $this->assertMember((int) $id, (int) $request->user()->id);
        $conversation = Conversation::with('members')->find($id);
        if (! $conversation) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }
        $data = $this->serializeConversation($conversation, (int) $request->user()->id);

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function createConversation(Request $request)
    {
        $body = $request->all();
        $type = $body['type'] ?? 'direct';
        $me = $request->user();

        /* ---------- direct ---------- */
        if ($type === 'direct') {
            $otherId = (int) ($body['userId'] ?? 0);
            if (! $otherId || $otherId === (int) $me->id) {
                throw new AppError('گیرنده‌ی گفتگو معتبر نیست.', 422);
            }
            $other = User::find($otherId);
            if (! $other || ! $other->is_active) {
                throw new AppError('کاربر یافت نشد.', 404);
            }
            if ($this->isBlockedPair($me->id, $otherId)) {
                throw new AppError('امکان ایجاد گفتگو با این کاربر وجود ندارد.', 403);
            }
            // ERP peer scope — same rule search/profile use.
            $peerScope = $this->allowedPeerIds($me);
            if ($peerScope !== null && ! in_array($otherId, $peerScope, true)) {
                throw new AppError('امکان ایجاد گفتگو با این کاربر وجود ندارد.', 403);
            }
            $privacy = $this->getPrivacy($otherId);
            if ($privacy->message_from === 'nobody') {
                throw new AppError('این کاربر اجازه‌ی دریافت پیام مستقیم را ندارد.', 403);
            }
            if ($privacy->message_from === 'contacts' && $me->role !== Constants::ROLES['admin']) {
                $prior = ConversationMember::whereIn('user_id', [$me->id, $otherId])
                    ->distinct('conversation_id')
                    ->count('conversation_id');
                if ($prior < 2) {
                    throw new AppError('این کاربر فقط پیام مخاطبان خود را می‌پذیرد.', 403);
                }
            }

            // find-or-create the 1:1 conversation
            $mine = ConversationMember::whereIn('user_id', [$me->id, $otherId])
                ->get(['conversation_id', 'user_id']);
            $candidates = [];
            foreach ($mine as $m) {
                $candidates[(int) $m->conversation_id][(int) $m->user_id] = true;
            }
            foreach ($candidates as $convId => $userIds) {
                if (isset($userIds[$me->id]) && isset($userIds[$otherId]) && count($userIds) === 2) {
                    $existing = Conversation::with('members')->find($convId);
                    if ($existing && $existing->type === 'direct') {
                        $data = $this->serializeConversation($existing, (int) $me->id);

                        return response()->json(['success' => true, 'message' => 'گفتگو باز شد.', 'data' => $data]);
                    }
                }
            }

            $conversation = Conversation::create(['type' => 'direct', 'created_by' => $me->id]);
            ConversationMember::insert([
                ['conversation_id' => $conversation->id, 'user_id' => $me->id, 'role' => 'owner', 'last_read_at' => now(), 'joined_at' => now()],
                ['conversation_id' => $conversation->id, 'user_id' => $otherId, 'role' => 'member', 'last_read_at' => null, 'joined_at' => now()],
            ]);
            AuditLogger::log($request, 'conversation.create', 'Conversation', $conversation->id, ['type' => 'direct']);
            $full = Conversation::with('members')->find($conversation->id);
            $data = $this->serializeConversation($full, (int) $me->id);

            return response()->json(['success' => true, 'message' => 'گفتگو ایجاد شد.', 'data' => $data], 201);
        }

        /* ---------- group / channel ---------- */
        if ($type === 'channel' && ! in_array($me->role, [Constants::ROLES['admin'], Constants::ROLES['teacher']], true)) {
            throw new AppError('فقط مدیران می‌توانند کانال بسازند.', 403);
        }
        $name = trim((string) ($body['name'] ?? ''));
        if (! $name) {
            throw new AppError('نام گروه/کانال الزامی است.', 422);
        }

        $ids = array_values(array_unique(array_merge([$me->id], array_map('intval', array_filter((array) ($body['participantIds'] ?? []))))));
        $validIds = User::whereIn('id', $ids)->where('is_active', true)->pluck('id')->all();
        if (count($validIds) < 2 && $type !== 'channel') {
            throw new AppError('حداقل دو عضو برای گروه لازم است.', 422);
        }

        $conversation = Conversation::create([
            'type' => $type,
            'name' => mb_substr($name, 0, 150),
            'description' => isset($body['description']) ? mb_substr((string) $body['description'], 0, 500) : null,
            'created_by' => $me->id,
        ]);
        $rows = [];
        foreach ($validIds as $i => $userId) {
            $rows[] = [
                'conversation_id' => $conversation->id,
                'user_id' => $userId,
                'role' => $i === 0 ? 'owner' : 'member',
                'last_read_at' => (int) $userId === (int) $me->id ? now() : null,
                'joined_at' => now(),
            ];
        }
        ConversationMember::insert($rows);
        AuditLogger::log($request, 'conversation.create', 'Conversation', $conversation->id, ['type' => $type]);
        $full = Conversation::with('members')->find($conversation->id);
        $data = $this->serializeConversation($full, (int) $me->id);

        return response()->json([
            'success' => true,
            'message' => $type === 'channel' ? 'کانال ایجاد شد.' : 'گروه ایجاد شد.',
            'data' => $data,
        ], 201);
    }

    public function updateConversation(Request $request, $id)
    {
        [$conversation, $me] = $this->assertMemberOfConversation((int) $id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند گفتگو را ویرایش کنند.', 403);
        }
        $patch = [];
        if ($request->has('name')) {
            if (! trim((string) $request->input('name'))) {
                throw new AppError('نام نمی‌تواند خالی باشد.', 422);
            }
            $patch['name'] = mb_substr(trim((string) $request->input('name')), 0, 150);
        }
        if ($request->has('description')) {
            $patch['description'] = mb_substr((string) $request->input('description'), 0, 500);
        }
        if ($request->has('isPublic')) {
            $patch['is_public'] = $request->input('isPublic') === true || $request->input('isPublic') === 'true';
        }
        if ($request->has('whoCanPost')) {
            $settings = $conversation->settings ?: [];
            $settings['whoCanPost'] = $request->input('whoCanPost') === 'admins' ? 'admins' : 'members';
            $patch['settings'] = $settings;
        }
        if ($request->hasFile('avatar')) {
            $patch['avatar_url'] = UploadService::store($request->file('avatar'));
        }
        $conversation->update($patch);
        AuditLogger::log($request, 'conversation.update', 'Conversation', $conversation->id, $patch);
        $full = Conversation::with('members')->find($conversation->id);
        $data = $this->serializeConversation($full, (int) $request->user()->id);

        return response()->json(['success' => true, 'message' => 'گفتگو به‌روزرسانی شد.', 'data' => $data]);
    }

    public function leaveConversation(Request $request, $id)
    {
        $conversation = Conversation::find($id);
        if (! $conversation) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        $me->delete();

        if (in_array($conversation->type, ['group', 'channel'], true)) {
            $remaining = ConversationMember::where('conversation_id', $conversation->id)
                ->orderBy('joined_at', 'ASC')
                ->get();
            if (! $remaining->count()) {
                $conversation->delete();

                return response()->json(['success' => true, 'message' => $conversation->type === 'channel' ? 'کانال حذف شد.' : 'گروه حذف شد.']);
            }
            if ($me->role === 'owner' && $remaining->count()) {
                $remaining->first()->update(['role' => 'owner']);
            }
        }
        AuditLogger::log($request, 'conversation.leave', 'Conversation', $conversation->id);

        return response()->json(['success' => true, 'message' => 'از گفتگو خارج شدید.']);
    }

    public function deleteConversation(Request $request, $id)
    {
        $conversation = Conversation::find($id);
        if (! $conversation) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }
        if ($conversation->type === 'direct') {
            $me = $this->assertMember((int) $id, (int) $request->user()->id);
            $me->delete();

            return response()->json(['success' => true, 'message' => 'گفتگو حذف شد.']);
        }
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند این گفتگو را حذف کنند.', 403);
        }
        $conversation->delete();
        AuditLogger::log($request, 'conversation.delete', 'Conversation', $conversation->id);

        return response()->json(['success' => true, 'message' => 'گفتگو حذف شد.']);
    }

    public function markRead(Request $request, $id)
    {
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        $me->update(['last_read_at' => now()]);

        return response()->json(['success' => true, 'message' => 'خوانده‌شده ثبت شد.']);
    }

    public function markUnread(Request $request, $id)
    {
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        $me->update(['last_read_at' => null]);

        return response()->json(['success' => true, 'message' => 'نخوانده ثبت شد.']);
    }

    /* -------------------- per-user conversation state -------------------- */

    protected function convState(Request $request, $id, string $action)
    {
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        $spec = [
            'pin' => ['field' => 'is_pinned', 'value' => true],
            'unpin' => ['field' => 'is_pinned', 'value' => false],
            'mute' => ['field' => 'is_muted', 'value' => true],
            'unmute' => ['field' => 'is_muted', 'value' => false],
            'archive' => ['field' => 'is_archived', 'value' => true],
            'unarchive' => ['field' => 'is_archived', 'value' => false],
        ][$action];
        $patch = [$spec['field'] => $spec['value']];
        if ($action === 'pin') {
            $maxOrder = (int) (ConversationMember::where('user_id', $request->user()->id)->max('pin_order') ?: 0);
            $patch['pin_order'] = $maxOrder + 1;
        }
        $me->update($patch);
        $labels = [
            'pin' => 'سنجاق شد.', 'unpin' => 'از سنجاق خارج شد.', 'mute' => 'بی‌صدا شد.',
            'unmute' => 'صدادار شد.', 'archive' => 'بایگانی شد.', 'unarchive' => 'از بایگانی خارج شد.',
        ];

        return response()->json(['success' => true, 'message' => $labels[$action]]);
    }

    public function pinConversation(Request $request, $id) { return $this->convState($request, $id, 'pin'); }
    public function unpinConversation(Request $request, $id) { return $this->convState($request, $id, 'unpin'); }
    public function muteConversation(Request $request, $id) { return $this->convState($request, $id, 'mute'); }
    public function unmuteConversation(Request $request, $id) { return $this->convState($request, $id, 'unmute'); }
    public function archiveConversation(Request $request, $id) { return $this->convState($request, $id, 'archive'); }
    public function unarchiveConversation(Request $request, $id) { return $this->convState($request, $id, 'unarchive'); }

    /* -------------------- members -------------------- */

    public function addMembers(Request $request, $id)
    {
        [$conversation, $me] = $this->assertMemberOfConversation((int) $id, (int) $request->user()->id);
        if (! in_array($conversation->type, ['group', 'channel'], true)) {
            throw new AppError('فقط گروه و کانال عضو می‌پذیرند.', 422);
        }
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند عضو اضافه کنند.', 403);
        }

        $ids = array_values(array_unique(array_map('intval', array_filter((array) ($request->input('userIds') ?? [])))));
        if (! count($ids)) {
            throw new AppError('کاربری انتخاب نشده است.', 422);
        }

        // Respect "who may add me to groups" privacy.
        $targets = User::whereIn('id', $ids)->where('is_active', true)->pluck('id')->all();
        $allowed = [];
        foreach ($targets as $t) {
            $privacy = $this->getPrivacy((int) $t);
            if ($privacy->add_to_groups === 'nobody' && $request->user()->role !== Constants::ROLES['admin']) {
                continue;
            }
            if ($privacy->add_to_groups === 'contacts' && $request->user()->role !== Constants::ROLES['admin']) {
                $prior = ConversationMember::whereIn('user_id', [$request->user()->id, $t])
                    ->distinct('conversation_id')
                    ->count('conversation_id');
                if ($prior < 2) {
                    continue;
                }
            }
            $allowed[] = (int) $t;
        }
        if (! count($allowed)) {
            throw new AppError('هیچ‌کدام از کاربران قابل افزودن نیستند.', 409);
        }

        $existingIds = ConversationMember::where('conversation_id', $conversation->id)
            ->whereIn('user_id', $allowed)
            ->pluck('user_id')->all();
        $fresh = array_values(array_diff($allowed, array_map('intval', $existingIds)));
        if (! count($fresh)) {
            throw new AppError('همه‌ی کاربران از قبل عضو هستند.', 409);
        }

        $rows = [];
        foreach ($fresh as $u) {
            $rows[] = ['conversation_id' => $conversation->id, 'user_id' => $u, 'role' => 'member', 'joined_at' => now()];
        }
        ConversationMember::insert($rows);
        $conversation->touch();
        AuditLogger::log($request, 'conversation.addMember', 'Conversation', $conversation->id, ['added' => count($fresh)]);

        foreach ($fresh as $u) {
            try {
                Notification::create([
                    'user_id' => $u,
                    'type' => 'message',
                    'title' => 'به «'.$conversation->name.'» اضافه شدید',
                    'message' => 'توسط '.$request->user()->first_name.' '.$request->user()->last_name,
                ]);
            } catch (\Throwable $e) {
                Log::error('اعلان عضویت ناموفق بود: '.$e->getMessage());
            }
        }

        return response()->json(['success' => true, 'message' => count($fresh).' نفر اضافه شدند.']);
    }

    public function removeMember(Request $request, $id, $userId)
    {
        [$conversation, $me] = $this->assertMemberOfConversation((int) $id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند عضو حذف کنند.', 403);
        }
        $targetId = (int) $userId;
        $member = ConversationMember::where('conversation_id', $conversation->id)->where('user_id', $targetId)->first();
        if (! $member) {
            throw new AppError('عضو یافت نشد.', 404);
        }
        if ($member->role === 'owner' && (string) $request->user()->id !== (string) $targetId) {
            throw new AppError('سازنده‌ی گفتگو قابل حذف نیست.', 409);
        }
        $member->delete();
        AuditLogger::log($request, 'conversation.removeMember', 'Conversation', $conversation->id, ['removed' => $targetId]);

        return response()->json(['success' => true, 'message' => 'عضو حذف شد.']);
    }

    public function setMemberRole(Request $request, $id, $userId)
    {
        [$conversation, $me] = $this->assertMemberOfConversation((int) $id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند نقش‌ها را تغییر دهند.', 403);
        }
        $targetId = (int) $userId;
        $member = ConversationMember::where('conversation_id', $conversation->id)->where('user_id', $targetId)->first();
        if (! $member) {
            throw new AppError('عضو یافت نشد.', 404);
        }
        $role = $request->input('role');
        if (! in_array($role, ['owner', 'admin', 'member'], true)) {
            throw new AppError('نقش نامعتبر است.', 422);
        }
        if ($member->role === 'owner' && (string) $request->user()->id !== (string) $targetId && $request->user()->role !== Constants::ROLES['admin']) {
            throw new AppError('فقط سازنده می‌تواند نقش خود را تغییر دهد.', 403);
        }
        if ($role === 'owner' && $me->role !== 'owner' && $request->user()->role !== Constants::ROLES['admin']) {
            throw new AppError('فقط سازنده می‌تواند مدیر اصلی تعیین کند.', 403);
        }
        $member->update(['role' => $role]);
        AuditLogger::log($request, 'conversation.setRole', 'Conversation', $conversation->id, ['target' => $targetId, 'role' => $role]);

        return response()->json(['success' => true, 'message' => 'نقش عضو به‌روزرسانی شد.']);
    }

    /* ------------------------------------------------------------------ */
    /*  Messages                                                           */
    /* ------------------------------------------------------------------ */

    protected function msgWhereForMe(int $conversationId, int $myId)
    {
        return fn ($q) => $q->where('conversation_id', $conversationId)
            ->whereNull('deleted_at')
            ->where(fn ($w) => $w->whereNull('deleted_for_user_id')->orWhere('deleted_for_user_id', '!=', $myId));
    }

    public function listMessages(Request $request, $id)
    {
        $this->assertMember((int) $id, (int) $request->user()->id);
        $limit = min((int) ($request->query('limit', 50) ?: 50), 100);
        $before = $request->query('before');
        $after = $request->query('after');

        $query = ConversationMessage::with('sender')
            ->where('conversation_id', (int) $id)
            ->whereNull('deleted_at')
            ->where(fn ($w) => $w->whereNull('deleted_for_user_id')->orWhere('deleted_for_user_id', '!=', $request->user()->id));
        if ($before) {
            $query->where('id', '<', (int) $before);
        }
        if ($after) {
            $query->where('id', '>', (int) $after);
        }
        $query->orderBy('id', $after ? 'ASC' : 'DESC')->limit($limit);
        $rows = $query->get();
        $ordered = $after ? $rows : $rows->reverse()->values();
        $data = $this->serializeMessages($ordered);

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function sendMessage(Request $request, $id)
    {
        $conversation = Conversation::find($id);
        if (! $conversation) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        $this->assertCanSend($conversation, $me, $request->user());
        $this->rateLimitSend((int) $request->user()->id);

        $content = trim((string) ($request->input('content') ?? ''));
        $replyToId = $request->input('replyToId') ? (int) $request->input('replyToId') : null;
        $clientKey = $request->input('clientKey') ? mb_substr((string) $request->input('clientKey'), 0, 64) : null;
        $silent = $request->input('silent') === true || $request->input('silent') === 'true';

        $files = $request->file('files') ?? [];
        // PHP yields a single UploadedFile (not an array) when exactly one
        // part is sent under the 'files' field name — normalize it so the
        // loop and count() below always see an array.
        if ($files instanceof \Illuminate\Http\UploadedFile) {
            $files = [$files];
        }
        if (! $content && ! count($files)) {
            throw new AppError('متن پیام یا فایل پیوست الزامی است.', 422);
        }
        if ($replyToId) {
            $replyTarget = ConversationMessage::where('id', $replyToId)->where('conversation_id', $conversation->id)->first();
            if (! $replyTarget) {
                throw new AppError('پیام مورد ارجاع یافت نشد.', 404);
            }
        }

        $attachments = [];
        foreach ($files as $file) {
            // Read size/mime BEFORE store() — it moves the temp file away, so
            // any stat() after that fails (see getSize(): stat failed).
            $mime = $file->getMimeType() ?: 'application/octet-stream';
            $size = $file->getSize();
            $attachments[] = [
                'name' => $file->getClientOriginalName(),
                'url' => UploadService::store($file),
                'sizeBytes' => $size,
                'mimeType' => $mime,
                'type' => UploadService::classifyMime($mime),
            ];
        }
        $kind = 'text';
        if (count($attachments)) {
            $types = array_unique(array_column($attachments, 'type'));
            if (count($types) === 1) {
                $kind = $types[0] === 'image' ? 'image' : ($types[0] === 'video' ? 'video' : ($types[0] === 'audio' ? 'voice' : 'document'));
            } else {
                $kind = 'document';
            }
        }
        if ($request->input('kind') === 'sticker' && count($attachments) === 1 && $attachments[0]['type'] === 'image') {
            $kind = 'sticker';
        }

        $delivered = $this->deliverMessage(
            $conversation,
            (int) $request->user()->id,
            $request->user(),
            $content,
            $attachments,
            $replyToId,
            $kind,
            null,
            null,
            $silent,
            $clientKey
        );
        $message = $delivered['message'];
        AuditLogger::log($request, 'conversationMessage.send', 'ConversationMessage', $message->id);
        $data = $this->serializeMessage($message);

        return response()->json([
            'success' => true,
            'message' => $delivered['duplicated'] ? 'پیام قبلاً ارسال شده بود.' : 'پیام ارسال شد.',
            'data' => $data,
        ], $delivered['duplicated'] ? 200 : 201);
    }

    public function editMessage(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message || $message->deleted_at) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        if ((string) $message->sender_id !== (string) $request->user()->id) {
            throw new AppError('فقط فرستنده‌ی پیام می‌تواند آن را ویرایش کند.', 403);
        }
        $content = trim((string) ($request->input('content') ?? ''));
        if (! $content) {
            throw new AppError('متن پیام نمی‌تواند خالی باشد.', 422);
        }
        if ($message->kind !== 'text') {
            throw new AppError('فقط پیام‌های متنی قابل ویرایش‌اند.', 422);
        }
        $message->update(['content' => $content, 'is_edited' => true]);
        AuditLogger::log($request, 'conversationMessage.edit', 'ConversationMessage', $message->id);
        $data = $this->serializeMessage($message);

        return response()->json(['success' => true, 'message' => 'پیام ویرایش شد.', 'data' => $data]);
    }

    public function deleteMessage(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message || $message->deleted_at) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $message->conversation_id, (int) $request->user()->id);
        $scope = $request->query('scope') === 'me' ? 'me' : 'everyone';
        $isOwner = (string) $message->sender_id === (string) $request->user()->id;
        $isMod = $this->isAdminMember($me, $request->user()->role);

        if ($scope === 'everyone') {
            if (! $isOwner && ! $isMod) {
                throw new AppError('فقط فرستنده یا مدیر می‌تواند برای همه حذف کند.', 403);
            }
            $message->update(['deleted_at' => now()]);
            // Best-effort: drop stored files not referenced by any other message.
            foreach ($message->attachments ?: [] as $a) {
                $url = $a['url'] ?? '';
                if (! $url) {
                    continue;
                }
                $refs = ConversationMessage::where('id', '!=', $message->id)
                    ->whereNull('deleted_at')
                    ->where('attachments', 'like', '%'.$url.'%')
                    ->count();
                if (! $refs) {
                    UploadService::remove($url);
                }
            }
            AuditLogger::log($request, 'conversationMessage.delete', 'ConversationMessage', $message->id, ['scope' => 'everyone']);

            return response()->json(['success' => true, 'message' => 'پیام برای همه حذف شد.']);
        }

        // delete for me — keeps the row, hides it from me only.
        $message->update(['deleted_for_user_id' => $request->user()->id]);

        return response()->json(['success' => true, 'message' => 'پیام برای شما حذف شد.']);
    }

    /* -------------------- reactions -------------------- */

    public function reactToMessage(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message || $message->deleted_at) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        $this->assertMember((int) $message->conversation_id, (int) $request->user()->id);
        $emoji = trim((string) ($request->input('emoji') ?? ''));
        if (! $emoji || mb_strlen($emoji) > 16) {
            throw new AppError('واکنش نامعتبر است.', 422);
        }

        $reaction = ConversationReaction::firstOrCreate(
            ['message_id' => $message->id, 'user_id' => $request->user()->id],
            ['emoji' => $emoji]
        );
        if ($reaction->emoji !== $emoji) {
            $reaction->update(['emoji' => $emoji]);
        }

        return response()->json([
            'success' => true,
            'message' => 'واکنش ثبت شد.',
            'data' => ['messageId' => $message->id, 'emoji' => $reaction->emoji],
        ]);
    }

    public function unreactMessage(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        $this->assertMember((int) $message->conversation_id, (int) $request->user()->id);
        ConversationReaction::where('message_id', $message->id)->where('user_id', $request->user()->id)->delete();

        return response()->json(['success' => true, 'message' => 'واکنش حذف شد.']);
    }

    /* -------------------- pinned messages -------------------- */

    public function pinMessage(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message || $message->deleted_at) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $message->conversation_id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند پیام سنجاق کنند.', 403);
        }
        $pinned = ConversationPinnedMessage::firstOrCreate(
            ['conversation_id' => $message->conversation_id, 'message_id' => $message->id],
            ['pinned_by' => $request->user()->id]
        );
        $created = $pinned->wasRecentlyCreated;

        return response()->json(['success' => true, 'message' => $created ? 'پیام سنجاق شد.' : 'از قبل سنجاق شده بود.']);
    }

    public function unpinMessage(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $message->conversation_id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند پیام را از سنجاق خارج کنند.', 403);
        }
        ConversationPinnedMessage::where('conversation_id', $message->conversation_id)->where('message_id', $message->id)->delete();

        return response()->json(['success' => true, 'message' => 'از سنجاق خارج شد.']);
    }

    public function listPinnedMessages(Request $request, $id)
    {
        $this->assertMember((int) $id, (int) $request->user()->id);
        $pins = ConversationPinnedMessage::with('message.sender')
            ->where('conversation_id', (int) $id)
            ->orderBy('created_at', 'DESC')
            ->get();
        $msgs = $pins->map(fn ($p) => $p->message)->filter(fn ($m) => $m && ! $m->deleted_at)->values();
        $data = $this->serializeMessages($msgs);

        return response()->json(['success' => true, 'data' => $data]);
    }

    /* -------------------- readers / forwarding -------------------- */

    public function getMessageReaders(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        $this->assertMember((int) $message->conversation_id, (int) $request->user()->id);
        $members = ConversationMember::with('user')
            ->where('conversation_id', $message->conversation_id)
            ->where('user_id', '!=', $message->sender_id)
            ->get();
        $msgTs = strtotime($message->created_at) * 1000;
        $read = [];
        $notRead = [];
        foreach ($members as $m) {
            if (! $m->user) {
                continue;
            }
            $entry = [
                'id' => $m->user->id,
                'firstName' => $m->user->first_name,
                'lastName' => $m->user->last_name,
                'username' => $m->user->username,
                'role' => $m->user->role,
                'avatarUrl' => $m->user->avatar_url,
            ];
            if ($m->last_read_at && $m->last_read_at->getTimestampMs() >= $msgTs) {
                $read[] = array_merge($entry, ['readAt' => $m->last_read_at->format('Y-m-d\TH:i:s.v\Z')]);
            } else {
                $notRead[] = $entry;
            }
        }

        return response()->json([
            'success' => true,
            'data' => ['read' => $read, 'notRead' => $notRead, 'readCount' => count($read), 'notReadCount' => count($notRead)],
        ]);
    }

    public function forwardMessages(Request $request)
    {
        $messageIds = array_values(array_unique(array_map('intval', array_filter((array) ($request->input('messageIds') ?? [])))));
        $targetIds = array_values(array_unique(array_map('intval', array_filter((array) ($request->input('conversationIds') ?? [])))));
        if (! count($messageIds) || ! count($targetIds)) {
            throw new AppError('پیام یا مقصد ارسال مجدد انتخاب نشده است.', 422);
        }

        $sources = ConversationMessage::whereIn('id', $messageIds)->whereNull('deleted_at')->get();
        if ($sources->count() !== count($messageIds)) {
            throw new AppError('برخی پیام‌ها یافت نشدند.', 404);
        }
        foreach ($sources as $s) {
            $this->assertMember((int) $s->conversation_id, (int) $request->user()->id);
        }

        $delivered = [];
        foreach ($targetIds as $targetId) {
            $conversation = Conversation::find($targetId);
            if (! $conversation) {
                continue;
            }
            $me = ConversationMember::where('conversation_id', $targetId)->where('user_id', $request->user()->id)->first();
            if (! $me) {
                continue;
            }
            try {
                $this->assertCanSend($conversation, $me, $request->user());
                $this->rateLimitSend((int) $request->user()->id);
                foreach ($sources as $s) {
                    $result = $this->deliverMessage(
                        $conversation,
                        (int) $request->user()->id,
                        $request->user(),
                        $s->content ?: '',
                        $s->attachments ?: [],
                        null,
                        $s->kind === 'poll' ? 'text' : $s->kind,
                        null,
                        $s->id,
                        (bool) $s->silent,
                        'fwd-'.$request->user()->id.'-'.$s->id.'-'.$targetId
                    );
                    $delivered[] = $result['message']->id;
                }
            } catch (\Throwable $e) {
                Log::warning('ارسال مجدد به گفتگوی '.$targetId.' ناموفق بود: '.$e->getMessage());
            }
        }
        if (! count($delivered)) {
            throw new AppError('امکان ارسال مجدد به هیچ‌یک از مقاصد نبود.', 403);
        }
        AuditLogger::log($request, 'conversationMessage.forward', 'ConversationMessage', $delivered[0], ['count' => count($delivered)]);

        return response()->json(['success' => true, 'message' => count($delivered).' پیام ارسال مجدد شد.', 'data' => ['delivered' => $delivered]]);
    }

    /* -------------------- search / shared -------------------- */

    public function searchInConversation(Request $request, $id)
    {
        $this->assertMember((int) $id, (int) $request->user()->id);
        $q = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'text');
        $senderId = $request->query('senderId');
        $from = $request->query('from');
        $to = $request->query('to');
        $limit = min((int) ($request->query('limit', 50) ?: 50), 100);

        $query = ConversationMessage::with('sender')
            ->where('conversation_id', (int) $id)
            ->whereNull('deleted_at')
            ->where(fn ($w) => $w->whereNull('deleted_for_user_id')->orWhere('deleted_for_user_id', '!=', $request->user()->id));

        if ($type === 'media') {
            $query->whereIn('kind', ['image', 'video', 'gif']);
        } elseif ($type === 'files') {
            $query->whereIn('kind', ['document', 'voice', 'audio']);
        } elseif ($type === 'links') {
            $query->where('kind', 'text');
        } else {
            $query->where('kind', $type);
        }
        if ($q) {
            $query->where('content', 'like', "%{$q}%");
        }
        if ($senderId) {
            $query->where('sender_id', (int) $senderId);
        }
        if ($from) {
            $query->where('created_at', '>=', $from);
        }
        if ($to) {
            $query->where('created_at', '<=', $to);
        }

        $rows = $query->orderBy('id', 'DESC')->limit($limit)->get();
        $data = $this->serializeMessages($rows->reverse()->values());

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function sharedMedia(Request $request, $id)
    {
        $this->assertMember((int) $id, (int) $request->user()->id);
        $conversationId = (int) $id;

        $images = ConversationMessage::where('conversation_id', $conversationId)
            ->whereNull('deleted_at')->whereIn('kind', ['image', 'gif'])
            ->orderBy('id', 'DESC')->limit(50)->get();
        $files = ConversationMessage::where('conversation_id', $conversationId)
            ->whereNull('deleted_at')->whereIn('kind', ['document', 'video', 'voice', 'audio'])
            ->orderBy('id', 'DESC')->limit(50)->get();
        $links = ConversationMessage::where('conversation_id', $conversationId)
            ->whereNull('deleted_at')->where('kind', 'text')->where('content', 'like', '%http%')
            ->orderBy('id', 'DESC')->limit(50)->get();

        return response()->json([
            'success' => true,
            'data' => [
                'media' => $images->map(fn ($m) => ['id' => $m->id, 'createdAt' => $m->created_at->format('Y-m-d\TH:i:s.v\Z'), 'attachments' => $m->attachments ?: []])->all(),
                'files' => $files->map(fn ($m) => ['id' => $m->id, 'createdAt' => $m->created_at->format('Y-m-d\TH:i:s.v\Z'), 'attachments' => $m->attachments ?: [], 'content' => $m->content])->all(),
                'links' => $links->map(fn ($m) => ['id' => $m->id, 'createdAt' => $m->created_at->format('Y-m-d\TH:i:s.v\Z'), 'content' => $m->content])->all(),
            ],
        ]);
    }

    /* -------------------- global search -------------------- */

    public function globalSearch(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $type = (string) $request->query('type', 'all'); // all | text | media | files | links | users
        $memberships = ConversationMember::where('user_id', $request->user()->id)->pluck('conversation_id');
        $ids = $memberships->all();
        if (! count($ids)) {
            return response()->json(['success' => true, 'data' => ['conversations' => [], 'messages' => [], 'users' => []]]);
        }

        $out = ['conversations' => [], 'messages' => [], 'users' => []];

        $conversations = collect();
        if ($q && $type !== 'users') {
            $conversations = Conversation::with('members')
                ->whereIn('id', $ids)
                ->where('name', 'like', "%{$q}%")
                ->limit(20)
                ->get();
        }

        $users = [];
        if (in_array($type, ['all', 'users'], true) && $q) {
            $users = $this->searchAllowedUsers($request->user(), $q, 20);
        }

        if ($q && $type !== 'users') {
            $msgQuery = ConversationMessage::with('sender')
                ->whereIn('conversation_id', $ids)
                ->whereNull('deleted_at')
                ->where(fn ($w) => $w->whereNull('deleted_for_user_id')->orWhere('deleted_for_user_id', '!=', $request->user()->id))
                ->where('content', 'like', "%{$q}%");
            if ($type === 'media') {
                $msgQuery->whereIn('kind', ['image', 'video', 'gif']);
            } elseif ($type === 'files') {
                $msgQuery->whereIn('kind', ['document', 'voice', 'audio']);
            } elseif ($type === 'links') {
                $msgQuery->where('content', 'like', '%http%');
            } elseif ($type === 'text') {
                $msgQuery->where('kind', 'text');
            }
            $messages = $msgQuery->orderBy('id', 'DESC')->limit(30)->get();
            $out['messages'] = $this->serializeMessages($messages->reverse()->values());
        }

        $out['conversations'] = $this->serializeConversationList($conversations, (int) $request->user()->id);
        $out['users'] = array_map(fn ($u) => $this->userSummary($u), $users);

        return response()->json(['success' => true, 'data' => $out]);
    }

    /* -------------------- typing (REST fallback) -------------------- */

    public function typing(Request $request, $id)
    {
        $this->assertMember((int) $id, (int) $request->user()->id);

        return response()->json(['success' => true]);
    }

    /* -------------------- saved messages -------------------- */

    public function getSavedConversation(Request $request)
    {
        $conversation = Conversation::firstOrCreate(
            ['type' => 'saved', 'created_by' => $request->user()->id],
            ['name' => 'پیام‌های ذخیره‌شده', 'created_by' => $request->user()->id]
        );
        ConversationMember::firstOrCreate(
            ['conversation_id' => $conversation->id, 'user_id' => $request->user()->id],
            ['role' => 'owner', 'last_read_at' => now(), 'joined_at' => now()]
        );
        $full = Conversation::with('members')->find($conversation->id);
        $data = $this->serializeConversation($full, (int) $request->user()->id);

        return response()->json(['success' => true, 'data' => $data]);
    }

    /* -------------------- drafts -------------------- */

    public function getDrafts(Request $request)
    {
        $drafts = Draft::where('user_id', $request->user()->id)->get();

        return response()->json(['success' => true, 'data' => $drafts]);
    }

    public function saveDraft(Request $request, $id)
    {
        $conversationId = (int) $id;
        $this->assertMember($conversationId, (int) $request->user()->id);
        $content = (string) ($request->input('content') ?? '');
        if (! trim($content)) {
            Draft::where('conversation_id', $conversationId)->where('user_id', $request->user()->id)->delete();

            return response()->json(['success' => true, 'message' => 'پیش‌نویس حذف شد.']);
        }
        $draft = Draft::firstOrCreate(
            ['conversation_id' => $conversationId, 'user_id' => $request->user()->id],
            ['content' => $content]
        );
        if ($draft->content !== $content) {
            $draft->update(['content' => $content]);
        }

        return response()->json(['success' => true, 'message' => 'پیش‌نویس ذخیره شد.', 'data' => $draft]);
    }

    public function deleteDraft(Request $request, $id)
    {
        Draft::where('conversation_id', (int) $id)->where('user_id', $request->user()->id)->delete();

        return response()->json(['success' => true, 'message' => 'پیش‌نویس حذف شد.']);
    }

    /* -------------------- scheduled messages -------------------- */

    public function listScheduled(Request $request)
    {
        $rows = ScheduledMessage::where('sender_id', $request->user()->id)
            ->whereNull('sent_at')->whereNull('cancelled_at')
            ->orderBy('scheduled_for', 'ASC')
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createScheduled(Request $request, $id)
    {
        $conversation = Conversation::find($id);
        if (! $conversation) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        $this->assertCanSend($conversation, $me, $request->user());

        $content = trim((string) ($request->input('content') ?? ''));
        $scheduledFor = $request->input('scheduledFor') ? strtotime((string) $request->input('scheduledFor')) : false;
        if (! $content) {
            throw new AppError('متن پیام الزامی است.', 422);
        }
        if (! $scheduledFor || $scheduledFor <= time()) {
            throw new AppError('زمان ارسال باید در آینده باشد.', 422);
        }

        $scheduled = ScheduledMessage::create([
            'conversation_id' => $conversation->id,
            'sender_id' => $request->user()->id,
            'content' => $content,
            'reply_to_id' => $request->input('replyToId') ? (int) $request->input('replyToId') : null,
            'silent' => $request->input('silent') === true || $request->input('silent') === 'true',
            'send_when_online' => $request->input('sendWhenOnline') === true || $request->input('sendWhenOnline') === 'true',
            'scheduled_for' => date('Y-m-d H:i:s', $scheduledFor),
        ]);
        AuditLogger::log($request, 'scheduledMessage.create', 'ScheduledMessage', $scheduled->id);

        return response()->json(['success' => true, 'message' => 'پیام زمان‌بندی شد.', 'data' => $scheduled], 201);
    }

    public function rescheduleScheduled(Request $request, $id)
    {
        $scheduled = ScheduledMessage::where('id', $id)
            ->where('sender_id', $request->user()->id)->whereNull('sent_at')->whereNull('cancelled_at')
            ->first();
        if (! $scheduled) {
            throw new AppError('پیام زمان‌بندی‌شده یافت نشد.', 404);
        }
        if ($request->has('scheduledFor') && $request->input('scheduledFor')) {
            $d = strtotime((string) $request->input('scheduledFor'));
            if (! $d || $d <= time()) {
                throw new AppError('زمان ارسال باید در آینده باشد.', 422);
            }
            $scheduled->scheduled_for = date('Y-m-d H:i:s', $d);
        }
        if ($request->has('content')) {
            $scheduled->content = trim((string) $request->input('content'));
        }
        $scheduled->save();

        return response()->json(['success' => true, 'message' => 'پیام زمان‌بندی‌شده به‌روزرسانی شد.', 'data' => $scheduled]);
    }

    public function cancelScheduled(Request $request, $id)
    {
        $scheduled = ScheduledMessage::where('id', $id)
            ->where('sender_id', $request->user()->id)->whereNull('sent_at')->whereNull('cancelled_at')
            ->first();
        if (! $scheduled) {
            throw new AppError('پیام زمان‌بندی‌شده یافت نشد.', 404);
        }
        $scheduled->update(['cancelled_at' => now()]);

        return response()->json(['success' => true, 'message' => 'پیام زمان‌بندی‌شده لغو شد.']);
    }

    /* -------------------- users: search / profile / block -------------------- */

    public function searchUsers(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $rows = $this->searchAllowedUsers($request->user(), $q);

        return response()->json(['success' => true, 'data' => array_map(fn ($u) => $this->userSummary($u), $rows)]);
    }

    public function getUserProfile(Request $request, $id)
    {
        $targetId = (int) $id;
        if ((string) $targetId === (string) $request->user()->id) {
            $me = $request->user();
            $data = array_merge($this->userSummary($me), [
                'isSelf' => true,
                'blocked' => false,
                'privacy' => $this->getPrivacy($targetId)->toArray(),
            ]);

            return response()->json(['success' => true, 'data' => $data]);
        }

        // Only users within the ERP-communication scope may be viewed.
        $allowed = $this->allowedPeerIds($request->user());
        if ($allowed !== null && ! in_array($targetId, $allowed, true)) {
            throw new AppError('کاربر یافت نشد.', 404);
        }
        $target = User::find($targetId);
        if (! $target || ! $target->is_active) {
            throw new AppError('کاربر یافت نشد.', 404);
        }

        $mine = ConversationMember::where('user_id', $request->user()->id)->pluck('conversation_id');
        $theirs = ConversationMember::where('user_id', $targetId)->pluck('conversation_id');
        $common = $mine->intersect($theirs);
        $shared = ['media' => 0, 'files' => 0, 'hasConversation' => false, 'conversationId' => null];
        if ($common->count()) {
            $conv = Conversation::whereIn('id', $common)->where('type', 'direct')->first(['id']);
            if ($conv) {
                $shared['hasConversation'] = true;
                $shared['conversationId'] = $conv->id;
                $shared['media'] = ConversationMessage::where('conversation_id', $conv->id)->whereNull('deleted_at')->whereIn('kind', ['image', 'gif', 'video'])->count();
                $shared['files'] = ConversationMessage::where('conversation_id', $conv->id)->whereNull('deleted_at')->whereIn('kind', ['document', 'voice'])->count();
            }
        }

        $privacy = $this->getPrivacy($targetId);
        $blockedByMe = BlockedUser::where('blocker_id', $request->user()->id)->where('blocked_id', $targetId)->exists();
        $blockedMe = BlockedUser::where('blocker_id', $targetId)->where('blocked_id', $request->user()->id)->exists();

        return response()->json([
            'success' => true,
            'data' => [
                'id' => $target->id,
                'firstName' => $target->first_name,
                'lastName' => $target->last_name,
                'username' => $privacy->see_profile ? $target->username : null,
                'role' => $target->role,
                'avatarUrl' => $target->avatar_url,
                'phone' => $privacy->see_profile ? $target->phone : null,
                'isSelf' => false,
                'blockedByMe' => $blockedByMe,
                'blockedMe' => $blockedMe,
                'shared' => $shared,
                'presence' => null,
            ],
        ]);
    }

    public function blockUser(Request $request, $id)
    {
        $targetId = (int) $id;
        if ($targetId === (int) $request->user()->id) {
            throw new AppError('نمی‌توانید خودتان را مسدود کنید.', 422);
        }
        $target = User::find($targetId);
        if (! $target) {
            throw new AppError('کاربر یافت نشد.', 404);
        }
        $blocked = BlockedUser::firstOrCreate(
            ['blocker_id' => $request->user()->id, 'blocked_id' => $targetId],
            ['reason' => $request->input('reason') ? mb_substr((string) $request->input('reason'), 0, 300) : null]
        );
        $created = $blocked->wasRecentlyCreated;
        AuditLogger::log($request, 'user.block', 'User', $targetId);

        return response()->json(['success' => true, 'message' => $created ? 'کاربر مسدود شد.' : 'از قبل مسدود بود.']);
    }

    public function unblockUser(Request $request, $id)
    {
        BlockedUser::where('blocker_id', $request->user()->id)->where('blocked_id', (int) $id)->delete();

        return response()->json(['success' => true, 'message' => 'کاربر از مسدودی خارج شد.']);
    }

    public function listBlocked(Request $request)
    {
        $rows = BlockedUser::with('blocked')
            ->where('blocker_id', $request->user()->id)
            ->get()
            ->map(fn ($r) => array_merge($r->toArray(), ['blocked' => $r->blocked ? $this->userSummary($r->blocked) : null]))
            ->all();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /* -------------------- privacy -------------------- */

    public function getPrivacySettings(Request $request)
    {
        $privacy = $this->getPrivacy((int) $request->user()->id);

        return response()->json(['success' => true, 'data' => $privacy]);
    }

    public function updatePrivacySettings(Request $request)
    {
        $privacy = $this->getPrivacy((int) $request->user()->id);
        $patch = [];
        if (in_array($request->input('messageFrom'), ['everyone', 'contacts', 'nobody'], true)) {
            $patch['message_from'] = $request->input('messageFrom');
        }
        if (in_array($request->input('addToGroups'), ['everyone', 'contacts', 'nobody'], true)) {
            $patch['add_to_groups'] = $request->input('addToGroups');
        }
        foreach (['seeOnline', 'seeLastSeen', 'seeProfile'] as $k) {
            if (is_bool($request->input($k)) || $request->input($k) === 'true' || $request->input($k) === 'false') {
                $patch[str_replace('see', 'see_', lcfirst($k))] = filter_var($request->input($k), FILTER_VALIDATE_BOOLEAN);
            }
        }
        $privacy->update($patch);

        return response()->json(['success' => true, 'message' => 'تنظیمات حریم خصوصی ذخیره شد.', 'data' => $privacy]);
    }

    /* -------------------- polls -------------------- */

    public function createPoll(Request $request, $id)
    {
        $conversation = Conversation::find($id);
        if (! $conversation) {
            throw new AppError('گفتگو یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $id, (int) $request->user()->id);
        $this->assertCanSend($conversation, $me, $request->user());

        $question = trim((string) ($request->input('question') ?? ''));
        $options = array_values(array_filter(array_map(fn ($o) => trim((string) $o), (array) ($request->input('options') ?? []))));
        $options = array_slice($options, 0, 10);
        if (! $question) {
            throw new AppError('سؤال نظرخواهی الزامی است.', 422);
        }
        if (count($options) < 2) {
            throw new AppError('حداقل دو گزینه لازم است.', 422);
        }

        $poll = Poll::create([
            'conversation_id' => $conversation->id,
            'created_by' => $request->user()->id,
            'question' => mb_substr($question, 0, 500),
            'is_anonymous' => $request->input('isAnonymous') === true,
            'multiple_choice' => $request->input('multipleChoice') === true,
            'closes_at' => $request->input('closesAt') ? date('Y-m-d H:i:s', strtotime((string) $request->input('closesAt'))) : null,
        ]);
        $rows = [];
        foreach ($options as $text) {
            $rows[] = ['poll_id' => $poll->id, 'text' => mb_substr($text, 0, 300)];
        }
        PollOption::insert($rows);

        $delivered = $this->deliverMessage($conversation, (int) $request->user()->id, $request->user(), '', [], null, 'poll', $poll->id);
        $data = $this->serializeMessage($delivered['message']);

        return response()->json(['success' => true, 'message' => 'نظرخواهی ایجاد شد.', 'data' => $data], 201);
    }

    public function votePoll(Request $request, $id)
    {
        $poll = Poll::with('options.votes')->find($id);
        if (! $poll) {
            throw new AppError('نظرخواهی یافت نشد.', 404);
        }
        $this->assertMember((int) $poll->conversation_id, (int) $request->user()->id);
        if ($poll->is_closed) {
            throw new AppError('نظرخواهی بسته شده است.', 409);
        }
        if ($poll->closes_at && $poll->closes_at->getTimestamp() <= time()) {
            throw new AppError('مهلت نظرخواهی تمام شده است.', 409);
        }

        $optionIdsInput = $request->input('optionIds');
        $optionIds = is_array($optionIdsInput)
            ? array_map('intval', array_filter($optionIdsInput))
            : [$request->input('optionId') ? (int) $request->input('optionId') : 0];
        $validIds = $poll->options->pluck('id')->map(fn ($x) => (int) $x)->all();
        if (! count(array_filter($optionIds)) || count(array_diff($optionIds, $validIds))) {
            throw new AppError('گزینه‌ی نامعتبر.', 422);
        }
        if (! $poll->multiple_choice && count(array_unique($optionIds)) > 1) {
            throw new AppError('فقط یک گزینه قابل انتخاب است.', 422);
        }

        if (! $poll->multiple_choice) {
            PollVote::where('poll_id', $poll->id)->where('user_id', $request->user()->id)->delete();
        }
        $existingIds = PollVote::where('poll_id', $poll->id)->where('user_id', $request->user()->id)->pluck('option_id')->map(fn ($x) => (int) $x)->all();
        $fresh = array_values(array_diff($optionIds, $existingIds));
        if (count($fresh)) {
            $rows = [];
            foreach ($fresh as $optionId) {
                $rows[] = ['poll_id' => $poll->id, 'option_id' => $optionId, 'user_id' => $request->user()->id];
            }
            PollVote::insert($rows);
        }

        return response()->json(['success' => true, 'message' => 'رأی شما ثبت شد.']);
    }

    public function closePoll(Request $request, $id)
    {
        $poll = Poll::find($id);
        if (! $poll) {
            throw new AppError('نظرخواهی یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $poll->conversation_id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role) && (string) $poll->created_by !== (string) $request->user()->id) {
            throw new AppError('فقط سازنده یا مدیر می‌تواند نظرخواهی را ببندد.', 403);
        }
        $poll->update(['is_closed' => true]);

        return response()->json(['success' => true, 'message' => 'نظرخواهی بسته شد.']);
    }

    /* -------------------- reports / moderation -------------------- */

    public function reportMessage(Request $request, $id)
    {
        $message = ConversationMessage::find($id);
        if (! $message) {
            throw new AppError('پیام یافت نشد.', 404);
        }
        $this->assertMember((int) $message->conversation_id, (int) $request->user()->id);
        $reason = trim(mb_substr((string) ($request->input('reason') ?? ''), 0, 500));
        if (! $reason) {
            throw new AppError('دلیل گزارش الزامی است.', 422);
        }
        $report = MessageReport::firstOrCreate(
            ['message_id' => $message->id, 'reporter_id' => $request->user()->id],
            ['reason' => $reason]
        );
        $created = $report->wasRecentlyCreated;

        return response()->json([
            'success' => true,
            'message' => $created ? 'گزارش ثبت شد. مدیریت بررسی می‌کند.' : 'شما قبلاً این پیام را گزارش کرده‌اید.',
        ]);
    }

    public function listReports(Request $request)
    {
        if ($request->user()->role !== Constants::ROLES['admin']) {
            throw new AppError('دسترسی غیرمجاز.', 403);
        }
        $rows = MessageReport::with('message.sender', 'reporter:id,first_name,last_name')
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->orderBy('created_at', 'DESC')
            ->limit(50)
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function resolveReport(Request $request, $id)
    {
        if ($request->user()->role !== Constants::ROLES['admin']) {
            throw new AppError('دسترسی غیرمجاز.', 403);
        }
        $report = MessageReport::find($id);
        if (! $report) {
            throw new AppError('گزارش یافت نشد.', 404);
        }
        $status = in_array($request->input('status'), ['resolved', 'dismissed'], true) ? $request->input('status') : 'resolved';
        $report->update(['status' => $status, 'handled_by' => $request->user()->id, 'handled_at' => now()]);

        return response()->json(['success' => true, 'message' => 'گزارش بررسی شد.']);
    }

    /* -------------------- presence -------------------- */

    public function getPresence(Request $request)
    {
        // Realtime presence (Socket.io) is not part of this port yet — the
        // frontend degrades gracefully and shows nothing for online status.
        return response()->json(['success' => true, 'data' => (object) []]);
    }

    /* -------------------- ERP school groups -------------------- */

    /** ERP-derived school-group templates the user may create/join. */
    protected function schoolGroupTemplatesFor(User $user): array
    {
        $templates = [];
        $role = $user->role;

        if ($role === Constants::ROLES['admin']) {
            foreach (SchoolClass::orderBy('class_name', 'ASC')->get(['id', 'class_name']) as $c) {
                $templates[] = ['sourceType' => 'class', 'sourceId' => $c->id, 'name' => 'گروه کلاس '.$c->class_name, 'kind' => 'class'];
            }
            foreach (Subject::orderBy('subject_name', 'ASC')->get(['id', 'subject_name']) as $s) {
                $templates[] = ['sourceType' => 'subject', 'sourceId' => $s->id, 'name' => 'گروه درس '.$s->subject_name, 'kind' => 'subject'];
            }
            $templates[] = ['sourceType' => 'teachers', 'sourceId' => null, 'name' => 'گروه معلمان', 'kind' => 'teachers'];
        } elseif ($role === Constants::ROLES['teacher']) {
            $teacher = Teacher::where('user_id', $user->id)->first();
            if ($teacher) {
                $classIds = array_values(array_unique(array_merge(
                    SchoolClass::where('class_teacher_id', $teacher->id)->pluck('id')->all(),
                    ClassSubject::where('teacher_id', $teacher->id)->pluck('class_id')->all(),
                    ClassTeacher::where('teacher_id', $teacher->id)->pluck('class_id')->all()
                )));
                foreach (SchoolClass::whereIn('id', $classIds)->get(['id', 'class_name']) as $c) {
                    $templates[] = ['sourceType' => 'class', 'sourceId' => $c->id, 'name' => 'گروه کلاس '.$c->class_name, 'kind' => 'class'];
                }
            }
            $templates[] = ['sourceType' => 'teachers', 'sourceId' => null, 'name' => 'گروه معلمان', 'kind' => 'teachers'];
        } elseif ($role === Constants::ROLES['student']) {
            $self = Student::where('user_id', $user->id)->first();
            if ($self) {
                $c = SchoolClass::find($self->class_id, ['id', 'class_name']);
                if ($c) {
                    $templates[] = ['sourceType' => 'class', 'sourceId' => $c->id, 'name' => 'گروه کلاس '.$c->class_name, 'kind' => 'class'];
                }
                $subjectIds = ClassSubject::where('class_id', $self->class_id)->pluck('subject_id')->all();
                foreach (Subject::whereIn('id', $subjectIds)->get(['id', 'subject_name']) as $s) {
                    $templates[] = ['sourceType' => 'subject', 'sourceId' => $s->id, 'name' => 'گروه درس '.$s->subject_name, 'kind' => 'subject'];
                }
            }
        } elseif ($role === Constants::ROLES['parent']) {
            $classIds = Student::where('parent_id', $user->id)->pluck('class_id')->all();
            foreach (SchoolClass::whereIn('id', array_unique($classIds))->get(['id', 'class_name']) as $c) {
                $templates[] = ['sourceType' => 'class', 'sourceId' => $c->id, 'name' => 'گروه کلاس '.$c->class_name, 'kind' => 'class'];
            }
            $templates[] = ['sourceType' => 'parents', 'sourceId' => null, 'name' => 'گروه والدین', 'kind' => 'parents'];
        }

        return $templates;
    }

    /** Template list of ERP-derived groups the requester may create/join. */
    public function schoolGroupTemplates(Request $request)
    {
        $templates = $this->schoolGroupTemplatesFor($request->user());

        // mark which already exist
        $existing = Conversation::whereNotNull('source_type')
            ->where(fn ($q) => $q->where(fn ($w) => $this->templateOr($w, $templates)))
            ->get(['id', 'source_type', 'source_id']);
        $existingMap = [];
        foreach ($existing as $e) {
            $existingMap[$e->source_type.':'.($e->source_id ?? '')] = $e->id;
        }
        foreach ($templates as &$t) {
            $t['conversationId'] = $existingMap[$t['sourceType'].':'.($t['sourceId'] ?? '')] ?? null;
        }

        return response()->json(['success' => true, 'data' => $templates]);
    }

    protected function templateOr($query, array $templates)
    {
        $first = true;
        foreach ($templates as $t) {
            $key = $first ? 'where' : 'orWhere';
            $query->{$key}(fn ($w) => $w->where('source_type', $t['sourceType'])
                ->where('source_id', $t['sourceId'] ?? null));
            $first = false;
        }

        return $query;
    }

    /** Derive member userIds for an ERP group template. */
    protected function deriveSchoolGroupMembers(string $sourceType, ?int $sourceId): array
    {
        $ids = [];
        foreach (User::where('role', Constants::ROLES['admin'])->pluck('id')->all() as $a) {
            $ids[(int) $a] = true;
        }

        if ($sourceType === 'teachers') {
            foreach (Teacher::pluck('user_id')->all() as $t) {
                $ids[(int) $t] = true;
            }
        } elseif ($sourceType === 'parents') {
            foreach (Student::whereNotNull('parent_id')->pluck('parent_id')->all() as $p) {
                $ids[(int) $p] = true;
            }
        } elseif ($sourceType === 'class') {
            $students = Student::where('class_id', $sourceId)->get(['user_id', 'parent_id']);
            foreach ($students as $s) {
                $ids[(int) $s->user_id] = true;
                if ($s->parent_id) {
                    $ids[(int) $s->parent_id] = true;
                }
            }
            $teacherIds = array_merge(
                ClassTeacher::where('class_id', $sourceId)->pluck('teacher_id')->all(),
                ClassSubject::where('class_id', $sourceId)->pluck('teacher_id')->all()
            );
            foreach (Teacher::whereIn('id', array_unique($teacherIds))->pluck('user_id')->all() as $t) {
                $ids[(int) $t] = true;
            }
        } elseif ($sourceType === 'subject') {
            $links = ClassSubject::where('subject_id', $sourceId)->get(['class_id', 'teacher_id']);
            $classIds = $links->pluck('class_id')->unique()->all();
            foreach (Student::whereIn('class_id', $classIds)->pluck('user_id')->all() as $s) {
                $ids[(int) $s] = true;
            }
            foreach (Teacher::whereIn('id', $links->pluck('teacher_id')->unique()->all())->pluck('user_id')->all() as $t) {
                $ids[(int) $t] = true;
            }
        }

        return array_keys($ids);
    }

    public function createSchoolGroup(Request $request)
    {
        $sourceType = $request->input('sourceType');
        $sourceId = $request->input('sourceId');
        if (! in_array($sourceType, ['class', 'subject', 'teachers', 'parents'], true)) {
            throw new AppError('نوع گروه مدرسه نامعتبر است.', 422);
        }

        // PERMISSION: only the school groups this role is allowed to create.
        $allowed = $this->schoolGroupTemplatesFor($request->user());
        $requestedKey = $sourceType.':'.(in_array($sourceType, ['teachers', 'parents'], true) ? '' : ($sourceId ?? ''));
        $allowedKeys = array_map(fn ($t) => $t['sourceType'].':'.($t['sourceId'] ?? ''), $allowed);
        if (! in_array($requestedKey, $allowedKeys, true)) {
            throw new AppError('شما مجاز به ایجاد این گروه مدرسه نیستید.', 403);
        }

        $normalizedSourceId = in_array($sourceType, ['teachers', 'parents'], true) ? null : (int) $sourceId;
        $existing = Conversation::where('source_type', $sourceType)->where('source_id', $normalizedSourceId)->first();
        if ($existing) {
            $full = Conversation::with('members')->find($existing->id);
            $data = $this->serializeConversation($full, (int) $request->user()->id);

            return response()->json(['success' => true, 'message' => 'گروه از قبل وجود داشت.', 'data' => $data]);
        }

        $name = trim((string) ($request->input('name') ?? '')) ?: 'گروه مدرسه';
        $memberIds = $this->deriveSchoolGroupMembers($sourceType, $normalizedSourceId);
        if (! in_array((int) $request->user()->id, array_map('intval', $memberIds), true)) {
            $memberIds[] = $request->user()->id;
        }

        $conversation = Conversation::create([
            'type' => 'group',
            'name' => mb_substr($name, 0, 150),
            'description' => 'گروه خودکار مبتنی بر ساختار مدرسه',
            'source_type' => $sourceType,
            'source_id' => $normalizedSourceId,
            'created_by' => $request->user()->id,
            'settings' => ['erpGroup' => true],
        ]);
        $rows = [];
        foreach ($memberIds as $i => $userId) {
            $rows[] = [
                'conversation_id' => $conversation->id,
                'user_id' => (int) $userId,
                'role' => $i === 0 ? 'owner' : 'member',
                'last_read_at' => (int) $userId === (int) $request->user()->id ? now() : null,
                'joined_at' => now(),
            ];
        }
        ConversationMember::insert($rows);
        AuditLogger::log($request, 'conversation.createSchoolGroup', 'Conversation', $conversation->id, ['sourceType' => $sourceType, 'sourceId' => $normalizedSourceId]);
        $full = Conversation::with('members')->find($conversation->id);
        $data = $this->serializeConversation($full, (int) $request->user()->id);

        return response()->json(['success' => true, 'message' => 'گروه مدرسه ایجاد شد.', 'data' => $data], 201);
    }

    public function syncSchoolGroup(Request $request, $id)
    {
        $conversation = Conversation::find($id);
        if (! $conversation || ! $conversation->source_type) {
            throw new AppError('گروه مدرسه یافت نشد.', 404);
        }
        $me = $this->assertMember((int) $conversation->id, (int) $request->user()->id);
        if (! $this->isAdminMember($me, $request->user()->role)) {
            throw new AppError('فقط مدیران می‌توانند گروه را همگام کنند.', 403);
        }

        $desired = array_map('intval', $this->deriveSchoolGroupMembers($conversation->source_type, $conversation->source_id));
        $current = ConversationMember::where('conversation_id', $conversation->id)->get(['user_id', 'role']);
        $currentMap = $current->mapWithKeys(fn ($m) => [(int) $m->user_id => $m->role])->all();
        $desiredSet = array_fill_keys($desired, true);

        $toAdd = array_values(array_filter($desired, fn ($id) => ! isset($currentMap[$id])));
        $toRemove = $current->filter(fn ($m) => ! isset($desiredSet[(int) $m->user_id]) && $m->role !== 'owner');

        if (count($toAdd)) {
            $rows = [];
            foreach ($toAdd as $u) {
                $rows[] = ['conversation_id' => $conversation->id, 'user_id' => $u, 'role' => 'member', 'joined_at' => now()];
            }
            ConversationMember::insert($rows);
        }
        foreach ($toRemove as $m) {
            $m->delete();
        }
        AuditLogger::log($request, 'conversation.syncSchoolGroup', 'Conversation', $conversation->id, ['added' => count($toAdd), 'removed' => $toRemove->count()]);

        return response()->json(['success' => true, 'message' => 'گروه همگام شد (+'.count($toAdd).'، -'.$toRemove->count().').']);
    }
}
