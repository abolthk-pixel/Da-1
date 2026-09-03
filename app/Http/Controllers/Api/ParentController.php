<?php

namespace App\Http\Controllers\Api;

use App\Models\Achievement;
use App\Models\Appointment;
use App\Models\Attendance;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\ConversationMessage;
use App\Models\Exam;
use App\Models\ExamResult;
use App\Models\Grade;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\SchoolEvent;
use App\Models\Student;
use App\Models\StudentTransportAssignment;
use App\Models\Teacher;
use App\Models\TransportRoute;
use App\Models\TransportStop;
use App\Models\User;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\AuthorizationService;
use App\Support\Constants;
use Illuminate\Http\Request;

class ParentController extends ApiController
{
    /* ================= Appointments ================= */

    public function listAppointments(Request $request)
    {
        $where = [];
        if ($request->user()->role === Constants::ROLES['parent']) {
            $where['parent_id'] = $request->user()->id;
        } elseif ($request->user()->role === Constants::ROLES['teacher']) {
            $teacher = Teacher::where('user_id', $request->user()->id)->first();
            $where['teacher_id'] = $teacher ? $teacher->id : -1;
        }
        if ($request->query('status')) {
            $where['status'] = $request->query('status');
        }

        $rows = Appointment::with([
            'parent:id,first_name,last_name',
            'student.user:id,first_name,last_name',
            'teacher.user:id,first_name,last_name',
        ])->where($where)->orderByDesc('date_time')->limit(200)->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createAppointment(Request $request)
    {
        $data = $this->body([
            'studentId' => 'required|integer',
            'teacherId' => 'nullable|integer',
            'dateTime' => 'required|date',
            'durationMinutes' => 'nullable|integer|min:5',
            'topic' => 'nullable|string|max:200',
            'notes' => 'nullable|string|max:1000',
        ]);
        if ($request->user()->role === Constants::ROLES['parent']) {
            $childIds = AuthorizationService::getParentChildIds($request->user()->id);
            if (! in_array((string) $data['studentId'], array_map('strval', $childIds), true)) {
                throw new AppError('این دانش‌آموز فرزند شما نیست.', 403);
            }
        }
        $appointment = Appointment::create([
            'parent_id' => $request->user()->id,
            'student_id' => $data['studentId'],
            'teacher_id' => $data['teacherId'] ?? null,
            'date_time' => $data['dateTime'],
            'duration_minutes' => $data['durationMinutes'] ?? 30,
            'topic' => $data['topic'] ?? null,
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);
        AuditLogger::log($request, 'appointment.create', 'Appointment', $appointment->id, ['studentId' => $data['studentId'], 'dateTime' => $data['dateTime']]);

        return response()->json(['success' => true, 'message' => 'نوبت‌ملاقات ثبت شد.', 'data' => $appointment], 201);
    }

    public function updateAppointmentStatus(Request $request, $id)
    {
        $data = $this->body(['status' => 'required|in:requested,confirmed,cancelled,completed']);
        $appointment = Appointment::find($id);
        if (! $appointment) {
            throw new AppError('نوبت‌ملاقات یافت نشد.', 404);
        }
        if ($request->user()->role === Constants::ROLES['teacher']) {
            $teacher = Teacher::where('user_id', $request->user()->id)->first();
            if (! $teacher || (string) $appointment->teacher_id !== (string) $teacher->id) {
                throw new AppError('شما مجاز به تغییر این نوبت نیستید.', 403);
            }
        } elseif ($request->user()->role === Constants::ROLES['parent']) {
            if ((string) $appointment->parent_id !== (string) $request->user()->id) {
                throw new AppError('شما مجاز به تغییر این نوبت نیستید.', 403);
            }
            if ($data['status'] !== 'cancelled') {
                throw new AppError('والدین فقط می‌توانند نوبت خود را لغو کنند.', 403);
            }
        }
        $appointment->update(['status' => $data['status']]);
        AuditLogger::log($request, 'appointment.update', 'Appointment', $appointment->id, ['status' => $data['status']]);

        return response()->json(['success' => true, 'message' => 'وضعیت نوبت به‌روزرسانی شد.', 'data' => $appointment]);
    }

    public function deleteAppointment(Request $request, $id)
    {
        $appointment = Appointment::find($id);
        if (! $appointment) {
            throw new AppError('نوبت‌ملاقات یافت نشد.', 404);
        }
        $appointment->delete();
        AuditLogger::log($request, 'appointment.delete', 'Appointment', $id);

        return response()->json(['success' => true, 'message' => 'نوبت‌ملاقات حذف شد.']);
    }

    /* ================= Parent portal summaries ================= */

    private function childAcademicSummary(Student $student): array
    {
        $grades = Grade::where('student_id', $student->id)->get();
        $attendance = Attendance::where('student_id', $student->id)->get();
        $examResults = ExamResult::with('exam:id,title,subject_id,exam_date,max_marks')->where('student_id', $student->id)->get();

        $pcts = [];
        foreach ($grades as $g) {
            $pcts[] = ((float) $g->marks / ((float) ($g->max_marks ?: 1))) * 100;
        }
        foreach ($examResults as $r) {
            $denom = (float) ($r->max_marks ?: ($r->exam->max_marks ?: 1));
            $pcts[] = ((float) $r->marks / $denom) * 100;
        }
        $average = $pcts ? round(array_sum($pcts) / count($pcts), 2) : null;
        $present = $attendance->where('status', 'present')->count();

        return [
            'average' => $average,
            'gradesCount' => count($grades),
            'attendanceRate' => count($attendance) ? round(($present / count($attendance)) * 100) : null,
            'examsTaken' => count($examResults),
        ];
    }

    private function childFinanceSummary(Student $student): array
    {
        $invoices = Invoice::where('student_id', $student->id)->get();
        $paidByInvoice = Payment::whereIn('invoice_id', $invoices->pluck('id')->all() ?: [-1])
            ->where('type', 'payment')
            ->selectRaw('invoice_id, SUM(amount) as paid')
            ->groupBy('invoice_id')
            ->pluck('paid', 'invoice_id');

        $due = 0.0;
        foreach ($invoices as $inv) {
            if (in_array($inv->status, ['paid', 'cancelled', 'draft'], true)) {
                continue;
            }
            $paid = (float) ($paidByInvoice[$inv->id] ?? 0);
            $total = (float) $inv->amount - (float) ($inv->discount_amount ?: 0);
            $due += max(0, $total - $paid);
        }

        return [
            'unpaidInvoices' => $invoices->filter(fn ($i) => in_array($i->status, ['issued', 'partial', 'overdue'], true))->count(),
            'dueAmount' => round($due, 2),
        ];
    }

    private function childTransportSummary(Student $student): array
    {
        $rows = StudentTransportAssignment::with(['route.bus', 'route.driver', 'stop'])
            ->where('student_id', $student->id)
            ->where('is_active', true)
            ->get();

        return $rows->map(function ($r) {
            return [
                'routeName' => $r->route?->name,
                'direction' => $r->direction,
                'stopName' => $r->stop?->name,
                'stopTime' => $r->stop?->time,
                'startTime' => $r->route?->start_time,
                'endTime' => $r->route?->end_time,
            ];
        })->all();
    }

    private function childAchievementsSummary(Student $student): array
    {
        $count = Achievement::where('student_id', $student->id)->where('is_verified', true)->count();

        return ['verifiedCount' => $count];
    }

    private function childEventsSummary(Student $student)
    {
        return SchoolEvent::where('start_at', '>=', now())
            ->where(function ($q) use ($student) {
                $q->where('class_id', $student->class_id)->orWhere('is_public', true);
            })
            ->orderBy('start_at')
            ->limit(5)
            ->get();
    }

    public function myChildrenSummary(Request $request)
    {
        if ($request->user()->role !== Constants::ROLES['parent']) {
            throw new AppError('این مسیر فقط برای والدین است.', 403);
        }
        $children = Student::with(['user:id,first_name,last_name,avatar_url', 'klass'])
            ->where('parent_id', $request->user()->id)
            ->get();

        $data = [];
        foreach ($children as $child) {
            $arr = $child->toArray();
            $arr['academic'] = $this->childAcademicSummary($child);
            $arr['finance'] = $this->childFinanceSummary($child);
            $arr['transport'] = $this->childTransportSummary($child);
            $arr['achievements'] = $this->childAchievementsSummary($child);
            $arr['upcomingEvents'] = $this->childEventsSummary($child);
            $data[] = $arr;
        }

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function childSummary(Request $request, $studentId)
    {
        AuthorizationService::assertCanViewStudent($request, $studentId);
        $student = Student::with(['user:id,first_name,last_name,avatar_url', 'klass'])->find($studentId);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد.', 404);
        }
        $arr = $student->toArray();
        $arr['academic'] = $this->childAcademicSummary($student);
        $arr['finance'] = $this->childFinanceSummary($student);
        $arr['transport'] = $this->childTransportSummary($student);
        $arr['achievements'] = $this->childAchievementsSummary($student);
        $arr['upcomingEvents'] = $this->childEventsSummary($student);

        return response()->json(['success' => true, 'data' => $arr]);
    }

    public function mySummary(Request $request)
    {
        $self = AuthorizationService::getStudentRecord($request->user()->id);
        if (! $self) {
            throw new AppError('حساب دانش‌آموزی یافت نشد.', 404);
        }
        $student = Student::with('klass')->find($self->id);
        $arr = $student->toArray();
        $arr['academic'] = $this->childAcademicSummary($student);
        $arr['finance'] = $this->childFinanceSummary($student);
        $arr['transport'] = $this->childTransportSummary($student);
        $arr['achievements'] = $this->childAchievementsSummary($student);
        $arr['upcomingEvents'] = $this->childEventsSummary($student);

        return response()->json(['success' => true, 'data' => $arr]);
    }

    /* ================= Child-scoped messenger access ================= */

    public function childConversations(Request $request, $studentId)
    {
        AuthorizationService::assertCanViewStudent($request, $studentId);
        $student = Student::find($studentId);
        if (! $student) {
            throw new AppError('دانش‌آموز یافت نشد.', 404);
        }

        $conversationIds = ConversationMember::where('user_id', $student->user_id)->pluck('conversation_id')->all();
        if (! $conversationIds) {
            return response()->json(['success' => true, 'data' => []]);
        }

        $conversations = Conversation::with(['members.user:id,first_name,last_name,role'])
            ->whereIn('id', $conversationIds)
            ->whereNotNull('source_type')
            ->whereIn('type', ['group', 'channel'])
            ->orderByDesc('updated_at')
            ->get();

        $messages = ConversationMessage::with('sender:id,first_name,last_name')
            ->whereIn('conversation_id', $conversationIds)
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->groupBy('conversation_id');

        $data = $conversations->map(function ($c) use ($messages) {
            $arr = $c->toArray();
            $arr['participants'] = $c->members->pluck('user');
            $arr['messages'] = collect($messages[$c->id] ?? [])->take(50)->reverse()->values();

            return $arr;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }
}
