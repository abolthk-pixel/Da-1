import { useState } from 'react';
import { useQuery } from '@tanstack/react-query';
import {
  ResponsiveContainer, BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, PieChart, Pie, Cell, Legend, LineChart, Line,
} from 'recharts';
import { formatDate } from '@/utils/formatDateTime';
import { reportsApi } from '@/api/reports';
import { classesApi } from '@/api/classes';
import { subjectsApi } from '@/api/subjects';
import { academicApi } from '@/api/academic';
import { PageHeader } from '@/components/ui/PageHeader';
import { StatCard } from '@/components/ui/StatCard';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { DataTable } from '@/components/ui/DataTable';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { Icon } from '@/components/icons/Icon';
import { useToast } from '@/components/ui/Toast';
import { useAppSelector } from '@/store/hooks';
import { useMoney, useBranding } from '@/hooks/useBranding';
import { faNum, fmtAxis, yTickStyle, xTickStyle, tooltipStyle } from '@/utils/chart';
import clsx from 'clsx';

const PIE_COLORS = ['#10B981', '#2563EB', '#F59E0B', '#EC4899', '#EF4444'];
const DIST_LABELS: Record<string, string> = { A: '۹۰٪ به بالا', B: '۷۵–۹۰٪', C: '۶۰–۷۵٪', D: '۵۰–۶۰٪', F: 'زیر ۵۰٪' };

const CATEGORIES = [
  { key: 'academic', label: 'آموزشی', icon: 'grades' as const },
  { key: 'finance', label: 'مالی', icon: 'finance' as const },
  { key: 'library', label: 'کتابخانه', icon: 'book' as const },
  { key: 'transport', label: 'سرویس مدرسه', icon: 'bus' as const },
  { key: 'articles', label: 'مقالات', icon: 'article' as const },
  { key: 'gallery', label: 'گالری', icon: 'gallery' as const },
  { key: 'messaging', label: 'پیام‌رسان', icon: 'communications' as const },
];

const num = (v: number | null | undefined) => (v == null ? '—' : Math.round(v).toLocaleString('fa-IR'));
const pct = (v: number | null | undefined) => (v == null ? '—' : `${Math.round(v).toLocaleString('fa-IR')}٪`);

function FilterSelect({ label, value, onChange, options, placeholder }: {
  label: string; value: number | ''; onChange: (v: number | '') => void;
  options: { value: number; label: string }[]; placeholder: string;
}) {
  return (
    <label className="block text-xs font-bold text-slate-500">
      {label}
      <select className="input mt-1.5 !w-auto min-w-36" value={value} onChange={(e) => onChange(e.target.value ? Number(e.target.value) : '')}>
        <option value="">{placeholder}</option>
        {options.map((o) => <option key={o.value} value={o.value}>{o.label}</option>)}
      </select>
    </label>
  );
}

/* ============================== ACADEMIC ============================== */
function AcademicTab() {
  const [classId, setClassId] = useState<number | ''>('');
  const [subjectId, setSubjectId] = useState<number | ''>('');
  const [termId, setTermId] = useState<number | ''>('');
  const [page, setPage] = useState(1);
  const [sort, setSort] = useState<'average' | 'name' | 'gradeCount'>('average');

  const branding = useBranding();
  const params = { classId: classId || undefined, subjectId: subjectId || undefined, termId: termId || undefined };
  const summaryQuery = useQuery({ queryKey: ['reports', 'academicSummary', params], queryFn: () => reportsApi.academicSummary(params) });
  const perfQuery = useQuery({ queryKey: ['reports', 'studentPerformance', { ...params, page, sort }], queryFn: () => reportsApi.studentPerformance({ ...params, page, sort, limit: 20 }) });
  const examQuery = useQuery({ queryKey: ['reports', 'examResults', params], queryFn: () => reportsApi.examResults(params) });
  const attendanceQuery = useQuery({ queryKey: ['reports', 'attendance', params], queryFn: () => reportsApi.attendance(params) });
  const assignmentQuery = useQuery({ queryKey: ['reports', 'assignments', params], queryFn: () => reportsApi.assignmentPerformance(params) });
  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  const subjectsQuery = useQuery({ queryKey: ['subjects'], queryFn: subjectsApi.list });
  const termsQuery = useQuery({ queryKey: ['terms'], queryFn: academicApi.terms });

  const s = summaryQuery.data?.data;
  const distData = s ? Object.entries(s.gradeDistribution).map(([k, v]) => ({ name: DIST_LABELS[k], key: k, value: v })) : [];
  const classData = (s?.classAverages ?? []).map((c) => ({ name: c.className, avg: c.average ?? 0 }));
  const perf = perfQuery.data?.data ?? [];
  const perfPagination = perfQuery.data?.pagination;
  const examRows = examQuery.data?.data ?? [];
  const att = attendanceQuery.data?.data;
  const assignments = assignmentQuery.data?.data ?? [];

  return (
    <div className="space-y-4">
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <FilterSelect label="کلاس" value={classId} onChange={setClassId} placeholder="همه کلاس‌ها" options={(classesQuery.data?.data ?? []).map((c) => ({ value: c.id, label: c.className }))} />
        <FilterSelect label="درس" value={subjectId} onChange={setSubjectId} placeholder="همه دروس" options={(subjectsQuery.data?.data ?? []).map((s) => ({ value: s.id, label: s.subjectName }))} />
        <FilterSelect label="ترم" value={termId} onChange={setTermId} placeholder="همه ترم‌ها" options={(termsQuery.data?.data ?? []).map((t) => ({ value: t.id, label: t.name }))} />
      </Card>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="تعداد کل نمرات" value={num(s?.overall.totalGrades)} icon={<Icon name="grades" size={20} />} loading={summaryQuery.isLoading} />
        <StatCard label="نمره قبولی" value={num(s?.overall.passingScore)} hint="درصد" icon={<Icon name="target" size={20} />} tone="blue" />
        <StatCard label="نرخ قبولی" value={pct(s?.overall.passRate)} icon={<Icon name="check" size={20} />} tone="green" loading={summaryQuery.isLoading} />
        <StatCard label="حداکثر نمره" value={num(branding.gradingMax)} hint={`معیار ۰ تا ${num(branding.gradingMax)}`} icon={<Icon name="chart" size={20} />} tone="amber" />
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="p-5">
          <h3 className="mb-4 text-sm font-extrabold">پراکندگی نمرات</h3>
          <div className="h-64">
            {summaryQuery.isLoading ? <Skeleton className="h-full w-full" /> : (
              <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                  <Pie data={distData} dataKey="value" nameKey="name" innerRadius={55} outerRadius={85} paddingAngle={2}>
                    {distData.map((_, i) => <Cell key={i} fill={PIE_COLORS[i % PIE_COLORS.length]} />)}
                  </Pie>
                  <Legend wrapperStyle={{ fontFamily: 'Vazirmatn', fontSize: 11 }} />
                  <Tooltip contentStyle={{ fontFamily: 'Vazirmatn', borderRadius: 10, direction: 'rtl' }} />
                </PieChart>
              </ResponsiveContainer>
            )}
          </div>
        </Card>
        <Card className="p-5">
          <h3 className="mb-4 text-sm font-extrabold">میانگین نمرات کلاس‌ها</h3>
          <div className="h-64">
            {summaryQuery.isLoading ? <Skeleton className="h-full w-full" /> : classData.length === 0 ? <EmptyState title="داده‌ای یافت نشد" /> : (
              <ResponsiveContainer width="100%" height="100%">
                <BarChart data={classData}>
                  <CartesianGrid strokeDasharray="3 3" stroke="rgba(148,163,184,.2)" />
                  {/* textAnchor 'start' keeps RTL Y ticks in the axis gutter instead of over the bars; preserveStartEnd avoids colliding class-name labels on narrow widths. */}
                  <XAxis dataKey="name" tick={xTickStyle} tickMargin={6} interval="preserveStartEnd" />
                  <YAxis domain={[0, branding.gradingMax]} width={48} tickFormatter={faNum} tick={yTickStyle} />
                  <Tooltip contentStyle={tooltipStyle} formatter={(v: any) => faNum(Number(v))} />
                  <Bar dataKey="avg" fill="#2563EB" radius={[4, 4, 0, 0]} />
                </BarChart>
              </ResponsiveContainer>
            )}
          </div>
        </Card>
      </div>

      <Card className="p-5">
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-sm font-extrabold">میانگین دروس</h3>
        </div>
        <div className="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-4">
          {(s?.subjectAverages ?? []).map((sub) => (
            <div key={sub.subjectId} className="rounded-lg border border-slate-200 dark:border-white/10 p-3">
              <p className="text-xs text-slate-400">{sub.subjectName}</p>
              <p className="num mt-1 text-lg font-extrabold">{sub.average == null ? '—' : sub.average.toLocaleString('fa-IR')}</p>
              <p className="text-[10px] text-slate-400 num">{sub.gradeCount.toLocaleString('fa-IR')} نمره</p>
            </div>
          ))}
          {(s?.subjectAverages ?? []).length === 0 && <p className="col-span-full text-center text-xs text-slate-400 py-6">داده‌ای یافت نشد</p>}
        </div>
      </Card>

      <Card className="p-5">
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h3 className="text-sm font-extrabold">عملکرد دانش‌آموزان</h3>
          <select className="input !w-auto" value={sort} onChange={(e) => { setSort(e.target.value as any); setPage(1); }}>
            <option value="average">مرتب‌سازی: میانگین</option>
            <option value="name">مرتب‌سازی: نام</option>
            <option value="gradeCount">مرتب‌سازی: تعداد نمره</option>
          </select>
        </div>
        <DataTable
          columns={[
            { key: 'rank', header: 'رتبه', numeric: true, render: (r) => r.rank == null ? '—' : r.rank.toLocaleString('fa-IR') },
            { key: 'name', header: 'دانش‌آموز', render: (r) => r.studentName || '—' },
            { key: 'class', header: 'کلاس', render: (r) => r.className || '—' },
            { key: 'avg', header: 'میانگین', numeric: true, render: (r) => r.average == null ? '—' : r.average.toLocaleString('fa-IR') },
            { key: 'count', header: 'تعداد نمره', numeric: true, render: (r) => r.gradeCount.toLocaleString('fa-IR') },
          ]}
          rows={perf}
          keyExtractor={(r) => r.studentId}
          loading={perfQuery.isLoading}
          emptyTitle="دانش‌آموزی یافت نشد"
          page={page}
          totalPages={perfPagination?.totalPages ?? 1}
          onPageChange={setPage}
        />
      </Card>

      <Card className="p-5">
        <h3 className="mb-3 text-sm font-extrabold">نتایج آزمون‌ها</h3>
        <DataTable
          columns={[
            { key: 'exam', header: 'آزمون', render: (r) => `${r.examTitle} (${r.subjectName})` },
            { key: 'student', header: 'دانش‌آموز', render: (r) => r.studentName || '—' },
            { key: 'marks', header: 'نمره', numeric: true, render: (r) => `${r.marks.toLocaleString('fa-IR')} از ${r.maxMarks.toLocaleString('fa-IR')}` },
            { key: 'pct', header: 'درصد', numeric: true, render: (r) => pct(r.percentage) },
            { key: 'date', header: 'تاریخ', render: (r) => (r.examDate ? formatDate(r.examDate) : '—') },
          ]}
          rows={examRows}
          keyExtractor={(r) => r.examResultId}
          loading={examQuery.isLoading}
          emptyTitle="نتیجه آزمونی ثبت نشده"
        />
      </Card>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="p-5">
          <h3 className="mb-3 text-sm font-extrabold">حضور و غیاب</h3>
          <div className="mb-3 grid grid-cols-3 gap-2 text-center">
            <div className="rounded-lg bg-emerald-50 dark:bg-emerald-500/10 p-3"><p className="num text-lg font-extrabold text-emerald-600">{num(att?.summary.present)}</p><p className="text-[11px] text-slate-400">حاضر</p></div>
            <div className="rounded-lg bg-red-50 dark:bg-red-500/10 p-3"><p className="num text-lg font-extrabold text-red-500">{num(att?.summary.absent)}</p><p className="text-[11px] text-slate-400">غایب</p></div>
            <div className="rounded-lg bg-amber-50 dark:bg-amber-500/10 p-3"><p className="num text-lg font-extrabold text-amber-600">{num(att?.summary.leave)}</p><p className="text-[11px] text-slate-400">مرخصی</p></div>
          </div>
          <DataTable
            columns={[
              { key: 'name', header: 'دانش‌آموز', render: (r) => r.studentName || '—' },
              { key: 'rate', header: 'نرخ حضور', numeric: true, render: (r) => pct(r.attendanceRate) },
              { key: 'total', header: 'جلسات', numeric: true, render: (r) => r.total.toLocaleString('fa-IR') },
            ]}
            rows={att?.students ?? []}
            keyExtractor={(r) => r.studentId}
            loading={attendanceQuery.isLoading}
            emptyTitle="رکورد حضوری ثبت نشده"
          />
        </Card>

        <Card className="p-5">
          <h3 className="mb-3 text-sm font-extrabold">عملکرد تکالیف</h3>
          <DataTable
            columns={[
              { key: 'title', header: 'تکلیف', render: (r) => r.title },
              { key: 'sub', header: 'تحویل', numeric: true, render: (r) => `${r.submitted.toLocaleString('fa-IR')} (${r.late.toLocaleString('fa-IR')} تأخیر)` },
              { key: 'avg', header: 'میانگین نمره', numeric: true, render: (r) => r.averageGrade == null ? '—' : r.averageGrade.toLocaleString('fa-IR') },
            ]}
            rows={assignments}
            keyExtractor={(r) => r.assignmentId}
            loading={assignmentQuery.isLoading}
            emptyTitle="تکلیفی ثبت نشده"
          />
        </Card>
      </div>
    </div>
  );
}

/* ============================== FINANCE ============================== */
function FinanceTab() {
  const [year, setYear] = useState(new Date().getFullYear());
  const fmt = useMoney();
  const summaryQuery = useQuery({ queryKey: ['reports', 'financeSummary', year], queryFn: () => reportsApi.financeSummary({ year }) });
  const outstandingQuery = useQuery({ queryKey: ['reports', 'financeOutstanding'], queryFn: () => reportsApi.financeOutstanding() });
  const paymentsQuery = useQuery({ queryKey: ['reports', 'financePayments'], queryFn: () => reportsApi.financePayments({ limit: 100 }) });

  const s = summaryQuery.data?.data;
  const monthly = (s?.monthlyRevenue ?? []).map((m, i) => ({ name: m.month, درآمد: m.value, هزینه: s?.monthlyExpenses?.[i]?.value ?? 0 }));
  const outstanding = outstandingQuery.data?.data ?? [];
  const payments = paymentsQuery.data?.data ?? [];

  return (
    <div className="space-y-4">
      <Card className="flex flex-wrap items-end gap-3 p-4">
        <FilterSelect label="سال تحصیلی" value={year} onChange={(v) => setYear(v === '' ? new Date().getFullYear() : Number(v))} placeholder="" options={[2024, 2025, 2026, 2027].map((y) => ({ value: y, label: y.toLocaleString('fa-IR') }))} />
      </Card>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="درآمد وصولی" value={fmt(s?.revenue)} icon={<Icon name="finance" size={20} />} tone="green" loading={summaryQuery.isLoading} />
        <StatCard label="هزینه‌ها" value={fmt(s?.expenses)} icon={<Icon name="chart" size={20} />} tone="amber" loading={summaryQuery.isLoading} />
        <StatCard label="خالص نقدینگی" value={fmt(s?.netCash)} icon={<Icon name="target" size={20} />} tone="blue" loading={summaryQuery.isLoading} />
        <StatCard label="بدهی معوق" value={fmt(s?.outstanding)} hint={`${num(s?.outstandingInvoices)} صورتحساب`} icon={<Icon name="wallet" size={20} />} tone="red" loading={summaryQuery.isLoading} />
      </div>

      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="شهریه صادرشده" value={fmt(s?.tuitionBilled)} icon={<Icon name="file" size={20} />} loading={summaryQuery.isLoading} />
        <StatCard label="تخفیف‌ها" value={fmt(s?.discounts)} icon={<Icon name="minus" size={20} />} loading={summaryQuery.isLoading} />
        <StatCard label="بورسیه‌های ثابت" value={fmt(s?.scholarshipsFixed)} icon={<Icon name="award" size={20} />} loading={summaryQuery.isLoading} />
        <StatCard label="استردادها" value={fmt(s?.refunds)} icon={<Icon name="refresh" size={20} />} loading={summaryQuery.isLoading} />
      </div>

      <Card className="p-5">
        <h3 className="mb-4 text-sm font-extrabold">جریان نقدی ماهانه ({year.toLocaleString('fa-IR')})</h3>
        <div className="h-72">
          {summaryQuery.isLoading ? <Skeleton className="h-full w-full" /> : (
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={monthly}>
                <CartesianGrid strokeDasharray="3 3" stroke="rgba(148,163,184,.2)" />
                <XAxis dataKey="name" tick={xTickStyle} tickMargin={6} />
                {/* yTickStyle uses textAnchor 'start': RTL 'end'-anchored ticks extend right over the plot — keep them in the axis gutter */}
                <YAxis width={72} tickFormatter={fmtAxis} tick={yTickStyle} />
                <Tooltip contentStyle={tooltipStyle} formatter={(v: any) => Math.round(Number(v)).toLocaleString('fa-IR')} />
                <Legend wrapperStyle={{ fontFamily: 'Vazirmatn', fontSize: 12 }} />
                <Line type="monotone" dataKey="درآمد" stroke="#10B981" strokeWidth={2} dot={false} />
                <Line type="monotone" dataKey="هزینه" stroke="#F59E0B" strokeWidth={2} dot={false} />
              </LineChart>
            </ResponsiveContainer>
          )}
        </div>
      </Card>

      <Card className="p-5">
        <h3 className="mb-3 text-sm font-extrabold">بدهی‌های معوق دانش‌آموزان</h3>
        <DataTable
          columns={[
            { key: 'name', header: 'دانش‌آموز', render: (r) => r.studentName || '—' },
            { key: 'class', header: 'کلاس', render: (r) => r.className || '—' },
            { key: 'invoices', header: 'صورتحساب باز', numeric: true, render: (r) => r.openInvoices.toLocaleString('fa-IR') },
            { key: 'due', header: 'مبلغ بدهی', numeric: true, render: (r) => fmt(r.due) },
            { key: 'overdue', header: 'وضعیت', render: (r) => (r.overdue ? <span className="text-red-500 font-bold">سررسید گذشته</span> : <span className="text-slate-400">در موعد</span>) },
          ]}
          rows={outstanding}
          keyExtractor={(r) => r.studentId}
          loading={outstandingQuery.isLoading}
          emptyTitle="بدهی معوقی وجود ندارد"
        />
      </Card>

      <Card className="p-5">
        <h3 className="mb-3 text-sm font-extrabold">پرداخت‌ها و استردادها</h3>
        <DataTable
          columns={[
            { key: 'receipt', header: 'رسید', render: (r) => r.receiptNo ?? '—' },
            { key: 'student', header: 'دانش‌آموز', render: (r) => `${r.Student?.User?.firstName ?? ''} ${r.Student?.User?.lastName ?? ''}`.trim() || '—' },
            { key: 'type', header: 'نوع', render: (r) => (r.type === 'refund' ? 'استرداد' : 'پرداخت') },
            { key: 'amount', header: 'مبلغ', numeric: true, render: (r) => fmt(r.amount) },
            { key: 'date', header: 'تاریخ', render: (r) => new Date(r.paidAt).toLocaleDateString('fa-IR') },
          ]}
          rows={payments}
          keyExtractor={(r) => r.id}
          loading={paymentsQuery.isLoading}
          emptyTitle="پرداختی ثبت نشده"
        />
      </Card>
    </div>
  );
}

/* ============================== LIBRARY ============================== */
function LibraryTab() {
  const fmt = useMoney();
  const { data, isLoading } = useQuery({ queryKey: ['reports', 'library'], queryFn: reportsApi.librarySummary });
  const d = data?.data;
  const statusData = (d?.copiesByStatus ?? []).map((s) => ({ name: s.status, value: s.n }));
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="کل کتاب‌ها" value={num(d?.totalBooks)} icon={<Icon name="book" size={20} />} loading={isLoading} />
        <StatCard label="نسخه‌ها" value={num(d?.totalCopies)} hint={`${num(d?.available)} موجود`} icon={<Icon name="copy" size={20} />} loading={isLoading} />
        <StatCard label="امانت جاری" value={num(d?.borrowed)} hint={`${num(d?.overdue)} دیرکرد`} icon={<Icon name="clock" size={20} />} tone="amber" loading={isLoading} />
        <StatCard label="جریمه معوق" value={fmt(d?.finesOutstanding)} icon={<Icon name="wallet" size={20} />} tone="red" loading={isLoading} />
      </div>
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="p-5">
          <h3 className="mb-4 text-sm font-extrabold">وضعیت نسخه‌ها</h3>
          <div className="h-64">
            {isLoading ? <Skeleton className="h-full w-full" /> : (
              <ResponsiveContainer width="100%" height="100%">
                <PieChart>
                  <Pie data={statusData} dataKey="value" nameKey="name" innerRadius={55} outerRadius={85} paddingAngle={2}>
                    {statusData.map((_, i) => <Cell key={i} fill={PIE_COLORS[i % PIE_COLORS.length]} />)}
                  </Pie>
                  <Legend wrapperStyle={{ fontFamily: 'Vazirmatn', fontSize: 11 }} />
                  <Tooltip contentStyle={{ fontFamily: 'Vazirmatn', borderRadius: 10, direction: 'rtl' }} />
                </PieChart>
              </ResponsiveContainer>
            )}
          </div>
        </Card>
        <Card className="p-5">
          <h3 className="mb-3 text-sm font-extrabold">پرامانت‌ترین کتاب‌ها</h3>
          <DataTable
            columns={[
              { key: 'title', header: 'عنوان', render: (r) => r.title },
              { key: 'count', header: 'تعداد امانت', numeric: true, render: (r) => r.loanCount.toLocaleString('fa-IR') },
            ]}
            rows={d?.popularBooks ?? []}
            keyExtractor={(r) => r.bookId}
            loading={isLoading}
            emptyTitle="امانتی ثبت نشده"
          />
        </Card>
      </div>
    </div>
  );
}

/* ============================== TRANSPORT ============================== */
function TransportTab() {
  const fmt = useMoney();
  const { data, isLoading } = useQuery({ queryKey: ['reports', 'transport'], queryFn: reportsApi.transportSummary });
  const d = data?.data;
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="اتوبوس‌ها" value={num(d?.busCount)} hint={`${num(d?.activeBuses)} فعال`} icon={<Icon name="bus" size={20} />} loading={isLoading} />
        <StatCard label="مسیرها" value={num(d?.routeCount)} hint={`${num(d?.stops)} ایستگاه`} icon={<Icon name="list" size={20} />} loading={isLoading} />
        <StatCard label="دانش‌آموز سوار" value={num(d?.assignedStudents)} icon={<Icon name="students" size={20} />} tone="blue" loading={isLoading} />
        <StatCard label="هزینه سوخت" value={fmt(d?.fuelCost)} hint={`${num(d?.fuelLiters)} لیتر`} icon={<Icon name="chart" size={20} />} tone="amber" loading={isLoading} />
      </div>
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="p-5">
          <h3 className="mb-3 text-sm font-extrabold">ظرفیت و وضعیت اتوبوس‌ها</h3>
          <DataTable
            columns={[
              { key: 'num', header: 'اتوبوس', render: (r) => r.busNumber },
              { key: 'cap', header: 'ظرفیت', numeric: true, render: (r) => r.capacity.toLocaleString('fa-IR') },
              { key: 'routes', header: 'مسیرها', numeric: true, render: (r) => r.routes.toLocaleString('fa-IR') },
              { key: 'status', header: 'وضعیت', render: (r) => r.status },
            ]}
            rows={d?.buses ?? []}
            keyExtractor={(r) => r.busId}
            loading={isLoading}
            emptyTitle="اتوبوسی ثبت نشده"
          />
        </Card>
        <Card className="p-5">
          <h3 className="mb-3 text-sm font-extrabold">مسیرها و تعداد مسافر</h3>
          <DataTable
            columns={[
              { key: 'name', header: 'مسیر', render: (r) => r.name },
              { key: 'assigned', header: 'مسافر', numeric: true, render: (r) => r.assigned.toLocaleString('fa-IR') },
            ]}
            rows={d?.routes ?? []}
            keyExtractor={(r) => r.routeId}
            loading={isLoading}
            emptyTitle="مسیری ثبت نشده"
          />
        </Card>
      </div>
      <Card className="p-5">
        <h3 className="mb-3 text-sm font-extrabold">هزینه سوخت و تعمیرات</h3>
        <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
          <StatCard label="هزینه سوخت" value={fmt(d?.fuelCost)} icon={<Icon name="chart" size={20} />} tone="amber" />
          <StatCard label="سوخت مصرفی" value={num(d?.fuelLiters)} hint="لیتر" icon={<Icon name="chart" size={20} />} />
          <StatCard label="هزینه تعمیرات" value={fmt(d?.maintenanceCost)} icon={<Icon name="settings" size={20} />} tone="red" />
        </div>
      </Card>
    </div>
  );
}

/* ============================== ARTICLES ============================== */
function ArticlesTab() {
  const { data, isLoading } = useQuery({ queryKey: ['reports', 'articles'], queryFn: reportsApi.articlesSummary });
  const d = data?.data;
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="مقالات" value={num(d?.total)} hint={`${num(d?.published)} منتشرشده`} icon={<Icon name="article" size={20} />} loading={isLoading} />
        <StatCard label="بازدید کل" value={num(d?.totalViews)} icon={<Icon name="eye" size={20} />} tone="blue" loading={isLoading} />
        <StatCard label="نظرات" value={num(d?.comments)} icon={<Icon name="communications" size={20} />} loading={isLoading} />
        <StatCard label="نشان‌ها و واکنش‌ها" value={num((d?.bookmarks ?? 0) + (d?.reactions ?? 0))} icon={<Icon name="heart" size={20} />} tone="green" loading={isLoading} />
      </div>
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="p-5">
          <h3 className="mb-3 text-sm font-extrabold">پر‌بازدیدترین مقالات</h3>
          <DataTable
            columns={[
              { key: 'title', header: 'عنوان', render: (r) => r.title },
              { key: 'views', header: 'بازدید', numeric: true, render: (r) => r.viewCount.toLocaleString('fa-IR') },
            ]}
            rows={d?.topArticles ?? []}
            keyExtractor={(r) => r.id}
            loading={isLoading}
            emptyTitle="مقاله‌ای منتشر نشده"
          />
        </Card>
        <Card className="p-5">
          <h3 className="mb-3 text-sm font-extrabold">نویسندگان</h3>
          <DataTable
            columns={[
              { key: 'name', header: 'نویسنده', render: (r) => r.name || '—' },
              { key: 'count', header: 'مقالات', numeric: true, render: (r) => r.articleCount.toLocaleString('fa-IR') },
              { key: 'views', header: 'بازدید', numeric: true, render: (r) => r.totalViews.toLocaleString('fa-IR') },
            ]}
            rows={d?.authors ?? []}
            keyExtractor={(r) => r.authorId}
            loading={isLoading}
            emptyTitle="نویسنده‌ای ثبت نشده"
          />
        </Card>
      </div>
    </div>
  );
}

/* ============================== GALLERY ============================== */
function GalleryTab() {
  const { data, isLoading } = useQuery({ queryKey: ['reports', 'gallery'], queryFn: reportsApi.gallerySummary });
  const d = data?.data;
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="آلبوم‌ها" value={num(d?.albums)} icon={<Icon name="gallery" size={20} />} loading={isLoading} />
        <StatCard label="رسانه‌ها" value={num(d?.media)} hint={`${num(d?.images)} تصویر`} icon={<Icon name="image" size={20} />} tone="blue" loading={isLoading} />
        <StatCard label="ویدیو و سند" value={num((d?.videos ?? 0) + (d?.documents ?? 0))} icon={<Icon name="video" size={20} />} loading={isLoading} />
        <StatCard label="حجم کل" value={`${num(d?.totalSizeBytes ? Math.round(d.totalSizeBytes / 1048576) : 0)} مگابایت`} icon={<Icon name="files" size={20} />} tone="green" loading={isLoading} />
      </div>
      <Card className="p-5">
        <h3 className="mb-3 text-sm font-extrabold">آلبوم‌ها</h3>
        <DataTable
          columns={[
            { key: 'title', header: 'آلبوم', render: (r) => r.title },
            { key: 'count', header: 'تعداد رسانه', numeric: true, render: (r) => r.mediaCount.toLocaleString('fa-IR') },
          ]}
          rows={d?.albumsDetail ?? []}
          keyExtractor={(r) => r.albumId}
          loading={isLoading}
          emptyTitle="آلبومی ثبت نشده"
        />
      </Card>
    </div>
  );
}

/* ============================== MESSAGING ============================== */
function MessagingTab() {
  const { data, isLoading } = useQuery({ queryKey: ['reports', 'messaging'], queryFn: reportsApi.messagingSummary });
  const d = data?.data;
  return (
    <div className="space-y-4">
      <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="گفتگوها" value={num(d?.conversations)} hint={`${num(d?.direct)} شخصی، ${num(d?.group)} گروهی`} icon={<Icon name="communications" size={20} />} loading={isLoading} />
        <StatCard label="پیام‌ها" value={num(d?.messages)} icon={<Icon name="send" size={20} />} tone="blue" loading={isLoading} />
        <StatCard label="اعضا" value={num(d?.members)} icon={<Icon name="users" size={20} />} loading={isLoading} />
      </div>
      <Card className="p-5">
        <h3 className="mb-3 text-sm font-extrabold">فعال‌ترین گفتگوها</h3>
        <DataTable
          columns={[
            { key: 'id', header: 'شناسه', numeric: true, render: (r) => r.conversationId.toLocaleString('fa-IR') },
            { key: 'type', header: 'نوع', render: (r) => (r.type === 'group' ? 'گروهی' : 'شخصی') },
            { key: 'count', header: 'تعداد پیام', numeric: true, render: (r) => r.messageCount.toLocaleString('fa-IR') },
          ]}
          rows={d?.topConversations ?? []}
          keyExtractor={(r) => r.conversationId}
          loading={isLoading}
          emptyTitle="گفتگویی ثبت نشده"
        />
      </Card>
    </div>
  );
}

export default function Reports() {
  const toast = useToast();
  const role = useAppSelector((s) => s.auth.user?.role);
  const isAdmin = role === 'admin';
  const [category, setCategory] = useState('academic');
  const [exporting, setExporting] = useState<string | null>(null);

  async function handleExport(type: 'students' | 'grades' | 'attendance') {
    setExporting(type);
    try {
      await reportsApi.exportCsv(type);
      toast.show('فایل CSV با موفقیت دانلود شد');
    } catch (err: any) {
      toast.show(err?.response?.data?.message || 'خطا در دریافت خروجی', 'error');
    } finally {
      setExporting(null);
    }
  }

  const visibleCategories = CATEGORIES.filter((c) => c.key !== 'finance' || isAdmin);

  return (
    <div>
      <PageHeader
        title="گزارش‌ها و تحلیل‌ها"
        subtitle="گزارش‌های واقعی، محاسبه‌شده از پایگاه‌داده — نه آمار ساختگی"
        actions={(
          <>
            {(['students', 'grades', 'attendance'] as const).map((t) => (
              <Button key={t} variant="secondary" size="sm" loading={exporting === t} onClick={() => handleExport(t)}>
                <Icon name="download" size={14} /> {t === 'students' ? 'دانش‌آموزان' : t === 'grades' ? 'نمرات' : 'حضور و غیاب'}
              </Button>
            ))}
            <Button size="sm" onClick={() => window.print()}><Icon name="print" size={14} /> چاپ</Button>
          </>
        )}
      />

      <div className="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 dark:border-white/10 bg-white/70 dark:bg-slate-900/50 p-1 backdrop-blur-md">
        {visibleCategories.map((c) => (
          <button
            key={c.key}
            onClick={() => setCategory(c.key)}
            className={clsx('flex items-center gap-2 whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors', category === c.key ? 'bg-primary text-white shadow-e2' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5')}
          >
            <Icon name={c.icon} size={16} /> {c.label}
          </button>
        ))}
      </div>

      {category === 'academic' && <AcademicTab />}
      {category === 'finance' && isAdmin && <FinanceTab />}
      {category === 'library' && <LibraryTab />}
      {category === 'transport' && <TransportTab />}
      {category === 'articles' && <ArticlesTab />}
      {category === 'gallery' && <GalleryTab />}
      {category === 'messaging' && <MessagingTab />}
    </div>
  );
}
