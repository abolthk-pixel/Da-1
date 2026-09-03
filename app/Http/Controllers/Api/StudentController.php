<?php

namespace App\Http\Controllers\Api;

use App\Models\Attendance;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Submission;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class StudentController extends ApiController
{
    /** Narrow a student list query per role (admin unrestricted / teacher classes / self / children). */
    protected function scopeForRequester(Request $request, \Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        $user = $request->user();
        if ($user->role === Constants::ROLES['admin']) {
            return $query;
        }
        if ($user->role === Constants::ROLES['teacher']) {
            $classIds = AuthorizationService::getTeacherClassIds($user->id);

            return $query->whereIn('class_id', $classIds ?: [-1]);
        }
        if ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);

            return $query->where('id', $self->id ?? -1);
        }
        if ($user->role === Constants::ROLES['parent']) {
            return $query->where('parent_id', $user->id);
        }

        return $query->where('id', -1);
    }

    public function list(Request $request)
    {
        $query = $this->query([
            'page' => 'nullable|integer|min:1',
            'limit' => 'nullable|integer|min:1|max:500',
            'q' => 'nullable|string|max:100',
            'grade' => 'nullable|string',
            'classId' => 'nullable|integer',
            'status' => 'nullable|string',
        ], $request);

        [$page, $limit, $offset] = Helpers::paginate($request);

        $q = Student::query();
        if (! empty($query['status'])) {
            $q->where('status', $query['status']);
        }
        if (! empty($query['classId'])) {
            $q->where('class_id', $query['classId']);
        }
        if (! empty($query['q'])) {
            $q->where('student_id', 'like', '%'.$query['q'].'%');
        }
        if (! empty($query['grade'])) {
            $q->whereHas('klass', fn ($k) => $k->where('grade', $query['grade']));
        }
        $q = $this->scopeForRequester($request, $q);

        $count = (clone $q)->count();
        $rows = $q->with('user:id,first_name,last_name,email,phone,avatar_url')
            ->with('klass:id,class_name,grade')
            ->orderBy('id', 'ASC')
            ->offset($offset)
            ->limit($limit)
            ->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function getById(Request $request, $id)
    {
        $student = $this->scopeForRequester($request, Student::query())
            ->with(['user', 'klass'])
            ->find($id);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد یا دسترسی ندارید.', 404);
        }

        return response()->json(['success' => true, 'data' => $student]);
    }

    public function create(Request $request)
    {
        $data = $this->body([
            'firstName' => 'required|string|min:2|max:50',
            'lastName' => 'required|string|min:2|max:50',
            'email' => 'required|email|max:100',
            'phone' => ['nullable', 'regex:/^[0-9+\-\s]{7,15}$/'],
            'gender' => 'required|in:م,ز,male,female',
            'dateOfBirth' => 'nullable|string',
            'address' => 'nullable|string|max:255',
            'classId' => 'required|integer',
            'parentName' => 'nullable|string|max:100',
            'parentPhone' => 'nullable|string',
            'status' => 'sometimes|in:active,inactive,graduated',
        ], $request);

        $klass = SchoolClass::find($data['classId']);
        if (! $klass) {
            throw new AppError('کلاس انتخاب‌شده یافت نشد.', 404);
        }
        $this->assertEmailFree($data['email']);

        $user = User::create([
            'username' => explode('@', $data['email'])[0].now()->getTimestampMs(),
            'email' => $data['email'],
            'password' => Hash::make($this->randomPassword(), ['rounds' => (int) config('jwt.bcrypt_rounds')]),
            'first_name' => $data['firstName'],
            'last_name' => $data['lastName'],
            'phone' => $data['phone'] ?? null,
            'role' => Constants::ROLES['student'],
        ]);

        $student = Student::create([
            'user_id' => $user->id,
            'student_id' => 'STU'.(10000 + random_int(0, 89999)),
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['dateOfBirth'] ?: null,
            'address' => $data['address'] ?? null,
            'class_id' => $data['classId'],
            'parent_name' => $data['parentName'] ?? null,
            'parent_phone' => $data['parentPhone'] ?? null,
            'status' => $data['status'] ?? 'active',
        ]);

        AuditLogger::log($request, 'student.create', 'Student', $student->id);

        return response()->json([
            'success' => true,
            'message' => 'دانش‌آموز با موفقیت افزوده شد.',
            'data' => $student,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $student = Student::with('user')->find($id);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد.', 404);
        }

        $data = $this->body([
            'firstName' => 'required|string|min:2|max:50',
            'lastName' => 'required|string|min:2|max:50',
            'email' => 'required|email|max:100',
            'phone' => ['nullable', 'regex:/^[0-9+\-\s]{7,15}$/'],
            'gender' => 'required|in:م,ز,male,female',
            'dateOfBirth' => 'nullable|string',
            'address' => 'nullable|string|max:255',
            'classId' => 'required|integer',
            'parentName' => 'nullable|string|max:100',
            'parentPhone' => 'nullable|string',
            'status' => 'sometimes|in:active,inactive,graduated',
        ], $request);

        if ($data['classId'] !== null) {
            $klass = SchoolClass::find($data['classId']);
            if (! $klass) {
                throw new AppError('کلاس انتخاب‌شده یافت نشد.', 404);
            }
        }
        if ($student->user) {
            $this->assertEmailFree($data['email'], $student->user->id);
            $student->user->update([
                'first_name' => $data['firstName'],
                'last_name' => $data['lastName'],
                'email' => $data['email'],
                'phone' => $data['phone'] ?? null,
            ]);
        }
        $student->update([
            'gender' => $data['gender'] ?? null,
            'date_of_birth' => $data['dateOfBirth'] ?: null,
            'address' => $data['address'] ?? null,
            'class_id' => $data['classId'],
            'parent_name' => $data['parentName'] ?? null,
            'parent_phone' => $data['parentPhone'] ?? null,
            'status' => $data['status'] ?? $student->status,
        ]);

        AuditLogger::log($request, 'student.update', 'Student', $student->id);

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات دانش‌آموز به‌روزرسانی شد.',
            'data' => $student,
        ]);
    }

    public function remove(Request $request, $id)
    {
        $student = Student::find($id);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد.', 404);
        }

        $gradeCount = Grade::where('student_id', $student->id)->count();
        $attendanceCount = Attendance::where('student_id', $student->id)->count();
        $submissionCount = Submission::where('student_id', $student->id)->count();
        if ($gradeCount > 0 || $attendanceCount > 0 || $submissionCount > 0) {
            throw new AppError('این دانش‌آموز دارای سوابق نمره یا حضور و غیاب است و قابل حذف نیست؛ می‌توانید وضعیت او را غیرفعال کنید.', 409);
        }

        if ($student->user_id) {
            User::where('id', $student->user_id)->update(['is_active' => false]);
        }
        $student->delete();
        AuditLogger::log($request, 'student.delete', 'Student', $id);

        return response()->json(['success' => true, 'message' => 'دانش‌آموز حذف شد.']);
    }

    public function getGrades(Request $request, $id)
    {
        $student = $this->scopeForRequester($request, Student::query())->find($id);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد یا دسترسی ندارید.', 404);
        }
        $grades = Grade::with('subject')
            ->where('student_id', $student->id)
            ->orderByDesc('recorded_date')
            ->orderByDesc('id')
            ->get();

        return response()->json(['success' => true, 'data' => $grades]);
    }

    /**
     * Latest grades for MANY students in one request — the student-profile
     * modal on the students page is filled from a page-level prefetch instead
     * of one call per student. Returns { [studentId]: Grade[] } with at most
     * $limit (default 6) most-recent grades each, respecting the requester's
     * role scoping (teacher → own classes, parent → children, ...).
     */
    public function recentGrades(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('studentIds', '')))
            ->map(fn ($v) => (int) trim($v))
            ->filter()
            ->values();
        $limit = min(max((int) ($request->query('limit') ?: 6), 1), 20);
        if ($ids->isEmpty()) {
            return response()->json(['success' => true, 'data' => new \stdClass()]);
        }

        $allowed = $this->scopeForRequester($request, Student::query())
            ->whereIn('id', $ids->all())
            ->pluck('id');

        $byStudent = Grade::with('subject')
            ->whereIn('student_id', $allowed)
            ->orderByDesc('recorded_date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($list) => $list->take($limit)->values());

        return response()->json(['success' => true, 'data' => $byStudent]);
    }

    /**
     * Latest attendance records for MANY students in one request (same idea
     * as recentGrades): { [studentId]: Attendance[] } with at most $limit
     * (default 6) most-recent records each, role-scoped.
     */
    public function recentAttendance(Request $request)
    {
        $ids = collect(explode(',', (string) $request->query('studentIds', '')))
            ->map(fn ($v) => (int) trim($v))
            ->filter()
            ->values();
        $limit = min(max((int) ($request->query('limit') ?: 6), 1), 20);
        if ($ids->isEmpty()) {
            return response()->json(['success' => true, 'data' => new \stdClass()]);
        }

        $allowed = $this->scopeForRequester($request, Student::query())
            ->whereIn('id', $ids->all())
            ->pluck('id');

        $byStudent = Attendance::whereIn('student_id', $allowed)
            ->orderByDesc('attendance_date')
            ->orderByDesc('id')
            ->get()
            ->groupBy('student_id')
            ->map(fn ($list) => $list->take($limit)->values());

        return response()->json(['success' => true, 'data' => $byStudent]);
    }

    public function getAttendance(Request $request, $id)
    {
        $student = $this->scopeForRequester($request, Student::query())->find($id);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد یا دسترسی ندارید.', 404);
        }
        $records = Attendance::where('student_id', $student->id)
            ->orderBy('attendance_date', 'DESC')
            ->limit(90)
            ->get();

        return response()->json(['success' => true, 'data' => $records]);
    }

    public function bulkImport(Request $request)
    {
        $data = $this->body([
            'students' => 'required|array|min:1',
            'students.*.firstName' => 'required|string|min:2|max:50',
            'students.*.lastName' => 'required|string|min:2|max:50',
            'students.*.email' => 'required|email',
            'students.*.phone' => ['nullable', 'regex:/^[0-9+\-\s]{7,15}$/'],
            'students.*.classId' => 'required|integer',
            'students.*.gender' => 'sometimes|in:م,ز,male,female',
            'students.*.dateOfBirth' => 'nullable|string',
        ], $request);

        $students = $data['students'];

        $classIds = array_values(array_unique(array_column($students, 'classId')));
        $knownClassIds = SchoolClass::whereIn('id', $classIds)->pluck('id')->map(fn ($v) => (string) $v)->all();
        foreach ($students as $s) {
            if (! in_array((string) $s['classId'], $knownClassIds, true)) {
                throw new AppError("کلاس {$s['classId']} برای دانش‌آموز «{$s['firstName']} {$s['lastName']}» یافت نشد.", 400);
            }
        }

        $emails = array_values(array_filter(array_column($students, 'email')));
        $taken = User::whereIn('email', $emails)->pluck('email')->map(fn ($v) => (string) $v)->all();
        foreach ($students as $s) {
            if (in_array((string) $s['email'], $taken, true)) {
                throw new AppError("ایمیل «{$s['email']}» قبلاً ثبت شده است.", 409);
            }
        }

        $created = [];
        foreach ($students as $i => $s) {
            $user = User::create([
                'username' => (explode('@', $s['email'] ?: 'student')[0]).now()->getTimestampMs().$i,
                'email' => $s['email'] ?: null,
                'password' => Hash::make($this->randomPassword(), ['rounds' => (int) config('jwt.bcrypt_rounds')]),
                'first_name' => $s['firstName'],
                'last_name' => $s['lastName'],
                'phone' => $s['phone'] ?? null,
                'role' => Constants::ROLES['student'],
            ]);
            $student = Student::create([
                'user_id' => $user->id,
                'student_id' => 'STU'.(10000 + random_int(0, 89999)),
                'class_id' => $s['classId'],
                'gender' => $s['gender'] ?? null,
                'status' => 'active',
            ]);
            $created[] = $student;
        }

        AuditLogger::log($request, 'student.bulkImport', 'Student', null, ['count' => count($created)]);

        return response()->json([
            'success' => true,
            'message' => count($created).' دانش‌آموز با موفقیت افزوده شد.',
            'data' => $created,
        ], 201);
    }

    public function options(Request $request)
    {
        $query = Student::query()->where('status', 'active');
        if ($request->query('classId')) {
            $query->where('class_id', $request->query('classId'));
        }
        $query = $this->scopeForRequester($request, $query);
        $rows = $query->select('id', 'student_id', 'class_id', 'status')
            ->with('user:id,first_name,last_name')
            ->with('klass:id,class_name,grade')
            ->orderBy('id', 'ASC')
            ->limit(5000)
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    protected function assertEmailFree(string $email, ?int $excludeUserId = null): void
    {
        if (! $email) {
            return;
        }
        $exists = User::where('email', $email)
            ->when($excludeUserId, fn ($q) => $q->where('id', '!=', $excludeUserId))
            ->first();
        if ($exists) {
            throw new AppError('این ایمیل قبلاً ثبت شده است.', 409);
        }
    }

    protected function randomPassword(): string
    {
        return base64_encode(random_bytes(9));
    }
}
