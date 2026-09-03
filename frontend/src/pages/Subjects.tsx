import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { subjectsApi } from '@/api/subjects';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { NumInput } from '@/components/ui/NumInput';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { can } from '@/constants/roles';
import type { Subject } from '@/types';

export default function Subjects() {
  const role = useAppSelector((s) => s.auth.user?.role) ?? null;
  const toast = useToast();
  const qc = useQueryClient();
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Subject | null>(null);
  const [deleting, setDeleting] = useState<Subject | null>(null);
  const [form, setForm] = useState({ subjectCode: '', subjectName: '', creditHours: 2, description: '' });

  const listQuery = useQuery({ queryKey: ['subjects'], queryFn: subjectsApi.list
});
  const subjects = listQuery.data?.data ?? [];

  const saveMutation = useMutation({
    mutationFn: () => (editing ? subjectsApi.update(editing.id, form) : subjectsApi.create(form)),
    onSuccess: () => {
      toast.show(editing ? 'درس به‌روزرسانی شد' : 'درس جدید افزوده شد');
      qc.invalidateQueries({ queryKey: ['subjects'] });
      setModalOpen(false);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ذخیره‌سازی', 'error'),
  });

  const deleteMutation = useMutation({
    mutationFn: (id: number) => subjectsApi.remove(id),
    onSuccess: () => {
      toast.show('درس حذف شد');
      qc.invalidateQueries({ queryKey: ['subjects'] });
      setDeleting(null);
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در حذف', 'error'),
  });

  function openCreate() {
    setEditing(null);
    setForm({ subjectCode: '', subjectName: '', creditHours: 2, description: '' });
    setModalOpen(true);
  }
  function openEdit(s: Subject) {
    setEditing(s);
    setForm({ subjectCode: s.subjectCode, subjectName: s.subjectName, creditHours: s.creditHours, description: s.description || '' });
    setModalOpen(true);
  }

  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">مدیریت دروس</h1>
          <p className="mt-1 text-sm text-slate-400 num">{subjects.length.toLocaleString('fa-IR')} درس در برنامه‌ی آموزشی</p>
        </div>
        {can('subjects', 'create', role) && <Button onClick={openCreate}><Icon name="plus" size={16} /> درس جدید</Button>}
      </div>

      {listQuery.isLoading ? (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-32 rounded-xl" />)}
        </div>
      ) : subjects.length === 0 ? (
        <Card><EmptyState icon={<Icon name="subjects" size={32} />} title="درسی ثبت نشده" /></Card>
      ) : (
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
          {subjects.map((s) => (
            <Card key={s.id} className="p-5">
              <div className="flex items-start justify-between">
                <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-primary/8 text-primary dark:text-secondary">
                  <Icon name="subjects" size={18} />
                </div>
                <Badge color="blue">{s.creditHours.toLocaleString('fa-IR')} واحد</Badge>
              </div>
              <b className="mt-3 block text-sm font-extrabold text-slate-800 dark:text-white">{s.subjectName}</b>
              <span className="num text-[11px] text-slate-400">{s.subjectCode}</span>
              {can('subjects', 'update', role) && (
                <div className="mt-4 flex gap-1.5 border-t border-slate-100 dark:border-white/10 pt-3">
                  <button onClick={() => openEdit(s)} className="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 dark:border-white/10 hover:border-secondary hover:text-secondary" aria-label="ویرایش"><Icon name="edit" size={14} /></button>
                  {can('subjects', 'delete', role) && (
                    <button onClick={() => setDeleting(s)} className="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 dark:border-white/10 hover:border-red-400 hover:text-red-500" aria-label="حذف"><Icon name="trash" size={14} /></button>
                  )}
                </div>
              )}
            </Card>
          ))}
        </div>
      )}

      <Modal open={modalOpen} onClose={() => setModalOpen(false)} title={editing ? 'ویرایش درس' : 'درس جدید'}>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">نام درس
            <input className="input mt-1.5" value={form.subjectName} onChange={(e) => setForm((f) => ({ ...f, subjectName: e.target.value }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500">کد درس
            <input className="input mt-1.5" value={form.subjectCode} onChange={(e) => setForm((f) => ({ ...f, subjectCode: e.target.value }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500">تعداد واحد
            <NumInput min={1} max={10} className="input mt-1.5" value={form.creditHours} onChange={(e) => setForm((f) => ({ ...f, creditHours: Number(e.target.value) }))} />
          </label>
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">توضیحات
            <textarea rows={3} className="input mt-1.5 resize-none" value={form.description} onChange={(e) => setForm((f) => ({ ...f, description: e.target.value }))} />
          </label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setModalOpen(false)}>انصراف</Button>
          <Button onClick={() => saveMutation.mutate()} loading={saveMutation.isPending}>{editing ? 'ذخیره تغییرات' : 'افزودن'}</Button>
        </div>
      </Modal>

      <ConfirmDialog
        open={!!deleting} title="حذف درس"
        description={`آیا از حذف «${deleting?.subjectName}» مطمئن هستید؟`}
        danger loading={deleteMutation.isPending}
        onConfirm={() => deleting && deleteMutation.mutate(deleting.id)}
        onCancel={() => setDeleting(null)}
      />
    </div>
  );
}
