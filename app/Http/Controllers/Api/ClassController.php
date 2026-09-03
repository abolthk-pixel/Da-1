<?php

namespace App\Http\Controllers\Api;

use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\ClassSubject;
use App\Models\ClassTeacher;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use Illuminate\Http\Request;

class ClassController extends ApiController
{
    public function list(Request $request)
    {
        $accessibleIds = AuthorizationService::getAccessibleClassIds($request);
        $query = SchoolClass::query()
            ->with(['classTeacher.user', 'teacherAssignments' => fn ($q) => $q->where('status', 'active'), 'teacherAssignments.teacher.user', 'teacherAssignments.subject'])
            ->orderBy('grade', 'ASC')
            ->orderBy('class_name', 'ASC');
        if ($accessibleIds !== null) {
            $query->whereIn('id', $accessibleIds ?: [-1]);
        }
        $classes = $query->get();

        $counts = Student::where('status', 'active')
            ->selectRaw('class_id, COUNT(id) as cnt')
            ->groupBy('class_id')
            ->pluck('cnt', 'class_id')
            ->map(fn ($v) => (int) $v);

        $data = $classes->map(function ($c) use ($counts) {
            $arr = $c->toArray();
            $arr['studentCount'] = $counts[$c->id] ?? 0;

            return $arr;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function getById(Request $request, $id)
    {
        AuthorizationService::assertCanViewClass($request, $id);
        $klass = SchoolClass::with(['classTeacher.user', 'teacherAssignments.teacher.user', 'teacherAssignments.subject'])->find($id);
        if (! $klass) {
            throw new AppError('کلاس یافت نشد.', 404);
        }

        return response()->json(['success' => true, 'data' => $klass]);
    }

    public function create(Request $request)
    {
        $data = $this->body([
            'className' => 'required|string|max:10',
            'grade' => 'required|in:10,11,12',
            'classTeacherId' => 'nullable|integer',
            'totalCapacity' => 'sometimes|integer|min:1|max:100',
        ], $request);

        $klass = SchoolClass::create([
            'class_name' => $data['className'],
            'grade' => (string) $data['grade'],
            'class_teacher_id' => $data['classTeacherId'] ?? null,
            'total_capacity' => $data['totalCapacity'] ?? 32,
        ]);

        AuditLogger::log($request, 'class.create', 'Class', $klass->id);

        return response()->json([
            'success' => true,
            'message' => 'کلاس با موفقیت ایجاد شد.',
            'data' => $klass,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $klass = SchoolClass::find($id);
        if (! $klass) {
            throw new AppError('کلاس یافت نشد.', 404);
        }

        $data = $this->body([
            'className' => 'required|string|max:10',
            'grade' => 'required|in:10,11,12',
            'classTeacherId' => 'nullable|integer',
            'totalCapacity' => 'sometimes|integer|min:1|max:100',
        ], $request);

        $klass->update([
            'class_name' => $data['className'],
            'grade' => (string) $data['grade'],
            'class_teacher_id' => $data['classTeacherId'] ?? null,
            'total_capacity' => $data['totalCapacity'] ?? $klass->total_capacity,
        ]);

        AuditLogger::log($request, 'class.update', 'Class', $klass->id);

        return response()->json([
            'success' => true,
            'message' => 'کلاس به‌روزرسانی شد.',
            'data' => $klass,
        ]);
    }

    public function remove(Request $request, $id)
    {
        $klass = SchoolClass::find($id);
        if (! $klass) {
            throw new AppError('کلاس یافت نشد.', 404);
        }

        $studentCount = Student::where('class_id', $klass->id)->count();
        $gradeCount = Grade::where('class_id', $klass->id)->count();
        $attendanceCount = Attendance::where('class_id', $klass->id)->count();
        $assignmentCount = Assignment::where('class_id', $klass->id)->count();
        $subjectLinkCount = ClassSubject::where('class_id', $klass->id)->count();

        if ($studentCount > 0) {
            throw new AppError('این کلاس دارای دانش‌آموز است و قابل حذف نیست.', 409);
        }
        if ($gradeCount > 0 || $attendanceCount > 0 || $assignmentCount > 0 || $subjectLinkCount > 0) {
            throw new AppError('این کلاس دارای سوابق نمره، حضور و غیاب یا برنامه درسی است و قابل حذف نیست.', 409);
        }

        $klass->delete();
        AuditLogger::log($request, 'class.delete', 'Class', $id);

        return response()->json(['success' => true, 'message' => 'کلاس حذف شد.']);
    }

    public function getStudents(Request $request, $id)
    {
        AuthorizationService::assertCanViewClass($request, $id);
        $isAdminOrTeacher = in_array($request->user()->role, [Constants::ROLES['admin'], Constants::ROLES['teacher']], true);

        $query = Student::with(
            $isAdminOrTeacher
                ? 'user:id,first_name,last_name,email,phone,avatar_url'
                : 'user:id,first_name,last_name,avatar_url'
        );
        $students = $query->where('class_id', $id)->get();

        return response()->json(['success' => true, 'data' => $students]);
    }

    public function getSchedule(Request $request, $id)
    {
        AuthorizationService::assertCanViewClass($request, $id);
        $schedule = ClassSubject::with(['subject', 'teacher.user'])->where('class_id', $id)->get();

        return response()->json(['success' => true, 'data' => $schedule]);
    }

    public function getPerformance(Request $request, $id)
    {
        AuthorizationService::assertCanViewClass($request, $id);
        $grades = Grade::where('class_id', $id)->get(['subject_id', 'marks']);

        $bySubject = [];
        foreach ($grades as $g) {
            $bySubject[(int) $g->subject_id][] = (float) $g->marks;
        }
        $summary = [];
        foreach ($bySubject as $subjectId => $marks) {
            $summary[] = [
                'subjectId' => $subjectId,
                'average' => round(array_sum($marks) / count($marks), 2),
                'count' => count($marks),
            ];
        }

        return response()->json(['success' => true, 'data' => $summary]);
    }

    /* ---------------- Class ↔ Teacher assignments ---------------- */

    public function listClassTeachers(Request $request, $id)
    {
        AuthorizationService::assertCanViewClass($request, $id);
        $rows = ClassTeacher::with(['teacher.user', 'subject:id,subject_name,subject_code'])
            ->where('class_id', $id)
            ->orderBy('role', 'ASC')
            ->orderBy('id', 'ASC')
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function addClassTeacher(Request $request, $id)
    {
        $klass = SchoolClass::find($id);
        if (! $klass) {
            throw new AppError('کلاس یافت نشد.', 404);
        }

        $data = $this->body([
            'teacherId' => 'required|integer',
            'role' => 'required|string|min:2|max:50',
            'subjectId' => 'nullable|integer',
            'status' => 'sometimes|in:active,inactive',
            'startDate' => 'nullable|string',
            'endDate' => 'nullable|string',
            'notes' => 'nullable|string|max:300',
        ], $request);

        $teacher = Teacher::find($data['teacherId']);
        if (! $teacher) {
            throw new AppError('معلم انتخاب‌شده یافت نشد.', 404);
        }
        if (! in_array($data['role'], Constants::CLASS_TEACHER_ROLES, true)) {
            throw new AppError('نقش معلم نامعتبر است.', 422);
        }
        if (! empty($data['subjectId'])) {
            $subject = Subject::find($data['subjectId']);
            if (! $subject) {
                throw new AppError('درس انتخاب‌شده یافت نشد.', 404);
            }
        }

        $dup = ClassTeacher::where('class_id', $klass->id)
            ->where('teacher_id', $teacher->id)
            ->where('role', $data['role'])
            ->where('subject_id', $data['subjectId'] ?? null)
            ->first();
        if ($dup) {
            throw new AppError('این معلم قبلاً با همین نقش (و درس) به این کلاس اختصاص داده شده است.', 409);
        }

        $row = ClassTeacher::create([
            'class_id' => $klass->id,
            'teacher_id' => $teacher->id,
            'role' => $data['role'],
            'subject_id' => $data['subjectId'] ?? null,
            'status' => $data['status'] ?? 'active',
            'start_date' => $data['startDate'] ?: null,
            'end_date' => $data['endDate'] ?: null,
            'notes' => $data['notes'] ?? null,
        ]);

        AuditLogger::log($request, 'classTeacher.create', 'ClassTeacher', $row->id, [
            'classId' => $klass->id,
            'teacherId' => $teacher->id,
            'role' => $row->role,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'معلم به کلاس اختصاص یافت.',
            'data' => $row,
        ], 201);
    }

    public function updateClassTeacher(Request $request, $id)
    {
        $row = ClassTeacher::find($id);
        if (! $row) {
            throw new AppError('اختصاص یافت نشد.', 404);
        }

        $data = $this->body([
            'role' => 'sometimes|string|min:2|max:50',
            'subjectId' => 'nullable|integer',
            'status' => 'sometimes|in:active,inactive',
            'startDate' => 'nullable|string',
            'endDate' => 'nullable|string',
            'notes' => 'nullable|string|max:300',
        ], $request);

        if (isset($data['role']) && ! in_array($data['role'], Constants::CLASS_TEACHER_ROLES, true)) {
            throw new AppError('نقش معلم نامعتبر است.', 422);
        }
        if (array_key_exists('subjectId', $data) && ! empty($data['subjectId'])) {
            $subject = Subject::find($data['subjectId']);
            if (! $subject) {
                throw new AppError('درس انتخاب‌شده یافت نشد.', 404);
            }
        }

        if (array_key_exists('role', $data) || array_key_exists('subjectId', $data)) {
            $dup = ClassTeacher::where('id', '!=', $row->id)
                ->where('class_id', $row->class_id)
                ->where('teacher_id', $row->teacher_id)
                ->where('role', $data['role'] ?? $row->role)
                ->where('subject_id', array_key_exists('subjectId', $data) ? ($data['subjectId'] ?? null) : $row->subject_id)
                ->first();
            if ($dup) {
                throw new AppError('این معلم قبلاً با همین نقش (و درس) به این کلاس اختصاص داده شده است.', 409);
            }
        }

        $row->update([
            'role' => $data['role'] ?? $row->role,
            'subject_id' => array_key_exists('subjectId', $data) ? ($data['subjectId'] ?? null) : $row->subject_id,
            'status' => $data['status'] ?? $row->status,
            'start_date' => array_key_exists('startDate', $data) ? ($data['startDate'] ?: null) : $row->start_date,
            'end_date' => array_key_exists('endDate', $data) ? ($data['endDate'] ?: null) : $row->end_date,
            'notes' => array_key_exists('notes', $data) ? ($data['notes'] ?? null) : $row->notes,
        ]);

        AuditLogger::log($request, 'classTeacher.update', 'ClassTeacher', $row->id, ['role' => $row->role]);

        return response()->json([
            'success' => true,
            'message' => 'اختصاص معلم به‌روزرسانی شد.',
            'data' => $row,
        ]);
    }

    public function removeClassTeacher(Request $request, $id)
    {
        $row = ClassTeacher::find($id);
        if (! $row) {
            throw new AppError('اختصاص یافت نشد.', 404);
        }
        $row->delete();
        AuditLogger::log($request, 'classTeacher.delete', 'ClassTeacher', $id);

        return response()->json(['success' => true, 'message' => 'معلم از کلاس حذف شد.']);
    }
}
