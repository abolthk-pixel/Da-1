<?php

namespace App\Http\Controllers\Api;

use App\Models\Announcement;
use App\Models\Message;
use App\Models\Notification;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use Illuminate\Http\Request;

class CommunicationController extends ApiController
{
    /**
     * Resolves which user ids an announcement's audience refers to, then
     * writes a Notification row for each of them.
     */
    protected function notifyAnnouncementRecipients(Announcement $announcement): void
    {
        try {
            $userIds = [];
            if ($announcement->target_audience === 'individual' && $announcement->target_user_id) {
                $userIds = [$announcement->target_user_id];
            } elseif ($announcement->target_audience === 'class' && $announcement->target_class_id) {
                $userIds = Student::where('class_id', $announcement->target_class_id)->pluck('user_id')->all();
            } elseif ($announcement->target_audience === 'grade' && $announcement->target_grade) {
                $userIds = Student::whereHas('klass', fn ($q) => $q->where('grade', (string) $announcement->target_grade))->pluck('user_id')->all();
            } else {
                $userIds = User::where('is_active', true)
                    ->where('id', '!=', $announcement->created_by)
                    ->pluck('id')
                    ->all();
            }

            $userIds = array_values(array_unique(array_filter($userIds, fn ($id) => $id && (int) $id !== (int) $announcement->created_by)));
            if (! $userIds) {
                return;
            }

            $notifications = [];
            foreach ($userIds as $userId) {
                $notifications[] = [
                    'user_id' => $userId,
                    'type' => 'announcement',
                    'title' => $announcement->title,
                    'message' => mb_substr($announcement->content, 0, 150),
                    'related_entity_id' => $announcement->id,
                ];
            }
            Notification::insert($notifications);
            // Real-time push (Socket.io) is not part of this port yet — the
            // frontend's 20s polling fallback picks these up automatically.
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('ساخت اعلان برای اطلاعیه ناموفق بود: '.$e->getMessage());
        }
    }

    /* ---------------- Announcements ---------------- */

    public function listAnnouncements(Request $request)
    {
        $list = Announcement::where('is_published', true)
            ->orderBy('publish_date', 'DESC')
            ->limit(50)
            ->get();

        return response()->json(['success' => true, 'data' => $list]);
    }

    public function createAnnouncement(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|min:3|max:150',
            'content' => 'required|string|min:3|max:3000',
            'targetAudience' => 'sometimes|in:all,grade,class,individual',
            'targetGrade' => 'nullable|integer',
            'targetClassId' => 'nullable|integer',
            'targetUserId' => 'nullable|integer',
        ], $request);

        $announcement = Announcement::create([
            'title' => $data['title'],
            'content' => $data['content'],
            'created_by' => $request->user()->id,
            'target_audience' => $data['targetAudience'] ?? 'all',
            'target_grade' => $data['targetGrade'] ?? null,
            'target_class_id' => $data['targetClassId'] ?? null,
            'target_user_id' => $data['targetUserId'] ?? null,
        ]);

        $this->notifyAnnouncementRecipients($announcement);
        AuditLogger::log($request, 'announcement.create', 'Announcement', $announcement->id);

        return response()->json([
            'success' => true,
            'message' => 'اطلاعیه با موفقیت منتشر شد.',
            'data' => $announcement,
        ], 201);
    }

    public function updateAnnouncement(Request $request, $id)
    {
        $a = Announcement::find($id);
        if (! $a) {
            throw new AppError('اطلاعیه یافت نشد.', 404);
        }

        $data = $this->body([
            'title' => 'sometimes|string|min:3|max:150',
            'content' => 'sometimes|string|min:3|max:3000',
            'targetAudience' => 'sometimes|in:all,grade,class,individual',
            'targetGrade' => 'nullable|integer',
            'targetClassId' => 'nullable|integer',
            'targetUserId' => 'nullable|integer',
            'isPublished' => 'sometimes|boolean',
        ], $request);

        $a->update([
            'title' => $data['title'] ?? $a->title,
            'content' => $data['content'] ?? $a->content,
            'target_audience' => $data['targetAudience'] ?? $a->target_audience,
            'target_grade' => array_key_exists('targetGrade', $data) ? $data['targetGrade'] : $a->target_grade,
            'target_class_id' => array_key_exists('targetClassId', $data) ? $data['targetClassId'] : $a->target_class_id,
            'target_user_id' => array_key_exists('targetUserId', $data) ? $data['targetUserId'] : $a->target_user_id,
            'is_published' => array_key_exists('isPublished', $data) ? (bool) $data['isPublished'] : $a->is_published,
        ]);

        AuditLogger::log($request, 'announcement.update', 'Announcement', $a->id);

        return response()->json([
            'success' => true,
            'message' => 'اطلاعیه به‌روزرسانی شد.',
            'data' => $a,
        ]);
    }

    public function deleteAnnouncement(Request $request, $id)
    {
        $a = Announcement::find($id);
        if (! $a) {
            throw new AppError('اطلاعیه یافت نشد.', 404);
        }
        $a->delete();
        AuditLogger::log($request, 'announcement.delete', 'Announcement', $id);

        return response()->json(['success' => true, 'message' => 'اطلاعیه حذف شد.']);
    }

    /* ---------------- Messages ---------------- */

    public function listMessages(Request $request)
    {
        $folder = $request->query('folder', 'inbox');
        $q = Message::query();
        if ($folder === 'sent') {
            $q->where('sender_id', $request->user()->id);
        } else {
            $q->where('recipient_id', $request->user()->id);
        }

        $messages = $q->with('sender:id,first_name,last_name')
            ->with('recipient:id,first_name,last_name')
            ->orderBy('created_at', 'DESC')
            ->get();

        return response()->json(['success' => true, 'data' => $messages]);
    }

    public function createMessage(Request $request)
    {
        $data = $this->body([
            'recipientId' => 'required|integer',
            'subject' => 'nullable|string|max:150',
            'content' => 'required|string|min:1|max:3000',
        ], $request);

        $message = Message::create([
            'recipient_id' => $data['recipientId'],
            'subject' => $data['subject'] ?? null,
            'content' => $data['content'],
            'sender_id' => $request->user()->id,
        ]);

        try {
            Notification::create([
                'user_id' => $message->recipient_id,
                'type' => 'message',
                'title' => 'پیام جدید از '.$request->user()->first_name.' '.$request->user()->last_name,
                'message' => $message->subject ?: mb_substr($message->content, 0, 150),
                'related_entity_id' => $message->id,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('ساخت اعلان برای پیام ناموفق بود: '.$e->getMessage());
        }

        AuditLogger::log($request, 'message.send', 'Message', $message->id);

        return response()->json([
            'success' => true,
            'message' => 'پیام ارسال شد.',
            'data' => $message,
        ], 201);
    }

    /**
     * People-picker for composing a message — role-scoped for privacy.
     */
    public function searchRecipients(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        $allowedRoles = in_array($request->user()->role, [Constants::ROLES['admin'], Constants::ROLES['teacher']], true)
            ? [Constants::ROLES['admin'], Constants::ROLES['teacher'], Constants::ROLES['student']]
            : [Constants::ROLES['admin'], Constants::ROLES['teacher']];

        $query = User::whereIn('role', $allowedRoles)
            ->where('id', '!=', $request->user()->id)
            ->where('is_active', true);
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('first_name', 'like', "%{$q}%")->orWhere('last_name', 'like', "%{$q}%");
            });
        }
        $users = $query->select('id', 'first_name', 'last_name', 'role')
            ->orderBy('first_name', 'ASC')
            ->limit(50)
            ->get();

        return response()->json(['success' => true, 'data' => $users]);
    }

    /* ---------------- Notifications ---------------- */

    public function listNotifications(Request $request)
    {
        $notifications = Notification::where('user_id', $request->user()->id)
            ->orderBy('created_at', 'DESC')
            ->limit(50)
            ->get();

        return response()->json(['success' => true, 'data' => $notifications]);
    }

    public function markNotificationRead(Request $request, $id)
    {
        $n = Notification::where('id', $id)->where('user_id', $request->user()->id)->first();
        if (! $n) {
            throw new AppError('اعلان یافت نشد.', 404);
        }
        $n->update(['is_read' => true]);

        return response()->json(['success' => true, 'data' => $n]);
    }
}
