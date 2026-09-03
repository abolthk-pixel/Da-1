<?php

namespace App\Http\Controllers\Api;

use App\Models\AcademicTerm;
use App\Models\ClassSubject;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Grade;
use App\Models\GradeCorrection;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AcademicController extends ApiController
{
    private function assertTeacherCanManageExam(Request $request, Exam $exam): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        $teacher = Teacher::where('user_id', $request->user()->id)->first();
        if (! $teacher) {
            throw new AppError('حساب معلم یافت نشد.', 403);
        }
        $assigned = ClassSubject::where('class_id', $exam->class_id)
            ->where('subject_id', $exam->subject_id)
            ->where('teacher_id', $teacher->id)
            ->exists();
        if (! $assigned) {
            throw new AppError('شما مجاز به مدیریت این آزمون نیستید.', 403);
        }
    }

    private function avg(array $list, ?string $key = null): float
    {
        if (! count($list)) {
            return 0;
        }
        $values = array_map(fn ($x) => (float) ($key ? $x[$key] : $x), $list);
        $sum = array_sum($values);

        return round($sum / count($list), 2);
    }

    /* ================= Terms ================= */

    public function listTerms(Request $request)
    {
        return response()->json(['success' => true, 'data' => AcademicTerm::orderByDesc('start_date')->get()]);
    }

    public function createTerm(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:100',
            'startDate' => 'required|date',
            'endDate' => 'required|date|after_or_equal:startDate',
            'isActive' => 'nullable|boolean',
        ]);
        $term = AcademicTerm::create($this->snake($data));
        AuditLogger::log($request, 'term.create', 'AcademicTerm', $term->id, $data);

        return response()->json(['success' => true, 'message' => 'سال تحصیلی ایجاد شد.', 'data' => $term], 201);
    }

    public function updateTerm(Request $request, $id)
    {
        $term = AcademicTerm::find($id);
        if (! $term) {
            throw new AppError('سال تحصیلی یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:100',
            'startDate' => 'sometimes|date',
            'endDate' => 'sometimes|date|after_or_equal:startDate',
            'isActive' => 'nullable|boolean',
        ]);
        $term->update($this->snake($data));
        AuditLogger::log($request, 'term.update', 'AcademicTerm', $term->id);

        return response()->json(['success' => true, 'message' => 'سال تحصیلی به‌روزرسانی شد.', 'data' => $term]);
    }

    public function deleteTerm(Request $request, $id)
    {
        $term = AcademicTerm::find($id);
        if (! $term) {
            throw new AppError('سال تحصیلی یافت نشد.', 404);
        }
        $term->delete();
        AuditLogger::log($request, 'term.delete', 'AcademicTerm', $id);

        return response()->json(['success' => true, 'message' => 'سال تحصیلی حذف شد.']);
    }

    public function setActiveTerm(Request $request, $id)
    {
        $term = AcademicTerm::find($id);
        if (! $term) {
            throw new AppError('سال تحصیلی یافت نشد.', 404);
        }
        DB::transaction(function () use ($term) {
            AcademicTerm::where('is_active', true)->update(['is_active' => false]);
            $term->update(['is_active' => true]);
        });
        AuditLogger::log($request, 'term.setActive', 'AcademicTerm', $term->id);

        return response()->json(['success' => true, 'message' => 'سال تحصیلی فعال شد.', 'data' => $term]);
    }

    /* ================= Exams ================= */

    public function listExams(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Exam::query();
        if ($request->query('termId')) {
            $query->where('term_id', $request->query('termId'));
        }
        if ($request->query('subjectId')) {
            $query->where('subject_id', $request->query('subjectId'));
        }
        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->query('classId')) {
            $query->where('class_id', $request->query('classId'));
        }

        $user = $request->user();
        if ($user->role === Constants::ROLES['teacher']) {
            $classIds = AuthorizationService::getTeacherClassIds($user->id);
            $query->whereIn('class_id', $classIds ?: [-1]);
        } elseif ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);
            $query->where('class_id', $self ? $self->class_id : -1);
        } elseif ($user->role === Constants::ROLES['parent']) {
            $children = Student::where('parent_id', $user->id)->pluck('class_id')->unique()->values()->all();
            $query->whereIn('class_id', $children ?: [-1]);
        }

        $count = (clone $query)->count();
        $rows = $query->with(['klass', 'subject', 'term'])
            ->orderByDesc('exam_date')
            ->offset($offset)->limit($limit)
            ->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function getExam(Request $request, $id)
    {
        $exam = Exam::with(['klass', 'subject', 'term'])->find($id);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        AuthorizationService::assertCanViewClass($request, $exam->class_id);

        return response()->json(['success' => true, 'data' => $exam]);
    }

    public function createExam(Request $request)
    {
        $data = $this->body([
            'termId' => 'nullable|integer',
            'title' => 'required|string|max:150',
            'description' => 'nullable|string|max:1000',
            'classId' => 'required|integer',
            'subjectId' => 'required|integer',
            'examType' => 'nullable|in:midterm,final,quiz,practical',
            'examDate' => 'required|date',
            'startTime' => 'nullable|string',
            'endTime' => 'nullable|string',
            'durationMinutes' => 'nullable|integer|min:5',
            'maxMarks' => 'nullable|numeric',
            'weight' => 'nullable|numeric',
            'status' => 'nullable|in:draft,published,in_progress,graded,finalized',
        ]);

        if ($request->user()->role !== Constants::ROLES['admin']) {
            $teacher = Teacher::where('user_id', $request->user()->id)->first();
            if (! $teacher) {
                throw new AppError('حساب معلم یافت نشد.', 403);
            }
            $assigned = ClassSubject::where('class_id', $data['classId'])
                ->where('subject_id', $data['subjectId'])
                ->where('teacher_id', $teacher->id)
                ->exists();
            if (! $assigned) {
                throw new AppError('شما مجاز به ایجاد آزمون برای این کلاس/درس نیستید.', 403);
            }
        }
        $exam = Exam::create(array_merge($this->snake($data), ['created_by' => $request->user()->id]));
        AuditLogger::log($request, 'exam.create', 'Exam', $exam->id, ['classId' => $exam->class_id, 'subjectId' => $exam->subject_id]);

        return response()->json(['success' => true, 'message' => 'آزمون ایجاد شد.', 'data' => $exam], 201);
    }

    public function updateExam(Request $request, $id)
    {
        $exam = Exam::find($id);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        $this->assertTeacherCanManageExam($request, $exam);
        $data = $this->body([
            'termId' => 'nullable|integer',
            'title' => 'sometimes|string|max:150',
            'description' => 'nullable|string|max:1000',
            'classId' => 'sometimes|integer',
            'subjectId' => 'sometimes|integer',
            'examType' => 'nullable|in:midterm,final,quiz,practical',
            'examDate' => 'sometimes|date',
            'startTime' => 'nullable|string',
            'endTime' => 'nullable|string',
            'durationMinutes' => 'nullable|integer|min:5',
            'maxMarks' => 'nullable|numeric',
            'weight' => 'nullable|numeric',
            'status' => 'nullable|in:draft,published,in_progress,graded,finalized',
        ]);
        $exam->update($this->snake($data));
        AuditLogger::log($request, 'exam.update', 'Exam', $exam->id);

        return response()->json(['success' => true, 'message' => 'آزمون به‌روزرسانی شد.', 'data' => $exam]);
    }

    public function deleteExam(Request $request, $id)
    {
        $exam = Exam::find($id);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        DB::transaction(function () use ($exam) {
            Grade::where('source', 'exam')->where('source_exam_id', $exam->id)->delete();
            $exam->delete();
        });
        AuditLogger::log($request, 'exam.delete', 'Exam', $id);

        return response()->json(['success' => true, 'message' => 'آزمون حذف شد.']);
    }

    public function publishExam(Request $request, $id)
    {
        $exam = Exam::find($id);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        $this->assertTeacherCanManageExam($request, $exam);
        $exam->update(['status' => 'published']);
        AuditLogger::log($request, 'exam.publish', 'Exam', $exam->id);

        return response()->json(['success' => true, 'message' => 'آزمون منتشر شد.', 'data' => $exam]);
    }

    /* ================= Exam results ================= */

    public function listExamResults(Request $request, $examId)
    {
        $exam = Exam::with('klass')->find($examId);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        AuthorizationService::assertCanViewClass($request, $exam->class_id);

        $query = ExamResult::with('student')->where('exam_id', $exam->id);
        $user = $request->user();
        if ($user->role === Constants::ROLES['student']) {
            $self = AuthorizationService::getStudentRecord($user->id);
            $query->where('student_id', $self ? $self->id : -1);
        } elseif ($user->role === Constants::ROLES['parent']) {
            $childIds = AuthorizationService::getParentChildIds($user->id);
            $query->whereIn('student_id', $childIds ?: [-1]);
        }
        $rows = $query->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function bulkEnterResults(Request $request)
    {
        $data = $this->body([
            'examId' => 'required|integer',
            'entries' => 'required|array|min:1',
            'entries.*.studentId' => 'required|integer',
            'entries.*.marks' => 'required|numeric|min:0|max:20',
            'entries.*.maxMarks' => 'nullable|numeric',
            'entries.*.comments' => 'nullable|string|max:500',
            'entries.*.basis' => 'nullable|string|max:120',
        ]);

        $exam = Exam::find($data['examId']);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        $this->assertTeacherCanManageExam($request, $exam);
        if ($exam->status === 'finalized') {
            throw new AppError('نتیجه‌ی این آزمون نهایی شده و قابل تغییر نیست.', 409);
        }

        $allowedIds = Student::where('class_id', $exam->class_id)->pluck('id')->map(fn ($v) => (string) $v)->all();
        $assessmentType = Constants::EXAM_TO_ASSESSMENT_TYPE[$exam->exam_type] ?? 'quiz';

        $results = [];
        DB::transaction(function () use ($data, $exam, $allowedIds, $assessmentType, $request, &$results) {
            foreach ($data['entries'] as $e) {
                if (! in_array((string) $e['studentId'], $allowedIds, true)) {
                    throw new AppError("دانش‌آموز {$e['studentId']} عضو کلاس این آزمون نیست.", 403);
                }
                $maxMarks = (float) ($e['maxMarks'] ?? $exam->max_marks ?? 20);
                $basis = $e['basis'] ?? (Constants::BASIS_BY_ASSESSMENT[$assessmentType] ?? null);
                $result = ExamResult::updateOrCreate(
                    ['exam_id' => $exam->id, 'student_id' => $e['studentId']],
                    [
                        'marks' => $e['marks'],
                        'max_marks' => $maxMarks,
                        'comments' => $e['comments'] ?? null,
                        'graded_by' => $request->user()->id,
                    ]
                );
                Grade::updateOrCreate(
                    [
                        'student_id' => $e['studentId'],
                        'subject_id' => $exam->subject_id,
                        'assessment_type' => $assessmentType,
                        'source' => 'exam',
                    ],
                    [
                        'class_id' => $exam->class_id,
                        'basis' => $basis,
                        'marks' => $e['marks'],
                        'max_marks' => $maxMarks,
                        'comments' => $e['comments'] ?? null,
                        'recorded_by' => $request->user()->id,
                        'source_exam_id' => $exam->id,
                    ]
                );
                $results[] = $result;
            }
            $exam->update(['status' => 'graded']);
        });

        AuditLogger::log($request, 'examResult.bulkEntry', 'ExamResult', $exam->id, ['count' => count($results)]);

        return response()->json(['success' => true, 'message' => count($results).' نمره ثبت شد.', 'data' => $results], 201);
    }

    public function updateResult(Request $request, $id)
    {
        $data = $this->body([
            'marks' => 'required|numeric|min:0|max:20',
            'maxMarks' => 'nullable|numeric',
            'comments' => 'nullable|string|max:500',
            'basis' => 'nullable|string|max:120',
            'reason' => 'nullable|string|max:500',
        ]);
        $result = ExamResult::find($id);
        if (! $result) {
            throw new AppError('نتیجه یافت نشد.', 404);
        }
        $exam = Exam::find($result->exam_id);
        $this->assertTeacherCanManageExam($request, $exam);

        $oldMarks = (float) $result->marks;
        $next = [
            'marks' => $data['marks'],
            'comments' => $data['comments'] ?? $result->comments,
        ];
        if (! empty($data['maxMarks'])) {
            $next['max_marks'] = $data['maxMarks'];
        }
        if (array_key_exists('basis', $data)) {
            $next['basis'] = $data['basis'] ?: null;
        }

        if ($result->is_finalized) {
            if ($request->user()->role !== Constants::ROLES['admin']) {
                throw new AppError('نتیجه‌ی نهایی‌شده فقط توسط مدیر قابل اصلاح است.', 403);
            }
            if (empty($data['reason'])) {
                throw new AppError('برای اصلاح نمره‌ی نهایی‌شده، دلیل اصلاح الزامی است.', 422);
            }
            GradeCorrection::create([
                'exam_result_id' => $result->id,
                'old_marks' => $oldMarks,
                'new_marks' => $data['marks'],
                'reason' => $data['reason'],
                'changed_by' => $request->user()->id,
            ]);
        }

        DB::transaction(function () use ($result, $exam, $next, $data, $request) {
            $result->update($next);
            $assessmentType = Constants::EXAM_TO_ASSESSMENT_TYPE[$exam->exam_type] ?? 'quiz';
            Grade::updateOrCreate(
                [
                    'student_id' => $result->student_id,
                    'subject_id' => $exam->subject_id,
                    'assessment_type' => $assessmentType,
                    'source' => 'exam',
                ],
                [
                    'class_id' => $exam->class_id,
                    'basis' => ($next['basis'] ?? null) ?: (Constants::BASIS_BY_ASSESSMENT[$assessmentType] ?? null),
                    'marks' => $data['marks'],
                    'max_marks' => (float) ($data['maxMarks'] ?? $exam->max_marks ?? 20),
                    'comments' => $data['comments'] ?? $result->comments,
                    'recorded_by' => $request->user()->id,
                    'source_exam_id' => $exam->id,
                ]
            );
        });
        AuditLogger::log($request, 'examResult.update', 'ExamResult', $result->id, ['oldMarks' => $oldMarks, 'newMarks' => $data['marks']]);

        return response()->json(['success' => true, 'message' => 'نمره به‌روزرسانی شد.', 'data' => $result]);
    }

    public function finalizeExam(Request $request, $id)
    {
        $exam = Exam::find($id);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        $this->assertTeacherCanManageExam($request, $exam);
        DB::transaction(function () use ($exam, $request) {
            ExamResult::where('exam_id', $exam->id)->where('is_finalized', false)->update([
                'is_finalized' => true,
                'finalized_by' => $request->user()->id,
                'finalized_at' => now(),
            ]);
            $exam->update(['status' => 'finalized']);
        });
        AuditLogger::log($request, 'exam.finalize', 'Exam', $exam->id);

        return response()->json(['success' => true, 'message' => 'نتایج آزمون نهایی شد.']);
    }

    public function listCorrections(Request $request, $examId)
    {
        $exam = Exam::find($examId);
        if (! $exam) {
            throw new AppError('آزمون یافت نشد.', 404);
        }
        AuthorizationService::assertCanViewClass($request, $exam->class_id);
        $resultIds = ExamResult::where('exam_id', $examId)->pluck('id')->all();
        $corrections = GradeCorrection::with('user:id,first_name,last_name')
            ->whereIn('exam_result_id', $resultIds ?: [-1])
            ->orderByDesc('created_at')
            ->limit(100)
            ->get();

        return response()->json(['success' => true, 'data' => $corrections]);
    }

    /* ================= Report cards, rankings, analytics ================= */

    private function studentSubjectData(int $studentId, $subjectId, $classId, $termId): array
    {
        $grades = Grade::where('student_id', $studentId)
            ->where('subject_id', $subjectId)
            ->where('class_id', $classId)
            ->where('source', '!=', 'exam')
            ->get();

        $examQuery = Exam::where('subject_id', $subjectId)->where('class_id', $classId);
        if ($termId) {
            $examQuery->where('term_id', $termId);
        }
        $examIds = $examQuery->pluck('id')->all();
        $results = $examIds
            ? ExamResult::with('exam')->where('student_id', $studentId)->whereIn('exam_id', $examIds)->get()
            : collect();

        $weighted = 0.0;
        $weightSum = 0.0;
        foreach ($results as $r) {
            $max = (float) ($r->max_marks ?? $r->exam->max_marks ?? 1);
            $w = (float) ($r->exam->weight ?? 100);
            $weighted += ((float) $r->marks / $max) * $w;
            $weightSum += $w;
        }
        $examsPct = $weightSum ? ($weighted / $weightSum) * 100 : null;
        $gradesPct = count($grades)
            ? (array_sum($grades->map(fn ($g) => (float) $g->marks / ((float) ($g->max_marks ?: 1)))->all()) / count($grades)) * 100
            : null;
        $parts = array_values(array_filter([$examsPct, $gradesPct], fn ($x) => $x !== null));
        $overall = $parts ? array_sum($parts) / count($parts) : null;

        $withComments = $grades->concat($results)->filter(fn ($x) => $x->comments)->sortByDesc('created_at');
        $latestComment = $withComments->first();

        return [
            'subjectId' => $subjectId,
            'gradesCount' => count($grades),
            'examsCount' => count($results),
            'examAverage' => $examsPct === null ? null : round($examsPct, 2),
            'gradeAverage' => $gradesPct === null ? null : round($gradesPct, 2),
            'overall' => $overall === null ? null : round($overall, 2),
            'comments' => $latestComment ? $latestComment->comments : null,
        ];
    }

    public function reportCard(Request $request, $studentId)
    {
        $termId = $request->query('termId') ? (int) $request->query('termId') : null;
        AuthorizationService::assertCanViewStudent($request, $studentId);

        $student = Student::with(['user:id,first_name,last_name', 'klass'])->find($studentId);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد.', 404);
        }

        $classSubjects = ClassSubject::with(['subject', 'teacher.user'])
            ->where('class_id', $student->class_id)
            ->get();

        $rows = [];
        foreach ($classSubjects as $cs) {
            $data = $this->studentSubjectData($studentId, $cs->subject_id, $student->class_id, $termId);
            $data['subject'] = $cs->subject;
            $data['teacher'] = $cs->teacher?->user;
            $rows[] = $data;
        }

        $classmates = Student::where('class_id', $student->class_id)->pluck('id')->all();
        $ranked = [];
        foreach ($classmates as $cId) {
            $parts = [];
            foreach ($classSubjects as $cs) {
                $d = $this->studentSubjectData($cId, $cs->subject_id, $student->class_id, $termId);
                if ($d['overall'] !== null) {
                    $parts[] = $d['overall'];
                }
            }
            $ranked[] = ['studentId' => $cId, 'average' => $parts ? array_sum($parts) / count($parts) : 0];
        }
        usort($ranked, fn ($a, $b) => $b['average'] <=> $a['average']);
        $rank = 0;
        foreach ($ranked as $i => $r) {
            if ((string) $r['studentId'] === (string) $studentId) {
                $rank = $i + 1;
                break;
            }
        }

        $valid = array_values(array_filter(array_column($rows, 'overall'), fn ($x) => $x !== null));

        return response()->json(['success' => true, 'data' => [
            'student' => $student,
            'subjects' => $rows,
            'overallAverage' => $valid ? round(array_sum($valid) / count($valid), 2) : null,
            'classRank' => $rank,
            'classSize' => count($ranked),
        ]]);
    }

    public function classReportCard(Request $request)
    {
        $classId = (int) $request->query('classId');
        $termId = $request->query('termId') ? (int) $request->query('termId') : null;
        if (! $classId) {
            throw new AppError('شناسه کلاس الزامی است.', 400);
        }
        AuthorizationService::assertCanViewClass($request, $classId);

        $klass = SchoolClass::find($classId);
        if (! $klass) {
            throw new AppError('کلاس یافت نشد.', 404);
        }

        $students = Student::with('user:id,first_name,last_name')->where('class_id', $classId)->orderBy('id')->get();
        if (! count($students)) {
            return response()->json(['success' => true, 'data' => ['classId' => $klass->id, 'className' => $klass->class_name, 'subjects' => [], 'students' => []]]);
        }

        $classSubjects = ClassSubject::with(['subject', 'teacher.user'])->where('class_id', $classId)->orderBy('id')->get();
        $studentIds = $students->pluck('id')->all();
        $subjectIds = $classSubjects->pluck('subject_id')->all();

        $gradeWhere = ['class_id' => $classId, 'source' => ['!=', 'exam']];
        $gradeWhere['student_id'] = ['in' => $studentIds];
        if ($subjectIds) {
            $gradeWhere['subject_id'] = ['in' => $subjectIds];
        }
        $grades = Grade::where('class_id', $classId)
            ->where('source', '!=', 'exam')
            ->whereIn('student_id', $studentIds)
            ->when($subjectIds, fn ($q) => $q->whereIn('subject_id', $subjectIds))
            ->get();

        $examQuery = Exam::where('class_id', $classId);
        if ($subjectIds) {
            $examQuery->whereIn('subject_id', $subjectIds);
        }
        if ($termId) {
            $examQuery->where('term_id', $termId);
        }
        $examIds = $examQuery->pluck('id')->all();
        $results = $examIds
            ? ExamResult::with('exam')->whereIn('student_id', $studentIds)->whereIn('exam_id', $examIds)->get()
            : collect();

        $subjectMeta = $classSubjects->map(fn ($cs) => [
            'subjectId' => $cs->subject_id,
            'subjectName' => $cs->subject?->subject_name,
            'teacherName' => $cs->teacher?->user ? trim(($cs->teacher->user->first_name ?? '').' '.($cs->teacher->user->last_name ?? '')) : null,
        ]);

        $gradesByKey = [];
        foreach ($grades as $g) {
            $gradesByKey[$g->student_id.':'.$g->subject_id][] = $g;
        }
        $resultsByKey = [];
        foreach ($results as $r) {
            $resultsByKey[$r->student_id.':'.$r->exam->subject_id][] = $r;
        }

        $studentRows = $students->map(function ($s) use ($classSubjects, $gradesByKey, $resultsByKey) {
            $rows = $classSubjects->map(function ($cs) use ($s, $gradesByKey, $resultsByKey) {
                $key = $s->id.':'.$cs->subject_id;
                $sg = $gradesByKey[$key] ?? [];
                $sr = $resultsByKey[$key] ?? [];

                $weighted = 0.0;
                $weightSum = 0.0;
                foreach ($sr as $r) {
                    $max = (float) ($r->max_marks ?? $r->exam->max_marks ?? 1);
                    $w = (float) ($r->exam->weight ?? 100);
                    $weighted += ((float) $r->marks / $max) * $w;
                    $weightSum += $w;
                }
                $examsPct = $weightSum ? ($weighted / $weightSum) * 100 : null;
                $gradesPct = count($sg)
                    ? (array_sum(array_map(fn ($g) => (float) $g->marks / ((float) ($g->max_marks ?: 1)), $sg)) / count($sg)) * 100
                    : null;
                $parts = array_values(array_filter([$examsPct, $gradesPct], fn ($x) => $x !== null));
                $overall = $parts ? array_sum($parts) / count($parts) : null;

                $all = collect(array_merge($sg, $sr))->sortByDesc('created_at');
                $latest = $all->first(fn ($x) => $x->comments);

                return [
                    'subjectId' => $cs->subject_id,
                    'subjectName' => $cs->subject?->subject_name,
                    'teacherName' => $cs->teacher?->user ? trim(($cs->teacher->user->first_name ?? '').' '.($cs->teacher->user->last_name ?? '')) : null,
                    'gradesCount' => count($sg),
                    'examsCount' => count($sr),
                    'examAverage' => $examsPct === null ? null : round($examsPct, 2),
                    'gradeAverage' => $gradesPct === null ? null : round($gradesPct, 2),
                    'overall' => $overall === null ? null : round($overall, 2),
                    'comments' => $latest ? $latest->comments : null,
                ];
            });
            $valid = array_values(array_filter($rows->pluck('overall')->all(), fn ($x) => $x !== null));

            return [
                'studentId' => $s->id,
                'studentName' => trim(($s->user->first_name ?? '').' '.($s->user->last_name ?? '')),
                'overallAverage' => $valid ? round(array_sum($valid) / count($valid), 2) : null,
                'subjects' => $rows,
            ];
        });

        $sorted = $studentRows->sortByDesc(fn ($x) => $x['overallAverage'] ?? -1)->values()->all();
        $prevAvg = null;
        $prevRank = 0;
        foreach ($sorted as $i => $x) {
            if ($x['overallAverage'] === null) {
                $sorted[$i]['rank'] = null;
                continue;
            }
            if ($prevAvg !== null && abs((float) $x['overallAverage'] - (float) $prevAvg) < 1e-9) {
                $sorted[$i]['rank'] = $prevRank;
            } else {
                $sorted[$i]['rank'] = $i + 1;
                $prevAvg = $x['overallAverage'];
                $prevRank = $sorted[$i]['rank'];
            }
        }

        return response()->json(['success' => true, 'data' => [
            'classId' => $klass->id,
            'className' => $klass->class_name,
            'grade' => $klass->grade,
            'subjects' => $subjectMeta,
            'students' => $sorted,
        ]]);
    }

    public function rankings(Request $request)
    {
        $classId = $request->query('classId');
        $termId = $request->query('termId');
        AuthorizationService::assertCanViewClass($request, $classId);

        $students = Student::with('user:id,first_name,last_name')->where('class_id', $classId)->get();
        $subjects = ClassSubject::where('class_id', $classId)->get();

        $list = [];
        foreach ($students as $s) {
            $parts = [];
            foreach ($subjects as $cs) {
                $d = $this->studentSubjectData($s->id, $cs->subject_id, $classId, $termId);
                if ($d['overall'] !== null) {
                    $parts[] = $d['overall'];
                }
            }
            $list[] = [
                'studentId' => $s->id,
                'studentName' => trim(($s->user->first_name ?? '').' '.($s->user->last_name ?? '')),
                'average' => $parts ? round(array_sum($parts) / count($parts), 2) : null,
            ];
        }
        usort($list, fn ($a, $b) => ($b['average'] ?? -1) <=> ($a['average'] ?? -1));

        $prevAvg = null;
        $prevRank = 0;
        foreach ($list as $i => $x) {
            if ($x['average'] === null) {
                $list[$i]['rank'] = null;
                continue;
            }
            if ($prevAvg !== null && abs((float) $x['average'] - (float) $prevAvg) < 1e-9) {
                $list[$i]['rank'] = $prevRank;
            } else {
                $list[$i]['rank'] = $i + 1;
                $prevAvg = $x['average'];
                $prevRank = $list[$i]['rank'];
            }
        }

        return response()->json(['success' => true, 'data' => $list]);
    }

    public function analytics(Request $request)
    {
        $classId = $request->query('classId');
        AuthorizationService::assertCanViewClass($request, $classId);

        $subjects = ClassSubject::with('subject')->where('class_id', $classId)->get();

        $perSubject = [];
        foreach ($subjects as $cs) {
            $grades = Grade::where('class_id', $classId)->where('subject_id', $cs->subject_id)->get();
            $examIds = Exam::where('class_id', $classId)->where('subject_id', $cs->subject_id)->pluck('id')->all();
            $results = $examIds ? ExamResult::with('exam')->whereIn('exam_id', $examIds)->get() : collect();

            $pcts = [];
            foreach ($grades as $g) {
                $pcts[] = ((float) $g->marks / ((float) ($g->max_marks ?: 1))) * 100;
            }
            foreach ($results as $r) {
                $pcts[] = ((float) $r->marks / ((float) ($r->max_marks ?? $r->exam->max_marks ?? 1))) * 100;
            }

            $perSubject[] = [
                'subjectId' => $cs->subject_id,
                'subjectName' => $cs->subject?->subject_name,
                'average' => $this->avg($pcts),
                'count' => count($pcts),
                'distribution' => [
                    'excellent' => count(array_filter($pcts, fn ($p) => $p >= 90)),
                    'good' => count(array_filter($pcts, fn ($p) => $p >= 75 && $p < 90)),
                    'average' => count(array_filter($pcts, fn ($p) => $p >= 60 && $p < 75)),
                    'weak' => count(array_filter($pcts, fn ($p) => $p < 60)),
                ],
            ];
        }

        $terms = AcademicTerm::orderBy('start_date')->get();
        $trends = [];
        foreach ($terms as $t) {
            $examIds = Exam::where('class_id', $classId)->where('term_id', $t->id)->pluck('id')->all();
            $results = $examIds ? ExamResult::with('exam')->whereIn('exam_id', $examIds)->get() : collect();
            $pcts = $results->map(fn ($r) => ((float) $r->marks / ((float) ($r->max_marks ?? $r->exam->max_marks ?? 1))) * 100)->all();
            $trends[] = ['termId' => $t->id, 'termName' => $t->name, 'average' => $this->avg($pcts), 'count' => count($pcts)];
        }

        return response()->json(['success' => true, 'data' => ['perSubject' => $perSubject, 'trends' => $trends]]);
    }
}
