import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { achievementsApi } from '@/api/achievements';
import { studentsApi } from '@/api/students';
import { teachersApi } from '@/api/teachers';
import { PageHeader } from '@/components/ui/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { useLookupLabels } from '@/hooks/useLabels';
import type { Achievement } from '@/types';
import clsx from 'clsx';

// Badge color per achievement level — a UI concern, so it stays client-side
// while the Persian names come from the backend lookup
// (achievementLevels / achievementTypes).
const LEVEL_COLOR: Record<string, 'gray' | 'blue' | 'amber' | 'green' | 'red'> = {
  school: 'gray',
  district: 'blue',
  province: 'amber',
  national: 'green',
  international: 'red',
};

export default function Achievements() {
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const canEdit = role === 'admin' || role === 'teacher';
  const labels = useLookupLabels();
  const isAdmin = role === 'admin';
  const [open, setOpen] = useState(false);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<Partial<Achievement>>({ achievementType: 'academic', level: 'school' });
  const [catOpen, setCatOpen] = useState(false);
  const [catForm, setCatForm] = useState({ name: '', color: '#10B981' });

  const { data, isLoading } = useQuery({ queryKey: ['achievements'], queryFn: () => achievementsApi.list({ limit: 100 }) });
  const rankingsQuery = useQuery({ queryKey: ['achievementRankings'], queryFn: achievementsApi.rankings });
  const categoriesQuery = useQuery({ queryKey: ['achievementCategories'], queryFn: achievementsApi.categories });
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options(), enabled: canEdit });
  const teachersQuery = useQuery({ queryKey: ['teachers'], queryFn: () => teachersApi.list(), enabled: canEdit });

  const create = useMutation({
    mutationFn: achievementsApi.create,
    onSuccess: () => { toast.show('افتخار ثبت شد'); setOpen(false); setForm({ achievementType: 'academic', level: 'school' }); qc.invalidateQueries({ queryKey: ['achievements'] }); qc.invalidateQueries({ queryKey: ['achievementRankings'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const verify = useMutation({
    mutationFn: ({ id, v }: { id: number; v: boolean }) => achievementsApi.verify(id, v),
    onSuccess: () => { toast.show('وضعیت تأیید به‌روزرسانی شد'); qc.invalidateQueries({ queryKey: ['achievements'] }); qc.invalidateQueries({ queryKey: ['achievementRankings'] }); },
  });
  const remove = useMutation({ mutationFn: achievementsApi.remove, onSuccess: () => { toast.show('افتخار حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['achievements'] }); qc.invalidateQueries({ queryKey: ['achievementRankings'] }); } });
  const createCat = useMutation({
    mutationFn: () => achievementsApi.createCategory(catForm as any),
    onSuccess: () => { toast.show('دسته‌بندی ایجاد شد'); setCatOpen(false); setCatForm({ name: '', color: '#10B981' }); qc.invalidateQueries({ queryKey: ['achievementCategories'] }); },
  });

  const rows = data?.data ?? [];

  return (
    <div>
      <PageHeader
        title="افتخارات و جوایز"
        subtitle="موفقیت‌های آموزشی، ورزشی، هنری و علمی"
        actions={
          canEdit && (
            <div className="flex gap-2">
              <Button size="sm" variant="secondary" onClick={() => setCatOpen(true)}><Icon name="tag" size={15} />دسته‌بندی</Button>
              <Button size="sm" onClick={() => { setForm({ achievementType: 'academic', level: 'school' }); setOpen(true); }}><Icon name="plus" size={15} />افتخار جدید</Button>
            </div>
          )
        }
      />

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div className="lg:col-span-2">
          {isLoading ? (
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">{Array.from({ length: 4 }).map((_, i) => <Skeleton key={i} className="h-36" />)}</div>
          ) : rows.length === 0 ? (
            <Card><EmptyState icon={<Icon name="award" size={32} />} title="افتخاری ثبت نشده" /></Card>
          ) : (
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              {rows.map((a) => {
                const lvlColor = LEVEL_COLOR[a.level] ?? 'gray';
                const lvlLabel = labels?.achievementLevels[a.level] ?? a.level;
                const typeLabel = labels?.achievementTypes[a.achievementType] ?? a.achievementType;
                const studentName = a.Student?.User ? `${a.Student.User.firstName} ${a.Student.User.lastName}` : null;
                return (
                  <Card key={a.id} className="overflow-hidden">
                    <div className="flex items-start justify-between p-4">
                      <div className="flex items-start gap-3">
                        <span className="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl" style={{ backgroundColor: `${a.AchievementCategory?.color || '#10B981'}22`, color: a.AchievementCategory?.color || '#10B981' }}>
                          <Icon name={a.AchievementCategory?.icon === 'trophy' ? 'trophy' : 'award'} size={22} />
                        </span>
                        <div>
                          <div className="flex flex-wrap items-center gap-1.5">
                            <h3 className="text-sm font-extrabold leading-6">{a.title}</h3>
                            {a.isVerified ? <Badge color="green">تأییدشده</Badge> : isAdmin && <Badge color="amber">در انتظار تأیید</Badge>}
                          </div>
                          <p className="mt-0.5 text-xs text-slate-400">
                            {studentName ?? (a.Teacher?.User ? `${a.Teacher.User.firstName} ${a.Teacher.User.lastName}` : '—')} • {typeLabel}
                          </p>
                        </div>
                      </div>
                      <Badge color={lvlColor}>{lvlLabel}</Badge>
                    </div>
                    {a.description && <p className="px-4 pb-2 text-xs leading-6 text-slate-500">{a.description}</p>}
                    <div className="flex items-center justify-between border-t border-slate-100 px-4 py-2.5 dark:border-white/5">
                      <span className="num text-[11px] text-slate-400">{a.date} {a.issuer ? `• ${a.issuer}` : ''}</span>
                      <div className="flex gap-1">
                        {isAdmin && (
                          <Button size="sm" variant={a.isVerified ? 'secondary' : 'accent'} onClick={() => verify.mutate({ id: a.id, v: !a.isVerified })}>
                            {a.isVerified ? 'لغو تأیید' : 'تأیید'}
                          </Button>
                        )}
                        {canEdit && <Button size="sm" variant="ghost" onClick={() => setDelId(a.id)}><Icon name="trash" size={14} /></Button>}
                      </div>
                    </div>
                  </Card>
                );
              })}
            </div>
          )}
        </div>

        <div className="space-y-4">
          <Card className="p-4">
            <h2 className="mb-3 flex items-center gap-2 font-extrabold"><Icon name="trophy" size={18} className="text-amber-500" />برترین‌های مدرسه</h2>
            {(rankingsQuery.data?.data ?? []).slice(0, 10).map((r) => (
              <div key={r.studentId} className="flex items-center gap-3 border-b border-slate-100 py-2.5 last:border-none dark:border-white/5">
                <span className={clsx('num flex h-7 w-7 items-center justify-center rounded-lg text-xs font-extrabold', r.rank === 1 ? 'bg-amber-100 text-amber-700 dark:bg-amber-500/10 dark:text-amber-400' : r.rank === 2 ? 'bg-slate-200 text-slate-600 dark:bg-white/10' : r.rank === 3 ? 'bg-orange-100 text-orange-700 dark:bg-orange-500/10 dark:text-orange-400' : 'bg-slate-100 text-slate-500 dark:bg-white/5')}>
                  {r.rank.toLocaleString('fa-IR')}
                </span>
                <span className="flex-1 text-sm font-bold">{r.studentName}</span>
                <span className="num text-xs font-extrabold text-amber-600">{r.count.toLocaleString('fa-IR')} افتخار</span>
              </div>
            ))}
            {(rankingsQuery.data?.data ?? []).length === 0 && <p className="py-6 text-center text-xs text-slate-400">هنوز افتخار تأییدشده‌ای ثبت نشده</p>}
          </Card>
          <Card className="p-4">
            <h2 className="mb-2 font-extrabold">دسته‌بندی‌ها</h2>
            <div className="flex flex-wrap gap-2">
              {(categoriesQuery.data?.data ?? []).map((c) => (
                <span key={c.id} className="inline-flex items-center gap-1.5 rounded-lg px-2.5 py-1 text-xs font-bold" style={{ backgroundColor: `${c.color}22`, color: c.color }}>
                  <span className="h-2 w-2 rounded-full" style={{ backgroundColor: c.color }} />{c.name}
                </span>
              ))}
              {(categoriesQuery.data?.data ?? []).length === 0 && <p className="text-xs text-slate-400">دسته‌ای تعریف نشده</p>}
            </div>
          </Card>
        </div>
      </div>

      <Modal open={open} onClose={() => setOpen(false)} title="افتخار جدید" size="lg">
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">عنوان<span className="text-red-500">*</span><input className="input mt-1.5" value={form.title ?? ''} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز
            <select className="input mt-1.5" value={form.studentId ?? ''} onChange={(e) => setForm({ ...form, studentId: e.target.value ? Number(e.target.value) : null, teacherId: null })}>
              <option value="">—</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">معلم
            <select className="input mt-1.5" value={form.teacherId ?? ''} onChange={(e) => setForm({ ...form, teacherId: e.target.value ? Number(e.target.value) : null, studentId: null })}>
              <option value="">—</option>
              {(teachersQuery.data?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.User?.firstName} {t.User?.lastName}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">نوع
            <select className="input mt-1.5" value={form.achievementType ?? 'academic'} onChange={(e) => setForm({ ...form, achievementType: e.target.value as any })}>
              {Object.entries(labels?.achievementTypes ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">سطح
            <select className="input mt-1.5" value={form.level ?? 'school'} onChange={(e) => setForm({ ...form, level: e.target.value as any })}>
              {Object.entries(labels?.achievementLevels ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">دسته‌بندی
            <select className="input mt-1.5" value={form.categoryId ?? ''} onChange={(e) => setForm({ ...form, categoryId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">—</option>
              {(categoriesQuery.data?.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">تاریخ<input type="date" className="input mt-1.5" value={form.date ?? new Date().toISOString().slice(0, 10)} onChange={(e) => setForm({ ...form, date: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">توضیحات<textarea className="input mt-1.5" rows={2} value={form.description ?? ''} onChange={(e) => setForm({ ...form, description: e.target.value })} /></label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
          <Button onClick={() => create.mutate(form)} loading={create.isPending} disabled={!form.title?.trim()}>ثبت</Button>
        </div>
      </Modal>

      <Modal open={catOpen} onClose={() => setCatOpen(false)} title="دسته‌بندی جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">نام<input className="input mt-1.5" value={catForm.name} onChange={(e) => setCatForm({ ...catForm, name: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">رنگ<input type="color" className="input mt-1.5 h-10 w-full" value={catForm.color} onChange={(e) => setCatForm({ ...catForm, color: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setCatOpen(false)}>انصراف</Button>
            <Button onClick={() => createCat.mutate()} loading={createCat.isPending} disabled={!catForm.name.trim()}>ایجاد</Button>
          </div>
        </div>
      </Modal>

      <ConfirmDialog open={delId !== null} title="حذف افتخار" description="این افتخار برای همیشه حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </div>
  );
}
