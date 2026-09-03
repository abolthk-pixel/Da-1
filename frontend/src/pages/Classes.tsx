import { useState, type MouseEvent } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { classesApi } from '@/api/classes';
import { teachersApi } from '@/api/teachers';
import { subjectsApi } from '@/api/subjects';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { NumInput, enToFa } from '@/components/ui/NumInput';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { can } from '@/constants/roles';
import { useLookupLabels } from '@/hooks/useLabels';
import type { ClassTeacherAssignment, SchoolClass } from '@/types';

const GRADE_COLOR: Record<string, string> = { '10': '#0F2A4A', '11': '#2563EB', '12': '#10B981' };

interface ClassFormState { className: string; grade: number; classTeacherId: number | ''; totalCapacity: number; }
const EMPTY_FORM: ClassFormState = { className: '', grade: 10, classTeacherId: '', totalCapacity: 32 };

interface TeacherAssignForm {
  teacherId: number | '';
  role: string;
  subjectId: number | '';
  status: 'active' | 'inactive';
  startDate: string;
  endDate: string;
}
const EMPTY_ASSIGN: TeacherAssignForm = { teacherId: '', role: 'معلم درس', subjectId: '', status: 'active', startDate: '', endDate: '' };

export default function Classes() {
  const role = useAppSelector((s) => s.auth.user?.role) ?? null;
  const toast = useToast();
  const qc = useQueryClient();
  // Class↔teacher role options — from the backend lookup (Constants::CLASS_TEACHER_ROLES).
  const teacherRoles = useLookupLabels()?.classTeacherRoles ?? [];

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<SchoolClass | null>(null);
  const [deleting, setDeleting] = useState<SchoolClass | null>(null);
  const [detailClass, setDetailClass] = useState<SchoolClass | null>(null);
  const [detailTab, setDetailTab] = useState<'students' | 'teachers'>('students');
  const [assignOpen, setAssignOpen] = useState(false);
  const [editingAssign, setEditingAssign] = useState<ClassTeacherAssignment | null>(null);
  const [deletingAssign, setDeletingAssign] = useState<ClassTeacherAssignment | null>(null);
  const [assignForm, setAssignForm] = useState<TeacherAssignForm>(EMPTY_ASSIGN);
  const [assignError, setAssignError] = useState<string | null>(null);
  const [form, setForm] = useState<ClassFormState>(EMPTY_FORM);
  const [errors, setErrors] = useState<Partial<Record<keyof ClassFormState, string>>>({});

  const { data, isLoading } = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  const teachersQuery = useQuery({ queryKey: ['teachers', 'all'], queryFn: () => teachersApi.list({ limit: 100 }), enabled: modalOpen });
  const detailStudentsQuery = useQuery({
    queryKey: ['classStudents', detailClass?.id],
    queryFn: () => classesApi.students(detailClass!.id),
    enabled: !!detailClass && detailTab === 'students',
  });
  // Live class↔teacher assignments — the many-to-many table is the single
  // source of truth for "who teaches this class" (a class has MANY teachers).
  const classTeachersQuery = useQuery({
    queryKey: ['classTeachers', detailClass?.id],
    queryFn: () => classesApi.classTeachers(detailClass!.id),
    enabled: !!detailClass,
  });
  const assignTeachersQuery = useQuery({
    queryKey: ['teachers', 'all'],
    queryFn: () => teachersApi.list({ limit: 100 }),
    enabled: assignOpen || !!editingAssign,
  });
  const assignSubjectsQuery = useQuery({
    queryKey: ['subjects'],
    queryFn: subjectsApi.list,
    enabled: assignOpen || !!editingAssign,
  });
  const classes = data?.data ?? [];

  const saveMutation = useMutation({
    mutationFn: () => {
      const payload = { ...form, classTeacherId: form.classTeacherId === '' ? null : form.classTeacherId };
      return editing ? classesApi.update(editing.id, payload as any) : classesApi.create(payload as any);
    },
    onSuccess: () => {
      toast.show(editing ? 'کلاس به‌روزرسانی شد' : 'کلاس جدید ایجاد شد');
      qc.invalidateQueries({ queryKey: ['classes'] });
      setModalOpen(false);
    },
    onError: (err: any) => {
      const apiErrors = err?.response?.data?.errors as { field: string; message: string }[] | undefined;
      if (apiErrors?.length) {
        const mapped: typeof errors = {};
        apiErrors.forEach((e) => { (mapped as any)[e.field] = e.message; });
        setErrors(mapped);
      }
      toast.show(err?.response?.data?.message || 'خطا در ذخیره‌سازی', 'error');
    },
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) => classesApi.remove(id),
    onSuccess: () => {
      toast.show('کلاس حذف شد');
      qc.invalidateQueries({ queryKey: ['classes'] });
      setDeleting(null);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در حذف — احتمالاً این کلاس دانش‌آموز فعال دارد', 'error'),
  });

  /* ---------- teacher assignment mutations ---------- */
  const saveAssignMutation = useMutation({
    mutationFn: () => {
      const payload = {
        teacherId: Number(assignForm.teacherId),
        role: assignForm.role,
        subjectId: assignForm.subjectId === '' ? null : Number(assignForm.subjectId),
        status: assignForm.status,
        startDate: assignForm.startDate || null,
        endDate: assignForm.endDate || null,
      };
      return editingAssign
        ? classesApi.updateClassTeacher(editingAssign.id, payload)
        : classesApi.addClassTeacher(detailClass!.id, payload);
    },
    onSuccess: () => {
      toast.show(editingAssign ? 'نقش معلم به‌روزرسانی شد' : 'معلم به کلاس اختصاص یافت');
      qc.invalidateQueries({ queryKey: ['classTeachers', detailClass?.id] });
      qc.invalidateQueries({ queryKey: ['classes'] });
      setAssignOpen(false);
      setEditingAssign(null);
      setAssignForm(EMPTY_ASSIGN);
    },
    onError: (err: any) => {
      setAssignError(err?.response?.data?.message || 'خطا در ذخیره‌سازی');
      toast.show(err?.response?.data?.message || 'خطا در ذخیره‌سازی', 'error');
    },
  });

  const removeAssignMutation = useMutation({
    mutationFn: (id: number) => classesApi.removeClassTeacher(id),
    onSuccess: () => {
      toast.show('معلم از کلاس حذف شد');
      qc.invalidateQueries({ queryKey: ['classTeachers', detailClass?.id] });
      qc.invalidateQueries({ queryKey: ['classes'] });
      setDeletingAssign(null);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در حذف معلم', 'error'),
  });

  function openCreate() {
    setEditing(null);
    setForm(EMPTY_FORM);
    setErrors({});
    setModalOpen(true);
  }
  function openEdit(c: SchoolClass, ev: MouseEvent) {
    ev.stopPropagation();
    setEditing(c);
    setForm({ className: c.className, grade: Number(c.grade), classTeacherId: c.classTeacherId ?? '', totalCapacity: c.totalCapacity });
    setErrors({});
    setModalOpen(true);
  }
  function askDelete(c: SchoolClass, ev: MouseEvent) {
    ev.stopPropagation();
    setDeleting(c);
  }

  function validateAndSubmit() {
    const next: typeof errors = {};
    if (!/^\d{2}[A-Ca-c]$/.test(form.className.trim()) && form.className.trim().length < 2) next.className = 'مثلاً 10A';
    setErrors(next);
    if (Object.keys(next).length === 0) saveMutation.mutate();
  }

  function openAddTeacher() {
    setEditingAssign(null);
    setAssignForm(EMPTY_ASSIGN);
    setAssignError(null);
    setAssignOpen(true);
  }
  function openEditTeacher(a: ClassTeacherAssignment) {
    setEditingAssign(a);
    setAssignForm({
      teacherId: a.teacherId,
      role: a.role,
      subjectId: a.subjectId ?? '',
      status: a.status,
      startDate: a.startDate || '',
      endDate: a.endDate || '',
    });
    setAssignError(null);
    setAssignOpen(true);
  }
  function submitAssign() {
    if (assignForm.teacherId === '') { setAssignError('معلم را انتخاب کنید.'); return; }
    // Only validate once the shared role list is loaded — the backend enforces
    // the same list anyway (CLASS_TEACHER_ROLES) and rejects invalid roles.
    if (teacherRoles.length && !teacherRoles.includes(assignForm.role)) { setAssignError('نقش معلم نامعتبر است.'); return; }
    setAssignError(null);
    saveAssignMutation.mutate();
  }

  const canManage = can('classes', 'update', role) || can('classes', 'delete', role);
  const assignments = classTeachersQuery.data?.data ?? [];

  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">تابلوی کلاس‌ها</h1>
          <p className="mt-1 text-sm text-slate-400">نمای کلی کلاس‌های مدرسه و ظرفیت آن‌ها</p>
        </div>
        {can('classes', 'create', role) && <Button onClick={openCreate}><Icon name="plus" size={16} /> کلاس جدید</Button>}
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        {isLoading && Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-40 rounded-xl" />)}

        {!isLoading && classes.length === 0 && (
          <div className="sm:col-span-2 lg:col-span-3"><Card><EmptyState icon={<Icon name="classes" size={32} />} title="کلاسی ثبت نشده" /></Card></div>
        )}

        {!isLoading && classes.map((c) => {
          const color = GRADE_COLOR[c.grade] || GRADE_COLOR['10'];
          const pct = Math.round(((c.studentCount ?? 0) / c.totalCapacity) * 100);
          const mainTeacher = c.teacherAssignments?.find((a) => a.role === 'معلم اصلی') || (c.classTeacher ? { Teacher: c.classTeacher } : null);
          return (
            <Card key={c.id} className="p-5 cursor-pointer hover:shadow-e3 transition-shadow" onClick={() => { setDetailClass(c); setDetailTab('students'); }}>
              <div className="flex items-start justify-between">
                <div>
                  <div className="text-2xl font-extrabold num" style={{ color }}>{c.className}</div>
                  <span className="mt-1 inline-block rounded-md px-2.5 py-0.5 text-[11px] font-bold" style={{ background: `${color}14`, color }}>
                    پایه {enToFa(String(c.grade))}
                  </span>
                </div>
                <div
                  className="flex h-14 w-14 items-center justify-center rounded-full text-[11px] font-bold num"
                  style={{ background: `conic-gradient(${color} ${pct * 3.6}deg, rgba(148,163,184,.15) 0deg)` }}
                >
                  <span className="flex h-10 w-10 items-center justify-center rounded-full bg-white dark:bg-[#0B1120]">{pct.toLocaleString('fa-IR')}٪</span>
                </div>
              </div>
              <p className="mt-4 flex items-center gap-2 text-xs text-slate-400">
                <Icon name="teachers" size={14} />
                {mainTeacher?.Teacher?.User ? `${mainTeacher.Teacher.User.firstName} ${mainTeacher.Teacher.User.lastName}` : '—'}
              </p>
              {(c.teacherAssignments?.length ?? 0) > 0 && (
                <p className="mt-1.5 flex items-center gap-1.5 text-[11px] text-slate-400">
                  <Icon name="users" size={13} />
                  {c.teacherAssignments!.length.toLocaleString('fa-IR')} معلم با نقش‌های گوناگون
                </p>
              )}
              <p className="mt-2 text-[11px] text-slate-400 num">{(c.studentCount ?? 0).toLocaleString('fa-IR')} از {c.totalCapacity.toLocaleString('fa-IR')} صندلی پر شده</p>

              {canManage && (
                <div className="mt-4 flex gap-1.5 border-t border-slate-100 dark:border-white/10 pt-3">
                  {can('classes', 'update', role) && (
                    <button onClick={(e) => openEdit(c, e)} aria-label="ویرایش" className="h-8 w-8 rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary flex items-center justify-center"><Icon name="edit" size={14} /></button>
                  )}
                  {can('classes', 'delete', role) && (
                    <button onClick={(e) => askDelete(c, e)} aria-label="حذف" className="h-8 w-8 rounded-md border border-slate-200 dark:border-white/10 hover:border-red-400 hover:text-red-500 flex items-center justify-center"><Icon name="trash" size={14} /></button>
                  )}
                </div>
              )}
            </Card>
          );
        })}
      </div>

      {/* Create / Edit */}
      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'ویرایش کلاس' : 'کلاس جدید'}>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label className="block text-xs font-bold text-slate-500">نام کلاس
            <input className="input mt-1.5" placeholder="مثلاً 10A" value={form.className} onChange={(e) => setForm((f) => ({ ...f, className: e.target.value }))} />
            {errors.className && <span className="mt-1 block text-[11px] font-normal text-red-500">{errors.className}</span>}
          </label>
          <label className="block text-xs font-bold text-slate-500">پایه
            <select className="input mt-1.5" value={form.grade} onChange={(e) => setForm((f) => ({ ...f, grade: Number(e.target.value) }))}>
              <option value={10}>۱۰</option><option value={11}>۱۱</option><option value={12}>۱۲</option>
            </select>
          </label>
          <label className="block text-xs font-bold text-slate-500">معلم اصلی (اختیاری — در بخش «معلمان» می‌توانید چندین معلم با نقش‌های گوناگون اضافه کنید)
            <select className="input mt-1.5" value={form.classTeacherId} onChange={(e) => setForm((f) => ({ ...f, classTeacherId: e.target.value ? Number(e.target.value) : '' }))}>
              <option value="">بدون معلم</option>
              {teachersQuery.data?.data.map((t) => <option key={t.id} value={t.id}>{t.User?.firstName} {t.User?.lastName}</option>)}
            </select>
          </label>
          <label className="block text-xs font-bold text-slate-500">ظرفیت کلاس
            <NumInput min={1} max={100} className="input mt-1.5 num" value={form.totalCapacity} onChange={(e) => setForm((f) => ({ ...f, totalCapacity: Number(e.target.value) }))} />
          </label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setModalOpen(false)}>انصراف</Button>
          <Button onClick={validateAndSubmit} loading={saveMutation.isPending}>{editing ? 'ذخیره تغییرات' : 'ایجاد کلاس'}</Button>
        </div>
      </Modal>

      {/* Detail: students roster + teacher assignments */}
      <Modal open={!!detailClass} onClose={() => setDetailClass(null)} title={detailClass ? `کلاس ${detailClass.className}` : ''} size="lg">
        <div className="mb-4 flex gap-1 rounded-xl border border-slate-200/70 dark:border-white/10 bg-white/70 dark:bg-slate-900/50 p-1">
          {([['students', 'دانش‌آموزان'], ['teachers', 'معلمان']] as const).map(([key, label]) => (
            <button
              key={key}
              onClick={() => setDetailTab(key)}
              className={`flex-1 rounded-lg px-3 py-1.5 text-sm font-bold transition-colors ${detailTab === key ? 'bg-primary text-white' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5'}`}
            >
              {label}
            </button>
          ))}
        </div>

        {detailTab === 'students' && (
          detailStudentsQuery.isLoading ? (
            <Skeleton className="h-40 w-full" />
          ) : (detailStudentsQuery.data?.data ?? []).length === 0 ? (
            <EmptyState icon={<Icon name="students" size={32} />} title="دانش‌آموزی در این کلاس ثبت نشده" />
          ) : (
            <div className="max-h-96 overflow-y-auto">
              <table className="w-full text-right">
                <thead><tr><th scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">دانش‌آموز</th><th scope="col" className="border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">وضعیت</th></tr></thead>
                <tbody>
                  {detailStudentsQuery.data?.data.map((s) => (
                    <tr key={s.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                      <td className="px-3 py-2 text-sm">{s.User?.firstName} {s.User?.lastName}</td>
                      <td className="px-3 py-2 text-xs text-slate-400">{s.status === 'active' ? 'فعال' : 'غیرفعال'}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )
        )}

        {detailTab === 'teachers' && (
          <div className="max-h-96 overflow-y-auto">
            <div className="mb-3 flex items-center justify-between">
              <p className="text-xs font-bold text-slate-400">هر کلاس می‌تواند چند معلم با نقش‌های گوناگون داشته باشد</p>
              {can('classes', 'update', role) && (
                <Button size="sm" onClick={openAddTeacher}><Icon name="plus" size={14} /> افزودن معلم</Button>
              )}
            </div>
            {classTeachersQuery.isLoading ? (
              <Skeleton className="h-32 w-full" />
            ) : assignments.length === 0 ? (
              <EmptyState icon={<Icon name="teachers" size={32} />} title="معلمی به این کلاس اختصاص نیافته" description="با «افزودن معلم»، معلمان را با نقش (معلم اصلی، معلم درس و…) به کلاس اضافه کنید" />
            ) : (
              <table className="w-full text-right">
                <thead>
                  <tr>
                    {['معلم', 'نقش', 'درس', 'وضعیت', 'دوره', ''].map((h) => (
                      <th key={h} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-3 py-2 text-[11px] font-bold text-slate-400">{h}</th>
                    ))}
                  </tr>
                </thead>
                <tbody>
                  {assignments.map((a) => (
                    <tr key={a.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                      <td className="px-3 py-2 text-sm">{a.Teacher?.User ? `${a.Teacher.User.firstName} ${a.Teacher.User.lastName}` : '—'}</td>
                      <td className="px-3 py-2 text-xs">
                        <span className={`inline-block rounded-md px-2 py-0.5 font-bold ${a.role === 'معلم اصلی' ? 'bg-secondary/10 text-secondary' : a.role === 'معلم درس' ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400' : 'bg-slate-100 text-slate-500 dark:bg-white/5'}`}>{a.role}</span>
                      </td>
                      <td className="px-3 py-2 text-xs text-slate-400">{a.Subject?.subjectName ?? '—'}</td>
                      <td className="px-3 py-2 text-xs">{a.status === 'active' ? <span className="text-emerald-500">فعال</span> : <span className="text-slate-400">غیرفعال</span>}</td>
                      <td className="px-3 py-2 num text-[11px] text-slate-400">{a.startDate ? `${a.startDate}${a.endDate ? ` ← ${a.endDate}` : ''}` : '—'}</td>
                      <td className="px-3 py-2">
                        {can('classes', 'update', role) && (
                          <div className="flex gap-1">
                            <button onClick={() => openEditTeacher(a)} aria-label="ویرایش نقش" className="h-7 w-7 rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary flex items-center justify-center"><Icon name="edit" size={13} /></button>
                            <button onClick={() => setDeletingAssign(a)} aria-label="حذف" className="h-7 w-7 rounded-md border border-slate-200 dark:border-white/10 hover:border-red-400 hover:text-red-500 flex items-center justify-center"><Icon name="trash" size={13} /></button>
                          </div>
                        )}
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </div>
        )}
      </Modal>

      {/* Add / Edit teacher assignment */}
      <Modal open={assignOpen} onClose={() => { setAssignOpen(false); setEditingAssign(null); }} title={editingAssign ? 'ویرایش نقش معلم' : 'افزودن معلم به کلاس'}>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">معلم<span className="text-red-500">*</span>
            <select className="input mt-1.5" value={assignForm.teacherId} disabled={!!editingAssign} onChange={(e) => setAssignForm((f) => ({ ...f, teacherId: e.target.value ? Number(e.target.value) : '' }))}>
              <option value="">انتخاب کنید</option>
              {(assignTeachersQuery.data?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.User?.firstName} {t.User?.lastName}</option>)}
            </select>
          </label>
          <label className="block text-xs font-bold text-slate-500">نقش<span className="text-red-500">*</span>
            <select className="input mt-1.5" value={assignForm.role} onChange={(e) => setAssignForm((f) => ({ ...f, role: e.target.value }))}>
              {!teacherRoles.length && <option value="" disabled>…</option>}
              {teacherRoles.map((r) => <option key={r} value={r}>{r}</option>)}
            </select>
          </label>
          <label className="block text-xs font-bold text-slate-500">درس (برای «معلم درس»)
            <select className="input mt-1.5" value={assignForm.subjectId} onChange={(e) => setAssignForm((f) => ({ ...f, subjectId: e.target.value ? Number(e.target.value) : '' }))}>
              <option value="">بدون درس</option>
              {(assignSubjectsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.subjectName}</option>)}
            </select>
          </label>
          <label className="block text-xs font-bold text-slate-500">وضعیت
            <select className="input mt-1.5" value={assignForm.status} onChange={(e) => setAssignForm((f) => ({ ...f, status: e.target.value as 'active' | 'inactive' }))}>
              <option value="active">فعال</option>
              <option value="inactive">غیرفعال</option>
            </select>
          </label>
          <div className="grid grid-cols-2 gap-3 sm:col-span-2">
            <label className="block text-xs font-bold text-slate-500">شروع دوره
              <input type="date" className="input mt-1.5 num" value={assignForm.startDate} onChange={(e) => setAssignForm((f) => ({ ...f, startDate: e.target.value }))} />
            </label>
            <label className="block text-xs font-bold text-slate-500">پایان دوره
              <input type="date" className="input mt-1.5 num" value={assignForm.endDate} onChange={(e) => setAssignForm((f) => ({ ...f, endDate: e.target.value }))} />
            </label>
          </div>
        </div>
        {assignError && <p className="mt-3 rounded-lg bg-red-50 dark:bg-red-500/10 px-3 py-2 text-xs font-bold text-red-500">{assignError}</p>}
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => { setAssignOpen(false); setEditingAssign(null); }}>انصراف</Button>
          <Button onClick={submitAssign} loading={saveAssignMutation.isPending}>{editingAssign ? 'ذخیره تغییرات' : 'افزودن معلم'}</Button>
        </div>
      </Modal>

      <ConfirmDialog
        open={!!deleting}
        title="حذف کلاس"
        description={`آیا از حذف کلاس «${deleting?.className}» مطمئن هستید؟ اگر این کلاس دانش‌آموز فعال داشته باشد، حذف امکان‌پذیر نیست.`}
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && deleteMutation.mutate(deleting.id)}
        onCancel={() => setDeleting(null)}
      />

      <ConfirmDialog
        open={!!deletingAssign}
        title="حذف معلم از کلاس"
        description={deletingAssign ? `«${deletingAssign.Teacher?.User?.firstName} ${deletingAssign.Teacher?.User?.lastName}» با نقش «${deletingAssign.role}» از این کلاس حذف می‌شود.` : ''}
        danger
        loading={removeAssignMutation.isPending}
        onConfirm={() => deletingAssign && removeAssignMutation.mutate(deletingAssign.id)}
        onCancel={() => setDeletingAssign(null)}
      />
    </div>
  );
}
