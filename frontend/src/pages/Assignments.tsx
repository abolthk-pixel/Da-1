import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { assignmentsApi } from '@/api/assignments';
import { classesApi } from '@/api/classes';
import { subjectsApi } from '@/api/subjects';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import JalaliDatePicker from '@/components/ui/JalaliDatePicker';
import { NumInput } from '@/components/ui/NumInput';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { formatDate, formatDateTime } from '@/utils/formatDateTime';
import { useAppSelector } from '@/store/hooks';
import { can } from '@/constants/roles';
import { scoreError } from '@/constants/academic';
import { useLookupLabels } from '@/hooks/useLabels';
import { useStatusColors } from '@/hooks/useStatusColors';
import type { SubmissionStatus } from '@/constants/statusColors';

export default function Assignments() {
  const role = useAppSelector((s) => s.auth.user?.role) ?? null;
  const toast = useToast();
  const qc = useQueryClient();
  const labels = useLookupLabels();
  const statuses = useStatusColors();
  // Default «مبنای ارزیابی» for assignment grading (backend BASIS_BY_ASSESSMENT
  // for 'assignment') — shown until the teacher picks an explicit reason.
  const assignmentBasisDefault = labels?.assessmentBasis.assignment ?? '';
  const [modalOpen, setModalOpen] = useState(false);
  const [viewingSubmissions, setViewingSubmissions] = useState<any>(null);
  const [gradeDrafts, setGradeDrafts] = useState<Record<number, string>>({});
  const [basisDrafts, setBasisDrafts] = useState<Record<number, string>>({});
  const [form, setForm] = useState({ title: '', description: '', classId: '', subjectId: '', dueDate: '', dueTime: '23:59' });

  const listQuery = useQuery({ queryKey: ['assignments'], queryFn: () => assignmentsApi.list() });
  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  const subjectsQuery = useQuery({ queryKey: ['subjects'], queryFn: subjectsApi.list });
  const submissionsQuery = useQuery({
    queryKey: ['submissions', viewingSubmissions?.id],
    queryFn: () => assignmentsApi.submissions(viewingSubmissions!.id),
    enabled: !!viewingSubmissions,
  });
  const assignments = listQuery.data?.data ?? [];

  const gradeMutation = useMutation({
    mutationFn: ({ submissionId, grade, basis }: { submissionId: number; grade: number; basis?: string }) =>
      assignmentsApi.gradeSubmission(viewingSubmissions!.id, submissionId, { grade, ...(basis ? { basis } : {}) }),
    onSuccess: () => {
      toast.show('نمره‌ی تکلیف ثبت شد');
      qc.invalidateQueries({ queryKey: ['submissions', viewingSubmissions?.id] });
      qc.invalidateQueries({ queryKey: ['classReport'] });
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ثبت نمره', 'error'),
  });

  function gradeOne(sub: any) {
    const raw = gradeDrafts[sub.id];
    if (raw === undefined || raw === '') return toast.show('نمره‌ای وارد نشده', 'error');
    const err = scoreError(raw);
    if (err) return toast.show(err, 'error');
    gradeMutation.mutate({ submissionId: sub.id, grade: Number(raw), basis: basisDrafts[sub.id] || assignmentBasisDefault || undefined });
  }

  const createMutation = useMutation({
    mutationFn: () => assignmentsApi.create({ ...form, classId: Number(form.classId), subjectId: Number(form.subjectId) } as any),
    onSuccess: () => {
      toast.show('تکلیف با موفقیت منتشر شد');
      qc.invalidateQueries({ queryKey: ['assignments'] });
      setModalOpen(false);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در انتشار تکلیف', 'error'),
  });

  const submitMutation = useMutation({
    mutationFn: (id: number) => assignmentsApi.submit(id, {}),
    onSuccess: () => { toast.show('تکلیف با موفقیت ارسال شد'); qc.invalidateQueries({ queryKey: ['assignments'] }); },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ارسال تکلیف', 'error'),
  });

  const subjectName = (id: number) => subjectsQuery.data?.data.find((s) => s.id === id)?.subjectName ?? '—';
  const className = (id: number) => classesQuery.data?.data.find((c) => c.id === id)?.className ?? '—';

  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">تکالیف</h1>
          <p className="mt-1 text-sm text-slate-400 num">{assignments.length.toLocaleString('fa-IR')} تکلیف</p>
        </div>
        {can('assignments', 'create', role) && <Button onClick={() => setModalOpen(true)}><Icon name="plus" size={16} /> تکلیف جدید</Button>}
      </div>

      {listQuery.isLoading ? (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-40 rounded-xl" />)}
        </div>
      ) : assignments.length === 0 ? (
        <Card><EmptyState icon={<Icon name="assignments" size={32} />} title="تکلیفی ثبت نشده" /></Card>
      ) : (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {assignments.map((a) => {
            const dueDateTime = new Date(`${a.dueDate}T${a.dueTime || '23:59'}`);
            const overdue = dueDateTime < new Date();
            return (
              <Card key={a.id} className="p-5">
                <div className="flex items-start justify-between mb-3">
                  <Badge color="blue">{subjectName(a.subjectId)}</Badge>
                  <Badge color={overdue ? 'red' : 'amber'}>{overdue ? 'مهلت گذشته' : 'باز'}</Badge>
                </div>
                <b className="block text-sm font-extrabold leading-7 text-slate-800 dark:text-white">{a.title}</b>
                <div className="mt-3 flex items-center justify-between text-[11px] text-slate-400">
                  <span className="flex items-center gap-1"><Icon name="classes" size={13} /> {className(a.classId)}</span>
                  <span className="num flex items-center gap-1"><Icon name="clock" size={12} /> {formatDate(a.dueDate)} — {a.dueTime || '۲۳:۵۹'}</span>
                </div>
                {role === 'student' && (
                  <Button size="sm" variant="secondary" className="mt-4 w-full" onClick={() => submitMutation.mutate(a.id)} loading={submitMutation.isPending}>
                    ارسال تکلیف
                  </Button>
                )}
                {(role === 'admin' || role === 'teacher') && (
                  <Button size="sm" variant="secondary" className="mt-4 w-full" onClick={() => setViewingSubmissions(a)}>
                    <Icon name="eye" size={13} /> مشاهده و نمره‌دهی ارسال‌ها
                  </Button>
                )}
              </Card>
            );
          })}
        </div>
      )}

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title="تکلیف جدید">
        <div className="grid grid-cols-1 gap-4">
          <label className="block text-xs font-bold text-slate-500">عنوان تکلیف
            <input className="input mt-1.5" value={form.title} onChange={(e) => setForm((f) => ({ ...f, title: e.target.value }))} />
          </label>
          <div className="grid grid-cols-2 gap-4">
            <label className="block text-xs font-bold text-slate-500">کلاس
              <select className="input mt-1.5" value={form.classId} onChange={(e) => setForm((f) => ({ ...f, classId: e.target.value }))}>
                <option value="">انتخاب کنید</option>
                {classesQuery.data?.data.map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
              </select>
            </label>
            <label className="block text-xs font-bold text-slate-500">درس
              <select className="input mt-1.5" value={form.subjectId} onChange={(e) => setForm((f) => ({ ...f, subjectId: e.target.value }))}>
                <option value="">انتخاب کنید</option>
                {subjectsQuery.data?.data.map((s) => <option key={s.id} value={s.id}>{s.subjectName}</option>)}
              </select>
            </label>
          </div>
          <label className="block text-xs font-bold text-slate-500">مهلت ارسال
            <JalaliDatePicker
              className="mt-1.5"
              showTime
              value={form.dueDate}
              time={form.dueTime}
              onChange={(v) => setForm((f) => ({ ...f, dueDate: v }))}
              onTimeChange={(t) => setForm((f) => ({ ...f, dueTime: t }))}
            />
          </label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setModalOpen(false)}>انصراف</Button>
          <Button onClick={() => createMutation.mutate()} loading={createMutation.isPending}>انتشار تکلیف</Button>
        </div>
      </Modal>

      <Modal open={!!viewingSubmissions} onClose={() => setViewingSubmissions(null)} title={viewingSubmissions ? `ارسال‌های «${viewingSubmissions.title}»` : ''} size="lg">
        {submissionsQuery.isLoading ? (
          <Skeleton className="h-40 w-full" />
        ) : !(submissionsQuery.data as any)?.data?.length ? (
          <EmptyState icon={<Icon name="assignments" size={32} />} title="هنوز کسی این تکلیف را ارسال نکرده" />
        ) : (
          <div className="max-h-96 overflow-y-auto">
            <table className="w-full text-right">
              <thead>
                <tr>
                  <th scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">دانش‌آموز</th>
                  <th scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">زمان ارسال</th>
                  <th scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">وضعیت</th>
                  <th scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">مبنای ارزیابی</th>
                  <th scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">نمره (از ۲۰)</th>
                </tr>
              </thead>
              <tbody>
                {(submissionsQuery.data as any).data.map((sub: any) => (
                  <tr key={sub.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-3 py-2 text-sm">{sub.Student?.User?.firstName || sub.Student?.User?.lastName ? `${sub.Student?.User?.firstName ?? ''} ${sub.Student?.User?.lastName ?? ''}` : '—'}</td>
                    <td className="px-3 py-2 num text-xs text-slate-500">{sub.submissionDate ? formatDateTime(sub.submissionDate) : '—'}</td>
                    <td className="px-3 py-2"><Badge color={statuses.submissionStatuses[sub.status as SubmissionStatus] ?? 'gray'}>{labels?.submissionStatuses[sub.status] ?? '—'}</Badge></td>
                    <td className="px-3 py-2">
                      <select
                        value={basisDrafts[sub.id] ?? sub.basis ?? assignmentBasisDefault}
                        onChange={(e) => setBasisDrafts((d) => ({ ...d, [sub.id]: e.target.value }))}
                        aria-label="مبنای ارزیابی"
                        className="rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 px-1.5 py-1 text-xs outline-none focus:border-secondary"
                      >
                        {!sub.basis && !basisDrafts[sub.id] && !assignmentBasisDefault && <option value="" disabled>…</option>}
                        {(labels?.gradeBasis ?? []).map((b) => <option key={b} value={b}>{b}</option>)}
                      </select>
                    </td>
                    <td className="px-3 py-2">
                      <div className="flex items-center gap-2">
                        <NumInput
                          min={0} max={20} step={0.5}
                          value={gradeDrafts[sub.id] ?? sub.grade ?? ''}
                          onChange={(e) => setGradeDrafts((d) => ({ ...d, [sub.id]: e.target.value }))}
                          aria-label={`نمره ${sub.Student?.User?.firstName}`}
                          className="num w-16 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-white/5 px-2 py-1 text-xs outline-none focus:border-secondary"
                        />
                        <button
                          onClick={() => gradeOne(sub)}
                          className="h-7 w-7 rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary flex items-center justify-center"
                          aria-label="ثبت نمره"
                        >
                          <Icon name="check" size={13} />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Modal>
    </div>
  );
}
