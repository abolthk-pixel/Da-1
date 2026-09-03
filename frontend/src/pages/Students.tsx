import { useMemo, useState, type ReactNode } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { studentsApi } from '@/api/students';
import { classesApi } from '@/api/classes';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { useToast } from '@/components/ui/Toast';
import { Skeleton } from '@/components/ui/Skeleton';
import { useDebounce } from '@/hooks/useDebounce';
import { useAppSelector } from '@/store/hooks';
import { can } from '@/constants/roles';
import { formatDate } from '@/utils/formatDateTime';
import type { Student } from '@/types';
import { Icon } from '@/components/icons/Icon';
import { useForm } from 'react-hook-form';
import { zodResolver } from '@hookform/resolvers/zod';
import { z } from 'zod';

// Badge color per student status — a UI concern; the Persian label itself
// comes from the backend (`s.statusLabel`).
const STUDENT_STATUS_COLOR: Record<string, 'gray' | 'blue' | 'green' | 'amber' | 'red'> = {
  active: 'green',
  inactive: 'red',
  graduated: 'amber',
};

// Badge color per attendance status in the profile modal — a UI concern; the
// Persian label comes from the backend (`a.statusLabel`).
const ATTENDANCE_STATUS_COLOR: Record<string, 'gray' | 'blue' | 'green' | 'amber' | 'red'> = {
  present: 'green',
  absent: 'red',
  leave: 'amber',
};

const studentSchema = z.object({
  firstName: z.string().min(2, 'حداقل ۲ حرف'),
  lastName: z.string().min(2, 'حداقل ۲ حرف'),
  email: z.string().email('ایمیل نامعتبر است'),
  phone: z.string().optional(),
  classId: z.coerce.number({ invalid_type_error: 'کلاس را انتخاب کنید' }),
  gender: z.enum(['م', 'ز']),
});
type StudentFormValues = z.infer<typeof studentSchema>;

export default function Students() {
  const role = useAppSelector((s) => s.auth.user?.role) ?? null;
  const toast = useToast();
  const qc = useQueryClient();

  const [page, setPage] = useState(1);
  const [search, setSearch] = useState('');
  const [gradeFilter, setGradeFilter] = useState<string>('all');
  const debouncedSearch = useDebounce(search);

  const [editing, setEditing] = useState<Student | null>(null);
  const [modalOpen, setModalOpen] = useState(false);
  const [deleting, setDeleting] = useState<Student | null>(null);
  const [viewing, setViewing] = useState<Student | null>(null);

  const listQuery = useQuery({
    queryKey: ['students', page, debouncedSearch, gradeFilter],
    queryFn: () => studentsApi.list({ page, limit: 8, q: debouncedSearch, grade: gradeFilter === 'all' ? undefined : gradeFilter }),
    placeholderData: (prev) => prev,
  });

  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });

  // Prefetch latest grades AND attendance for ALL students on the current
  // page in one parallel request, so the profile modal («نمرات اخیر» +
  // «حضور اخیر») opens instantly without its own fetches.
  const pageStudentIds = useMemo(
    () => (listQuery.data?.data ?? []).map((s) => s.id),
    [listQuery.data]
  );
  const recentDataQuery = useQuery({
    queryKey: ['studentRecent', pageStudentIds],
    queryFn: () =>
      Promise.all([
        studentsApi.recentGrades(pageStudentIds),
        studentsApi.recentAttendance(pageStudentIds),
      ]).then(([grades, attendance]) => ({ grades: grades.data, attendance: attendance.data })),
    enabled: pageStudentIds.length > 0,
    staleTime: 60_000,
  });
  const viewingGrades = viewing
    ? (recentDataQuery.data?.grades ?? {})[viewing.id] ?? []
    : [];
  const viewingAttendance = viewing
    ? (recentDataQuery.data?.attendance ?? {})[viewing.id] ?? []
    : [];


  const { register, handleSubmit, reset, formState: { errors } } = useForm<StudentFormValues>({
    resolver: zodResolver(studentSchema),
  });

  const saveMutation = useMutation({
    mutationFn: (values: StudentFormValues) =>
      editing ? studentsApi.update(editing.id, values) : studentsApi.create(values),
    onSuccess: () => {
      toast.show(editing ? 'اطلاعات دانش‌آموز به‌روزرسانی شد' : 'دانش‌آموز جدید افزوده شد');
      qc.invalidateQueries({ queryKey: ['students'] });
      setModalOpen(false);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ذخیره‌سازی', 'error'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) => studentsApi.remove(id),
    onSuccess: () => {
      toast.show('دانش‌آموز حذف شد');
      qc.invalidateQueries({ queryKey: ['students'] });
      setDeleting(null);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در حذف', 'error'),
  });

  function openCreate() {
    setEditing(null);
    reset({ firstName: '', lastName: '', email: '', phone: '', gender: 'م', classId: undefined as any });
    setModalOpen(true);
  }
  function openEdit(s: Student) {
    setEditing(s);
    reset({
      firstName: s.User?.firstName || '', lastName: s.User?.lastName || '', email: s.User?.email || '',
      phone: s.User?.phone || '', gender: (s.gender as 'م' | 'ز') || 'م', classId: s.classId,
    });
    setModalOpen(true);
  }

  const columns: Column<Student>[] = useMemo(() => [
    {
      key: 'name', header: 'دانش‌آموز',
      render: (s) => (
        <div className="flex items-center gap-2.5">
          <div className="flex h-8 w-8 items-center justify-center rounded-md bg-primary text-[11px] font-bold text-white">
            {(s.User?.firstName?.[0] || '') + (s.User?.lastName?.[0] || '')}
          </div>
          <div>
            <b className="block text-xs">{s.User?.firstName} {s.User?.lastName}</b>
            <span className="text-[11px] text-slate-400">{s.User?.email}</span>
          </div>
        </div>
      ),
    },
    { key: 'studentId', header: 'شماره', numeric: true, render: (s) => s.studentId },
    { key: 'class', header: 'کلاس', render: (s) => <Badge color="blue">{s.Class?.className}</Badge> },
    { key: 'status', header: 'وضعیت', render: (s) => <Badge color={STUDENT_STATUS_COLOR[s.status] ?? 'gray'}>{s.statusLabel ?? s.status}</Badge> },
    {
      key: 'actions', header: '', render: (s) => (
        <div className="flex justify-end gap-1.5">
          <button onClick={() => setViewing(s)} aria-label="مشاهده‌ی پرونده" className="h-8 w-8 rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary flex items-center justify-center"><Icon name="eye" size={14} /></button>
          {can('students', 'update', role) && (
            <button onClick={() => openEdit(s)} aria-label="ویرایش" className="h-8 w-8 rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary flex items-center justify-center"><Icon name="edit" size={14} /></button>
          )}
          {can('students', 'delete', role) && (
            <button onClick={() => setDeleting(s)} aria-label="حذف" className="h-8 w-8 rounded-md border border-slate-200 dark:border-white/10 hover:border-red-400 hover:text-red-500 flex items-center justify-center"><Icon name="trash" size={14} /></button>
          )}
        </div>
      ),
    },
  ], [role]);

  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold">مدیریت دانش‌آموزان</h1>
          <p className="mt-1 text-sm text-slate-400 num">{(listQuery.data?.pagination.total ?? 0).toLocaleString('fa-IR')} دانش‌آموز</p>
        </div>
        {can('students', 'create', role) && <Button onClick={openCreate}><Icon name="plus" size={16} /> افزودن دانش‌آموز</Button>}
      </div>

      <div className="mb-4 flex flex-wrap items-center gap-2">
        <input
          value={search}
          onChange={(e) => { setSearch(e.target.value); setPage(1); }}
          placeholder="جست‌وجوی نام یا شماره دانش‌آموزی…"
          aria-label="جست‌وجوی دانش‌آموز"
          className="w-full max-w-xs rounded-xl border border-slate-200 dark:border-white/10 bg-white/70 dark:bg-white/5 px-3.5 py-2.5 text-sm outline-none focus:border-primary"
        />
        {['all', '10', '11', '12'].map((g) => (
          <button
            key={g}
            onClick={() => { setGradeFilter(g); setPage(1); }}
            className={`rounded-xl border px-3.5 py-2 text-xs font-bold ${gradeFilter === g ? 'border-primary text-primary bg-primary/10' : 'border-slate-200 dark:border-white/10 text-slate-400'}`}
          >
            {g === 'all' ? 'همه پایه‌ها' : `پایه ${Number(g).toLocaleString('fa-IR')}`}
          </button>
        ))}
      </div>

      <DataTable
        columns={columns}
        rows={listQuery.data?.data ?? []}
        keyExtractor={(s) => s.id}
        loading={listQuery.isLoading}
        emptyTitle="دانش‌آموزی یافت نشد"
        page={listQuery.data?.pagination.page ?? 1}
        totalPages={listQuery.data?.pagination.totalPages ?? 1}
        onPageChange={setPage}
      />

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'ویرایش دانش‌آموز' : 'افزودن دانش‌آموز جدید'}>
        <form onSubmit={handleSubmit((v) => saveMutation.mutate(v))} className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <Field label="نام" error={errors.firstName?.message}><input {...register('firstName')} className="input" /></Field>
          <Field label="نام‌خانوادگی" error={errors.lastName?.message}><input {...register('lastName')} className="input" /></Field>
          <Field label="ایمیل" error={errors.email?.message}><input {...register('email')} className="input" /></Field>
          <Field label="تلفن" error={errors.phone?.message}><input {...register('phone')} className="input" /></Field>
          <Field label="جنسیت"><select {...register('gender')} className="input"><option value="م">پسر</option><option value="ز">دختر</option></select></Field>
          <Field label="کلاس" error={errors.classId?.message}>
            <select {...register('classId')} className="input">
              <option value="">انتخاب کنید</option>
              {classesQuery.data?.data.map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
            </select>
          </Field>
          <div className="col-span-full mt-2 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button type="button" variant="secondary" onClick={() => setModalOpen(false)}>انصراف</Button>
            <Button type="submit" loading={saveMutation.isPending}>{editing ? 'ذخیره تغییرات' : 'افزودن'}</Button>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={!!deleting}
        title="حذف دانش‌آموز"
        description={`آیا از حذف «${deleting?.User?.firstName} ${deleting?.User?.lastName}» مطمئن هستید؟ این عملیات قابل بازگشت نیست.`}
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && deleteMutation.mutate(deleting.id)}
        onCancel={() => setDeleting(null)}
      />

      <Modal open={!!viewing} onClose={() => setViewing(null)} title="پرونده‌ی دانش‌آموز" size="lg">
        {viewing && (
          <div>
            <div className="flex items-center gap-4 mb-5">
              <div className="flex h-16 w-16 items-center justify-center rounded-xl bg-primary text-lg font-bold text-white">
                {(viewing.User?.firstName?.[0] || '') + (viewing.User?.lastName?.[0] || '')}
              </div>
              <div>
                <b className="block text-base font-extrabold">{viewing.User?.firstName} {viewing.User?.lastName}</b>
                <span className="num text-xs text-slate-400">{viewing.studentId} · {viewing.Class?.className}</span>
                <div className="mt-1.5"><Badge color={STUDENT_STATUS_COLOR[viewing.status] ?? 'gray'}>{viewing.statusLabel ?? viewing.status}</Badge></div>
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-5 text-xs">
              <div className="rounded-lg bg-slate-50 dark:bg-white/5 p-3"><span className="block text-slate-400 mb-1">ایمیل</span>{viewing.User?.email || '—'}</div>
              <div className="rounded-lg bg-slate-50 dark:bg-white/5 p-3"><span className="block text-slate-400 mb-1">تلفن</span>{viewing.User?.phone || '—'}</div>
              <div className="rounded-lg bg-slate-50 dark:bg-white/5 p-3"><span className="block text-slate-400 mb-1">والدین</span>{viewing.parentName || '—'}</div>
              <div className="rounded-lg bg-slate-50 dark:bg-white/5 p-3"><span className="block text-slate-400 mb-1">تلفن والدین</span>{viewing.parentPhone || '—'}</div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <b className="mb-2 block text-xs font-extrabold">نمرات اخیر</b>
                <div className="max-h-52 overflow-y-auto rounded-lg border border-slate-100 dark:border-white/10">
                  {recentDataQuery.isLoading ? (
                    <div className="p-4"><Skeleton className="h-16 w-full" /></div>
                  ) : !viewingGrades.length ? (
                    <p className="p-4 text-center text-xs text-slate-400">نمره‌ای ثبت نشده</p>
                  ) : (
                    viewingGrades.map((g) => (
                      <div key={g.id} className="flex items-center justify-between gap-2 border-b border-slate-50 dark:border-white/5 px-3 py-2 text-xs last:border-none">
                        <div className="min-w-0">
                          <p className="truncate font-bold text-slate-700 dark:text-slate-200">{g.Subject?.subjectName || '—'}</p>
                          <p className="mt-0.5 text-[10px] text-slate-400">{g.assessmentTypeLabel ?? g.assessmentType} · {g.recordedDate ? formatDate(g.recordedDate) : '—'}</p>
                        </div>
                        <span className="num shrink-0 font-bold">{g.marks.toLocaleString('fa-IR')}/{g.maxMarks.toLocaleString('fa-IR')}</span>
                      </div>
                    ))
                  )}
                </div>
              </div>
              <div>
                <b className="mb-2 block text-xs font-extrabold">حضور اخیر</b>
                <div className="max-h-52 overflow-y-auto rounded-lg border border-slate-100 dark:border-white/10">
                  {recentDataQuery.isLoading ? (
                    <div className="p-4"><Skeleton className="h-16 w-full" /></div>
                  ) : !viewingAttendance.length ? (
                    <p className="p-4 text-center text-xs text-slate-400">سابقه‌ای ثبت نشده</p>
                  ) : (
                    viewingAttendance.map((a) => (
                      <div key={a.id} className="flex justify-between border-b border-slate-50 dark:border-white/5 px-3 py-2 text-xs last:border-none">
                        <span className="num text-slate-500">{formatDate(a.attendanceDate)}</span>
                        <Badge color={ATTENDANCE_STATUS_COLOR[a.status] ?? 'gray'}>{a.statusLabel ?? a.status}</Badge>
                      </div>
                    ))
                  )}
                </div>
              </div>
            </div>

            <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
              <Button variant="secondary" onClick={() => setViewing(null)}>بستن</Button>
              {can('students', 'update', role) && (
                <Button onClick={() => { const s = viewing; setViewing(null); openEdit(s); }}><Icon name="edit" size={14} /> ویرایش پرونده</Button>
              )}
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}

function Field({ label, error, children }: { label: string; error?: string; children: ReactNode }) {
  return (
    <label className="block text-xs font-bold text-slate-500">
      {label}
      <div className="mt-1.5">{children}</div>
      {error && <span className="mt-1 block text-[11px] font-normal text-red-500">{error}</span>}
    </label>
  );
}
