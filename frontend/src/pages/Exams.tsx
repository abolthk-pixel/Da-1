import { useEffect, useState } from 'react';
import { useLocation, useNavigate } from 'react-router-dom';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { formatDate } from '@/utils/formatDateTime';
import { academicApi } from '@/api/academic';
import { classesApi } from '@/api/classes';
import { subjectsApi } from '@/api/subjects';
import { meApi } from '@/api/me';
import { parentsApi } from '@/api/parents';
import { PageHeader } from '@/components/ui/PageHeader';
import JalaliDatePicker, { JalaliDateRangePicker } from '@/components/ui/JalaliDatePicker';
import { StatCard } from '@/components/ui/StatCard';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { NumInput } from '@/components/ui/NumInput';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { TableSkeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import type { Exam, ReportCard } from '@/types';
import { scoreError } from '@/constants/academic';
import { EXAM_STATUS_BADGE } from '@/constants/examStatus';
import { useLookupLabels } from '@/hooks/useLabels';

/** "HH:MM[:SS]" → Persian digits (minutes only); empty → ''. */
const faTimeOf = (v?: string | null) => {
  const m = /^(\d{1,2}):(\d{2})/.exec(v ?? '');
  return m ? `${m[1]}:${m[2]}`.replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]) : '';
};
import clsx from 'clsx';

function Tabs({ tabs, active, onChange }: { tabs: { key: string; label: string }[]; active: string; onChange: (k: string) => void }) {
  return (
    <div className="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 dark:border-white/10 bg-white/70 dark:bg-slate-900/50 p-1 backdrop-blur-md">
      {tabs.map((t) => (
        <button
          key={t.key}
          onClick={() => onChange(t.key)}
          className={clsx(
            'whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors',
            active === t.key ? 'bg-primary text-white shadow-e2' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5'
          )}
        >
          {t.label}
        </button>
      ))}
    </div>
  );
}

/* ---------------- Terms ---------------- */
function TermsTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState({ name: '', startDate: '', endDate: '' });
  const { data, isLoading } = useQuery({ queryKey: ['terms'], queryFn: academicApi.terms });

  const create = useMutation({
    mutationFn: academicApi.createTerm,
    onSuccess: () => { toast.show('سال تحصیلی ثبت شد'); setOpen(false); setForm({ name: '', startDate: '', endDate: '' }); qc.invalidateQueries({ queryKey: ['terms'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const activate = useMutation({
    mutationFn: academicApi.activateTerm,
    onSuccess: () => { toast.show('سال تحصیلی فعال شد'); qc.invalidateQueries({ queryKey: ['terms'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  return (
    <Card className="overflow-hidden">
      <div className="flex items-center justify-between border-b border-slate-200 dark:border-white/10 p-4">
        <h2 className="font-extrabold">سال‌های تحصیلی</h2>
        <Button size="sm" onClick={() => setOpen(true)}><Icon name="plus" size={15} />سال جدید</Button>
      </div>
      {isLoading ? <TableSkeleton cols={3} /> : (
        <table className="w-full text-right">
          <thead><tr>{['نام', 'بازه', 'وضعیت', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
          <tbody>
            {(data?.data ?? []).map((t) => (
              <tr key={t.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                <td className="px-4 py-3 text-sm font-bold">{t.name}</td>
                <td className="num px-4 py-3 text-sm">
                  {t.startDate ? (
                    <>
                      {formatDate(t.startDate)}
                      {t.endDate && (
                        <>
                          <span className="mx-1.5 text-slate-400">تا</span>
                          {formatDate(t.endDate)}
                        </>
                      )}
                    </>
                  ) : t.endDate ? formatDate(t.endDate) : '—'}
                </td>
                <td className="px-4 py-3">{t.isActive ? <Badge color="green">فعال</Badge> : <Badge color="gray">غیرفعال</Badge>}</td>
                <td className="px-4 py-3">
                  {!t.isActive && (
                    <Button size="sm" variant="secondary" onClick={() => activate.mutate(t.id)} loading={activate.isPending}>فعال‌سازی</Button>
                  )}
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      )}
      <Modal open={open} onClose={() => setOpen(false)} title="سال تحصیلی جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">نام<span className="text-red-500">*</span>
            <input className="input mt-1.5" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} placeholder="مثلاً سال تحصیلی ۱۴۰۴-۱۴۰۵" />
          </label>
          <label className="block text-xs font-bold text-slate-500">بازهٔ سال تحصیلی
            <JalaliDateRangePicker
              className="mt-1.5"
              start={form.startDate}
              end={form.endDate}
              onChange={(s, e) => setForm({ ...form, startDate: s, endDate: e })}
            />
          </label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => create.mutate(form as any)} loading={create.isPending}>ثبت</Button>
          </div>
        </div>
      </Modal>
    </Card>
  );
}

/* ---------------- Exam list + management ---------------- */
function ExamListTab({ initialEdit, onConsumed }: { initialEdit?: Partial<Exam> | null; onConsumed?: () => void }) {
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const canEdit = role === 'admin' || role === 'teacher';
  const [open, setOpen] = useState(false);
  const [gradeExam, setGradeExam] = useState<Exam | null>(null);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<Partial<Exam>>({});

  // Deep-link from the Calendar («ویرایش آزمون» on an exam chip): open the
  // edit modal prefilled with the handed-over exam, then consume the request
  // so switching tabs later never re-opens it.
  useEffect(() => {
    if (initialEdit?.id) {
      setForm(initialEdit);
      setOpen(true);
      onConsumed?.();
    }
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  const labels = useLookupLabels();
  const { data: exams, isLoading } = useQuery({ queryKey: ['exams'], queryFn: () => academicApi.exams({ limit: 50 }) });
  const termsQuery = useQuery({ queryKey: ['terms'], queryFn: academicApi.terms });
  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  const subjectsQuery = useQuery({ queryKey: ['subjects'], queryFn: subjectsApi.list });

  const save = useMutation({
    mutationFn: (payload: Partial<Exam>) => (form.id ? academicApi.updateExam(form.id, payload) : academicApi.createExam(payload)),
    onSuccess: () => { toast.show(form.id ? 'آزمون به‌روزرسانی شد' : 'آزمون ایجاد شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['exams'] }); qc.invalidateQueries({ queryKey: ['calendar-exams'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const publish = useMutation({
    mutationFn: academicApi.publishExam,
    onSuccess: () => { toast.show('آزمون منتشر شد'); qc.invalidateQueries({ queryKey: ['exams'] }); qc.invalidateQueries({ queryKey: ['calendar-exams'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const finalize = useMutation({
    mutationFn: academicApi.finalizeExam,
    onSuccess: () => { toast.show('نتایج نهایی شد'); qc.invalidateQueries({ queryKey: ['exams'] }); qc.invalidateQueries({ queryKey: ['calendar-exams'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const remove = useMutation({
    mutationFn: academicApi.deleteExam,
    onSuccess: () => { toast.show('آزمون حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['exams'] }); qc.invalidateQueries({ queryKey: ['calendar-exams'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const rows = exams?.data ?? [];
  return (
    <>
      <div className="mb-4 flex justify-end">
        {canEdit && <Button onClick={() => { setForm({ examType: 'midterm' }); setOpen(true); }}><Icon name="plus" size={16} />آزمون جدید</Button>}
      </div>
      <Card className="overflow-hidden">
        {isLoading ? <TableSkeleton cols={6} /> : rows.length === 0 ? (
          <EmptyState icon={<Icon name="exam" size={32} />} title="آزمونی ثبت نشده" description="اولین آزمون را ایجاد کنید" />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-right">
              <thead><tr>{['عنوان', 'کلاس', 'درس', 'نوع', 'تاریخ و ساعت', 'وضعیت', 'عملیات'].map((h) => <th key={h} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {rows.map((exam) => {
                  const st = { label: exam.statusLabel ?? exam.status, color: EXAM_STATUS_BADGE[exam.status] ?? 'gray' };
                  return (
                    <tr key={exam.id} className="border-b border-slate-100 dark:border-white/5 last:border-none hover:bg-slate-50 dark:hover:bg-white/5">
                      <td className="px-4 py-3 text-sm font-bold">{exam.title}</td>
                      <td className="px-4 py-3 text-sm">{exam.Class?.className ?? '—'}</td>
                      <td className="px-4 py-3 text-sm">{exam.Subject?.subjectName ?? '—'}</td>
                      <td className="px-4 py-3 text-xs text-slate-400">{exam.examTypeLabel ?? exam.examType}</td>
                      <td className="whitespace-nowrap px-4 py-3 text-sm">
                        <span className="num">{formatDate(exam.examDate)}</span>
                        {exam.startTime && (
                          <span className="num mr-2 text-[11px] text-slate-400">
                            • {faTimeOf(exam.startTime)}
                            {exam.endTime ? ` تا ${faTimeOf(exam.endTime)}` : ''}
                          </span>
                        )}
                      </td>
                      <td className="px-4 py-3"><Badge color={st.color}>{st.label}</Badge></td>
                      <td className="px-4 py-3">
                        <div className="flex gap-1">
                          {canEdit && (exam.status === 'draft' || exam.status === 'published') && (
                            <Button size="sm" variant="secondary" onClick={() => { setGradeExam(exam); }}><Icon name="grades" size={14} />نمره</Button>
                          )}
                          {canEdit && exam.status === 'draft' && (
                            <Button size="sm" variant="secondary" onClick={() => publish.mutate(exam.id)}>انتشار</Button>
                          )}
                          {canEdit && exam.status === 'graded' && (
                            <Button size="sm" variant="secondary" onClick={() => finalize.mutate(exam.id)} loading={finalize.isPending}>نهایی‌سازی</Button>
                          )}
                          {canEdit && (
                            <>
                              <Button size="sm" variant="ghost" onClick={() => { setForm(exam); setOpen(true); }}><Icon name="edit" size={14} /></Button>
                              <Button size="sm" variant="ghost" onClick={() => setDelId(exam.id)}><Icon name="trash" size={14} /></Button>
                            </>
                          )}
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        )}
      </Card>

      {/* create/edit */}
      <Modal open={open} onClose={() => setOpen(false)} title={form.id ? 'ویرایش آزمون' : 'آزمون جدید'} size="lg">
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">عنوان<span className="text-red-500">*</span>
            <input className="input mt-1.5" value={form.title ?? ''} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">سال تحصیلی
            <select className="input mt-1.5" value={form.termId ?? ''} onChange={(e) => setForm({ ...form, termId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">—</option>
              {(termsQuery.data?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">نوع آزمون
            <select className="input mt-1.5" value={form.examType ?? 'midterm'} onChange={(e) => setForm({ ...form, examType: e.target.value as any })}>
              {Object.entries(labels?.examTypes ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">کلاس<span className="text-red-500">*</span>
            <select className="input mt-1.5" value={form.classId ?? ''} onChange={(e) => setForm({ ...form, classId: Number(e.target.value) })}>
              <option value="">انتخاب کنید</option>
              {(classesQuery.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">درس<span className="text-red-500">*</span>
            <select className="input mt-1.5" value={form.subjectId ?? ''} onChange={(e) => setForm({ ...form, subjectId: Number(e.target.value) })}>
              <option value="">انتخاب کنید</option>
              {(subjectsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.subjectName}</option>)}
            </select></label>
          <div className="grid grid-cols-2 gap-3 sm:col-span-2 lg:grid-cols-4">
            <label className="block text-xs font-bold text-slate-500">تاریخ برگزاری<span className="text-red-500">*</span>
              <JalaliDatePicker className="mt-1.5" value={form.examDate ?? ''} onChange={(v) => setForm({ ...form, examDate: v })} /></label>
            <label className="block text-xs font-bold text-slate-500">ساعت شروع
              <JalaliDatePicker timeOnly className="mt-1.5" time={form.startTime ?? ''} onTimeChange={(t) => setForm({ ...form, startTime: t })} /></label>
            <label className="block text-xs font-bold text-slate-500">ساعت پایان
              <JalaliDatePicker timeOnly className="mt-1.5" time={form.endTime ?? ''} onTimeChange={(t) => setForm({ ...form, endTime: t })} /></label>
            <label className="block text-xs font-bold text-slate-500">مدت (دقیقه)
              <NumInput className="input mt-1.5" value={form.durationMinutes ?? 90} onChange={(e) => setForm({ ...form, durationMinutes: Number(e.target.value) })} /></label>
          </div>
          <div className="grid grid-cols-2 gap-3 sm:col-span-2">
            <label className="block text-xs font-bold text-slate-500">نمره کل
              <NumInput className="input mt-1.5" value={form.maxMarks ?? 20} onChange={(e) => setForm({ ...form, maxMarks: Number(e.target.value) })} /></label>
            <label className="block text-xs font-bold text-slate-500">ضریب ٪
              <NumInput className="input mt-1.5" value={form.weight ?? 100} onChange={(e) => setForm({ ...form, weight: Number(e.target.value) })} /></label>
          </div>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
          <Button onClick={() => save.mutate(form)} loading={save.isPending}>ذخیره</Button>
        </div>
      </Modal>

      {/* grade entry */}
      {gradeExam && <GradeEntryModal exam={gradeExam} onClose={() => setGradeExam(null)} />}

      <ConfirmDialog
        open={delId !== null}
        title="حذف آزمون"
        description="آزمون و تمام نتایج آن حذف خواهد شد. این عمل قابل بازگشت نیست."
        confirmLabel="حذف"
        danger
        loading={remove.isPending}
        onConfirm={() => delId && remove.mutate(delId)}
        onCancel={() => setDelId(null)}
      />
    </>
  );
}

function GradeEntryModal({ exam, onClose }: { exam: Exam; onClose: () => void }) {
  const toast = useToast();
  const qc = useQueryClient();
  const { data: results } = useQuery({ queryKey: ['examResults', exam.id], queryFn: () => academicApi.examResults(exam.id) });
  const { data: students } = useQuery({
    queryKey: ['classStudents', exam.classId],
    queryFn: () => classesApi.students(exam.classId),
    enabled: !!exam.classId,
  });
  const [draft, setDraft] = useState<Record<number, string>>({});
  // '' = auto: the backend derives the default from the exam's type
  // (BASIS_BY_ASSESSMENT); an explicit pick only overrides it.
  const [basis, setBasis] = useState<string>('');
  const [customBasis, setCustomBasis] = useState('');

  const labels = useLookupLabels();
  const examDefaultBasis = labels?.assessmentBasis[exam.examType] ?? '';
  const shownBasis = basis || examDefaultBasis || '';

  const bulk = useMutation({
    mutationFn: academicApi.bulkResults,
    onSuccess: () => { toast.show('نمرات ذخیره شد'); qc.invalidateQueries({ queryKey: ['examResults', exam.id] }); qc.invalidateQueries({ queryKey: ['exams'] }); qc.invalidateQueries({ queryKey: ['classReport'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const existing = results?.data ?? [];
  const existingMap = new Map(existing.map((r) => [String(r.studentId), r]));
  const classStudents = students?.data ?? [];

  function submit() {
    const entries = Object.entries(draft)
      .filter(([, v]) => v !== '')
      .map(([studentId, marks]) => ({ studentId: Number(studentId), marks: Number(marks), maxMarks: Number(exam.maxMarks) || 20 }));
    if (!entries.length) return toast.show('هیچ نمره‌ای وارد نشده', 'error');
    // Client-side guard for the 0..20 scale — the backend enforces it too,
    // but a clear Persian message here avoids a rejected round-trip.
    for (const e of entries) {
      const err = scoreError(e.marks);
      if (err) return toast.show(`نمره برای دانش‌آموز ${e.studentId}: ${err}`, 'error');
    }
    const finalBasis = shownBasis === 'سایر' ? customBasis.trim() || 'سایر' : shownBasis;
    bulk.mutate({ examId: exam.id, entries: entries.map((e) => ({ ...e, ...(finalBasis ? { basis: finalBasis } : {}) })) });
  }

  return (
    <Modal open onClose={onClose} title={`ثبت نمرات — ${exam.title}`} size="lg">
      <p className="mb-4 text-xs text-slate-400">کلاس {exam.Class?.className} • درس {exam.Subject?.subjectName} • از {exam.maxMarks.toLocaleString('fa-IR')} نمره</p>
      <div className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
        <label className="block text-xs font-bold text-slate-500">مبنای ارزیابی<span className="text-red-500">*</span>
          <select className="input mt-1.5" value={shownBasis} onChange={(e) => setBasis(e.target.value)}>
            {!shownBasis && <option value="" disabled>{labels ? 'پیش‌فرض بر اساس نوع' : 'در حال بارگذاری…'}</option>}
            {(labels?.gradeBasis ?? []).map((b) => <option key={b} value={b}>{b}</option>)}
          </select>
        </label>
        {shownBasis === 'سایر' && (
          <label className="block text-xs font-bold text-slate-500">مبنای دلخواه<span className="text-red-500">*</span>
            <input className="input mt-1.5" maxLength={120} value={customBasis} onChange={(e) => setCustomBasis(e.target.value)} placeholder="دلیل ثبت نمره را بنویسید" />
          </label>
        )}
      </div>
      {classStudents.length === 0 ? (
        <EmptyState title="دانش‌آموزی در این کلاس نیست" />
      ) : (
        <div className="max-h-[60vh] overflow-y-auto">
          <table className="w-full text-right">
            <thead><tr>{['دانش‌آموز', 'نمره موجود', 'نمره جدید (از ۲۰)'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
            <tbody>
              {classStudents.map((s) => {
                const prev = existingMap.get(String(s.id));
                return (
                  <tr key={s.id} className="border-b border-slate-100 dark:border-white/5">
                    <td className="px-3 py-2 text-sm">{s.User?.firstName} {s.User?.lastName}</td>
                    <td className="num px-3 py-2 text-sm">{prev ? `${Number(prev.marks).toLocaleString('fa-IR')} / ${Number(prev.maxMarks).toLocaleString('fa-IR')}` : '—'}</td>
                    <td className="px-3 py-2">
                      <NumInput
                        min={0} max={20} step={0.5}
                        defaultValue={prev ? String(prev.marks) : ''}
                        onChange={(e) => setDraft((d) => ({ ...d, [s.id]: e.target.value }))}
                        aria-label={`نمره ${s.User?.firstName} ${s.User?.lastName}`}
                        className="num w-24 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 px-2.5 py-1.5 text-sm outline-none focus:border-secondary"
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      )}
      <div className="mt-4 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
        <Button variant="secondary" onClick={onClose}>انصراف</Button>
        <Button onClick={submit} loading={bulk.isPending}>ذخیره نمرات</Button>
      </div>
    </Modal>
  );
}

/* ---------------- Report card ---------------- */

/** Detailed per-student card — Student, Subject, averages, final result,
 * teacher and comments. Shared by the parent flow and the admin/teacher
 * class-roster flow. */
function ReportCardDetail({ card }: { card: ReportCard }) {
  return (
    <>
      <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-4">
        <StatCard label="نام دانش‌آموز" value={`${card.student.User?.firstName ?? ''} ${card.student.User?.lastName ?? ''}`} />
        <StatCard label="میانگین کل" value={card.overallAverage != null ? `${card.overallAverage.toLocaleString('fa-IR')} ٪` : '—'} tone="blue" />
        <StatCard label="رتبه کلاس" value={`${card.classRank.toLocaleString('fa-IR')} از ${card.classSize.toLocaleString('fa-IR')}`} tone="green" />
        <StatCard label="تعداد دروس" value={card.subjects.length.toLocaleString('fa-IR')} />
      </div>
      <Card className="overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-right">
            <thead><tr>{['درس', 'معلم', 'میانگین آزمون‌ها', 'میانگین نمرات', 'عملکرد کل', 'توضیحات'].map((h) => <th key={h} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
            <tbody>
              {card.subjects.map((row) => {
                const pct = row.overall;
                const color = pct == null ? 'gray' : pct >= 90 ? 'green' : pct >= 75 ? 'blue' : pct >= 60 ? 'amber' : 'red';
                return (
                  <tr key={row.subjectId} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{row.subject?.subjectName ?? '—'}</td>
                    <td className="px-4 py-3 text-sm text-slate-400">{row.teacher ? `${row.teacher.firstName} ${row.teacher.lastName}` : '—'}</td>
                    <td className="num px-4 py-3 text-sm">{row.examAverage != null ? `${row.examAverage.toLocaleString('fa-IR')} ٪` : '—'}</td>
                    <td className="num px-4 py-3 text-sm">{row.gradeAverage != null ? `${row.gradeAverage.toLocaleString('fa-IR')} ٪` : '—'}</td>
                    <td className="px-4 py-3">{pct != null ? <Badge color={color as any}>{pct.toLocaleString('fa-IR')} ٪</Badge> : <Badge color="gray">بدون نمره</Badge>}</td>
                    <td className="px-4 py-3 text-xs text-slate-400">{row.comments || '—'}</td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </Card>
    </>
  );
}

function ReportCardTab() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const isStaff = role === 'admin' || role === 'teacher';
  const [classId, setClassId] = useState<number | ''>('');
  const [studentId, setStudentId] = useState<number | ''>('');
  const [termId, setTermId] = useState<number | ''>('');
  const { data: terms } = useQuery({ queryKey: ['terms'], queryFn: academicApi.terms });
  const childrenQuery = useQuery({ queryKey: ['me', 'children'], queryFn: meApi.children, enabled: role === 'parent' });
  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list, enabled: isStaff });

  // Class-wide roster: the ACTUAL students of the selected class (scoped by
  // the backend, never a capped global student list). This is what replaced
  // the old dropdown over a paginated /students list that silently dropped
  // students beyond the first page (and 422'd on the requested limit).
  const classReportQuery = useQuery({
    queryKey: ['classReport', classId, termId],
    queryFn: () => academicApi.classReport({ classId: Number(classId), termId: termId ? Number(termId) : undefined }),
    enabled: !!classId && isStaff,
  });

  const { data, isLoading } = useQuery({
    queryKey: ['reportCard', studentId, termId],
    queryFn: () => academicApi.reportCard(Number(studentId), termId ? Number(termId) : undefined),
    enabled: studentId !== '' && studentId !== null && role !== 'student',
  });

  const card = data?.data;

  if (role === 'student') return <StudentOwnCard />;

  const roster = classReportQuery.data?.data;

  return (
    <>
      <Card className="mb-4 grid grid-cols-1 gap-4 p-4 sm:grid-cols-3">
        {isStaff ? (
          <label className="block text-xs font-bold text-slate-500">کلاس
            <select className="input mt-1.5" value={classId} onChange={(e) => { setClassId(e.target.value ? Number(e.target.value) : ''); setStudentId(''); }}>
              <option value="">انتخاب کنید</option>
              {(classesQuery.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
            </select></label>
        ) : (
          <label className="block text-xs font-bold text-slate-500">فرزند
            <select className="input mt-1.5" value={studentId} onChange={(e) => setStudentId(e.target.value ? Number(e.target.value) : '')}>
              <option value="">انتخاب کنید</option>
              {(childrenQuery.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.User?.firstName} {c.User?.lastName} — {c.Class?.className}</option>)}
            </select></label>
        )}
        <label className="block text-xs font-bold text-slate-500">سال تحصیلی
          <select className="input mt-1.5" value={termId} onChange={(e) => setTermId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">همه</option>
            {(terms?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
          </select></label>
        {isStaff && classId !== '' && (
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز (از کلاس {roster?.className ?? ''})
            <select className="input mt-1.5" value={studentId} onChange={(e) => setStudentId(e.target.value ? Number(e.target.value) : '')}>
              <option value="">همه — مشاهده کارنامه کلاس</option>
              {(roster?.students ?? []).map((s) => <option key={s.studentId} value={s.studentId}>{s.studentName}</option>)}
            </select></label>
        )}
      </Card>

      {role === 'parent' && (
        studentId === '' ? (
          <Card><EmptyState icon={<Icon name="exam" size={32} />} title="برای مشاهده کارنامه، فرزند خود را انتخاب کنید" /></Card>
        ) : isLoading ? <Card><TableSkeleton cols={5} /></Card> : card ? <ReportCardDetail card={card} /> : null
      )}

      {isStaff && classId === '' && (
        <Card><EmptyState icon={<Icon name="exam" size={32} />} title="برای مشاهده کارنامه، ابتدا کلاس را انتخاب کنید" description="کارنامه تمام دانش‌آموزان همان کلاس نمایش داده می‌شود" /></Card>
      )}

      {isStaff && classId !== '' && studentId === '' && (
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">کارنامه کلاس {roster?.className} — {roster?.students.length.toLocaleString('fa-IR')} دانش‌آموز</div>
          {classReportQuery.isLoading ? <TableSkeleton cols={4} /> : (roster?.students.length ?? 0) === 0 ? (
            <EmptyState title="دانش‌آموزی در این کلاس ثبت نشده" />
          ) : (
            <div className="overflow-x-auto">
              <table className="w-full text-right">
                <thead><tr>{['رتبه', 'دانش‌آموز', 'میانگین کل', 'وضعیت', ''].map((h) => <th key={h} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
                <tbody>
                  {(roster?.students ?? []).map((s) => (
                    <tr key={s.studentId} className="cursor-pointer border-b border-slate-100 dark:border-white/5 last:border-none hover:bg-slate-50 dark:hover:bg-white/5" onClick={() => setStudentId(s.studentId)}>
                      <td className="px-4 py-3">
                        <span className={`flex h-7 w-7 items-center justify-center rounded-lg text-xs font-extrabold ${s.rank === 1 ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' : 'bg-slate-100 text-slate-600 dark:bg-white/5'}`}>{s.rank ? s.rank.toLocaleString('fa-IR') : '—'}</span>
                      </td>
                      <td className="px-4 py-3 text-sm font-bold">{s.studentName}</td>
                      <td className="num px-4 py-3 text-sm">{s.overallAverage != null ? `${s.overallAverage.toLocaleString('fa-IR')} ٪` : '—'}</td>
                      <td className="px-4 py-3">{s.overallAverage != null ? <Badge color={s.overallAverage >= 75 ? 'green' : s.overallAverage >= 60 ? 'amber' : 'red'}>{s.overallAverage >= 75 ? 'قوی' : s.overallAverage >= 60 ? 'متوسط' : 'نیاز به تلاش'}</Badge> : <Badge color="gray">بدون نمره</Badge>}</td>
                      <td className="px-4 py-3 text-xs text-secondary">مشاهده کارنامه</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      )}

      {studentId !== '' && (isLoading ? <Card><TableSkeleton cols={5} /></Card> : card ? <ReportCardDetail card={card} /> : null)}
    </>
  );
}

function StudentOwnCard() {
  const [termId, setTermId] = useState<number | ''>('');
  const { data: terms } = useQuery({ queryKey: ['terms'], queryFn: academicApi.terms });
  const { data: me } = useQuery({ queryKey: ['mySummary'], queryFn: parentsApi.myOwnSummary });
  const studentId = (me?.data as any)?.id;
  const { data, isLoading } = useQuery({
    queryKey: ['myReportCard', termId],
    queryFn: () => academicApi.reportCard(studentId, termId ? Number(termId) : undefined),
    enabled: !!studentId,
  });
  const card = data?.data;
  return (
    <>
      <Card className="mb-4 p-4">
        <label className="block text-xs font-bold text-slate-500">سال تحصیلی
          <select className="input mt-1.5" value={termId} onChange={(e) => setTermId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">همه</option>
            {(terms?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
          </select></label>
      </Card>
      {isLoading ? <Card><TableSkeleton cols={4} /></Card> : card ? (
        <>
          <div className="mb-4 grid grid-cols-2 gap-3 sm:grid-cols-3">
            <StatCard label="میانگین کل" value={card.overallAverage != null ? `${card.overallAverage.toLocaleString('fa-IR')} ٪` : '—'} tone="blue" />
            <StatCard label="رتبه کلاس" value={`${card.classRank.toLocaleString('fa-IR')} از ${card.classSize.toLocaleString('fa-IR')}`} tone="green" />
            <StatCard label="تعداد دروس" value={card.subjects.length.toLocaleString('fa-IR')} />
          </div>
          <Card className="overflow-hidden">
            <table className="w-full text-right">
              <thead><tr>{['درس', 'میانگین آزمون‌ها', 'میانگین نمرات', 'عملکرد کل'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {card.subjects.map((row) => (
                  <tr key={row.subjectId} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{row.subject?.subjectName ?? '—'}</td>
                    <td className="num px-4 py-3 text-sm">{row.examAverage != null ? `${row.examAverage.toLocaleString('fa-IR')} ٪` : '—'}</td>
                    <td className="num px-4 py-3 text-sm">{row.gradeAverage != null ? `${row.gradeAverage.toLocaleString('fa-IR')} ٪` : '—'}</td>
                    <td className="px-4 py-3">{row.overall != null ? <Badge color={row.overall >= 75 ? 'green' : row.overall >= 60 ? 'amber' : 'red'}>{row.overall.toLocaleString('fa-IR')} ٪</Badge> : <Badge color="gray">بدون نمره</Badge>}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>
        </>
      ) : null}
    </>
  );
}

/* ---------------- Rankings ---------------- */
function RankingsTab() {
  const [classId, setClassId] = useState<number | ''>('');
  const [termId, setTermId] = useState<number | ''>('');
  const { data: classes } = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  const { data: terms } = useQuery({ queryKey: ['terms'], queryFn: academicApi.terms });
  const { data, isLoading } = useQuery({
    queryKey: ['rankings', classId, termId],
    queryFn: () => academicApi.rankings({ classId: Number(classId), termId: termId ? Number(termId) : undefined }),
    enabled: !!classId,
  });
  return (
    <>
      <Card className="mb-4 grid grid-cols-1 gap-4 p-4 sm:grid-cols-2">
        <label className="block text-xs font-bold text-slate-500">کلاس
          <select className="input mt-1.5" value={classId} onChange={(e) => setClassId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">انتخاب کنید</option>
            {(classes?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
          </select></label>
        <label className="block text-xs font-bold text-slate-500">سال تحصیلی
          <select className="input mt-1.5" value={termId} onChange={(e) => setTermId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">همه</option>
            {(terms?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.name}</option>)}
          </select></label>
      </Card>
      <Card className="overflow-hidden">
        {!classId ? <EmptyState icon={<Icon name="chart" size={32} />} title="کلاسی انتخاب نشده" /> : isLoading ? <TableSkeleton cols={4} /> : (
          <table className="w-full text-right">
            <thead><tr>{['رتبه', 'دانش‌آموز', 'میانگین', 'وضعیت'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
            <tbody>
              {(data?.data ?? []).map((r) => (
                <tr key={r.studentId} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3">
                    <span className={`flex h-7 w-7 items-center justify-center rounded-lg text-xs font-extrabold ${r.rank === 1 ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' : 'bg-slate-100 text-slate-600 dark:bg-white/5'}`}>{r.rank.toLocaleString('fa-IR')}</span>
                  </td>
                  <td className="px-4 py-3 text-sm font-bold">{r.studentName}</td>
                  <td className="num px-4 py-3 text-sm">{r.average != null ? `${r.average.toLocaleString('fa-IR')} ٪` : '—'}</td>
                  <td className="px-4 py-3">{r.average != null ? <Badge color={r.average >= 75 ? 'green' : r.average >= 60 ? 'amber' : 'red'}>{r.average >= 75 ? 'قوی' : r.average >= 60 ? 'متوسط' : 'نیاز به تلاش'}</Badge> : <Badge color="gray">—</Badge>}</td>
                </tr>
              ))}
            </tbody>
          </table>
        )}
      </Card>
    </>
  );
}

/* ---------------- Analytics ---------------- */
function AnalyticsTab() {
  const [classId, setClassId] = useState<number | ''>('');
  const { data: classes } = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  const { data, isLoading } = useQuery({
    queryKey: ['academicAnalytics', classId],
    queryFn: () => academicApi.analytics(Number(classId)),
    enabled: !!classId,
  });
  const analytics = data?.data;
  return (
    <>
      <Card className="mb-4 p-4">
        <label className="block text-xs font-bold text-slate-500">کلاس
          <select className="input mt-1.5" value={classId} onChange={(e) => setClassId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">انتخاب کنید</option>
            {(classes?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
          </select></label>
      </Card>
      {!classId ? <Card><EmptyState icon={<Icon name="chart" size={32} />} title="کلاسی انتخاب نشده" /></Card> : isLoading ? (
        <Card><TableSkeleton cols={4} /></Card>
      ) : (
        <>
          <div className="mb-4 grid grid-cols-1 gap-3 sm:grid-cols-2">
            {analytics?.perSubject.map((s) => (
              <Card key={s.subjectId} className="p-4">
                <div className="flex items-center justify-between">
                  <h3 className="text-sm font-extrabold">{s.subjectName}</h3>
                  <Badge color={s.average >= 75 ? 'green' : s.average >= 60 ? 'amber' : 'red'}>{s.average.toLocaleString('fa-IR')} ٪</Badge>
                </div>
                <div className="mt-3 flex h-2 gap-1 overflow-hidden rounded-full bg-slate-100 dark:bg-white/5">
                  <span className="bg-emerald-500" style={{ width: `${(s.distribution.excellent / Math.max(s.count, 1)) * 100}%` }} />
                  <span className="bg-secondary" style={{ width: `${(s.distribution.good / Math.max(s.count, 1)) * 100}%` }} />
                  <span className="bg-amber-500" style={{ width: `${(s.distribution.average / Math.max(s.count, 1)) * 100}%` }} />
                  <span className="bg-red-500" style={{ width: `${(s.distribution.weak / Math.max(s.count, 1)) * 100}%` }} />
                </div>
                <p className="mt-2 text-[11px] text-slate-400">{s.count.toLocaleString('fa-IR')} نمره ثبت‌شده</p>
              </Card>
            ))}
          </div>
          <Card className="overflow-hidden">
            <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">روند عملکرد در طول سال‌های تحصیلی</div>
            <table className="w-full text-right">
              <thead><tr>{['سال تحصیلی', 'میانگین', 'تعداد نمره'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {(analytics?.trends ?? []).map((t) => (
                  <tr key={t.termId} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{t.termName}</td>
                    <td className="num px-4 py-3 text-sm">{t.average > 0 ? `${t.average.toLocaleString('fa-IR')} ٪` : '—'}</td>
                    <td className="num px-4 py-3 text-sm">{t.count.toLocaleString('fa-IR')}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </Card>
        </>
      )}
    </>
  );
}

export default function Exams() {
  const location = useLocation();
  const navigate = useNavigate();
  const [tab, setTab] = useState('exams');
  // If we arrived via the Calendar's «ویرایش آزمون», hold the exam to hand to
  // ExamListTab on its first mount, then scrub it from the history state so a
  // later tab round-trip never re-opens the form.
  const [editRequest, setEditRequest] = useState<Partial<Exam> | null>(
    () => (location.state as { editExam?: Partial<Exam> } | null)?.editExam ?? null,
  );
  useEffect(() => {
    if (location.state?.editExam) navigate(location.pathname, { replace: true });
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);
  return (
    <div>
      <PageHeader title="آزمون‌ها و ارزیابی" subtitle="برنامه‌ریزی آزمون، ثبت نمره، کارنامه، رتبه‌بندی و تحلیل عملکرد" />
      <Tabs
        tabs={[
          { key: 'exams', label: 'آزمون‌ها' },
          { key: 'report', label: 'کارنامه' },
          { key: 'rankings', label: 'رتبه‌بندی' },
          { key: 'analytics', label: 'تحلیل‌ها' },
          { key: 'terms', label: 'سال تحصیلی' },
        ]}
        active={tab}
        onChange={setTab}
      />
      {tab === 'exams' && <ExamListTab initialEdit={editRequest} onConsumed={() => setEditRequest(null)} />}
      {tab === 'report' && <ReportCardTab />}
      {tab === 'rankings' && <RankingsTab />}
      {tab === 'analytics' && <AnalyticsTab />}
      {tab === 'terms' && <TermsTab />}
    </div>
  );
}
