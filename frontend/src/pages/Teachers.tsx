import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { teachersApi } from '@/api/teachers';
import { DataTable, type Column } from '@/components/ui/DataTable';
import { Badge } from '@/components/ui/Badge';
import { Button } from '@/components/ui/Button';
import { Modal } from '@/components/ui/Modal';
import { NumInput } from '@/components/ui/NumInput';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { can } from '@/constants/roles';
import type { Teacher } from '@/types';

const SPECIALIZATIONS = ['ریاضی', 'فیزیک', 'شیمی', 'زیست‌شناسی', 'ادبیات فارسی', 'زبان انگلیسی', 'تاریخ', 'تربیت‌بدنی', 'هنر', 'جغرافیا', 'دینی', 'کامپیوتر'];

interface TeacherFormState {
  firstName: string; lastName: string; email: string; phone: string;
  specialization: string; qualification: string; experience: number;
}
const EMPTY_FORM: TeacherFormState = { firstName: '', lastName: '', email: '', phone: '', specialization: SPECIALIZATIONS[0], qualification: '', experience: 0 };

export default function Teachers() {
  const role = useAppSelector((s) => s.auth.user?.role) ?? null;
  const toast = useToast();
  const qc = useQueryClient();

  const [page, setPage] = useState(1);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Teacher | null>(null);
  const [deleting, setDeleting] = useState<Teacher | null>(null);
  const [form, setForm] = useState<TeacherFormState>(EMPTY_FORM);
  const [errors, setErrors] = useState<Partial<Record<keyof TeacherFormState, string>>>({});

  const listQuery = useQuery({
    queryKey: ['teachers', page],
    queryFn: () => teachersApi.list({ page, limit: 8 }),
    placeholderData: (prev) => prev,
  });

  const saveMutation = useMutation({
    mutationFn: () => (editing ? teachersApi.update(editing.id, form) : teachersApi.create(form)),
    onSuccess: () => {
      toast.show(editing ? 'اطلاعات معلم به‌روزرسانی شد' : 'معلم جدید افزوده شد');
      qc.invalidateQueries({ queryKey: ['teachers'] });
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
    mutationFn: (id: number) => teachersApi.remove(id),
    onSuccess: () => {
      toast.show('معلم حذف شد');
      qc.invalidateQueries({ queryKey: ['teachers'] });
      setDeleting(null);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در حذف', 'error'),
  });

  function openCreate() {
    setEditing(null);
    setForm(EMPTY_FORM);
    setErrors({});
    setModalOpen(true);
  }
  function openEdit(t: Teacher) {
    setEditing(t);
    setForm({
      firstName: t.User?.firstName || '', lastName: t.User?.lastName || '', email: t.User?.email || '',
      phone: t.User?.phone || '', specialization: t.specialization, qualification: t.qualification || '', experience: t.experience,
    });
    setErrors({});
    setModalOpen(true);
  }

  function validateAndSubmit() {
    const next: typeof errors = {};
    if (form.firstName.trim().length < 2) next.firstName = 'حداقل ۲ حرف';
    if (form.lastName.trim().length < 2) next.lastName = 'حداقل ۲ حرف';
    if (!/^\S+@\S+\.\S+$/.test(form.email)) next.email = 'ایمیل نامعتبر است';
    setErrors(next);
    if (Object.keys(next).length === 0) saveMutation.mutate();
  }

  const columns: Column<Teacher>[] = useMemo(() => [
    {
      key: 'name', header: 'معلم', render: (t) => (
        <div className="flex items-center gap-2.5">
          <div className="flex h-8 w-8 items-center justify-center rounded-md bg-primary text-[11px] font-bold text-white">
            {(t.User?.firstName?.[0] || '') + (t.User?.lastName?.[0] || '')}
          </div>
          <div><b className="block text-xs">{t.User?.firstName} {t.User?.lastName}</b><span className="text-[11px] text-slate-400">{t.User?.email}</span></div>
        </div>
      ),
    },
    { key: 'spec', header: 'تخصص', render: (t) => t.specialization },
    { key: 'exp', header: 'سابقه', numeric: true, render: (t) => `${t.experience.toLocaleString('fa-IR')} سال` },
    { key: 'status', header: 'وضعیت', render: (t) => <Badge color={t.status === 'active' ? 'green' : 'amber'}>{t.status === 'active' ? 'فعال' : 'مرخصی'}</Badge> },
    {
      key: 'actions', header: '', render: (t) => (
        <div className="flex justify-end gap-1.5">
          {can('teachers', 'update', role) && (
            <button onClick={() => openEdit(t)} aria-label="ویرایش" className="h-8 w-8 rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary flex items-center justify-center"><Icon name="edit" size={14} /></button>
          )}
          {can('teachers', 'delete', role) && (
            <button onClick={() => setDeleting(t)} aria-label="حذف" className="h-8 w-8 rounded-md border border-slate-200 dark:border-white/10 hover:border-red-400 hover:text-red-500 flex items-center justify-center"><Icon name="trash" size={14} /></button>
          )}
        </div>
      ),
    },
  ], [role]);

  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">مدیریت معلمان</h1>
          <p className="mt-1 text-sm text-slate-400 num">{(listQuery.data?.pagination.total ?? 0).toLocaleString('fa-IR')} معلم</p>
        </div>
        {can('teachers', 'create', role) && <Button onClick={openCreate}><Icon name="plus" size={16} /> افزودن معلم</Button>}
      </div>

      <DataTable
        columns={columns} rows={listQuery.data?.data ?? []} keyExtractor={(t) => t.id}
        loading={listQuery.isLoading} emptyTitle="معلمی یافت نشد"
        page={listQuery.data?.pagination.page ?? 1} totalPages={listQuery.data?.pagination.totalPages ?? 1} onPageChange={setPage}
      />

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'ویرایش معلم' : 'افزودن معلم جدید'}>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label className="block text-xs font-bold text-slate-500">نام
            <input className="input mt-1.5" value={form.firstName} onChange={(e) => setForm((f) => ({ ...f, firstName: e.target.value }))} />
            {errors.firstName && <span className="mt-1 block text-[11px] font-normal text-red-500">{errors.firstName}</span>}
          </label>
          <label className="block text-xs font-bold text-slate-500">نام‌خانوادگی
            <input className="input mt-1.5" value={form.lastName} onChange={(e) => setForm((f) => ({ ...f, lastName: e.target.value }))} />
            {errors.lastName && <span className="mt-1 block text-[11px] font-normal text-red-500">{errors.lastName}</span>}
          </label>
          <label className="block text-xs font-bold text-slate-500">ایمیل
            <input className="input mt-1.5" value={form.email} onChange={(e) => setForm((f) => ({ ...f, email: e.target.value }))} />
            {errors.email && <span className="mt-1 block text-[11px] font-normal text-red-500">{errors.email}</span>}
          </label>
          <label className="block text-xs font-bold text-slate-500">تلفن
            <input className="input mt-1.5" value={form.phone} onChange={(e) => setForm((f) => ({ ...f, phone: e.target.value }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500">تخصص
            <select className="input mt-1.5" value={form.specialization} onChange={(e) => setForm((f) => ({ ...f, specialization: e.target.value }))}>
              {SPECIALIZATIONS.map((s) => <option key={s} value={s}>{s}</option>)}
            </select>
          </label>
          <label className="block text-xs font-bold text-slate-500">سابقه کار (سال)
            <NumInput min={0} max={60} className="input mt-1.5 num" value={form.experience} onChange={(e) => setForm((f) => ({ ...f, experience: Number(e.target.value) }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">مدرک تحصیلی
            <input className="input mt-1.5" value={form.qualification} onChange={(e) => setForm((f) => ({ ...f, qualification: e.target.value }))} placeholder="مثلاً کارشناسی ارشد" />
          </label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setModalOpen(false)}>انصراف</Button>
          <Button onClick={validateAndSubmit} loading={saveMutation.isPending}>{editing ? 'ذخیره تغییرات' : 'افزودن'}</Button>
        </div>
      </Modal>

      <ConfirmDialog
        open={!!deleting}
        title="حذف معلم"
        description={`آیا از حذف «${deleting?.User?.firstName} ${deleting?.User?.lastName}» مطمئن هستید؟ این عملیات قابل بازگشت نیست.`}
        danger
        loading={deleteMutation.isPending}
        onConfirm={() => deleting && deleteMutation.mutate(deleting.id)}
        onCancel={() => setDeleting(null)}
      />
    </div>
  );
}
