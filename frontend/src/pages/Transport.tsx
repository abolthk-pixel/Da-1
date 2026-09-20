import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { formatDate } from '@/utils/formatDateTime';
import JalaliDatePicker from '@/components/ui/JalaliDatePicker';

/** "HH:MM[:SS]" → Persian digits (minutes only); empty shows an em dash. */
const faTime = (v?: string | null) => {
  const m = /^(\d{1,2}):(\d{2})/.exec(v ?? '');
  return m ? `${m[1]}:${m[2]}`.replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)]) : '—';
};
import { transportApi } from '@/api/transport';
import { studentsApi } from '@/api/students';
import { parentsApi } from '@/api/parents';
import { PageHeader } from '@/components/ui/PageHeader';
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
import type { TransportRoute } from '@/types';
import clsx from 'clsx';

const fmt = (v: number | null | undefined) => (v == null ? '—' : `${Math.round(v).toLocaleString('fa-IR')} تومان`);

const BUS_STATUS: Record<string, { label: string; color: 'green' | 'amber' | 'gray' }> = {
  active: { label: 'فعال', color: 'green' },
  maintenance: { label: 'در تعمیر', color: 'amber' },
  retired: { label: 'بازنشسته', color: 'gray' },
};

const DRIVER_STATUS: Record<string, { label: string; color: 'green' | 'gray' }> = {
  active: { label: 'فعال', color: 'green' },
  inactive: { label: 'غیرفعال', color: 'gray' },
};

const DIRECTION_LABEL: Record<string, string> = { morning: 'صبح', evening: 'عصر', both: 'صبح و عصر' };

function Tabs({ tabs, active, onChange }: { tabs: { key: string; label: string }[]; active: string; onChange: (k: string) => void }) {
  return (
    <div className="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 dark:border-white/10 bg-white/70 dark:bg-slate-900/50 p-1 backdrop-blur-md">
      {tabs.map((t) => (
        <button key={t.key} onClick={() => onChange(t.key)} className={clsx('whitespace-nowrap rounded-lg px-4 py-2 text-sm font-bold transition-colors', active === t.key ? 'bg-primary text-white shadow-e2' : 'text-slate-500 hover:bg-slate-100 dark:hover:bg-white/5')}>
          {t.label}
        </button>
      ))}
    </div>
  );
}

/* ---------------- Parent/student view ---------------- */
function MyTransport() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const isParent = role === 'parent';
  const { data: me } = useQuery({
    queryKey: ['myTransportOwn'],
    queryFn: parentsApi.myOwnSummary,
    retry: false,
    enabled: !isParent,
  });
  const { data: childrenData } = useQuery({
    queryKey: ['myChildrenSummary'],
    queryFn: parentsApi.mySummary,
    retry: false,
    enabled: isParent,
  });
  const rows: any[] = isParent
    ? (childrenData?.data ?? []).flatMap((c: any) =>
        (c.transport ?? []).map((t: any) => ({
          ...t,
          childName: `${c.User?.firstName ?? ''} ${c.User?.lastName ?? ''}`.trim() || undefined,
        }))
      )
    : ((me?.data as any)?.transport ?? []);
  return (
    <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
      {rows.length === 0 ? (
        <Card className="sm:col-span-2"><EmptyState icon={<Icon name="bus" size={32} />} title="اطلاعات سرویسی برای شما ثبت نشده" description="برای اطلاع از مسیر سرویس با دفتر مدرسه تماس بگیرید" /></Card>
      ) : rows.map((r, i) => (
        <Card key={i} className="p-4">
          <div className="flex items-center justify-between">
            <h3 className="font-extrabold">{r.routeName ?? 'مسیر'}</h3>
            <Badge color="blue">{DIRECTION_LABEL[r.direction] ?? r.direction}</Badge>
          </div>
          {r.childName && <p className="mt-1 text-xs font-bold text-slate-400">{r.childName}</p>}
          <div className="mt-3 space-y-2 text-sm">
            <p className="flex items-center gap-2 text-slate-500"><Icon name="target" size={15} className="text-secondary" /> ایستگاه سوار شدن: <b>{r.stopName ?? '—'}</b></p>
            {r.stopTime && <p className="flex items-center gap-2 text-slate-500"><Icon name="clock" size={15} className="text-secondary" /> ساعت در ایستگاه: <b className="num">{faTime(r.stopTime)}</b></p>}
            <p className="flex items-center gap-2 text-slate-500"><Icon name="bus" size={15} className="text-secondary" /> حرکت: <b className="num">{faTime(r.startTime)}</b></p>
          </div>
        </Card>
      ))}
    </div>
  );
}

/* ---------------- Admin tabs ---------------- */
function BusesTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<any>({});
  const { data, isLoading } = useQuery({ queryKey: ['buses'], queryFn: transportApi.buses });
  const save = useMutation({
    mutationFn: () => (form.id ? transportApi.updateBus(form.id, form) : transportApi.createBus(form)),
    onSuccess: () => { toast.show(form.id ? 'اتوبوس به‌روزرسانی شد' : 'اتوبوس ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['buses'] }); qc.invalidateQueries({ queryKey: ['transportDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const remove = useMutation({ mutationFn: transportApi.deleteBus, onSuccess: () => { toast.show('اتوبوس حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['buses'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  return (
    <>
      <div className="mb-4 flex justify-end"><Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />اتوبوس جدید</Button></div>
      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {(data?.data ?? []).map((b) => {
          const st = BUS_STATUS[b.status] || BUS_STATUS.active;
          return (
            <Card key={b.id} className="p-4">
              <div className="flex items-start justify-between">
                <div>
                  <h3 className="text-lg font-extrabold">{b.busNumber}</h3>
                  <p className="num mt-0.5 text-xs text-slate-400">{b.plateNumber || '—'} {b.model ? `• ${b.model}` : ''}</p>
                </div>
                <Badge color={st.color}>{st.label}</Badge>
              </div>
              <div className="mt-3 flex items-center justify-between border-t border-slate-100 pt-3 dark:border-white/5">
                <span className="text-xs text-slate-400">ظرفیت: <b className="num">{b.capacity.toLocaleString('fa-IR')} نفر</b></span>
                <div className="flex gap-1">
                  <Button size="sm" variant="ghost" onClick={() => { setForm(b); setOpen(true); }}><Icon name="edit" size={14} /></Button>
                  <Button size="sm" variant="ghost" onClick={() => setDelId(b.id)}><Icon name="trash" size={14} /></Button>
                </div>
              </div>
            </Card>
          );
        })}
        {!isLoading && (data?.data ?? []).length === 0 && <Card className="p-8 sm:col-span-2 lg:col-span-3"><EmptyState icon={<Icon name="bus" size={32} />} title="اتوبوسی ثبت نشده" /></Card>}
      </div>
      <Modal open={open} onClose={() => setOpen(false)} title={form.id ? 'ویرایش اتوبوس' : 'اتوبوس جدید'}>
        <div className="space-y-4">
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">شماره اتوبوس<input className="input mt-1.5" value={form.busNumber ?? ''} onChange={(e) => setForm({ ...form, busNumber: e.target.value })} /></label>
            <label className="block text-xs font-bold text-slate-500">پلاک<input className="input mt-1.5" value={form.plateNumber ?? ''} onChange={(e) => setForm({ ...form, plateNumber: e.target.value })} /></label>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">مدل<input className="input mt-1.5" value={form.model ?? ''} onChange={(e) => setForm({ ...form, model: e.target.value })} /></label>
            <label className="block text-xs font-bold text-slate-500">ظرفیت<NumInput className="input mt-1.5" value={form.capacity ?? 30} onChange={(e) => setForm({ ...form, capacity: Number(e.target.value) })} /></label>
          </div>
          <label className="block text-xs font-bold text-slate-500">وضعیت
            <select className="input mt-1.5" value={form.status ?? 'active'} onChange={(e) => setForm({ ...form, status: e.target.value })}>
              <option value="active">فعال</option><option value="maintenance">در تعمیر</option><option value="retired">بازنشسته</option>
            </select></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!form.busNumber?.trim()}>ذخیره</Button>
          </div>
        </div>
      </Modal>
      <ConfirmDialog open={delId !== null} title="حذف اتوبوس" description="اتوبوس حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </>
  );
}

function DriversTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<any>({});
  const { data, isLoading } = useQuery({ queryKey: ['drivers'], queryFn: transportApi.drivers });
  const save = useMutation({
    mutationFn: () => (form.id ? transportApi.updateDriver(form.id, form) : transportApi.createDriver(form)),
    onSuccess: () => { toast.show(form.id ? 'راننده به‌روزرسانی شد' : 'راننده ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['drivers'] }); qc.invalidateQueries({ queryKey: ['transportRoutes'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const remove = useMutation({ mutationFn: transportApi.deleteDriver, onSuccess: () => { toast.show('راننده حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['drivers'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  return (
    <>
      <div className="mb-4 flex justify-end"><Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />راننده جدید</Button></div>
      <Card className="overflow-hidden">
        {isLoading ? <TableSkeleton cols={5} /> : (data?.data ?? []).length === 0 ? <EmptyState icon={<Icon name="users" size={32} />} title="راننده‌ای ثبت نشده" /> : (
          <div className="overflow-x-auto">
            <table className="w-full text-right">
              <thead><tr>{['نام', 'موبایل', 'شماره گواهینامه', 'وضعیت', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {(data?.data ?? []).map((d) => {
                  const st = DRIVER_STATUS[d.status] || { label: d.status, color: 'gray' as const };
                  return (
                    <tr key={d.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                      <td className="px-4 py-3 text-sm font-bold">{d.name}</td>
                      <td className="num px-4 py-3 text-sm text-slate-500">{d.phone || '—'}</td>
                      <td className="num px-4 py-3 text-sm text-slate-500">{d.licenseNumber || '—'}</td>
                      <td className="px-4 py-3"><Badge color={st.color}>{st.label}</Badge></td>
                      <td className="px-4 py-3 text-left">
                        <div className="flex gap-1">
                          <Button size="sm" variant="ghost" onClick={() => { setForm(d); setOpen(true); }}><Icon name="edit" size={14} /></Button>
                          <Button size="sm" variant="ghost" onClick={() => setDelId(d.id)}><Icon name="trash" size={14} /></Button>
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
      <Modal open={open} onClose={() => setOpen(false)} title={form.id ? 'ویرایش راننده' : 'راننده جدید'}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">نام و نام خانوادگی<input className="input mt-1.5" value={form.name ?? ''} onChange={(e) => setForm({ ...form, name: e.target.value })} /></label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">موبایل<input className="input mt-1.5" value={form.phone ?? ''} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></label>
            <label className="block text-xs font-bold text-slate-500">شماره گواهینامه<input className="input mt-1.5" value={form.licenseNumber ?? ''} onChange={(e) => setForm({ ...form, licenseNumber: e.target.value })} /></label>
          </div>
          <label className="block text-xs font-bold text-slate-500">وضعیت
            <select className="input mt-1.5" value={form.status ?? 'active'} onChange={(e) => setForm({ ...form, status: e.target.value })}>
              <option value="active">فعال</option><option value="inactive">غیرفعال</option>
            </select></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!form.name?.trim()}>ذخیره</Button>
          </div>
        </div>
      </Modal>
      <ConfirmDialog open={delId !== null} title="حذف راننده" description="راننده حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </>
  );
}

function RoutesTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<any>({});
  const { data, isLoading } = useQuery({ queryKey: ['transportRoutes'], queryFn: transportApi.routes });
  const busesQuery = useQuery({ queryKey: ['buses'], queryFn: transportApi.buses });
  const driversQuery = useQuery({ queryKey: ['drivers'], queryFn: transportApi.drivers });
  const save = useMutation({
    mutationFn: () => (form.id ? transportApi.updateRoute(form.id, form) : transportApi.createRoute(form)),
    onSuccess: () => { toast.show(form.id ? 'مسیر به‌روزرسانی شد' : 'مسیر ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['transportRoutes'] }); qc.invalidateQueries({ queryKey: ['transportDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const remove = useMutation({ mutationFn: transportApi.deleteRoute, onSuccess: () => { toast.show('مسیر حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['transportRoutes'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  return (
    <>
      <div className="mb-4 flex justify-end"><Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />مسیر جدید</Button></div>
      {(data?.data ?? []).map((r: TransportRoute) => {
        const cap = r.capacity ?? null;
        const used = r.assignedStudents ?? 0;
        const full = cap != null && used >= cap;
        return (
          <Card key={r.id} className="mb-3 p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-3">
                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"><Icon name="bus" size={20} /></span>
                <div>
                  <h3 className="font-extrabold">{r.name}</h3>
                  <p className="text-xs text-slate-400">
                    {r.Bus ? `اتوبوس ${r.Bus.busNumber}` : 'بدون اتوبوس'} {r.Driver ? `• راننده: ${r.Driver.name}` : ''} {r.startTime ? `• ${faTime(r.startTime)} تا ${faTime(r.endTime)}` : ''}
                  </p>
                </div>
              </div>
              <div className="flex items-center gap-2">
                <Badge color={full ? 'red' : cap != null && used / cap >= 0.8 ? 'amber' : 'blue'}>
                  {used.toLocaleString('fa-IR')} / {cap != null ? `${cap.toLocaleString('fa-IR')} دانش‌آموز` : 'دانش‌آموز'}
                </Badge>
                <Badge color="gray">{(r.TransportStops?.length ?? 0).toLocaleString('fa-IR')} ایستگاه</Badge>
                <Button size="sm" variant="ghost" onClick={() => { setForm(r); setOpen(true); }}><Icon name="edit" size={14} /></Button>
                <Button size="sm" variant="ghost" onClick={() => setDelId(r.id)}><Icon name="trash" size={14} /></Button>
              </div>
            </div>
            {(r.TransportStops?.length ?? 0) > 0 && (
              <div className="mt-3 flex flex-wrap gap-2 border-t border-slate-100 pt-3 dark:border-white/5">
                {r.TransportStops?.map((s) => (
                  <span key={s.id} className="num inline-flex items-center gap-1 rounded-lg bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-500 dark:bg-white/5">
                    <Icon name="target" size={12} className="text-secondary" />{s.name}{s.time ? ` (${faTime(s.time)})` : ''}
                  </span>
                ))}
              </div>
            )}
          </Card>
        );
      })}
      {!isLoading && (data?.data ?? []).length === 0 && <Card><EmptyState icon={<Icon name="bus" size={32} />} title="مسیری ثبت نشده" /></Card>}
      <Modal open={open} onClose={() => setOpen(false)} title={form.id ? 'ویرایش مسیر' : 'مسیر جدید'}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">نام مسیر<input className="input mt-1.5" value={form.name ?? ''} onChange={(e) => setForm({ ...form, name: e.target.value })} /></label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">اتوبوس
              <select className="input mt-1.5" value={form.busId ?? ''} onChange={(e) => setForm({ ...form, busId: e.target.value ? Number(e.target.value) : null })}>
                <option value="">—</option>
                {(busesQuery.data?.data ?? []).map((b) => <option key={b.id} value={b.id}>{b.busNumber}</option>)}
              </select></label>
            <label className="block text-xs font-bold text-slate-500">راننده
              <select className="input mt-1.5" value={form.driverId ?? ''} onChange={(e) => setForm({ ...form, driverId: e.target.value ? Number(e.target.value) : null })}>
                <option value="">—</option>
                {(driversQuery.data?.data ?? []).map((d) => <option key={d.id} value={d.id}>{d.name}</option>)}
              </select></label>
          </div>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">ساعت حرکت<JalaliDatePicker timeOnly className="mt-1.5" time={form.startTime ?? ''} onTimeChange={(t) => setForm({ ...form, startTime: t })} /></label>
            <label className="block text-xs font-bold text-slate-500">ساعت بازگشت<JalaliDatePicker timeOnly className="mt-1.5" time={form.endTime ?? ''} onTimeChange={(t) => setForm({ ...form, endTime: t })} /></label>
          </div>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!form.name?.trim()}>ذخیره</Button>
          </div>
        </div>
      </Modal>
      <ConfirmDialog open={delId !== null} title="حذف مسیر" description="مسیر و ایستگاه‌های آن حذف خواهند شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </>
  );
}

function StopsTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [routeId, setRouteId] = useState<number | ''>('');
  const [open, setOpen] = useState(false);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<any>({});
  const routesQuery = useQuery({ queryKey: ['transportRoutes'], queryFn: transportApi.routes });
  const { data, isLoading } = useQuery({
    queryKey: ['transportStops', routeId],
    queryFn: () => transportApi.stops(routeId || undefined),
    enabled: !!routeId,
  });
  const save = useMutation({
    mutationFn: () => (form.id ? transportApi.updateStop(form.id, form) : transportApi.createStop(form)),
    onSuccess: () => { toast.show(form.id ? 'ایستگاه به‌روزرسانی شد' : 'ایستگاه ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['transportStops'] }); qc.invalidateQueries({ queryKey: ['transportRoutes'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const remove = useMutation({ mutationFn: transportApi.deleteStop, onSuccess: () => { toast.show('ایستگاه حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['transportStops'] }); qc.invalidateQueries({ queryKey: ['transportRoutes'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <select className="input !w-auto" value={routeId} onChange={(e) => { setRouteId(e.target.value ? Number(e.target.value) : ''); }}>
          <option value="">انتخاب مسیر</option>
          {(routesQuery.data?.data ?? []).map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
        </select>
        {routeId && <Button size="sm" onClick={() => { setForm({ routeId }); setOpen(true); }}><Icon name="plus" size={15} />ایستگاه جدید</Button>}
      </div>
      {!routeId ? (
        <Card><EmptyState icon={<Icon name="target" size={32} />} title="ابتدا یک مسیر انتخاب کنید" description="ایستگاه‌های هر مسیر از اینجا مدیریت می‌شوند" /></Card>
      ) : (
        <Card className="overflow-hidden">
          {isLoading ? <TableSkeleton cols={4} /> : (data?.data ?? []).length === 0 ? <EmptyState icon={<Icon name="target" size={32} />} title="ایستگاهی ثبت نشده" /> : (
            <div className="overflow-x-auto">
              <table className="w-full text-right">
                <thead><tr>{['نام ایستگاه', 'ترتیب', 'ساعت', 'آدرس', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
                <tbody>
                  {(data?.data ?? []).map((s) => (
                    <tr key={s.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                      <td className="px-4 py-3 text-sm font-bold">{s.name}</td>
                      <td className="num px-4 py-3 text-sm text-slate-400">{s.orderIndex.toLocaleString('fa-IR')}</td>
                      <td className="num px-4 py-3 text-sm">{faTime(s.time)}</td>
                      <td className="px-4 py-3 text-xs text-slate-400">{s.address ?? '—'}</td>
                      <td className="px-4 py-3 text-left">
                        <div className="flex gap-1">
                          <Button size="sm" variant="ghost" onClick={() => { setForm(s); setOpen(true); }}><Icon name="edit" size={14} /></Button>
                          <Button size="sm" variant="ghost" onClick={() => setDelId(s.id)}><Icon name="trash" size={14} /></Button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          )}
        </Card>
      )}
      <Modal open={open} onClose={() => setOpen(false)} title={form.id ? 'ویرایش ایستگاه' : 'ایستگاه جدید'}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">نام ایستگاه<input className="input mt-1.5" value={form.name ?? ''} onChange={(e) => setForm({ ...form, name: e.target.value })} /></label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">ترتیب<NumInput className="input mt-1.5" value={form.orderIndex ?? 0} onChange={(e) => setForm({ ...form, orderIndex: Number(e.target.value) })} /></label>
            <label className="block text-xs font-bold text-slate-500">ساعت<JalaliDatePicker timeOnly className="mt-1.5" time={form.time ?? ''} onTimeChange={(t) => setForm({ ...form, time: t })} /></label>
          </div>
          <label className="block text-xs font-bold text-slate-500">آدرس<input className="input mt-1.5" value={form.address ?? ''} onChange={(e) => setForm({ ...form, address: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!form.name?.trim()}>ذخیره</Button>
          </div>
        </div>
      </Modal>
      <ConfirmDialog open={delId !== null} title="حذف ایستگاه" description="این ایستگاه حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </>
  );
}

function AssignmentsTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState<any>({});
  const { data, isLoading } = useQuery({ queryKey: ['transportAssignments'], queryFn: () => transportApi.assignments({ limit: 100 }) });
  // options endpoint: EVERY active student shows up (the paginated list
  // caps at 100 rows, which is why students seemed "missing" before).
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options() });
  const routesQuery = useQuery({ queryKey: ['transportRoutes'], queryFn: transportApi.routes });
  const [stops, setStops] = useState<any[]>([]);

  const assign = useMutation({
    mutationFn: () => transportApi.assignStudent(form),
    onSuccess: () => { toast.show('دانش‌آموز به مسیر اختصاص یافت'); setOpen(false); setForm({}); setStops([]); qc.invalidateQueries({ queryKey: ['transportAssignments'] }); qc.invalidateQueries({ queryKey: ['transportRoutes'] }); qc.invalidateQueries({ queryKey: ['transportDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const unassign = useMutation({ mutationFn: transportApi.unassignStudent, onSuccess: () => { toast.show('اختصاص حذف شد'); qc.invalidateQueries({ queryKey: ['transportAssignments'] }); qc.invalidateQueries({ queryKey: ['transportRoutes'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  async function onRouteChange(routeId: string) {
    setForm((f: any) => ({ ...f, routeId: routeId ? Number(routeId) : '', stopId: '' }));
    if (routeId) {
      const r = (await transportApi.stops(Number(routeId))).data;
      setStops(r);
    } else setStops([]);
  }

  function openEdit(row: any) {
    setForm({ id: row.id, studentId: row.studentId, routeId: row.routeId, stopId: row.stopId ?? '', direction: row.direction });
    setStops((row.TransportRoute?.TransportStops ?? []) as any[]);
    setOpen(true);
  }

  const rows = data?.data ?? [];
  return (
    <>
      <div className="mb-4 flex justify-end"><Button size="sm" onClick={() => { setForm({}); setStops([]); setOpen(true); }}><Icon name="plus" size={15} />اختصاص دانش‌آموز</Button></div>
      <Card className="overflow-hidden">
        {isLoading ? <TableSkeleton cols={5} /> : rows.length === 0 ? <EmptyState icon={<Icon name="users" size={32} />} title="دانش‌آموزی اختصاص داده نشده" /> : (
          <div className="overflow-x-auto">
            <table className="w-full text-right">
              <thead><tr>{['دانش‌آموز', 'مسیر', 'ایستگاه', 'نوبت', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {rows.map((a) => (
                  <tr key={a.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{a.Student?.User ? `${a.Student.User.firstName} ${a.Student.User.lastName}` : '—'}</td>
                    <td className="px-4 py-3 text-sm">{a.TransportRoute?.name ?? '—'}</td>
                    <td className="px-4 py-3 text-sm">{a.TransportStop?.name ?? '—'}</td>
                    <td className="px-4 py-3"><Badge color="blue">{DIRECTION_LABEL[a.direction] ?? a.direction}</Badge></td>
                    <td className="px-4 py-3 text-left">
                      <div className="flex gap-1">
                        <Button size="sm" variant="ghost" onClick={() => openEdit(a)}><Icon name="edit" size={14} /></Button>
                        <Button size="sm" variant="ghost" onClick={() => unassign.mutate(a.id)}><Icon name="trash" size={14} /></Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      <Modal open={open} onClose={() => setOpen(false)} title={form.id ? 'ویرایش اختصاص' : 'اختصاص دانش‌آموز به سرویس'}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز
            <select className="input mt-1.5" value={form.studentId ?? ''} onChange={(e) => setForm({ ...form, studentId: e.target.value ? Number(e.target.value) : '' })}>
              <option value="">انتخاب کنید</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName} — {s.Class?.className}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">مسیر
            <select className="input mt-1.5" value={form.routeId ?? ''} onChange={(e) => onRouteChange(e.target.value)}>
              <option value="">انتخاب کنید</option>
              {(routesQuery.data?.data ?? []).map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">ایستگاه
            <select className="input mt-1.5" value={form.stopId ?? ''} onChange={(e) => setForm({ ...form, stopId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">—</option>
              {stops.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">نوبت
            <select className="input mt-1.5" value={form.direction ?? 'both'} onChange={(e) => setForm({ ...form, direction: e.target.value })}>
              <option value="both">صبح و عصر</option><option value="morning">صبح</option><option value="evening">عصر</option>
            </select></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => assign.mutate()} loading={assign.isPending} disabled={!form.studentId || !form.routeId}>{form.id ? 'ذخیره تغییرات' : 'اختصاص'}</Button>
          </div>
        </div>
      </Modal>
    </>
  );
}

function MaintenanceTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState<any>({});
  const [delId, setDelId] = useState<number | null>(null);
  const { data: maintenance } = useQuery({ queryKey: ['maintenance'], queryFn: () => transportApi.maintenance() });
  const { data: fuel } = useQuery({ queryKey: ['fuel'], queryFn: () => transportApi.fuel() });
  const busesQuery = useQuery({ queryKey: ['buses'], queryFn: transportApi.buses });
  const addMaint = useMutation({ mutationFn: (payload: any) => (payload.id ? transportApi.updateMaintenance(payload.id, payload) : transportApi.createMaintenance(payload)), onSuccess: () => { toast.show('سرویس ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['maintenance'] }); qc.invalidateQueries({ queryKey: ['transportDashboard'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const addFuel = useMutation({ mutationFn: transportApi.createFuel, onSuccess: () => { toast.show('سوخت ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['fuel'] }); qc.invalidateQueries({ queryKey: ['transportDashboard'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const delMaint = useMutation({ mutationFn: transportApi.deleteMaintenance, onSuccess: () => { toast.show('سرویس حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['maintenance'] }); } });
  const isFuel = form.mode === 'fuel';
  const isEdit = !!form.id;

  return (
    <>
      <div className="mb-4 flex justify-end gap-2">
        <Button size="sm" variant="secondary" onClick={() => { setForm({ mode: 'fuel' }); setOpen(true); }}><Icon name="plus" size={15} />ثبت سوخت</Button>
        <Button size="sm" onClick={() => { setForm({ mode: 'maintenance' }); setOpen(true); }}><Icon name="plus" size={15} />سرویس</Button>
      </div>
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">سوابق تعمیر و نگهداری</div>
          <table className="w-full text-right">
            <tbody>
              {(maintenance?.data ?? []).slice(0, 15).map((m) => (
                <tr key={m.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{m.Bus?.busNumber ?? '—'}</td>
                  <td className="px-4 py-3 text-xs text-slate-400">{m.type}</td>
                  <td className="num px-4 py-3 text-sm font-extrabold text-amber-600">{fmt(m.cost)}</td>
                  <td className="num px-4 py-3 text-xs text-slate-400">{formatDate(m.date)}</td>
                  <td className="px-4 py-3 text-left">
                    <div className="flex gap-1">
                      <Button size="sm" variant="ghost" onClick={() => { setForm({ mode: 'maintenance', id: m.id, busId: m.busId, type: m.type, cost: m.cost, date: m.date }); setOpen(true); }}><Icon name="edit" size={14} /></Button>
                      <Button size="sm" variant="ghost" onClick={() => setDelId(m.id)}><Icon name="trash" size={14} /></Button>
                    </div>
                  </td>
                </tr>
              ))}
              {(maintenance?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">سرویسی ثبت نشده</td></tr>}
            </tbody>
          </table>
        </Card>
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">سوخت</div>
          <table className="w-full text-right">
            <tbody>
              {(fuel?.data ?? []).slice(0, 15).map((f) => (
                <tr key={f.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{f.Bus?.busNumber ?? '—'}</td>
                  <td className="num px-4 py-3 text-xs text-slate-400">{f.liters.toLocaleString('fa-IR')} لیتر</td>
                  <td className="num px-4 py-3 text-sm font-extrabold text-amber-600">{fmt(f.cost)}</td>
                  <td className="num px-4 py-3 text-xs text-slate-400">{formatDate(f.date)}</td>
                  <td className="px-4 py-3 text-left"><Button size="sm" variant="ghost" onClick={() => { setDelId(f.id); setForm({ mode: 'fuel', deleteFuel: true }); }}><Icon name="trash" size={14} /></Button></td>
                </tr>
              ))}
              {(fuel?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">سوختی ثبت نشده</td></tr>}
            </tbody>
          </table>
        </Card>
      </div>
      <Modal open={open} onClose={() => setOpen(false)} title={isEdit ? 'ویرایش سرویس' : isFuel ? 'ثبت سوخت' : 'ثبت سرویس'}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">اتوبوس
            <select className="input mt-1.5" value={form.busId ?? ''} onChange={(e) => setForm({ ...form, busId: e.target.value ? Number(e.target.value) : '' })}>
              <option value="">انتخاب کنید</option>
              {(busesQuery.data?.data ?? []).map((b) => <option key={b.id} value={b.id}>{b.busNumber}</option>)}
            </select></label>
          {isFuel ? (
            <div className="grid grid-cols-2 gap-3">
              <label className="block text-xs font-bold text-slate-500">لیتر<NumInput className="input mt-1.5" value={form.liters ?? ''} onChange={(e) => setForm({ ...form, liters: Number(e.target.value) })} /></label>
              <label className="block text-xs font-bold text-slate-500">هزینه<NumInput className="input mt-1.5" value={form.cost ?? ''} onChange={(e) => setForm({ ...form, cost: Number(e.target.value) })} /></label>
            </div>
          ) : (
            <div className="grid grid-cols-2 gap-3">
              <label className="block text-xs font-bold text-slate-500">نوع<input className="input mt-1.5" value={form.type ?? 'routine'} onChange={(e) => setForm({ ...form, type: e.target.value })} /></label>
              <label className="block text-xs font-bold text-slate-500">هزینه<NumInput className="input mt-1.5" value={form.cost ?? ''} onChange={(e) => setForm({ ...form, cost: Number(e.target.value) })} /></label>
            </div>
          )}
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => (isFuel ? addFuel : addMaint).mutate(form)} loading={(isFuel ? addFuel : addMaint).isPending} disabled={!form.busId}>ثبت</Button>
          </div>
        </div>
      </Modal>
      <ConfirmDialog
        open={delId !== null}
        title="حذف رکورد"
        description={form.mode === 'fuel' ? 'این ثبت سوخت حذف خواهد شد.' : 'این سرویس حذف خواهد شد.'}
        confirmLabel="حذف"
        danger
        loading={delMaint.isPending}
        onConfirm={() => {
          if (form.mode === 'fuel') {
            const id = delId!;
            setDelId(null);
            transportApi.deleteFuel(id).then(() => { toast.show('حذف شد'); qc.invalidateQueries({ queryKey: ['fuel'] }); }).catch((e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'));
          } else delMaint.mutate(delId!);
        }}
        onCancel={() => setDelId(null)}
      />
    </>
  );
}

/* ---------------- Reports ---------------- */
function ReportsTab() {
  const { data, isLoading } = useQuery({ queryKey: ['transportReports'], queryFn: transportApi.reports });
  const routes = data?.data.routes ?? [];
  const totals = data?.data.totals;
  return (
    <>
      {totals && (
        <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
          <StatCard label="هزینه تعمیر و نگهداری" value={fmt(totals.maintenanceCost)} icon={<Icon name="finance" size={18} />} tone="amber" />
          <StatCard label="هزینه سوخت" value={fmt(totals.fuelCost)} icon={<Icon name="finance" size={18} />} tone="amber" />
          <StatCard label="سوخت مصرفی" value={`${Math.round(totals.fuelLiters).toLocaleString('fa-IR')} لیتر`} icon={<Icon name="chart" size={18} />} tone="blue" />
          <StatCard label="مسیرهای فعال" value={(routes.filter((r) => r.status === 'active').length).toLocaleString('fa-IR')} icon={<Icon name="target" size={18} />} tone="green" />
        </div>
      )}
      {isLoading ? <Card><TableSkeleton cols={4} /></Card> : routes.length === 0 ? (
        <Card><EmptyState icon={<Icon name="bus" size={32} />} title="مسیری ثبت نشده" /></Card>
      ) : (
        <div className="space-y-4">
          {routes.map((r) => (
            <Card key={r.id} className="overflow-hidden">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 p-4 dark:border-white/5">
                <div>
                  <h3 className="font-extrabold">{r.name}</h3>
                  <p className="mt-0.5 text-xs text-slate-400">
                    {r.bus ? `اتوبوس ${r.bus.busNumber} (ظرفیت ${r.bus.capacity.toLocaleString('fa-IR')})` : 'بدون اتوبوس'}
                    {r.driver ? ` • راننده: ${r.driver.name} ${r.driver.phone ? `(${r.driver.phone})` : ''}` : ''}
                  </p>
                </div>
                <Badge color={r.status === 'active' ? 'green' : 'gray'}>{r.status === 'active' ? 'فعال' : r.status}</Badge>
              </div>
              {(r.stops?.length ?? 0) > 0 && (
                <div className="border-b border-slate-100 px-4 py-3 dark:border-white/5">
                  <p className="mb-1.5 text-[11px] font-bold text-slate-400">ایستگاه‌ها</p>
                  <div className="flex flex-wrap gap-1.5">
                    {r.stops?.map((s) => (
                      <span key={s.id} className="num inline-flex items-center gap-1 rounded-lg bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-500 dark:bg-white/5">
                        <Icon name="target" size={12} className="text-secondary" />{s.name}{s.time ? ` (${faTime(s.time)})` : ''}
                      </span>
                    ))}
                  </div>
                </div>
              )}
              <div className="p-4">
                <p className="mb-2 text-[11px] font-bold text-slate-400">دانش‌آموزان ({r.students?.length ?? 0})</p>
                {r.students?.length === 0 ? (
                  <p className="text-xs text-slate-400">دانش‌آموزی به این مسیر اختصاص نیافته است.</p>
                ) : (
                  <div className="flex flex-wrap gap-1.5">
                    {r.students?.map((s) => (
                      <span key={s.studentId} className="inline-flex items-center gap-1 rounded-lg bg-primary/5 px-2.5 py-1 text-[11px] font-bold text-primary">
                        {s.studentName || `دانش‌آموز ${s.studentId}`}{s.stopName ? ` — ${s.stopName}` : ''}{s.direction !== 'both' ? ` (${DIRECTION_LABEL[s.direction] ?? s.direction})` : ''}
                      </span>
                    ))}
                  </div>
                )}
              </div>
            </Card>
          ))}
        </div>
      )}
    </>
  );
}

export default function Transport() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const isAdmin = role === 'admin';
  const [tab, setTab] = useState(isAdmin ? 'routes' : 'mine');
  const { data: dash } = useQuery({ queryKey: ['transportDashboard'], queryFn: transportApi.dashboard, enabled: isAdmin });
  const d = dash?.data;
  return (
    <div>
      <PageHeader title="سرویس مدرسه" subtitle="اتوبوس‌ها، مسیرها، رانندگان و سرویس دانش‌آموزان" />
      {isAdmin && (
        <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
          <StatCard label="اتوبوس‌ها" value={(d?.buses ?? 0).toLocaleString('fa-IR')} icon={<Icon name="bus" size={18} />} loading={!d} />
          <StatCard label="مسیرهای فعال" value={(d?.routes ?? 0).toLocaleString('fa-IR')} icon={<Icon name="target" size={18} />} loading={!d} tone="blue" />
          <StatCard label="دانش‌آموزان" value={(d?.assignedStudents ?? 0).toLocaleString('fa-IR')} icon={<Icon name="users" size={18} />} loading={!d} tone="green" />
          <StatCard label="هزینه سوخت+سرویس" value={fmt((d?.fuelCost ?? 0) + (d?.maintenanceCost ?? 0))} icon={<Icon name="finance" size={18} />} loading={!d} tone="amber" />
        </div>
      )}
      <Tabs
        tabs={[
          ...(isAdmin ? [
            { key: 'routes', label: 'مسیرها' },
            { key: 'buses', label: 'اتوبوس‌ها' },
            { key: 'drivers', label: 'رانندگان' },
            { key: 'stops', label: 'ایستگاه‌ها' },
            { key: 'assignments', label: 'اختصاص‌ها' },
            { key: 'maintenance', label: 'سرویس و سوخت' },
            { key: 'reports', label: 'گزارش‌ها' },
          ] : [{ key: 'mine', label: 'سرویس من' }]),
        ]}
        active={tab}
        onChange={setTab}
      />
      {tab === 'routes' && <RoutesTab />}
      {tab === 'buses' && <BusesTab />}
      {tab === 'drivers' && <DriversTab />}
      {tab === 'stops' && <StopsTab />}
      {tab === 'assignments' && <AssignmentsTab />}
      {tab === 'maintenance' && <MaintenanceTab />}
      {tab === 'reports' && <ReportsTab />}
      {tab === 'mine' && <MyTransport />}
    </div>
  );
}
