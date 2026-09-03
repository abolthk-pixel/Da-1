<?php

namespace App\Http\Controllers\Api;

use App\Models\AcademicTerm;
use App\Models\Budget;
use App\Models\Expense;
use App\Models\FeeStructure;
use App\Models\Installment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SchoolClass;
use App\Models\SchoolSettings;
use App\Models\Scholarship;
use App\Models\Student;
use App\Models\Vendor;
use App\Support\AppError;
use App\Support\AuditLogger;
use App\Support\Constants;
use App\Support\Helpers;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class FinanceController extends ApiController
{
    /* Money arithmetic — integer "cent" units (toman × 100) like the Node backend. */

    private function cents($v): int
    {
        return (int) round(((float) ($v ?? 0)) * 100);
    }

    private function toman($c): float
    {
        return round((int) $c) / 100;
    }

    private function money($v): float
    {
        return round(((float) ($v ?? 0)) * 100) / 100;
    }

    private function sumAmounts($rows): float
    {
        $sum = 0;
        foreach ($rows as $r) {
            $sum += $this->cents($r->amount);
        }

        return $this->toman($sum);
    }

    private function isPastDue($dueDate): bool
    {
        if (! $dueDate) {
            return false;
        }

        return strtotime((string) $dueDate) < strtotime(now()->format('Y-m-d'));
    }

    private function invoicePaymentTotals(array $invoiceIds)
    {
        $map = [];
        if (! $invoiceIds) {
            return $map;
        }
        $payments = Payment::whereIn('invoice_id', $invoiceIds)->get(['invoice_id', 'type', 'amount']);
        foreach ($payments as $p) {
            $entry = $map[$p->invoice_id] ?? ['paid' => 0, 'refunded' => 0];
            if ($p->type === 'refund') {
                $entry['refunded'] = $this->toman($this->cents($entry['refunded']) + $this->cents($p->amount));
            } else {
                $entry['paid'] = $this->toman($this->cents($entry['paid']) + $this->cents($p->amount));
            }
            $entry['netPaid'] = $this->toman($this->cents($entry['paid']) - $this->cents($entry['refunded']));
            $map[$p->invoice_id] = $entry;
        }

        return $map;
    }

    private function refreshInvoiceStatus(Invoice $invoice): array
    {
        $payments = $this->invoicePaymentTotals([$invoice->id]);
        $netPaid = $payments[$invoice->id]['netPaid'] ?? 0;
        $total = $this->money($invoice->amount) - $this->money($invoice->discount_amount ?? 0);

        $status = $invoice->status === 'draft' ? 'draft' : 'issued';
        if ($this->cents($total) <= 0) {
            $status = 'paid';
        } elseif ($this->cents($netPaid) >= $this->cents($total)) {
            $status = 'paid';
        } elseif ($this->cents($netPaid) > 0) {
            $status = 'partial';
        } elseif ($this->isPastDue($invoice->due_date)) {
            $status = 'overdue';
        }
        if ($invoice->status !== $status) {
            $invoice->update(['status' => $status]);
        }

        return ['total' => $total, 'paid' => $netPaid, 'due' => $this->toman(max(0, $this->cents($total) - $this->cents($netPaid)))];
    }

    private function scopeStudentWhere(Request $request): array
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return [];
        }
        $children = Student::where('parent_id', $request->user()->id)->pluck('id')->all();

        return ['student_id' => $children ?: [-1]];
    }

    private function assertStudentVisible(Request $request, $studentId): void
    {
        if ($request->user()->role === Constants::ROLES['admin']) {
            return;
        }
        $s = Student::find($studentId);
        if (! $s || (string) $s->parent_id !== (string) $request->user()->id) {
            throw new AppError('شما دسترسی لازم به این پرونده را ندارید.', 403);
        }
    }

    private function nextInvoiceNo($year = null): string
    {
        return 'INV-'.($year ?: date('Y')).'-'.substr((string) time(), -7).substr(bin2hex(random_bytes(2)), 0, 3);
    }

    private function nextReceiptNo(): string
    {
        return 'RCP-'.date('Y').'-'.substr((string) time(), -7).substr(bin2hex(random_bytes(2)), 0, 3);
    }

    /* ================= Dashboard & reports ================= */

    public function dashboard(Request $request)
    {
        $where = $this->scopeStudentWhere($request);
        $settings = SchoolSettings::firstOrCreate(['id' => 1]);
        $collected = Payment::where('type', 'payment')->where($where)->sum('amount') ?: 0;
        $openInvoices = Invoice::whereIn('status', ['issued', 'partial', 'overdue'])->where($where)->get(['id', 'amount', 'discount_amount']);
        $overdueCount = Invoice::where('status', 'overdue')->where($where)->count();
        $invoiceCount = Invoice::where($where)->count();
        $expenseTotal = Expense::sum('amount') ?: 0;
        $monthlyInvoices = Invoice::where($where)->where('created_at', '>=', now()->startOfMonth())->count();

        $totals = $this->invoicePaymentTotals($openInvoices->pluck('id')->all());
        $outstanding = 0;
        foreach ($openInvoices as $inv) {
            $total = $this->cents($inv->amount) - $this->cents($inv->discount_amount ?? 0);
            $netPaid = $totals[$inv->id]['netPaid'] ?? 0;
            $outstanding += max(0, $total - $this->cents($netPaid));
        }

        return response()->json(['success' => true, 'data' => [
            'currency' => $settings->currency,
            'currencySymbol' => $settings->currency_symbol,
            'collected' => $this->money($collected),
            'outstanding' => $this->toman($outstanding),
            'overdueCount' => $overdueCount,
            'invoiceCount' => $invoiceCount,
            'expenseTotal' => $this->money($expenseTotal),
            'netCash' => $this->toman($this->cents($collected) - $this->cents($expenseTotal)),
            'monthlyInvoices' => $monthlyInvoices,
        ]]);
    }

    public function reports(Request $request)
    {
        $year = (int) ($request->query('year') ?: date('Y'));
        $start = $year.'-01-01';
        $end = $year.'-12-31';
        $where = $this->scopeStudentWhere($request);
        $isAdmin = $request->user()->role === Constants::ROLES['admin'];

        $payments = Payment::where('paid_at', '>=', $start)->where('paid_at', '<=', $end)->where($where)->get(['type', 'amount', 'paid_at']);
        $expenses = $isAdmin
            ? Expense::where('expense_date', '>=', $start)->where('expense_date', '<=', $end)->get(['amount', 'expense_date'])
            : collect();

        $faMonths = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
        $months = [];
        for ($m = 0; $m < 12; $m++) {
            $label = $faMonths[$m];
            $revenue = $this->sumAmounts($payments->filter(fn ($p) => $p->type === 'payment' && (int) date('n', strtotime($p->paid_at)) - 1 === $m));
            $refunds = $this->sumAmounts($payments->filter(fn ($p) => $p->type === 'refund' && (int) date('n', strtotime($p->paid_at)) - 1 === $m));
            $exp = $this->sumAmounts($expenses->filter(fn ($e) => (int) date('n', strtotime($e->expense_date)) - 1 === $m));
            $months[] = [
                'month' => $label,
                'revenue' => $revenue,
                'refunds' => $refunds,
                'expenses' => $exp,
                'net' => $this->toman($this->cents($revenue) - $this->cents($refunds) - $this->cents($exp)),
            ];
        }

        $byCategory = $isAdmin
            ? Expense::where('expense_date', '>=', $start)->where('expense_date', '<=', $end)
                ->selectRaw('category, SUM(amount) as total')->groupBy('category')->get()
            : collect();

        return response()->json(['success' => true, 'data' => [
            'year' => $year,
            'months' => $months,
            'expenseByCategory' => $byCategory->map(fn ($r) => ['category' => $r->category, 'total' => $this->money($r->total)])->values(),
        ]]);
    }

    /* ================= Fee structures & scholarships ================= */

    public function listFeeStructures(Request $request)
    {
        $rows = FeeStructure::with(['klass:id,class_name', 'term:id,name'])->orderByDesc('id')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createFeeStructure(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:150',
            'classId' => 'nullable|integer',
            'amount' => 'required|numeric|min:0',
            'recurrence' => 'nullable|string|max:20',
            'academicYear' => 'nullable|integer',
            'academicTermId' => 'nullable|integer',
            'description' => 'nullable|string|max:500',
            'isActive' => 'nullable|boolean',
        ]);
        $row = FeeStructure::create($this->snake($data));
        AuditLogger::log($request, 'feeStructure.create', 'FeeStructure', $row->id, ['amount' => $row->amount, 'academicYear' => $row->academic_year]);

        return response()->json(['success' => true, 'message' => 'قلم شهریه ثبت شد.', 'data' => $row], 201);
    }

    public function updateFeeStructure(Request $request, $id)
    {
        $row = FeeStructure::find($id);
        if (! $row) {
            throw new AppError('قلم شهریه یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:150',
            'classId' => 'nullable|integer',
            'amount' => 'sometimes|numeric|min:0',
            'recurrence' => 'nullable|string|max:20',
            'academicYear' => 'nullable|integer',
            'academicTermId' => 'nullable|integer',
            'description' => 'nullable|string|max:500',
            'isActive' => 'nullable|boolean',
        ]);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'feeStructure.update', 'FeeStructure', $row->id);

        return response()->json(['success' => true, 'message' => 'قلم شهریه به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteFeeStructure(Request $request, $id)
    {
        $row = FeeStructure::find($id);
        if (! $row) {
            throw new AppError('قلم شهریه یافت نشد.', 404);
        }
        $generated = Invoice::where('fee_structure_id', $row->id)->count();
        if ($generated > 0) {
            throw new AppError('این قلم شهریه قبلاً صورتحساب صادر کرده است و قابل حذف نیست؛ می‌توانید آن را غیرفعال کنید.', 409);
        }
        $row->delete();
        AuditLogger::log($request, 'feeStructure.delete', 'FeeStructure', $id);

        return response()->json(['success' => true, 'message' => 'قلم شهریه حذف شد.']);
    }

    public function generateInvoices(Request $request, $id)
    {
        $feeStructureId = (int) $id ?: (int) $request->input('feeStructureId');
        if (! $feeStructureId) {
            throw new AppError('شناسه قلم شهریه الزامی است.', 400);
        }
        $fee = FeeStructure::find($feeStructureId);
        if (! $fee) {
            throw new AppError('قلم شهریه یافت نشد.', 404);
        }

        $academicYear = $request->input('academicYear') !== null && $request->input('academicYear') !== ''
            ? (int) $request->input('academicYear')
            : ($fee->academic_year ?: date('Y'));
        $academicTermId = $request->input('academicTermId') !== null && $request->input('academicTermId') !== ''
            ? (int) $request->input('academicTermId')
            : ($fee->academic_term_id ?: null);
        if ($academicTermId) {
            $term = AcademicTerm::find($academicTermId);
            if (! $term) {
                throw new AppError('ترم تحصیلی انتخاب‌شده یافت نشد.', 404);
            }
        }

        $where = ['status' => 'active'];
        if ($fee->class_id) {
            $where['class_id'] = $fee->class_id;
        }
        $students = Student::where($where)->get(['id', 'class_id']);
        if (! count($students)) {
            throw new AppError('دانش‌آموزی برای صدور صورتحساب یافت نشد.', 422);
        }

        $scholarships = Scholarship::where('is_active', true)->get();
        $globalScholarships = $scholarships->whereNull('student_id');
        $byStudent = $scholarships->whereNotNull('student_id')->groupBy('student_id');

        $discountFor = function ($studentId, $amountCents) use ($globalScholarships, $byStudent) {
            $all = $globalScholarships->concat($byStudent->get($studentId) ?? collect());
            $discount = 0;
            foreach ($all as $s) {
                if ($s->type === 'percent') {
                    $discount += (int) round($amountCents * ((float) $s->value / 100));
                } else {
                    $discount += $this->cents($s->value);
                }
            }

            return min($amountCents, $discount);
        };

        $dedupWhere = ['fee_structure_id' => $fee->id, 'academic_year' => $academicYear];
        $dedupWhere['student_id'] = ['in' => $students->pluck('id')->all()];
        if ($academicTermId) {
            $dedupWhere['academic_term_id'] = $academicTermId;
        }
        $issuedIds = Invoice::where('fee_structure_id', $fee->id)
            ->where('academic_year', $academicYear)
            ->when($academicTermId, fn ($q) => $q->where('academic_term_id', $academicTermId))
            ->whereIn('student_id', $students->pluck('id')->all())
            ->pluck('student_id')
            ->map(fn ($v) => (string) $v)
            ->all();

        $toCreate = [];
        $now = time();
        $dueDate = $request->input('dueDate');
        foreach ($students as $i => $s) {
            if (in_array((string) $s->id, $issuedIds, true)) {
                continue;
            }
            $amountCents = $this->cents($fee->amount);
            $discountCents = $discountFor($s->id, $amountCents);
            $toCreate[] = [
                'invoice_no' => 'INV-'.$academicYear.'-'.substr((string) $now, -7).$i,
                'title' => $fee->title,
                'student_id' => $s->id,
                'amount' => $this->toman($amountCents),
                'discount_amount' => $this->toman($discountCents),
                'due_date' => $dueDate,
                'status' => 'issued',
                'issued_by' => $request->user()->id,
                'issued_at' => now(),
                'is_recurring' => $fee->recurrence !== 'one_time',
                'recurring_period' => $fee->recurrence,
                'fee_structure_id' => $fee->id,
                'academic_year' => $academicYear,
                'academic_term_id' => $academicTermId,
                'notes' => $fee->description,
            ];
        }

        $created = $toCreate ? Invoice::insert($toCreate) ? Invoice::where('fee_structure_id', $fee->id)
            ->where('academic_year', $academicYear)
            ->whereIn('student_id', array_column($toCreate, 'student_id'))
            ->get() : [] : [];

        AuditLogger::log($request, 'invoice.generate', 'Invoice', null, ['feeStructureId' => $feeStructureId, 'academicYear' => $academicYear, 'created' => count($created), 'skipped' => count($students) - count($created)]);
        $message = count($created) ? count($created).' صورتحساب صادر شد.' : 'برای این قلم شهریه و سال تحصیلی، صورتحساب از قبل صادر شده است.';

        return response()->json(['success' => true, 'message' => $message, 'data' => $created], 201);
    }

    public function generateInvoiceForStudent(Request $request, $id)
    {
        $fee = FeeStructure::find($id);
        if (! $fee) {
            throw new AppError('قلم شهریه یافت نشد.', 404);
        }
        $data = $this->body([
            'studentId' => 'required|integer',
            'dueDate' => 'required|date',
            'academicYear' => 'nullable|integer',
            'academicTermId' => 'nullable|integer',
        ]);
        $student = Student::find($data['studentId']);
        if (! $student) {
            throw new AppError('دانش‌آموز انتخاب‌شده یافت نشد.', 404);
        }
        if ($fee->class_id && (string) $fee->class_id !== (string) $student->class_id) {
            throw new AppError('این قلم شهریه برای کلاس این دانش‌آموز نیست.', 409);
        }

        $academicYear = (int) ($data['academicYear'] ?? $fee->academic_year ?? date('Y'));
        $academicTermId = $data['academicTermId'] ?? $fee->academic_term_id ?? null;

        $dup = Invoice::where('student_id', $student->id)->where('fee_structure_id', $fee->id)->where('academic_year', $academicYear)->first();
        if ($dup) {
            throw new AppError('برای این دانش‌آموز در این سال تحصیلی صورتحساب قبلاً صادر شده است.', 409);
        }

        $scholarships = Scholarship::where('is_active', true)
            ->where(fn ($q) => $q->whereNull('student_id')->orWhere('student_id', $student->id))
            ->get();
        $amountCents = $this->cents($fee->amount);
        $discount = 0;
        foreach ($scholarships as $s) {
            if ($s->type === 'percent') {
                $discount += (int) round($amountCents * ((float) $s->value / 100));
            } else {
                $discount += $this->cents($s->value);
            }
        }
        $discountCents = min($amountCents, $discount);

        $invoice = Invoice::create([
            'invoice_no' => $this->nextInvoiceNo($academicYear),
            'title' => $fee->title,
            'student_id' => $student->id,
            'amount' => $this->toman($amountCents),
            'discount_amount' => $this->toman($discountCents),
            'due_date' => $data['dueDate'],
            'status' => 'issued',
            'issued_by' => $request->user()->id,
            'issued_at' => now(),
            'is_recurring' => $fee->recurrence !== 'one_time',
            'recurring_period' => $fee->recurrence,
            'fee_structure_id' => $fee->id,
            'academic_year' => $academicYear,
            'academic_term_id' => $academicTermId,
            'notes' => $fee->description,
        ]);
        AuditLogger::log($request, 'invoice.generate.one', 'Invoice', $invoice->id, ['feeStructureId' => $fee->id, 'studentId' => $student->id, 'academicYear' => $academicYear]);

        return response()->json(['success' => true, 'message' => 'صورتحساب صادر شد.', 'data' => $invoice], 201);
    }

    public function listScholarships(Request $request)
    {
        $rows = Scholarship::with('student.user:id,first_name,last_name')->orderByDesc('id')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createScholarship(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:150',
            'type' => 'nullable|in:percent,fixed',
            'value' => 'required|numeric|min:0',
            'studentId' => 'nullable|integer',
            'description' => 'nullable|string|max:500',
            'isActive' => 'nullable|boolean',
        ]);
        if (! empty($data['studentId'])) {
            $student = Student::find($data['studentId']);
            if (! $student) {
                throw new AppError('دانش‌آموز انتخاب‌شده یافت نشد.', 404);
            }
        }
        if (($data['type'] ?? 'percent') === 'percent' && $data['value'] > 100) {
            throw new AppError('درصد تخفیف نمی‌تواند بیشتر از ۱۰۰ باشد.', 422);
        }
        $row = Scholarship::create($this->snake($data));
        AuditLogger::log($request, 'scholarship.create', 'Scholarship', $row->id, ['title' => $data['title'], 'value' => $data['value']]);

        return response()->json(['success' => true, 'message' => 'تخفیف/بورسیه ثبت شد.', 'data' => $row], 201);
    }

    public function updateScholarship(Request $request, $id)
    {
        $row = Scholarship::find($id);
        if (! $row) {
            throw new AppError('تخفیف/بورسیه یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:150',
            'type' => 'nullable|in:percent,fixed',
            'value' => 'sometimes|numeric|min:0',
            'studentId' => 'nullable|integer',
            'description' => 'nullable|string|max:500',
            'isActive' => 'nullable|boolean',
        ]);
        if (($data['type'] ?? $row->type) === 'percent' && (float) ($data['value'] ?? $row->value) > 100) {
            throw new AppError('درصد تخفیف نمی‌تواند بیشتر از ۱۰۰ باشد.', 422);
        }
        $row->update($this->snake($data));
        AuditLogger::log($request, 'scholarship.update', 'Scholarship', $row->id);

        return response()->json(['success' => true, 'message' => 'تخفیف/بورسیه به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteScholarship(Request $request, $id)
    {
        $row = Scholarship::find($id);
        if (! $row) {
            throw new AppError('تخفیف/بورسیه یافت نشد.', 404);
        }
        $used = Invoice::where('scholarship_id', $row->id)->count();
        if ($used > 0) {
            throw new AppError('این تخفیف روی صورتحساب‌ها اعمال شده است و قابل حذف نیست.', 409);
        }
        $row->delete();
        AuditLogger::log($request, 'scholarship.delete', 'Scholarship', $id);

        return response()->json(['success' => true, 'message' => 'تخفیف/بورسیه حذف شد.']);
    }

    /* ================= Invoices ================= */

    public function listInvoices(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $where = $this->scopeStudentWhere($request);
        $query = Invoice::query();
        foreach ($where as $k => $v) {
            $query->where($k, $v);
        }
        if ($request->query('status')) {
            $query->where('status', $request->query('status'));
        }
        if ($request->query('studentId')) {
            $query->where('student_id', $request->query('studentId'));
        }
        if ($request->query('academicYear')) {
            $query->where('academic_year', (int) $request->query('academicYear'));
        }

        $count = (clone $query)->count();
        $rows = $query->with(['student.user:id,first_name,last_name', 'scholarship', 'feeStructure:id,title'])
            ->orderByDesc('created_at')->offset($offset)->limit($limit)->get();

        $totals = $this->invoicePaymentTotals($rows->pluck('id')->all());
        $data = $rows->map(function ($inv) use ($totals) {
            $netPaid = $totals[$inv->id]['netPaid'] ?? 0;
            $total = $this->money($inv->amount) - $this->money($inv->discount_amount ?? 0);
            $arr = $inv->toArray();
            $arr['paid'] = $netPaid;
            $arr['due'] = $this->toman(max(0, $this->cents($total) - $this->cents($netPaid)));

            return $arr;
        });

        return response()->json(Helpers::paginated($data, $count, $page, $limit));
    }

    public function createInvoice(Request $request)
    {
        $data = $this->body([
            'studentId' => 'required|integer',
            'title' => 'required|string|max:200',
            'amount' => 'required|numeric|min:0',
            'discountAmount' => 'nullable|numeric|min:0',
            'dueDate' => 'required|date',
            'notes' => 'nullable|string|max:500',
            'isRecurring' => 'nullable|boolean',
            'recurringPeriod' => 'nullable|string|max:20',
            'scholarshipId' => 'nullable|integer',
            'academicYear' => 'nullable|integer',
            'academicTermId' => 'nullable|integer',
            'feeStructureId' => 'nullable|integer',
            'status' => 'nullable|in:draft,issued',
        ]);
        $this->assertStudentVisible($request, $data['studentId']);
        $student = Student::find($data['studentId']);
        if (! $student) {
            throw new AppError('دانش‌آموز انتخاب‌شده یافت نشد.', 404);
        }
        if ($student->status !== 'active') {
            throw new AppError('برای دانش‌آموز غیرفعال نمی‌توان صورتحساب صادر کرد.', 422);
        }
        if ($this->cents($data['discountAmount'] ?? 0) > $this->cents($data['amount'])) {
            throw new AppError('مبلغ تخفیف نمی‌تواند بیشتر از مبلغ صورتحساب باشد.', 422);
        }
        if (! empty($data['scholarshipId'])) {
            $s = Scholarship::find($data['scholarshipId']);
            if (! $s) {
                throw new AppError('تخفیف انتخاب‌شده یافت نشد.', 404);
            }
        }
        if (! empty($data['academicTermId'])) {
            $term = AcademicTerm::find($data['academicTermId']);
            if (! $term) {
                throw new AppError('ترم تحصیلی انتخاب‌شده یافت نشد.', 404);
            }
        }
        if (! empty($data['feeStructureId'])) {
            $fee = FeeStructure::find($data['feeStructureId']);
            if (! $fee) {
                throw new AppError('قلم شهریه انتخاب‌شده یافت نشد.', 404);
            }
        }
        $invoice = Invoice::create([
            'invoice_no' => $this->nextInvoiceNo($data['academicYear'] ?? null),
            'student_id' => $data['studentId'],
            'title' => $data['title'],
            'amount' => $data['amount'],
            'discount_amount' => $data['discountAmount'] ?? 0,
            'due_date' => $data['dueDate'],
            'notes' => $data['notes'] ?? null,
            'is_recurring' => $data['isRecurring'] ?? false,
            'recurring_period' => $data['recurringPeriod'] ?? null,
            'scholarship_id' => $data['scholarshipId'] ?? null,
            'academic_year' => $data['academicYear'] ?? null,
            'academic_term_id' => $data['academicTermId'] ?? null,
            'fee_structure_id' => $data['feeStructureId'] ?? null,
            'issued_by' => $request->user()->id,
            'issued_at' => now(),
            'status' => ($data['status'] ?? 'issued') === 'draft' ? 'draft' : 'issued',
        ]);
        AuditLogger::log($request, 'invoice.create', 'Invoice', $invoice->id, ['studentId' => $data['studentId'], 'amount' => $data['amount'], 'title' => $data['title']]);

        return response()->json(['success' => true, 'message' => 'صورتحساب ثبت شد.', 'data' => $invoice], 201);
    }

    public function getInvoice(Request $request, $id)
    {
        $invoice = Invoice::with([
            'student.user:id,first_name,last_name',
            'scholarship',
            'feeStructure:id,title',
            'payments.receiver:id,first_name,last_name',
            'installments' => fn ($q) => $q->orderBy('due_date')->orderBy('id'),
        ])->find($id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        $this->assertStudentVisible($request, $invoice->student_id);
        $s = $this->refreshInvoiceStatus($invoice);
        $arr = $invoice->toArray();
        $arr['paid'] = $s['paid'];
        $arr['due'] = $s['due'];

        return response()->json(['success' => true, 'data' => $arr]);
    }

    public function updateInvoice(Request $request, $id)
    {
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        if ($invoice->status === 'paid') {
            throw new AppError('صورتحساب پرداخت‌شده قابل ویرایش نیست.', 409);
        }
        if ($invoice->status === 'cancelled') {
            throw new AppError('صورتحساب لغوشده قابل ویرایش نیست.', 409);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:200',
            'amount' => 'sometimes|numeric|min:0',
            'discountAmount' => 'sometimes|numeric|min:0',
            'dueDate' => 'sometimes|date',
            'notes' => 'nullable|string|max:500',
            'isRecurring' => 'nullable|boolean',
            'recurringPeriod' => 'nullable|string|max:20',
        ]);
        $nextAmount = $data['amount'] ?? $invoice->amount;
        $nextDiscount = $data['discountAmount'] ?? ($invoice->discount_amount ?? 0);
        if ($this->cents($nextDiscount) > $this->cents($nextAmount)) {
            throw new AppError('مبلغ تخفیف نمی‌تواند بیشتر از مبلغ صورتحساب باشد.', 422);
        }
        $invoice->update($this->snake($data));
        $this->refreshInvoiceStatus($invoice);
        AuditLogger::log($request, 'invoice.update', 'Invoice', $invoice->id);

        return response()->json(['success' => true, 'message' => 'صورتحساب به‌روزرسانی شد.', 'data' => $invoice]);
    }

    public function issueInvoice(Request $request, $id)
    {
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        $invoice->update(['status' => 'issued', 'issued_by' => $request->user()->id, 'issued_at' => now()]);
        $this->refreshInvoiceStatus($invoice);
        AuditLogger::log($request, 'invoice.issue', 'Invoice', $invoice->id);

        return response()->json(['success' => true, 'message' => 'صورتحساب صادر شد.', 'data' => $invoice]);
    }

    public function cancelInvoice(Request $request, $id)
    {
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        if ($invoice->status === 'paid') {
            throw new AppError('صورتحساب پرداخت‌شده قابل لغو نیست؛ ابتدا استرداد ثبت کنید.', 409);
        }
        $hasPayments = Payment::where('invoice_id', $invoice->id)->count();
        if ($hasPayments > 0) {
            throw new AppError('این صورتحساب سابقه پرداخت دارد و قابل لغو نیست؛ می‌توانید مبلغ را استرداد کنید.', 409);
        }
        $invoice->update(['status' => 'cancelled']);
        AuditLogger::log($request, 'invoice.cancel', 'Invoice', $invoice->id);

        return response()->json(['success' => true, 'message' => 'صورتحساب لغو شد.']);
    }

    public function deleteInvoice(Request $request, $id)
    {
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        $hasPayments = Payment::where('invoice_id', $invoice->id)->count();
        if ($hasPayments > 0) {
            throw new AppError('این صورتحساب سابقه پرداخت دارد و برای حفظ تاریخچه مالی قابل حذف نیست.', 409);
        }
        $invoice->delete();
        AuditLogger::log($request, 'invoice.delete', 'Invoice', $id);

        return response()->json(['success' => true, 'message' => 'صورتحساب حذف شد.']);
    }

    /* ================= Payments & refunds ================= */

    public function listPayments(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Payment::query();
        foreach ($this->scopeStudentWhere($request) as $k => $v) {
            $query->where($k, $v);
        }
        if ($request->query('studentId')) {
            $query->where('student_id', $request->query('studentId'));
        }
        if ($request->query('type')) {
            $query->where('type', $request->query('type'));
        }
        $count = (clone $query)->count();
        $rows = $query->with(['student.user:id,first_name,last_name', 'invoice:id,invoice_no,title'])
            ->orderByDesc('paid_at')->offset($offset)->limit($limit)->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function ledger(Request $request)
    {
        $studentId = (int) $request->query('studentId');
        if (! $studentId) {
            throw new AppError('شناسه دانش‌آموز الزامی است.', 400);
        }
        $this->assertStudentVisible($request, $studentId);

        $invoices = Invoice::with('feeStructure:id,title')->where('student_id', $studentId)->orderByDesc('created_at')->get();
        $payments = Payment::where('student_id', $studentId)->orderByDesc('paid_at')->limit(500)->get();

        $totals = $this->invoicePaymentTotals($invoices->pluck('id')->all());
        $withBalances = $invoices->map(function ($inv) use ($totals) {
            $netPaid = $totals[$inv->id]['netPaid'] ?? 0;
            $total = $this->money($inv->amount) - $this->money($inv->discount_amount ?? 0);
            $arr = $inv->toArray();
            $arr['paid'] = $netPaid;
            $arr['due'] = $this->toman(max(0, $this->cents($total) - $this->cents($netPaid)));

            return $arr;
        });

        return response()->json(['success' => true, 'data' => ['invoices' => $withBalances, 'payments' => $payments]]);
    }

    private function applyMoneyMovement(array $p): Payment
    {
        $invoice = $p['invoice'];
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        if ($invoice->status === 'cancelled') {
            throw new AppError('صورتحساب لغو شده است.', 409);
        }
        $amtCents = $this->cents($p['amount']);
        if ($amtCents <= 0) {
            throw new AppError('مبلغ باید بزرگ‌تر از صفر باشد.', 422);
        }
        $totals = $this->invoicePaymentTotals([$invoice->id]);
        $paid = $totals[$invoice->id]['paid'] ?? 0;
        $refunded = $totals[$invoice->id]['refunded'] ?? 0;
        $total = $this->cents($invoice->amount) - $this->cents($invoice->discount_amount ?? 0);

        if ($p['type'] === 'payment') {
            $remaining = $total - ($this->cents($paid) - $this->cents($refunded));
            if ($amtCents > $remaining) {
                throw new AppError('مبلغ پرداختی بیشتر از بدهی باقی‌مانده است (بدهی: '.number_format($this->toman($remaining)).').', 422);
            }
        } else {
            $paidNet = $this->cents($paid) - $this->cents($refunded);
            if ($amtCents > $paidNet) {
                throw new AppError('مبلغ استرداد بیشتر از مبلغ پرداخت‌شده است.', 422);
            }
        }

        return Payment::create([
            'invoice_id' => $invoice->id,
            'student_id' => $invoice->student_id,
            'amount' => $p['amount'],
            'method' => $p['method'] ?? 'cash',
            'reference' => $p['reference'] ?? null,
            'receipt_no' => $this->nextReceiptNo(),
            'paid_at' => $p['type'] === 'payment' ? ($p['paidAt'] ?? now()) : now(),
            'received_by' => $p['userId'],
            'type' => $p['type'],
            'refund_reason' => $p['type'] === 'refund' ? ($p['reason'] ?? null) : null,
        ]);
    }

    private function syncInstallments($invoiceId, $userId): void
    {
        $installments = Installment::where('invoice_id', $invoiceId)->orderBy('due_date')->orderBy('id')->get();
        if (! count($installments)) {
            return;
        }
        $totals = $this->invoicePaymentTotals([$invoiceId]);
        $netPaid = $totals[$invoiceId]['netPaid'] ?? 0;
        $cum = 0;
        foreach ($installments as $inst) {
            $cum += $this->cents($inst->amount);
            $shouldBePaid = $cum <= $this->cents($netPaid);
            if ($shouldBePaid !== (bool) $inst->is_paid) {
                $inst->update([
                    'is_paid' => $shouldBePaid,
                    'paid_at' => $shouldBePaid ? now() : null,
                    'paid_by' => $shouldBePaid ? ($userId ?: $inst->paid_by) : null,
                ]);
            }
        }
    }

    private function createMoneyMovement(Request $request, string $type)
    {
        $data = $this->body([
            'invoiceId' => 'required|integer',
            'amount' => 'required|numeric|min:0.01',
            'method' => 'nullable|in:cash,card,transfer,cheque,online',
            'reference' => 'nullable|string|max:100',
            'reason' => 'nullable|string|max:500',
            'paidAt' => 'nullable|date',
        ]);
        $invoice = Invoice::find($data['invoiceId']);
        $this->assertStudentVisible($request, $invoice ? $invoice->student_id : 0);
        $payment = $this->applyMoneyMovement(array_merge($data, ['invoice' => $invoice, 'type' => $type, 'userId' => $request->user()->id]));
        $this->refreshInvoiceStatus($invoice);
        $this->syncInstallments($invoice->id, $request->user()->id);
        AuditLogger::log($request, $type === 'refund' ? 'payment.refund' : 'payment.create', 'Payment', $payment->id, ['invoiceId' => $data['invoiceId'], 'amount' => $data['amount'], 'method' => $data['method'] ?? 'cash', 'type' => $type]);

        return response()->json([
            'success' => true,
            'message' => $type === 'refund' ? 'استرداد ثبت شد.' : 'پرداخت ثبت شد.',
            'data' => $payment,
        ], 201);
    }

    public function recordPayment(Request $request)
    {
        return $this->createMoneyMovement($request, 'payment');
    }

    public function recordRefund(Request $request)
    {
        return $this->createMoneyMovement($request, 'refund');
    }

    /* ================= Installments ================= */

    public function listInstallments(Request $request, $id)
    {
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        $this->assertStudentVisible($request, $invoice->student_id);
        $rows = Installment::where('invoice_id', $invoice->id)->orderBy('due_date')->orderBy('id')->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function createInstallmentPlan(Request $request, $id)
    {
        $data = $this->body([
            'parts' => 'required|array|min:1',
            'parts.*.amount' => 'required|numeric|min:0',
            'parts.*.dueDate' => 'required|date',
        ]);
        $invoice = Invoice::find($id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        $this->assertStudentVisible($request, $invoice->student_id);
        if ($invoice->status === 'cancelled') {
            throw new AppError('صورتحساب لغو شده است.', 409);
        }
        $totals = $this->invoicePaymentTotals([$invoice->id]);
        $netPaid = $totals[$invoice->id]['netPaid'] ?? 0;
        $total = $this->cents($invoice->amount) - $this->cents($invoice->discount_amount ?? 0);
        $remaining = max(0, $total - $this->cents($netPaid));
        if ($remaining <= 0) {
            throw new AppError('این صورتحساب بدهی باقی‌مانده‌ای ندارد.', 422);
        }

        $sumParts = 0;
        foreach ($data['parts'] as $p) {
            $sumParts += $this->cents($p['amount']);
        }
        if ($sumParts !== $remaining) {
            throw new AppError('جمع مبالغ اقساط باید برابر با مانده بدهی باشد ('.number_format($this->toman($remaining)).' تومان).', 422);
        }

        $existing = Installment::where('invoice_id', $invoice->id)->get();
        if ($existing->contains(fn ($i) => $i->is_paid)) {
            throw new AppError('برنامه اقساط این صورتحساب قبلاً تسویه‌شده دارد و قابل تغییر نیست.', 409);
        }
        if (count($existing)) {
            Installment::where('invoice_id', $invoice->id)->delete();
        }
        $created = [];
        foreach ($data['parts'] as $i => $p) {
            $created[] = Installment::create([
                'invoice_id' => $invoice->id,
                'part_no' => $i + 1,
                'amount' => $this->toman($this->cents($p['amount'])),
                'due_date' => $p['dueDate'],
            ]);
        }
        AuditLogger::log($request, 'installment.plan.create', 'Installment', null, ['invoiceId' => $invoice->id, 'parts' => count($created)]);

        return response()->json(['success' => true, 'message' => 'برنامه اقساط ثبت شد.', 'data' => $created], 201);
    }

    public function payInstallment(Request $request, $id)
    {
        $data = $this->body([
            'method' => 'nullable|in:cash,card,transfer,cheque,online',
            'reference' => 'nullable|string|max:100',
            'paidAt' => 'nullable|date',
        ]);
        $installment = Installment::find($id);
        if (! $installment) {
            throw new AppError('قسط یافت نشد.', 404);
        }
        $invoice = Invoice::find($installment->invoice_id);
        if (! $invoice) {
            throw new AppError('صورتحساب یافت نشد.', 404);
        }
        $this->assertStudentVisible($request, $invoice->student_id);
        if ($installment->is_paid) {
            throw new AppError('این قسط قبلاً پرداخت شده است.', 409);
        }
        if ($invoice->status === 'cancelled') {
            throw new AppError('صورتحساب لغو شده است.', 409);
        }
        $firstUnpaid = Installment::where('invoice_id', $invoice->id)->where('is_paid', false)->orderBy('due_date')->orderBy('id')->first();
        if ($firstUnpaid && (string) $firstUnpaid->id !== (string) $installment->id) {
            throw new AppError('ابتدا قسط‌های قبلی را پرداخت کنید.', 409);
        }

        $payment = $this->applyMoneyMovement([
            'invoice' => $invoice,
            'amount' => $installment->amount,
            'method' => $data['method'] ?? 'cash',
            'reference' => $data['reference'] ?? null,
            'paidAt' => $data['paidAt'] ?? null,
            'type' => 'payment',
            'userId' => $request->user()->id,
        ]);
        $installment->update(['is_paid' => true, 'paid_at' => now(), 'paid_by' => $request->user()->id]);
        $this->refreshInvoiceStatus($invoice);
        AuditLogger::log($request, 'installment.pay', 'Installment', $installment->id, ['invoiceId' => $invoice->id, 'amount' => $installment->amount, 'paymentId' => $payment->id]);

        return response()->json([
            'success' => true,
            'message' => 'قسط '.$installment->part_no.' پرداخت شد.',
            'data' => ['installment' => array_merge($installment->toArray(), ['isPaid' => true]), 'payment' => $payment],
        ], 201);
    }

    /* ================= Vendors, expenses, budgets ================= */

    public function listVendors(Request $request)
    {
        return response()->json(['success' => true, 'data' => Vendor::orderBy('name')->get()]);
    }

    public function createVendor(Request $request)
    {
        $data = $this->body([
            'name' => 'required|string|max:150',
            'category' => 'nullable|string|max:50',
            'contactPerson' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);
        $row = Vendor::create($this->snake($data));
        AuditLogger::log($request, 'vendor.create', 'Vendor', $row->id);

        return response()->json(['success' => true, 'message' => 'تأمین‌کننده ثبت شد.', 'data' => $row], 201);
    }

    public function updateVendor(Request $request, $id)
    {
        $row = Vendor::find($id);
        if (! $row) {
            throw new AppError('تأمین‌کننده یافت نشد.', 404);
        }
        $data = $this->body([
            'name' => 'sometimes|string|max:150',
            'category' => 'nullable|string|max:50',
            'contactPerson' => 'nullable|string|max:100',
            'phone' => 'nullable|string|max:20',
            'email' => 'nullable|email|max:100',
            'address' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'vendor.update', 'Vendor', $row->id);

        return response()->json(['success' => true, 'message' => 'تأمین‌کننده به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteVendor(Request $request, $id)
    {
        $row = Vendor::find($id);
        if (! $row) {
            throw new AppError('تأمین‌کننده یافت نشد.', 404);
        }
        $used = Expense::where('vendor_id', $row->id)->count();
        if ($used > 0) {
            throw new AppError('این تأمین‌کننده سابقه هزینه دارد و قابل حذف نیست.', 409);
        }
        $row->delete();
        AuditLogger::log($request, 'vendor.delete', 'Vendor', $id);

        return response()->json(['success' => true, 'message' => 'تأمین‌کننده حذف شد.']);
    }

    private function assertBudgetCapacity($budgetId, $amount, $excludeId = null): void
    {
        if (! $budgetId) {
            return;
        }
        $budget = Budget::find($budgetId);
        if (! $budget) {
            throw new AppError('بودجه انتخاب‌شده یافت نشد.', 404);
        }
        $query = Expense::where('budget_id', $budgetId);
        if ($excludeId) {
            $query->where('id', '!=', $excludeId);
        }
        $spent = $query->get()->reduce(fn ($sum, $e) => $sum + $this->cents($e->amount), 0);
        $remaining = $this->cents($budget->amount) - $spent;
        if ($this->cents($amount) > $remaining) {
            throw new AppError('سقف بودجه «'.$budget->title.'» رد شده است؛ مانده فقط '.number_format($this->toman(max($remaining, 0))).' تومان است.', 409);
        }
    }

    public function listExpenses(Request $request)
    {
        [$page, $limit, $offset] = Helpers::paginate($request);

        $query = Expense::query();
        if ($request->query('category')) {
            $query->where('category', $request->query('category'));
        }
        $count = (clone $query)->count();
        $rows = $query->with(['vendor', 'budget'])
            ->orderByDesc('expense_date')->offset($offset)->limit($limit)->get();

        return response()->json(Helpers::paginated($rows, $count, $page, $limit));
    }

    public function createExpense(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:150',
            'category' => 'required|string|max:50',
            'amount' => 'required|numeric|min:0',
            'vendorId' => 'nullable|integer',
            'budgetId' => 'nullable|integer',
            'expenseDate' => 'nullable|date',
            'receiptUrl' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);
        if (! empty($data['vendorId'])) {
            $v = Vendor::find($data['vendorId']);
            if (! $v) {
                throw new AppError('تأمین‌کننده انتخاب‌شده یافت نشد.', 404);
            }
        }
        $this->assertBudgetCapacity($data['budgetId'] ?? null, $data['amount']);
        $row = Expense::create(array_merge($this->snake($data), ['paid_by' => $request->user()->id]));
        AuditLogger::log($request, 'expense.create', 'Expense', $row->id, ['amount' => $row->amount, 'category' => $row->category, 'budgetId' => $row->budget_id ?? null]);

        return response()->json(['success' => true, 'message' => 'هزینه ثبت شد.', 'data' => $row], 201);
    }

    public function updateExpense(Request $request, $id)
    {
        $row = Expense::find($id);
        if (! $row) {
            throw new AppError('هزینه یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:150',
            'category' => 'sometimes|string|max:50',
            'amount' => 'sometimes|numeric|min:0',
            'vendorId' => 'nullable|integer',
            'budgetId' => 'nullable|integer',
            'expenseDate' => 'nullable|date',
            'receiptUrl' => 'nullable|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);
        $this->assertBudgetCapacity($data['budgetId'] ?? $row->budget_id, $data['amount'] ?? $row->amount, $row->id);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'expense.update', 'Expense', $row->id);

        return response()->json(['success' => true, 'message' => 'هزینه به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteExpense(Request $request, $id)
    {
        $row = Expense::find($id);
        if (! $row) {
            throw new AppError('هزینه یافت نشد.', 404);
        }
        $row->delete();
        AuditLogger::log($request, 'expense.delete', 'Expense', $id);

        return response()->json(['success' => true, 'message' => 'هزینه حذف شد.']);
    }

    public function listBudgets(Request $request)
    {
        $rows = Budget::orderByDesc('year')->orderByDesc('id')->get();
        $spentById = [];
        if (count($rows)) {
            $expenses = Expense::whereNotNull('budget_id')->get(['budget_id', 'amount']);
            foreach ($expenses as $e) {
                $k = (string) $e->budget_id;
                $spentById[$k] = ($spentById[$k] ?? 0) + $this->cents($e->amount);
            }
        }
        $data = $rows->map(function ($b) use ($spentById) {
            $spentCents = $spentById[(string) $b->id] ?? 0;
            $spent = $this->toman($spentCents);
            $arr = $b->toArray();
            $arr['spent'] = $this->money($spent);
            $arr['remaining'] = $this->toman(max($this->cents($b->amount) - $spentCents, 0));
            $arr['overSpent'] = $this->cents($b->amount) - $spentCents < 0;

            return $arr;
        });

        return response()->json(['success' => true, 'data' => $data]);
    }

    public function budgetReport(Request $request)
    {
        $year = (int) ($request->query('year') ?: date('Y'));
        $budgets = Budget::orderBy('id')->get(['id', 'title', 'amount']);
        $expenses = Expense::whereNotNull('budget_id')
            ->where('expense_date', '>=', $year.'-01-01')
            ->where('expense_date', '<=', $year.'-12-31')
            ->get(['budget_id', 'amount', 'expense_date']);

        $faMonths = ['فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور', 'مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند'];
        $byBudget = $budgets->map(function ($b) use ($expenses, $faMonths, $year) {
            $mine = $expenses->filter(fn ($e) => (string) $e->budget_id === (string) $b->id);
            $spent = $mine->reduce(fn ($s, $e) => $s + $this->cents($e->amount), 0);
            $monthly = [];
            foreach ($faMonths as $m => $label) {
                $monthly[] = [
                    'month' => $label,
                    'spent' => $this->toman($mine->filter(fn ($e) => (int) date('n', strtotime($e->expense_date)) - 1 === $m)->reduce(fn ($s, $e) => $s + $this->cents($e->amount), 0)),
                ];
            }

            return [
                'id' => $b->id,
                'title' => $b->title,
                'amount' => $this->toman($this->cents($b->amount)),
                'spent' => $this->toman($spent),
                'remaining' => $this->toman(max($this->cents($b->amount) - $spent, 0)),
                'percent' => (float) $b->amount > 0 ? min(100, (int) round(($spent / $this->cents($b->amount)) * 100)) : 0,
                'monthly' => $monthly,
            ];
        });

        $monthly = [];
        foreach ($faMonths as $m => $label) {
            $monthly[] = [
                'month' => $label,
                'spent' => $this->toman($expenses->filter(fn ($e) => (int) date('n', strtotime($e->expense_date)) - 1 === $m)->reduce(fn ($s, $e) => $s + $this->cents($e->amount), 0)),
            ];
        }

        $totalAmount = $budgets->reduce(fn ($s, $b) => $s + $this->cents($b->amount), 0);
        $totalSpent = $expenses->reduce(fn ($s, $e) => $s + $this->cents($e->amount), 0);

        return response()->json(['success' => true, 'data' => [
            'year' => $year,
            'monthly' => $monthly,
            'byBudget' => $byBudget,
            'totals' => [
                'amount' => $this->toman($totalAmount),
                'spent' => $this->toman($totalSpent),
                'remaining' => $this->toman(max($totalAmount - $totalSpent, 0)),
                'percent' => $totalAmount > 0 ? min(100, (int) round(($totalSpent / $totalAmount) * 100)) : 0,
            ],
        ]]);
    }

    public function createBudget(Request $request)
    {
        $data = $this->body([
            'title' => 'required|string|max:150',
            'category' => 'required|string|max:50',
            'year' => 'required|integer',
            'amount' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);
        $row = Budget::create($this->snake($data));
        AuditLogger::log($request, 'budget.create', 'Budget', $row->id, ['amount' => $row->amount]);

        return response()->json(['success' => true, 'message' => 'بودجه ثبت شد.', 'data' => $row], 201);
    }

    public function updateBudget(Request $request, $id)
    {
        $row = Budget::find($id);
        if (! $row) {
            throw new AppError('بودجه یافت نشد.', 404);
        }
        $data = $this->body([
            'title' => 'sometimes|string|max:150',
            'category' => 'sometimes|string|max:50',
            'year' => 'sometimes|integer',
            'amount' => 'sometimes|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);
        $row->update($this->snake($data));
        AuditLogger::log($request, 'budget.update', 'Budget', $row->id);

        return response()->json(['success' => true, 'message' => 'بودجه به‌روزرسانی شد.', 'data' => $row]);
    }

    public function deleteBudget(Request $request, $id)
    {
        $row = Budget::find($id);
        if (! $row) {
            throw new AppError('بودجه یافت نشد.', 404);
        }
        $row->delete();
        AuditLogger::log($request, 'budget.delete', 'Budget', $id);

        return response()->json(['success' => true, 'message' => 'بودجه حذف شد.']);
    }
}
