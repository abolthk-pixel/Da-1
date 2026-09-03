import { useEffect, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useAppDispatch, useAppSelector } from '@/store/hooks';
import { toggleTheme } from '@/store/uiSlice';
import { settingsApi, type SchoolSettings } from '@/api/settings';
import { PageHeader } from '@/components/ui/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { NumInput } from '@/components/ui/NumInput';
import { Icon } from '@/components/icons/Icon';
import { useToast } from '@/components/ui/Toast';
import { Skeleton } from '@/components/ui/Skeleton';
import clsx from 'clsx';

const TABS = [
  { key: 'general', label: 'مشخصات مدرسه', icon: 'building' as const },
  { key: 'academic', label: 'آموزشی', icon: 'grades' as const },
  { key: 'finance', label: 'مالی', icon: 'finance' as const },
  { key: 'appearance', label: 'ظاهر', icon: 'sun' as const },
  { key: 'access', label: 'نقش‌ها و دسترسی', icon: 'shield' as const },
] as const;

type TabKey = (typeof TABS)[number]['key'];

const EMPTY: SchoolSettings = {
  id: 1, schoolName: '', schoolCode: '', contactEmail: '', contactPhone: '', address: '',
  logoUrl: '', currentAcademicYear: new Date().getFullYear(), gradingMax: 20, passingScore: 50,
  currency: 'تومان', currencySymbol: 'تومان', defaultTheme: 'light',
};

function Field({ label, hint, children }: { label: string; hint?: string; children: React.ReactNode }) {
  return (
    <label className="block text-xs font-bold text-slate-500">
      {label}
      {children}
      {hint && <span className="mt-1 block text-[10px] font-normal text-slate-400">{hint}</span>}
    </label>
  );
}

export default function Settings() {
  const [tab, setTab] = useState<TabKey>('general');
  const theme = useAppSelector((s) => s.ui.theme);
  const dispatch = useAppDispatch();
  const toast = useToast();
  const qc = useQueryClient();

  const settingsQuery = useQuery({ queryKey: ['settings'], queryFn: settingsApi.get });
  const [form, setForm] = useState<SchoolSettings>(EMPTY);

  useEffect(() => {
    if (settingsQuery.data?.data) {
      const d = settingsQuery.data.data;
      setForm({ ...EMPTY, ...d, currentAcademicYear: d.currentAcademicYear || new Date().getFullYear() });
    }
  }, [settingsQuery.data]);

  const saveMutation = useMutation({
    mutationFn: () => settingsApi.update(form),
    onSuccess: () => {
      toast.show('تنظیمات ذخیره شد و اعمال شد');
      qc.invalidateQueries({ queryKey: ['settings'] });
      qc.invalidateQueries({ queryKey: ['settings', 'public'] });
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ذخیره‌سازی تنظیمات', 'error'),
  });

  const set = (patch: Partial<SchoolSettings>) => setForm((f) => ({ ...f, ...patch }));

  if (settingsQuery.isLoading) {
    return <Card className="p-6"><Skeleton className="h-64 w-full" /></Card>;
  }

  return (
    <div>
      <PageHeader title="تنظیمات" subtitle="تنظیمات واقعی که مستقیماً بر رفتار سامانه اثر می‌گذارند" />

      <div className="mb-6 flex gap-1 overflow-x-auto border-b border-slate-200 dark:border-white/10">
        {TABS.map((t) => (
          <button
            key={t.key}
            onClick={() => setTab(t.key)}
            className={clsx(
              'flex items-center gap-2 whitespace-nowrap px-1 pb-3 ml-6 text-sm font-bold border-b-2 -mb-px transition-colors',
              tab === t.key ? 'border-secondary text-secondary' : 'border-transparent text-slate-400'
            )}
          >
            <Icon name={t.icon} size={15} /> {t.label}
          </button>
        ))}
      </div>

      {tab === 'general' && (
        <Card className="p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
          <Field label="نام مدرسه" hint="در منوی کناری و سربرگ گزارش‌ها نمایش داده می‌شود">
            <input className="input mt-1.5" value={form.schoolName} onChange={(e) => set({ schoolName: e.target.value })} />
          </Field>
          <Field label="کد مدرسه">
            <input className="input mt-1.5 num" value={form.schoolCode} onChange={(e) => set({ schoolCode: e.target.value })} />
          </Field>
          <Field label="نشانی لوگو (URL)" hint="در منوی کناری به‌جای آیکون پیش‌فرض نمایش داده می‌شود">
            <input className="input mt-1.5" dir="ltr" value={form.logoUrl} onChange={(e) => set({ logoUrl: e.target.value })} placeholder="https://..." />
          </Field>
          <Field label="سال تحصیلی جاری" hint="سال پیش‌فرض برای صدور شهریه و فیلتر گزارش‌ها">
            <NumInput className="input mt-1.5 num" value={form.currentAcademicYear ?? ''} onChange={(e) => set({ currentAcademicYear: Number(e.target.value) })} />
          </Field>
          <Field label="ایمیل تماس">
            <input className="input mt-1.5" dir="ltr" value={form.contactEmail} onChange={(e) => set({ contactEmail: e.target.value })} />
          </Field>
          <Field label="تلفن تماس">
            <input className="input mt-1.5 num" value={form.contactPhone} onChange={(e) => set({ contactPhone: e.target.value })} />
          </Field>
          <Field label="نشانی" hint="در پرتال والدین و سربرگ گزارش‌ها نمایش داده می‌شود">
            <input className="input mt-1.5 sm:col-span-2" value={form.address} onChange={(e) => set({ address: e.target.value })} />
          </Field>
          <div className="sm:col-span-2 mt-2 flex justify-end border-t border-slate-200 dark:border-white/10 pt-4">
            <Button onClick={() => saveMutation.mutate()} loading={saveMutation.isPending}>ذخیره تغییرات</Button>
          </div>
        </Card>
      )}

      {tab === 'academic' && (
        <Card className="p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
          <Field label="حداکثر نمره (مقیاس نمره‌دهی)" hint="محور نمودارها و اعتبارسنجی نمرات بر اساس همین مقدار است">
            <NumInput min={1} max={1000} className="input mt-1.5 num" value={form.gradingMax} onChange={(e) => set({ gradingMax: Number(e.target.value) })} />
          </Field>
          <Field label="نمره قبولی (درصد)" hint="در گزارش‌ها نرخ قبولی و مرز قبولی/مردودی را تعیین می‌کند">
            <NumInput min={0} max={100} className="input mt-1.5 num" value={form.passingScore} onChange={(e) => set({ passingScore: Number(e.target.value) })} />
          </Field>
          <div className="sm:col-span-2 mt-2 flex justify-end border-t border-slate-200 dark:border-white/10 pt-4">
            <Button onClick={() => saveMutation.mutate()} loading={saveMutation.isPending}>ذخیره تغییرات</Button>
          </div>
        </Card>
      )}

      {tab === 'finance' && (
        <Card className="p-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
          <Field label="واحد پول" hint="در صفحات مالی و گزارش‌ها نمایش داده می‌شود">
            <input className="input mt-1.5" value={form.currency} onChange={(e) => set({ currency: e.target.value })} />
          </Field>
          <Field label="نماد پول" hint="پس از هر مبلغ درج می‌شود (مثلاً تومان، ریال)">
            <input className="input mt-1.5" value={form.currencySymbol} onChange={(e) => set({ currencySymbol: e.target.value })} />
          </Field>
          <div className="sm:col-span-2 mt-2 flex justify-end border-t border-slate-200 dark:border-white/10 pt-4">
            <Button onClick={() => saveMutation.mutate()} loading={saveMutation.isPending}>ذخیره تغییرات</Button>
          </div>
        </Card>
      )}

      {tab === 'appearance' && (
        <Card className="p-6">
          <b className="text-sm font-extrabold text-slate-700 dark:text-slate-100">قالب پیش‌فرض</b>
          <p className="mt-1 text-xs text-slate-400">کاربرانی که قالب شخصی انتخاب نکرده‌اند با این قالب شروع می‌کنند.</p>
          <div className="mt-3 flex gap-3">
            <button
              onClick={() => set({ defaultTheme: 'light' })}
              className={clsx('h-14 w-24 rounded-lg border-2', form.defaultTheme === 'light' ? 'border-secondary' : 'border-slate-200 dark:border-white/10')}
              style={{ background: 'linear-gradient(135deg,#fff,#F7F8FA)' }}
              aria-label="قالب روشن"
            />
            <button
              onClick={() => set({ defaultTheme: 'dark' })}
              className={clsx('h-14 w-24 rounded-lg border-2', form.defaultTheme === 'dark' ? 'border-secondary' : 'border-slate-200 dark:border-white/10')}
              style={{ background: 'linear-gradient(135deg,#0B1120,#1E293B)' }}
              aria-label="قالب تاریک"
            />
          </div>
          <div className="mt-6 flex items-center justify-between border-t border-slate-200 dark:border-white/10 pt-5">
            <div>
              <b className="block text-xs font-bold">قالب فعلی شما</b>
              <span className="text-[11px] text-slate-400">این انتخاب فقط برای مرورگر شماست</span>
            </div>
            <Button variant="secondary" size="sm" onClick={() => dispatch(toggleTheme())}>
              {theme === 'light' ? 'تغییر به حالت تاریک' : 'تغییر به حالت روشن'}
            </Button>
          </div>
          <div className="mt-4 flex justify-end">
            <Button onClick={() => saveMutation.mutate()} loading={saveMutation.isPending}>ذخیره تغییرات</Button>
          </div>
        </Card>
      )}

      {tab === 'access' && (
        <Card className="overflow-hidden">
          <table className="w-full text-right">
            <thead><tr>{['نقش', 'دسترسی‌ها'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
            <tbody>
              {[
                ['مدیر ارشد', 'دسترسی کامل به همه‌ی بخش‌ها، مالی، گزارش‌ها و تنظیمات'],
                ['معلم', 'نمرات، حضور و غیاب، تکالیف و آزمون‌های کلاس‌های خودش + گزارش‌های آموزشی'],
                ['دانش‌آموز', 'مشاهده‌ی فقط‌خواندنی نمرات، حضور، تکالیف و پیام‌های خودش'],
                ['والدین', 'مشاهده‌ی فقط‌خواندنی اطلاعات، مالی، سرویس و پیام‌های فرزند خودش'],
              ].map(([role, desc]) => (
                <tr key={role} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{role}</td>
                  <td className="px-4 py-3 text-xs text-slate-400">{desc}</td>
                </tr>
              ))}
            </tbody>
          </table>
          <p className="border-t border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] text-slate-400">
            قوانین دقیق دسترسی در سمت سرور (RBAC + محدودسازی ردیف‌های داده) اعمال می‌شود — این جدول صرفاً نمای کلی است.
          </p>
        </Card>
      )}
    </div>
  );
}
