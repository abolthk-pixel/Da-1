<?php

namespace App\Http\Controllers\Api;

use App\Models\ClassSubject;
use App\Models\Grade;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class GradeController extends ApiController
{
    /** A teacher may only write grades for a class+subject pair they teach. */
    protected function assertTeacherCanGrade(Request $request, $classId, $subjectId): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        $teacher = Teacher::where('user_id', $request->user()->id)->first();
        if (! $teacher) {
            throw new AppError('حساب معلم یافت نشد.', 403);
        }
        $assignment = ClassSubject::where('class_id', $classId)
            ->where('subject_id', $subjectId)
            ->where('teacher_id', $teacher->id)
            ->first();
        if (! $assignment) {
            throw new AppError('شما مجاز به ثبت نمره برای این کلاس/درس نیستید.', 403);
        }
    }

    public function list(Request $request)
    {
        $this->query(['page' => 'nullable|integer|min:1', 'limit' => 'nullable|integer|min:1|max:500', 'classId' => 'nullable|integer', 'subjectId' => 'nullable|integer', 'studentId' => 'nullable|integer'], $request);

        [$page, $limit, $offset] = Helpers::paginate($request);

        $q = Grade::query();
        if ($request->query('classId')) {
            $q->where('class_id', $request->query('classId'));
        }
        if ($request->query('subjectId')) {
            $q->where('subject_id', $request->query('subjectId'));
        }
        if ($request->query('studentId')) {
            $q->where('student_id', $request->query('studentId'));
        }

        $user = $request->user();
        if ($user->role === Constants::ROLES['teacher']) {
            $classIds = AuthorizationService::getTeacherClassIds($user->id);
            if ($request->query('classId') && ! in_array((string) $request->query('classId'), array_map('strval', $classIds), true)) {
                throw new AppError('شما دسترسی لازم برای مشاهده نمرات این کلاس را ندارید.', 403);
            }
            $q->whereIn('class_id', $classIds ?: [-1]);
        } elseif ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);
            $q->where('student_id', $self->id ?? -1);
        } elseif ($user->role === Constants::ROLES['parent']) {
            $childIds = Student::where('parent_id', $user->id)->pluck('id')->all();
            $q->whereIn('student_id', $childIds ?: [-1]);
        }

        $count = (clone $q)->count();
        $rows = $q->with(['student', 'subject'])
            ->orderBy('recorded_date', 'DESC')
            ->offset($offset)
            ->limit($limit)
            ->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    protected function assertEntitiesExist($studentId, $classId, $subjectId): void
    {
        $student = Student::find($studentId);
        $klass = SchoolClass::find($classId);
        $subject = Subject::find($subjectId);
        if (! $student) {
            throw new AppError('دانش‌آموز انتخاب‌شده یافت نشد.', 404);
        }
        if (! $klass) {
            throw new AppError('کلاس انتخاب‌شده یافت نشد.', 404);
        }
        if (! $subject) {
            throw new AppError('درس انتخاب‌شده یافت نشد.', 404);
        }
        if ((string) $student->class_id !== (string) $classId) {
            throw new AppError('این دانش‌آموز عضو کلاس انتخاب‌شده نیست.', 422);
        }
    }

    public function create(Request $request)
    {
        $data = $this->body([
            'studentId' => 'required|integer',
            'subjectId' => 'required|integer',
            'classId' => 'required|integer',
            'assessmentType' => 'required|in:quiz,midterm,final,assignment,project',
            'marks' => 'required|numeric|min:0|max:20',
            'maxMarks' => 'sometimes|numeric|min:1|max:20',
            'basis' => 'nullable|string|max:120',
            'comments' => 'nullable|string|max:500',
        ], $request);

        $this->assertTeacherCanGrade($request, $data['classId'], $data['subjectId']);
        $this->assertEntitiesExist($data['studentId'], $data['classId'], $data['subjectId']);

        $grade = Grade::create([
            'student_id' => $data['studentId'],
            'subject_id' => $data['subjectId'],
            'class_id' => $data['classId'],
            'assessment_type' => $data['assessmentType'],
            'marks' => $data['marks'],
            'max_marks' => $data['maxMarks'] ?? 20,
            'basis' => $data['basis'] ?? Constants::BASIS_BY_ASSESSMENT[$data['assessmentType']] ?? null,
            'comments' => $data['comments'] ?? null,
            'recorded_by' => $request->user()->id,
            'source' => 'manual',
        ]);

        AuditLogger::log($request, 'grade.create', 'Grade', $grade->id, [
            'studentId' => $data['studentId'],
            'subjectId' => $data['subjectId'],
            'marks' => $data['marks'],
        ]);

        return response()->json([
            'success' => true,
            'message' => 'نمره ثبت شد.',
            'data' => $grade,
        ], 201);
    }

    public function bulkEntry(Request $request)
    {
        $data = $this->body([
            'classId' => 'required|integer',
            'subjectId' => 'required|integer',
            'assessmentType' => 'required|in:quiz,midterm,final,assignment,project',
            'entries' => 'required|array|min:1',
            'entries.*.studentId' => 'required|integer',
            'entries.*.marks' => 'required|numeric|min:0|max:20',
            'entries.*.maxMarks' => 'sometimes|numeric|min:1|max:20',
            'entries.*.basis' => 'nullable|string|max:120',
            'entries.*.comments' => 'nullable|string|max:500',
        ], $request);

        $this->assertTeacherCanGrade($request, $data['classId'], $data['subjectId']);

        $classStudents = Student::where('class_id', $data['classId'])->pluck('id')->map(fn ($v) => (string) $v)->all();
        foreach ($data['entries'] as $e) {
            if (! in_array((string) $e['studentId'], $classStudents, true)) {
                throw new AppError("دانش‌آموز {$e['studentId']} عضو کلاس انتخاب‌شده نیست.", 422);
            }
        }

        $created = [];
        DB::transaction(function () use ($data, $request, &$created) {
            foreach ($data['entries'] as $e) {
                $grade = Grade::updateOrCreate(
                    [
                        'student_id' => $e['studentId'],
                        'subject_id' => $data['subjectId'],
                        'class_id' => $data['classId'],
                        'assessment_type' => $data['assessmentType'],
                        'source' => 'manual',
                    ],
                    [
                        'marks' => $e['marks'],
                        'max_marks' => $e['maxMarks'] ?? 20,
                        'basis' => $e['basis'] ?? Constants::BASIS_BY_ASSESSMENT[$data['assessmentType']] ?? null,
                        'comments' => $e['comments'] ?? null,
                        'recorded_by' => $request->user()->id,
                    ]
                );
                $created[] = $grade;
            }
        });

        AuditLogger::log($request, 'grade.bulkEntry', 'Grade', null, [
            'classId' => $data['classId'],
            'subjectId' => $data['subjectId'],
            'count' => count($created),
        ]);

        return response()->json([
            'success' => true,
            'message' => count($created).' نمره ثبت شد.',
            'data' => $created,
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $grade = Grade::find($id);
        if (! $grade) {
            throw new AppError('نمره یافت نشد.', 404);
        }
        if ($grade->source && $grade->source !== 'manual') {
            throw new AppError('این نمره از روی آزمون یا تکلیف ثبت شده و باید از همان بخش ویرایش شود.', 409);
        }
        $this->assertTeacherCanGrade($request, $grade->class_id, $grade->subject_id);

        $data = $this->body([
            'marks' => 'required|numeric|min:0|max:20',
            'maxMarks' => 'sometimes|numeric|min:1|max:20',
            'assessmentType' => 'sometimes|in:quiz,midterm,final,assignment,project',
            'basis' => 'nullable|string|max:120',
            'comments' => 'nullable|string|max:500',
        ], $request);

        $grade->update([
            'marks' => $data['marks'],
            'max_marks' => $data['maxMarks'] ?? $grade->max_marks,
            'assessment_type' => $data['assessmentType'] ?? $grade->assessment_type,
            'basis' => array_key_exists('basis', $data) ? ($data['basis'] ?? null) : $grade->basis,
            'comments' => array_key_exists('comments', $data) ? $data['comments'] : $grade->comments,
        ]);

        AuditLogger::log($request, 'grade.update', 'Grade', $grade->id);

        return response()->json([
            'success' => true,
            'message' => 'نمره به‌روزرسانی شد.',
            'data' => $grade,
        ]);
    }

    public function remove(Request $request, $id)
    {
        $grade = Grade::find($id);
        if (! $grade) {
            throw new AppError('نمره یافت نشد.', 404);
        }
        $grade->delete();
        AuditLogger::log($request, 'grade.delete', 'Grade', $id);

        return response()->json(['success' => true, 'message' => 'نمره حذف شد.']);
    }

    public function transcript(Request $request, $studentId)
    {
        AuthorizationService::assertCanViewStudent($request, $studentId);
        $grades = Grade::where('student_id', $studentId)->get();

        return response()->json(['success' => true, 'data' => $grades]);
    }

    public function classPerformance(Request $request, $classId)
    {
        AuthorizationService::assertCanViewClass($request, $classId);
        $grades = Grade::where('class_id', $classId)->get(['marks']);
        $avg = $grades->count()
            ? array_sum($grades->pluck('marks')->map(fn ($m) => (float) $m)->all()) / $grades->count()
            : 0;

        return response()->json([
            'success' => true,
            'data' => [
                'classId' => (int) $classId,
                'average' => round($avg, 2),
                'count' => $grades->count(),
            ],
        ]);
    }
}
