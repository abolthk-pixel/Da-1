<?php

namespace App\Http\Controllers\Api;

use App\Models\AcademicTerm;
use App\Models\Album;
use App\Models\Article;
use App\Models\ArticleBookmark;
use App\Models\ArticleComment;
use App\Models\ArticleReaction;
use App\Models\Assignment;
use App\Models\Attendance;
use App\Models\Book;
use App\Models\BookCopy;
use App\Models\Bus;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\ConversationMessage;
use App\Models\Driver;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Expense;
use App\Models\Fine;
use App\Models\FuelLog;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Loan;
use App\Models\MaintenanceRecord;
use App\Models\MediaComment;
use App\Models\MediaFavorite;
use App\Models\MediaItem;
use App\Models\Payment;
use App\Models\Reservation;
use App\Models\Scholarship;
use App\Models\SchoolClass;
use App\Models\SchoolSettings;
use App\Models\Student;
use App\Models\StudentTransportAssignment;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Http\Request;

class ReportController extends ApiController
{
    /** Generic CSV export (students | grades | attendance) with UTF-8 BOM. */
    public function exportData(Request $request)
    {
        $type = $request->query('type');
        $user = $request->user();
        $classIds = $user->role === Constants::ROLES['teacher']
            ? AuthorizationService::getTeacherClassIds($user->id)
            : null;

        $rows = [];
        $fields = [];

        if ($type === 'students') {
            $students = Student::with('klass:id,class_name')
                ->when($classIds !== null, fn ($q) => $q->whereIn('class_id', $classIds ?: [-1]))
                ->get();
            foreach ($students as $s) {
                $rows[] = [
                    'studentId' => $s->student_id,
                    'class' => $s->klass?->class_name,
                    'status' => $s->status,
                    'enrollmentDate' => $s->getRawOriginal('enrollment_date'),
                    'gender' => $s->gender,
                ];
            }
            $fields = ['studentId', 'class', 'status', 'enrollmentDate', 'gender'];
        } elseif ($type === 'grades') {
            $grades = Grade::with(['subject', 'student'])
                ->when($classIds !== null, fn ($q) => $q->whereIn('class_id', $classIds ?: [-1]))
                ->get();
            foreach ($grades as $g) {
                $rows[] = [
                    'studentId' => $g->student?->student_id,
                    'subject' => $g->subject?->subject_name,
                    'assessmentType' => $g->assessment_type,
                    'marks' => $g->marks,
                    'maxMarks' => $g->max_marks,
                ];
            }
            $fields = ['studentId', 'subject', 'assessmentType', 'marks', 'maxMarks'];
        } elseif ($type === 'attendance') {
            $records = Attendance::with('student')
                ->when($classIds !== null, fn ($q) => $q->whereIn('class_id', $classIds ?: [-1]))
                ->get();
            foreach ($records as $r) {
                $rows[] = [
                    'studentId' => $r->student?->student_id,
                    'date' => $r->getRawOriginal('attendance_date'),
                    'status' => $r->status,
                ];
            }
            $fields = ['studentId', 'date', 'status'];
        } else {
            throw new AppError('نوع خروجی نامعتبر است. (students | grades | attendance)', 400);
        }

        AuditLogger::log($request, 'report.export', (string) $type, null, ['rows' => count($rows)]);

        $csv = "\xEF\xBB\xBF"; // UTF-8 BOM so Excel renders Persian correctly
        $fp = fopen('php://temp', 'r+');
        fputcsv($fp, $fields);
        foreach ($rows as $row) {
            fputcsv($fp, $row);
        }
        rewind($fp);
        $csv .= stream_get_contents($fp);
        fclose($fp);

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$type.'-export-'.time().'.csv"',
        ]);
    }

    /** Class averages (preserved shape for older clients). */
    public function classPerformance(Request $request)
    {
        $user = $request->user();
        $scoped = $user->role === Constants::ROLES['admin'] ? null : AuthorizationService::getTeacherClassIds($user->id);

        $classes = SchoolClass::query()
            ->withCount(['students as student_count'])
            ->when($scoped !== null, fn ($q) => $q->whereIn('id', $scoped ?: [-1]))
            ->orderBy('grade', 'ASC')
            ->orderBy('class_name', 'ASC')
            ->get();

        $rows = [];
        foreach ($classes as $c) {
            $grades = Grade::where('class_id', $c->id)->get(['marks']);
            $avg = $grades->count()
                ? array_sum($grades->pluck('marks')->map(fn ($m) => (float) $m)->all()) / $grades->count()
                : 0;
            $rows[] = [
                'classId' => $c->id,
                'className' => $c->class_name,
                'average' => round($avg, 2),
                'gradeCount' => $grades->count(),
            ];
        }

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function studentProgress(Request $request)
    {
        $studentId = $request->query('studentId');
        if (! $studentId) {
            throw new AppError('شناسه دانش‌آموز الزامی است.', 400);
        }
        AuthorizationService::assertCanViewStudent($request, $studentId);
        $grades = Grade::with('subject')
            ->where('student_id', $studentId)
            ->orderBy('recorded_date', 'ASC')
            ->get();

        return response()->json(['success' => true, 'data' => $grades]);
    }

    public function gradeDistribution(Request $request)
    {
        $user = $request->user();
        $scoped = $user->role === Constants::ROLES['admin'] ? null : AuthorizationService::getTeacherClassIds($user->id);

        $q = Grade::query();
        if ($scoped !== null) {
            $q->whereIn('class_id', $scoped ?: [-1]);
        }

        $dist = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0];
        foreach ($q->get(['marks', 'max_marks']) as $g) {
            $max = (float) ($g->max_marks ?: 1);
            $pct = $max > 0 ? ((float) $g->marks / $max) * 100 : 0;
            if ($pct >= 90) {
                $dist['A']++;
            } elseif ($pct >= 75) {
                $dist['B']++;
            } elseif ($pct >= 60) {
                $dist['C']++;
            } elseif ($pct >= 50) {
                $dist['D']++;
            } else {
                $dist['F']++;
            }
        }

        return response()->json(['success' => true, 'data' => $dist]);
    }

    /* =========================================================================
     * Report-page analytics — shapes match frontend/src/api/reports.ts exactly.
     * ========================================================================= */

    /** null = admin sees everything; otherwise teacher's class ids. */
    private function scopedClassIds(Request $request): ?array
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return null;
        }

        return AuthorizationService::getTeacherClassIds($request->user()->id);
    }

    /** Term start/end dates, used to filter grade-based stats by recorded_date. */
    private function termDateRange($termId): ?array
    {
        if (! $termId) {
            return null;
        }
        $term = AcademicTerm::find($termId);

        return $term ? [$term->start_date, $term->end_date] : null;
    }

    /** Amounts are stored in toman; keep the same rounding as FinanceController. */
    private function money($v): float
    {
        return round(((float) ($v ?? 0)) * 100) / 100;
    }

    private function studentName(Student $s): string
    {
        return trim(($s->user->first_name ?? '').' '.($s->user->last_name ?? ''));
    }

    /** The grade query used by all academic report stats, with role+filters. */
    private function scopedGrades(Request $request, array $with = []): \Illuminate\Database\Eloquent\Builder
    {
        $scoped = $this->scopedClassIds($request);
        $range = $this->termDateRange($request->query('termId'));

        return Grade::with($with)
            ->when($scoped !== null, fn ($q) => $q->whereIn('class_id', $scoped ?: [-1]))
            ->when($request->query('classId'), fn ($q, $v) => $q->where('class_id', $v))
            ->when($request->query('subjectId'), fn ($q, $v) => $q->where('subject_id', $v))
            ->when($range, fn ($q, $r) => $q->whereBetween('recorded_date', $r));
    }

    public function academicSummary(Request $request)
    {
        $settings = SchoolSettings::first();
        $gradingMax = (float) ($settings->grading_max ?? 20);
        $passingScore = (float) ($settings->passing_score ?? 50);

        $grades = $this->scopedGrades($request)->get(['id', 'student_id', 'subject_id', 'class_id', 'marks', 'max_marks']);

        // Class averages
        $classNames = SchoolClass::pluck('class_name', 'id');
        $classAverages = [];
        foreach ($grades->groupBy('class_id') as $classId => $rows) {
            $classAverages[] = [
                'classId' => (int) $classId,
                'className' => $classNames[$classId] ?? '—',
                'average' => $rows->isNotEmpty() ? round($rows->avg('marks'), 2) : null,
                'gradeCount' => $rows->count(),
            ];
        }
        usort($classAverages, fn ($a, $b) => $a['classId'] <=> $b['classId']);

        // Subject averages
        $subjectNames = Subject::pluck('subject_name', 'id');
        $subjectAverages = [];
        foreach ($grades->groupBy('subject_id') as $subjectId => $rows) {
            $subjectAverages[] = [
                'subjectId' => (int) $subjectId,
                'subjectName' => $subjectNames[$subjectId] ?? '—',
                'average' => $rows->isNotEmpty() ? round($rows->avg('marks'), 2) : null,
                'gradeCount' => $rows->count(),
            ];
        }
        usort($subjectAverages, fn ($a, $b) => $a['subjectId'] <=> $b['subjectId']);

        // Distribution + overall
        $dist = ['A' => 0, 'B' => 0, 'C' => 0, 'D' => 0, 'F' => 0];
        $passing = 0;
        foreach ($grades as $g) {
            $max = (float) ($g->max_marks ?: 1);
            $pct = $max > 0 ? ((float) $g->marks / $max) * 100 : 0;
            if ($pct >= 90) {
                $dist['A']++;
            } elseif ($pct >= 75) {
                $dist['B']++;
            } elseif ($pct >= 60) {
                $dist['C']++;
            } elseif ($pct >= 50) {
                $dist['D']++;
            } else {
                $dist['F']++;
            }
            if ($pct >= $passingScore) {
                $passing++;
            }
        }
        $total = $grades->count();

        return response()->json(['success' => true, 'data' => [
            'classAverages' => $classAverages,
            'subjectAverages' => $subjectAverages,
            'gradeDistribution' => $dist,
            'overall' => [
                'totalGrades' => $total,
                'passing' => $passing,
                'passRate' => $total ? round($passing / $total * 100, 1) : null,
                'passingScore' => $passingScore,
                'gradingMax' => $gradingMax,
            ],
            'termId' => $request->query('termId') ? (int) $request->query('termId') : null,
        ]]);
    }

    public function studentPerformance(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);
        $gradingMax = (float) (SchoolSettings::first()->grading_max ?? 20);

        $grades = $this->scopedGrades($request, ['student.user'])->get(['student_id', 'class_id', 'marks', 'max_marks']);
        $classNames = SchoolClass::pluck('class_name', 'id');

        $byStudent = [];
        foreach ($grades as $g) {
            $id = (int) $g->student_id;
            if (! isset($byStudent[$id])) {
                $byStudent[$id] = ['student' => $g->student, 'className' => $classNames[$g->class_id] ?? null, 'sum' => 0.0, 'count' => 0];
            }
            $max = (float) ($g->max_marks ?: 1);
            $byStudent[$id]['sum'] += $max > 0 ? ((float) $g->marks / $max) : 0;
            $byStudent[$id]['count']++;
        }

        $rows = [];
        foreach ($byStudent as $id => $r) {
            $rows[] = [
                'studentId' => $id,
                'studentCode' => $r['student']->student_id ?? '',
                'studentName' => $r['student'] ? $this->studentName($r['student']) : '—',
                'className' => $r['className'],
                // Same 0..gradingMax scale as the class/subject averages above:
                // ratio-of-marks × gradingMax (all seeded grades use max=20, so
                // this equals the plain average of marks).
                'average' => $r['count'] ? round(($r['sum'] / $r['count']) * $gradingMax, 2) : null,
                'gradeCount' => $r['count'],
                'rank' => null,
            ];
        }

        $sort = $request->query('sort', 'average');
        if ($sort === 'name') {
            usort($rows, fn ($a, $b) => strcmp($a['studentName'], $b['studentName']));
        } elseif ($sort === 'gradeCount') {
            usort($rows, fn ($a, $b) => $b['gradeCount'] <=> $a['gradeCount']);
        } else {
            usort($rows, fn ($a, $b) => ($b['average'] ?? -1) <=> ($a['average'] ?? -1));
        }

        foreach ($rows as $i => &$r) {
            $r['rank'] = $i + 1;
        }
        unset($r);

        $count = count($rows);
        $pageRows = array_slice($rows, $offset, $limit);

        return response()->json(Helpers::paginated($pageRows, $count, $page, $limit));
    }

    public function examResults(Request $request)
    {
        $scoped = $this->scopedClassIds($request);

        $results = ExamResult::query()
            ->join('exams', 'exam_results.exam_id', '=', 'exams.id')
            ->join('students', 'exam_results.student_id', '=', 'students.id')
            ->join('users', 'students.user_id', '=', 'users.id')
            ->when($scoped !== null, fn ($q) => $q->whereIn('exams.class_id', $scoped ?: [-1]))
            ->when($request->query('classId'), fn ($q, $v) => $q->where('exams.class_id', $v))
            ->when($request->query('subjectId'), fn ($q, $v) => $q->where('exams.subject_id', $v))
            ->when($request->query('termId'), fn ($q, $v) => $q->where('exams.term_id', $v))
            ->leftJoin('subjects', 'exams.subject_id', '=', 'subjects.id')
            ->leftJoin('classes', 'exams.class_id', '=', 'classes.id')
            ->select([
                'exam_results.*', 'exams.title as exam_title', 'exams.exam_type', 'exams.exam_date',
                'students.student_id as student_code', 'students.class_id as student_class_id',
                'users.first_name', 'users.last_name', 'subjects.subject_name', 'classes.class_name',
            ])
            ->orderByDesc('exams.exam_date')
            ->get();

        $rows = $results->map(function ($r) {
            $max = (float) ($r->max_marks ?: 1);

            return [
                'examResultId' => $r->id,
                'examId' => $r->exam_id,
                'examTitle' => $r->exam_title,
                'subjectName' => $r->subject_name ?? '—',
                'className' => $r->class_name ?? '—',
                'examType' => $r->exam_type,
                'examTypeLabel' => Constants::EXAM_TYPE_LABEL[$r->exam_type] ?? $r->exam_type,
                'examDate' => $r->exam_date,
                'studentId' => $r->student_id,
                'studentCode' => $r->student_code,
                'studentName' => trim(($r->first_name ?? '').' '.($r->last_name ?? '')),
                'marks' => $r->marks,
                'maxMarks' => $max,
                'percentage' => $max > 0 ? round(((float) $r->marks / $max) * 100, 1) : 0,
                'isFinalized' => (bool) $r->is_finalized,
                'comments' => $r->comments,
            ];
        });

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function attendanceReport(Request $request)
    {
        $scoped = $this->scopedClassIds($request);
        $range = $this->termDateRange($request->query('termId'));

        $records = Attendance::query()
            ->when($scoped !== null, fn ($q) => $q->whereIn('class_id', $scoped ?: [-1]))
            ->when($request->query('classId'), fn ($q, $v) => $q->where('class_id', $v))
            ->when($range, fn ($q, $r) => $q->whereBetween('attendance_date', $r))
            ->get(['student_id', 'status']);

        $summary = ['present' => 0, 'absent' => 0, 'leave' => 0, 'total' => 0];
        $byStudent = [];
        foreach ($records as $r) {
            $summary[$r->status] = ($summary[$r->status] ?? 0) + 1;
            $summary['total']++;
            $id = (int) $r->student_id;
            if (! isset($byStudent[$id])) {
                $byStudent[$id] = ['present' => 0, 'absent' => 0, 'leave' => 0, 'total' => 0];
            }
            $byStudent[$id][$r->status]++;
            $byStudent[$id]['total']++;
        }

        $students = Student::with('user:id,first_name,last_name')->whereIn('id', array_keys($byStudent) ?: [-1])->get()->keyBy('id');
        $rows = [];
        foreach ($byStudent as $id => $c) {
            $s = $students[$id] ?? null;
            $rows[] = [
                'studentId' => $id,
                'studentName' => $s ? trim(($s->user->first_name ?? '').' '.($s->user->last_name ?? '')) : '—',
                'studentCode' => $s->student_id ?? '',
                'present' => $c['present'],
                'absent' => $c['absent'],
                'leave' => $c['leave'],
                'total' => $c['total'],
                'attendanceRate' => $c['total'] ? round($c['present'] / $c['total'] * 100, 1) : null,
            ];
        }
        usort($rows, fn ($a, $b) => ($b['attendanceRate'] ?? -1) <=> ($a['attendanceRate'] ?? -1));

        return response()->json(['success' => true, 'data' => [
            'summary' => $summary,
            'students' => $rows,
        ]]);
    }

    public function assignmentPerformance(Request $request)
    {
        $scoped = $this->scopedClassIds($request);

        $assignments = Assignment::query()
            ->leftJoin('subjects', 'assignments.subject_id', '=', 'subjects.id')
            ->leftJoin('classes', 'assignments.class_id', '=', 'classes.id')
            ->when($scoped !== null, fn ($q) => $q->whereIn('assignments.class_id', $scoped ?: [-1]))
            ->when($request->query('classId'), fn ($q, $v) => $q->where('assignments.class_id', $v))
            ->when($request->query('subjectId'), fn ($q, $v) => $q->where('assignments.subject_id', $v))
            ->select(['assignments.*', 'subjects.subject_name', 'classes.class_name'])
            ->orderByDesc('assignments.due_date')
            ->get();

        $subs = Submission::whereIn('assignment_id', $assignments->pluck('id') ?: [-1])->get(['assignment_id', 'status', 'grade']);
        $byAssignment = $subs->groupBy('assignment_id');

        $rows = $assignments->map(function ($a) use ($byAssignment) {
            $list = $byAssignment[$a->id] ?? collect();
            $submitted = $list->whereIn('status', ['submitted', 'late'])->count();
            $late = $list->where('status', 'late')->count();
            $graded = $list->reject(fn ($s) => $s->grade === null)->count();
            $avg = null;
            if ($graded) {
                $avg = round($graded ? $list->whereNotNull('grade')->avg('grade') : 0, 2);
            }

            return [
                'assignmentId' => $a->id,
                'title' => $a->title,
                'subjectName' => $a->subject_name ?? '—',
                'className' => $a->class_name ?? '—',
                'dueDate' => $a->due_date,
                'submitted' => $submitted,
                'late' => $late,
                'onTime' => max($submitted - $late, 0),
                'graded' => $graded,
                'averageGrade' => $avg,
            ];
        });

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /* ============================ Finance ============================ */

    /** Student ids the current user may see (admin/teacher see all students). */
    private function scopedStudentIds(Request $request): ?array
    {
        $role = $request->user()->role;
        if ($role === Constants::ROLES['admin'] || $role === Constants::ROLES['teacher']) {
            $classIds = $role === Constants::ROLES['teacher'] ? AuthorizationService::getTeacherClassIds($request->user()->id) : null;
            $ids = Student::when($classIds !== null, fn ($q) => $q->whereIn('class_id', $classIds ?: [-1]))->pluck('id')->all();

            return $ids ?: [-1];
        }
        if ($role === Constants::ROLES['parent']) {
            $ids = Student::where('parent_id', $request->user()->id)->pluck('id')->all();

            return $ids ?: [-1];
        }
        $sid = Student::where('user_id', $request->user()->id)->value('id');

        return $sid ? [$sid] : [-1];
    }

    public function financeSummary(Request $request)
    {
        $user = $request->user();
        $studentIds = $this->scopedStudentIds($request);
        $isAdmin = $user->role === Constants::ROLES['admin'];
        $settings = SchoolSettings::first();

        $year = (int) ($request->query('year') ?: date('Y'));
        $start = $year.'-01-01';
        $end = $year.'-12-31';

        $yearPayments = Payment::whereBetween('paid_at', [$start, $end])->whereIn('student_id', $studentIds)->get(['type', 'amount']);
        $revenue = $yearPayments->where('type', 'payment')->sum('amount');
        $refunds = $yearPayments->where('type', 'refund')->sum('amount');
        $expenses = $isAdmin ? (float) Expense::whereBetween('expense_date', [$start, $end])->sum('amount') : 0;

        $allPayments = Payment::whereIn('student_id', $studentIds)->get(['type', 'amount', 'paid_at']);
        $collectedAllTime = $allPayments->where('type', 'payment')->sum('amount');

        $invoices = Invoice::whereIn('student_id', $studentIds)
            ->whereIn('status', ['issued', 'partial', 'paid', 'overdue'])
            ->get(['amount', 'discount_amount', 'status']);
        $tuitionBilled = $invoices->sum(fn ($i) => ((float) $i->amount) - ((float) $i->discount_amount));
        $discounts = (float) Invoice::whereIn('student_id', $studentIds)->whereIn('status', ['issued', 'partial', 'paid', 'overdue'])->sum('discount_amount');

        $open = $invoices->reject(fn ($i) => $i->status === 'paid');            $scholarshipsFixed = (float) Scholarship::where('type', 'fixed')->sum('value');

        // Monthly buckets (Gregorian, matches FinanceController::reports)
        $faMonths = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
        $monthlyRevenue = [];
        $monthlyExpenses = [];
        $expenseRows = $isAdmin
            ? Expense::whereBetween('expense_date', [$start, $end])->get(['amount', 'expense_date'])
            : collect();
        for ($m = 0; $m < 12; $m++) {
            $idx = $m + 1;
            $monthlyRevenue[] = [
                'month' => $faMonths[$m],
                'value' => $this->money($yearPayments->where('type', 'payment')->filter(fn ($p) => (int) date('n', strtotime($p->paid_at)) === $idx)->sum('amount')),
            ];
            $monthlyExpenses[] = [
                'month' => $faMonths[$m],
                'value' => $this->money($expenseRows->filter(fn ($e) => (int) date('n', strtotime($e->expense_date)) === $idx)->sum('amount')),
            ];
        }

        return response()->json(['success' => true, 'data' => [
            'year' => $year,
            'currency' => $settings->currency ?? 'تومان',
            'currencySymbol' => $settings->currency_symbol ?? 'تومان',
            'revenue' => $this->money($revenue),
            'refunds' => $this->money($refunds),
            'expenses' => $this->money($expenses),
            'netCash' => $this->money($revenue - $refunds - $expenses),
            'tuitionBilled' => $this->money($tuitionBilled),
            'discounts' => $this->money($discounts),
            'scholarshipsFixed' => $this->money($scholarshipsFixed),
            'collectedAllTime' => $this->money($collectedAllTime),
            'outstanding' => $this->money($open->sum(fn ($i) => ((float) $i->amount) - ((float) $i->discount_amount))),
            'outstandingInvoices' => $open->count(),
            'monthlyRevenue' => $monthlyRevenue,
            'monthlyExpenses' => $monthlyExpenses,
        ]]);
    }

    public function financePayments(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);
        $studentIds = $this->scopedStudentIds($request);

        $q = Payment::with(['student.user:id,first_name,last_name'])
            ->whereIn('student_id', $studentIds)
            ->orderByDesc('paid_at');
        $count = (clone $q)->count();
        $rows = $q->offset($offset)->limit($limit)->get()->map(function ($p) {
            return [
                'id' => $p->id,
                'receiptNo' => $p->receipt_no,
                'type' => $p->type,
                'amount' => $this->money($p->amount),
                'paidAt' => $p->paid_at,
                'Student' => $p->student ? [
                    'User' => [
                        'firstName' => $p->student->user->first_name ?? '',
                        'lastName' => $p->student->user->last_name ?? '',
                    ],
                ] : null,
            ];
        });

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function financeOutstanding(Request $request)
    {
        $studentIds = $this->scopedStudentIds($request);
        $open = Invoice::whereIn('student_id', $studentIds)
            ->whereIn('status', ['issued', 'partial', 'overdue'])
            ->get(['student_id', 'amount', 'discount_amount', 'status', 'due_date']);

        $students = Student::with(['user:id,first_name,last_name', 'klass:id,class_name'])
            ->whereIn('id', $open->pluck('student_id')->unique() ?: [-1])->get()->keyBy('id');

        $rows = [];
        foreach ($open->groupBy('student_id') as $studentId => $list) {
            $s = $students[$studentId] ?? null;
            $due = $list->sum(fn ($i) => ((float) $i->amount) - ((float) $i->discount_amount));
            $rows[] = [
                'studentId' => (int) $studentId,
                'studentCode' => $s->student_id ?? '',
                'studentName' => $s ? trim(($s->user->first_name ?? '').' '.($s->user->last_name ?? '')) : '—',
                'className' => $s->klass->class_name ?? null,
                'openInvoices' => $list->count(),
                'due' => $this->money($due),
                'overdue' => $list->contains(fn ($i) => $i->status === 'overdue' || ($i->due_date && $i->due_date < date('Y-m-d'))),
            ];
        }
        usort($rows, fn ($a, $b) => $b['due'] <=> $a['due']);

        return response()->json(['success' => true, 'data' => $rows]);
    }

    /* ============================ Library ============================ */

    public function librarySummary()
    {
        $copies = BookCopy::get(['status']);
        $loans = Loan::get(['status']);
        $popular = Loan::query()
            ->join('book_copies', 'loans.copy_id', '=', 'book_copies.id')
            ->join('books', 'book_copies.book_id', '=', 'books.id')
            ->selectRaw('books.id, books.title, COUNT(loans.id) as loan_count')
            ->groupBy('books.id', 'books.title')
            ->orderByDesc('loan_count')
            ->limit(5)
            ->get();

        $copiesByStatus = [];
        foreach ($copies->groupBy('status') as $status => $list) {
            $copiesByStatus[] = ['status' => $status, 'n' => $list->count()];
        }

        return response()->json(['success' => true, 'data' => [
            'totalBooks' => Book::count(),
            'totalCopies' => $copies->count(),
            'borrowed' => $copies->where('status', 'borrowed')->count(),
            'available' => $copies->where('status', 'available')->count(),
            'overdue' => $loans->where('status', 'overdue')->count(),
            'returned' => $loans->where('status', 'returned')->count(),
            'totalLoans' => $loans->count(),
            'finesCollected' => $this->money(Fine::where('is_paid', true)->sum('amount')),
            'finesOutstanding' => $this->money(Fine::where('is_paid', false)->sum('amount')),
            'activeReservations' => Reservation::whereIn('status', ['waiting', 'ready'])->count(),
            'popularBooks' => $popular->map(fn ($b) => ['bookId' => $b->id, 'title' => $b->title ?: '—', 'loanCount' => (int) $b->loan_count])->values(),
            'copiesByStatus' => $copiesByStatus,
        ]]);
    }

    /* ============================ Transport ============================ */

    public function transportSummary()
    {
        $assignments = StudentTransportAssignment::where('is_active', true)->get(['route_id']);
        $buses = Bus::all();
        $routes = TransportRoute::get(['id', 'name', 'bus_id']);

        $busRows = [];
        foreach ($buses as $bus) {
            $busRoutes = $routes->where('bus_id', $bus->id);
            $assigned = $assignments->filter(fn ($a) => $busRoutes->contains('id', $a->route_id))->count();

            $busRows[] = [
                'busId' => $bus->id,
                'busNumber' => $bus->bus_number,
                'capacity' => $bus->capacity,
                'status' => $bus->status,
                'routes' => $busRoutes->count(),
                'utilization' => $bus->capacity > 0 ? min(100, (int) round($assigned / $bus->capacity * 100)) : 0,
            ];
        }

        return response()->json(['success' => true, 'data' => [
            'busCount' => Bus::count(),
            'activeBuses' => Bus::where('status', 'active')->count(),
            'routeCount' => $routes->count(),
            'drivers' => Driver::count(),
            'stops' => TransportStop::count(),
            'assignedStudents' => $assignments->count(),
            'maintenanceCost' => $this->money(MaintenanceRecord::sum('cost')),
            'fuelLiters' => $this->money(FuelLog::sum('liters')),
            'fuelCost' => $this->money(FuelLog::sum('cost')),
            'buses' => $busRows,
            'routes' => $routes->map(function ($r) use ($assignments) {
                return [
                    'routeId' => $r->id,
                    'name' => $r->name,
                    'assigned' => $assignments->where('route_id', $r->id)->count(),
                ];
            })->values(),
        ]]);
    }

    /* ============================ Articles ============================ */

    public function articlesSummary()
    {
        $top = Article::orderByDesc('view_count')->limit(5)->get(['id', 'title', 'view_count', 'published_at']);
        $authors = Article::whereNotNull('author_id')
            ->selectRaw('author_id, COUNT(*) as article_count, SUM(view_count) as total_views')
            ->groupBy('author_id')
            ->get();
        $authorNames = User::whereIn('id', $authors->pluck('author_id') ?: [-1])->get()->keyBy('id');

        return response()->json(['success' => true, 'data' => [
            'total' => Article::count(),
            'published' => Article::where('status', 'published')->count(),
            'drafts' => Article::where('status', 'draft')->count(),
            'totalViews' => (int) Article::sum('view_count'),
            'comments' => ArticleComment::count(),
            'bookmarks' => ArticleBookmark::count(),
            'reactions' => ArticleReaction::count(),
            'topArticles' => $top->map(fn ($a) => [
                'id' => $a->id,
                'title' => $a->title,
                'viewCount' => (int) $a->view_count,
                'publishedAt' => $a->published_at,
            ])->values(),
            'authors' => $authors->map(function ($a) use ($authorNames) {
                $u = $authorNames[$a->author_id] ?? null;

                return [
                    'authorId' => $a->author_id,
                    'name' => $u ? trim($u->first_name.' '.$u->last_name) : '—',
                    'articleCount' => (int) $a->article_count,
                    'totalViews' => (int) $a->total_views,
                ];
            })->values(),
        ]]);
    }

    /* ============================ Gallery ============================ */

    public function gallerySummary()
    {
        $media = MediaItem::get(['album_id', 'type', 'size_bytes', 'created_at']);
        $albums = Album::get(['id', 'title']);

        $monthlyUploads = [];
        foreach ($media->groupBy(fn ($m) => substr((string) $m->created_at, 0, 7)) as $ym => $list) {
            $monthlyUploads[] = ['ym' => (string) $ym, 'n' => $list->count()];
        }
        ksort($monthlyUploads);

        return response()->json(['success' => true, 'data' => [
            'albums' => $albums->count(),
            'media' => $media->count(),
            'images' => $media->where('type', 'image')->count(),
            'videos' => $media->where('type', 'video')->count(),
            'documents' => $media->where('type', 'document')->count(),
            'comments' => MediaComment::count(),
            'favorites' => MediaFavorite::count(),
            'totalSizeBytes' => (int) $media->sum('size_bytes'),
            'albumsDetail' => $albums->map(function ($a) use ($media) {
                return ['albumId' => $a->id, 'title' => $a->title, 'mediaCount' => $media->where('album_id', $a->id)->count()];
            })->values(),
            'monthlyUploads' => $monthlyUploads,
        ]]);
    }

    /* ============================ Messaging ============================ */

    public function messagingSummary()
    {
        $conversations = Conversation::get(['id', 'type']);
        $top = ConversationMessage::query()
            ->selectRaw('conversation_id, COUNT(*) as message_count')
            ->whereNull('deleted_at')
            ->groupBy('conversation_id')
            ->orderByDesc('message_count')
            ->limit(5)
            ->get()
            ->keyBy('conversation_id');

        return response()->json(['success' => true, 'data' => [
            'conversations' => $conversations->count(),
            'direct' => $conversations->where('type', 'direct')->count(),
            'group' => $conversations->where('type', 'group')->count(),
            'messages' => ConversationMessage::whereNull('deleted_at')->count(),
            'members' => ConversationMember::count(),
            'topConversations' => $top->map(function ($m) use ($conversations) {
                $c = $conversations->firstWhere('id', $m->conversation_id);

                return [
                    'conversationId' => (int) $m->conversation_id,
                    'type' => $c->type ?? 'direct',
                    'messageCount' => (int) $m->message_count,
                ];
            })->values(),
        ]]);
    }
}