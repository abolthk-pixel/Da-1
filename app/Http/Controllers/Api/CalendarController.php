<?php

namespace App\Http\Controllers\Api;

use App\Models\EventAttendee;
use App\Models\Room;
use App\Models\SchoolEvent;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use Illuminate\Http\Request;

class CalendarController extends ApiController
{
    /* ================= Rooms ================= */

    public function listRooms(Request $request)
    {
        $rows = Room::orderBy('name')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createRoom(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:100',
            'location' => 'nullable|string|max:150',
            'capacity' => 'nullable|integer|min:1',
            'room_type' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
        ]);
        $room = Room::create($this->snake($data));
        AuditLogger::log($request, 'room.create', 'Room', $room->id);

        return response()->json(['success' => true, 'message' => 'اتاق ثبت شد.', 'data' => $room], 201);
    }

    public function updateRoom(Request $request, $id)
    {
        $room = Room::find($id);
        if (! $room) {
            throw new AppError('اتاق یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:100',
            'location' => 'nullable|string|max:150',
            'capacity' => 'nullable|integer|min:1',
            'room_type' => 'nullable|string|max:50',
            'is_active' => 'nullable|boolean',
        ]);
        $room->update($this->snake($data));

        return response()->json(['success' => true, 'message' => 'اتاق به‌روزرسانی شد.', 'data' => $room]);
    }

    public function deleteRoom(Request $request, $id)
    {
        $room = Room::find($id);
        if (! $room) {
            throw new AppError('اتاق یافت نشد.', 404);
        }
        $room->delete();

        return response()->json(['success' => true, 'message' => 'اتاق حذف شد.']);
    }

    /* ================= Events ================= */

    private function findRoomConflict($roomId, $start, $end, $excludeId = null)
    {
        if (! $roomId || ! $start) {
            return null;
        }
        $endAt = $end ?: $start;
        $query = SchoolEvent::where('room_id', $roomId)
            ->where(function ($q) use ($start, $endAt) {
                $q->where(function ($q2) use ($start, $endAt) {
                    $q2->where('start_at', '<=', $endAt)->where('end_at', '>=', $start);
                })->orWhere(function ($q2) use ($start, $endAt) {
                    $q2->where('start_at', '<=', $endAt)->whereNull('end_at')->where('all_day', true);
                });
            });
        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }

        return $query->first();
    }

    public function listEvents(Request $request)
    {
        $query = SchoolEvent::query();

        if ($request->query('start') || $request->query('end')) {
            $query->where('start_at', '>=', $request->query('start') ?? '1970-01-01')
                ->where('start_at', '<=', $request->query('end') ?? '9999-12-31');
        }
        if ($request->query('eventType')) {
            $query->where('event_type', $request->query('eventType'));
        }
        if ($request->query('classId')) {
            $query->where('class_id', $request->query('classId'));
        }

        $user = $request->user();
        if ($user->role === Constants::ROLES['teacher']) {
            $classIds = AuthorizationService::getTeacherClassIds($user->id);
            $query->where(function ($q) use ($classIds) {
                $q->whereIn('class_id', $classIds ?: [-1])->orWhere('is_public', true);
            });
        } elseif ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);
            $query->where(function ($q) use ($self) {
                $q->where('class_id', $self ? $self->class_id : -1)->orWhere('is_public', true);
            });
        } elseif ($user->role === Constants::ROLES['parent']) {
            $query->where('is_public', true);
        } elseif ($user->role !== Constants::ROLES['admin']) {
            $query->where('is_public', true);
        }

        $rows = $query->with(['room', 'klass:id,class_name'])
            ->orderBy('start_at')
            ->limit(500)
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function getEvent(Request $request, $id)
    {
        $event = SchoolEvent::with(['room', 'klass:id,class_name', 'attendees.attendeeUser:id,first_name,last_name'])->find($id);
        if (! $event) {
            throw new AppError('رویداد یافت نشد.', 404);
        }

        return response()->json(['success' => true, 'data' => $event]);
    }

    public function createEvent(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:200',
            'description' => 'nullable|string|max:2000',
            'event_type' => 'nullable|in:general,class,exam,meeting,holiday,deadline,assignment',
            'start_at' => 'required|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'all_day' => 'nullable|boolean',
            'recurring_rule' => 'nullable|string|max:100',
            'color' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:150',
            'room_id' => 'nullable|integer',
            'class_id' => 'nullable|integer',
            'related_exam_id' => 'nullable|integer',
            'related_assignment_id' => 'nullable|integer',
            'is_public' => 'nullable|boolean',
        ]);

        $conflict = $this->findRoomConflict($data['room_id'] ?? null, $data['start_at'], $data['end_at'] ?? null);
        if ($conflict) {
            throw new AppError("اتاق در این بازه توسط «{$conflict->title}» رزرو شده است.", 409);
        }

        $event = SchoolEvent::create(array_merge($this->snake($data), ['created_by' => $request->user()->id]));
        AuditLogger::log($request, 'event.create', 'SchoolEvent', $event->id, ['event_type' => $event->event_type]);

        return response()->json(['success' => true, 'message' => 'رویداد ثبت شد.', 'data' => $event], 201);
    }

    public function updateEvent(Request $request, $id)
    {
        $event = SchoolEvent::find($id);
        if (! $event) {
            throw new AppError('رویداد یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:200',
            'description' => 'nullable|string|max:2000',
            'event_type' => 'nullable|in:general,class,exam,meeting,holiday,deadline,assignment',
            'start_at' => 'sometimes|date',
            'end_at' => 'nullable|date|after_or_equal:start_at',
            'all_day' => 'nullable|boolean',
            'recurring_rule' => 'nullable|string|max:100',
            'color' => 'nullable|string|max:20',
            'location' => 'nullable|string|max:150',
            'room_id' => 'nullable|integer',
            'class_id' => 'nullable|integer',
            'related_exam_id' => 'nullable|integer',
            'related_assignment_id' => 'nullable|integer',
            'is_public' => 'nullable|boolean',
        ]);

        $roomId = $data['room_id'] ?? $event->room_id;
        $start = $data['start_at'] ?? $event->start_at;
        $end = $data['end_at'] ?? $event->end_at;
        $conflict = $this->findRoomConflict($roomId, $start, $end, $event->id);
        if ($conflict) {
            throw new AppError("اتاق در این بازه توسط «{$conflict->title}» رزرو شده است.", 409);
        }

        $event->update($this->snake($data));
        AuditLogger::log($request, 'event.update', 'SchoolEvent', $event->id);

        return response()->json(['success' => true, 'message' => 'رویداد به‌روزرسانی شد.', 'data' => $event]);
    }

    public function deleteEvent(Request $request, $id)
    {
        $event = SchoolEvent::find($id);
        if (! $event) {
            throw new AppError('رویداد یافت نشد.', 404);
        }
        $event->delete();
        AuditLogger::log($request, 'event.delete', 'SchoolEvent', $id);

        return response()->json(['success' => true, 'message' => 'رویداد حذف شد.']);
    }

    /* ================= Attendees ================= */

    public function addAttendee(Request $request, $id)
    {
        $data = $this->body([
            'userId' => 'required|integer',
            'status' => 'nullable|string|max:20',
        ]);
        $event = SchoolEvent::find($id);
        if (! $event) {
            throw new AppError('رویداد یافت نشد.', 404);
        }
        $attendee = EventAttendee::firstOrCreate(
            ['event_id' => $event->id, 'user_id' => $data['userId']],
            ['status' => $data['status'] ?? 'invited']
        );

        return response()->json(['success' => true, 'data' => $attendee], 201);
    }

    public function setAttendeeStatus(Request $request, $id)
    {
        $data = $this->body(['status' => 'required|in:invited,accepted,declined']);
        $attendee = EventAttendee::where('event_id', $id)->where('user_id', $request->user()->id)->first();
        if (! $attendee) {
            $created = EventAttendee::create([
                'event_id' => $id,
                'user_id' => $request->user()->id,
                'status' => $data['status'],
            ]);

            return response()->json(['success' => true, 'data' => $created]);
        }
        $attendee->update(['status' => $data['status']]);

        return response()->json(['success' => true, 'data' => $attendee]);
    }

    public function removeAttendee(Request $request, $id, $userId)
    {
        EventAttendee::where('event_id', $id)->where('user_id', $userId)->delete();

        return response()->json(['success' => true, 'message' => 'شرکت‌کننده حذف شد.']);
    }
}
