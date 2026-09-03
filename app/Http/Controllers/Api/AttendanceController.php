<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use Illuminate\Http\Request;

class AttendanceController extends ApiController
{
    protected function assertTeacherOwnsClass(Request $request, $classId): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        $classIds = AuthorizationService::getTeacherClassIds($request->user()->id);
        if (! in_array((string) $classId, array_map('strval', $classIds), true)) {
            throw new AppError('شما دسترسی لازم برای این کلاس را ندارید.', 403);
        }
    }

    public function mark(Request $request)
    {
        $data = $this->body([
            'classId' => 'required|integer',
            'attendanceDate' => 'required|string',
            'entries' => 'required|array|min:1',
            'entries.*.studentId' => 'required|integer',
            'entries.*.status' => 'required|in:present,absent,leave',
            'entries.*.remarks' => 'nullable|string|max:255',
        ], $request);

        $this->assertTeacherOwnsClass($request, $data['classId']);

        $results = [];
        foreach ($data['entries'] as $e) {
            $record = Attendance::updateOrCreate(
                ['student_id' => $e['studentId'], 'class_id' => $data['classId'], 'attendance_date' => $data['attendanceDate']],
                ['status' => $e['status'], 'remarks' => $e['remarks'] ?? null, 'marked_by' => $request->user()->id]
            );
            $results[] = $record;
        }

        AuditLogger::log($request, 'attendance.mark', 'Attendance', null, [
            'classId' => $data['classId'],
            'attendanceDate' => $data['attendanceDate'],
            'count' => count($results),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'حضور و غیاب ثبت شد.',
            'data' => $results,
        ], 201);
    }

    public function list(Request $request)
    {
        $q = Attendance::query();
        if ($request->query('classId')) {
            $q->where('class_id', $request->query('classId'));
        }
        if ($request->query('date')) {
            $q->where('attendance_date', $request->query('date'));
        }
        if ($request->query('from') && $request->query('to')) {
            $q->whereBetween('attendance_date', [$request->query('from'), $request->query('to')]);
        }

        $user = $request->user();
        if ($user->role === Constants::ROLES['teacher']) {
            $classIds = AuthorizationService::getTeacherClassIds($user->id);
            if ($request->query('classId') && ! in_array((string) $request->query('classId'), array_map('strval', $classIds), true)) {
                throw new AppError('شما دسترسی لازم برای مشاهده حضور و غیاب این کلاس را ندارید.', 403);
            }
            $q->whereIn('class_id', $classIds ?: [-1]);
        } elseif ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);
            $q->where('student_id', $self->id ?? -1);
        } elseif ($user->role === Constants::ROLES['parent']) {
            $childIds = Student::where('parent_id', $user->id)->pluck('id')->all();
            $q->whereIn('student_id', $childIds ?: [-1]);
        }

        $records = $q->with('student')->orderBy('attendance_date', 'DESC')->get();

        return response()->json(['success' => true, 'data' => $records]);
    }

    public function forStudent(Request $request, $studentId)
    {
        AuthorizationService::assertCanViewStudent($request, $studentId);
        $records = Attendance::where('student_id', $studentId)->orderBy('attendance_date', 'DESC')->get();
        $present = $records->filter(fn ($r) => $r->status === 'present')->count();

        return response()->json([
            'success' => true,
            'data' => [
                'records' => $records,
                'rate' => $records->count() ? (int) round($present / $records->count() * 100) : 0,
            ],
        ]);
    }

    public function classReport(Request $request, $classId)
    {
        $this->assertTeacherOwnsClass($request, $classId);
        $records = Attendance::where('class_id', $classId)->get();
        $total = $records->count() ?: 1;
        $present = $records->filter(fn ($r) => $r->status === 'present')->count();
        $absent = $records->filter(fn ($r) => $r->status === 'absent')->count();
        $leave = $records->filter(fn ($r) => $r->status === 'leave')->count();

        return response()->json([
            'success' => true,
            'data' => [
                'total' => $records->count(),
                'present' => $present,
                'absent' => $absent,
                'leave' => $leave,
                'rate' => (int) round($present / $total * 100),
            ],
        ]);
    }

    public function analytics(Request $request)
    {
        $accessibleIds = AuthorizationService::getAccessibleClassIds($request);
        $q = Attendance::with('klass:id');
        if ($accessibleIds !== null) {
            $q->whereIn('class_id', $accessibleIds ?: [-1]);
        }
        $records = $q->get();

        $byClass = [];
        foreach ($records as $r) {
            $key = (string) $r->class_id;
            $byClass[$key] ??= ['total' => 0, 'present' => 0];
            $byClass[$key]['total'] += 1;
            if ($r->status === 'present') {
                $byClass[$key]['present'] += 1;
            }
        }

        $data = [];
        foreach ($byClass as $classId => $s) {
            $data[] = [
                'classId' => (int) $classId,
                'rate' => (int) round($s['present'] / $s['total'] * 100),
            ];
        }

        return response()->json(['success' => true, 'data' => $data]);
    }
}
