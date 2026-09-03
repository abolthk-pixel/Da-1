import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { parentsApi } from '@/api/parents';
import { gradesApi } from '@/api/grades';
import { financeApi } from '@/api/finance';
import { transportApi } from '@/api/transport';
import { teachersApi } from '@/api/teachers';
import { PageHeader } from '@/components/ui/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { useLookupLabels } from '@/hooks/useLabels';
import type { Appointment, ChildSummary } from '@/types';
import clsx from 'clsx';

const fmt = (v: number | null | undefined) => (v == null ? '—' : `${Math.round(v).toLocaleString('fa-IR')} تومان`);
const fmtDate = (iso?: string | null) => (iso ? new Date(iso).toLocaleDateString('fa-IR', { day: 'numeric', month: 'long', year: 'numeric' }) : '—');

// Badge color per appointment status — Persian labels come from the backend lookup (appointmentStatuses).
const APPOINTMENT_STATUS_COLOR: Record<string, 'gray' | 'blue' | 'amber' | 'green' | 'red'> = {
  requested: 'amber',
  confirmed: 'green',
  cancelled: 'red',
  completed: 'gray',
};

// Badge color per invoice status — Persian labels come from the backend lookup (invoiceStatuses).
const INVOICE_STATUS_COLOR: Record<string, 'gray' | 'blue' | 'amber' | 'green' | 'red'> = {
  draft: 'gray',
  issued: 'blue',
  partial: 'amber',
  paid: 'green',
  overdue: 'red',
  cancelled: 'gray',
};

/* ================= Child detail (grades / finance / transport / messages) ================= */
function ChildDetail({ child }: { child: ChildSummary }) {
  const [tab, setTab] = useState<'grades' | 'finance' | 'transport' | 'messages'>('grades');
  const qc = useQueryClient();
  const labels = useLookupLabels();

  const gradesQuery = useQuery({
    queryKey: ['parentGrades', child.id],
    queryFn: () => gradesApi.list({ studentId: child.id }),
    enabled: tab === 'grades',
  });
  const ledgerQuery = useQuery({
    queryKey: ['parentLedger', child.id],
    queryFn: () => financeApi.ledger(child.id),
    enabled: tab === 'finance',
  });
  const transportQuery = useQuery({
    queryKey: ['parentTransport', child.id],
    queryFn: () => transportApi.studentTransport(child.id),
    enabled: tab === 'transport',
  });
  const conversationsQuery = useQuery({
    queryKey: ['parentConversations', child.id],
    queryFn: () => parentsApi.childConversations(child.id),
    enabled: tab === 'messages',
  });

  const markRead = useMutation({
    mutationFn: () => parentsApi.childConversations(child.id),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['parentConversations', child.id] }),
  });

  return (
    <div>
      <div className="mb-4 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 bg-white/70 p-1 dark:border-white/10 dark:bg-slate-900/50">
        {([['grades', 'نمرات'], ['finance', 'مالی'], ['transport', 'سرویس'], ['messages', 'پیام‌ها']] as const).map(([k, l]) => (
          <button key={k} onClick={() => setTab(k)} className={clsx('flex-1 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-bold', tab === k ? 'bg-primary text-white' : 'text-slate-500')}>{l}</button>
        ))}
      </div>

      {tab === 'grades' && (
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 p-4 font-extrabold dark:border-white/10">نمرات و ارزیابی‌ها</div>
          {gradesQuery.isLoading ? <Skeleton className="m-4 h-40" /> : (gradesQuery.data?.data ?? []).length === 0 ? (
            <EmptyState icon={<Icon name="grades" size={32} />} title="نمره‌ای ثبت نشده" />
          ) : (
            <table className="w-full text-right">
              <thead><tr>{['درس', 'نوع ارزیابی', 'نمره', 'مبنای ارزیابی', 'توضیحات'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 px-4 py-3 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
              <tbody>
                {(gradesQuery.data?.data ?? []).map((g) => (
                  <tr key={g.id} className="border-b border-slate-100 last:border-none dark:border-white/5">
                    <td className="px-4 py-3 text-sm font-bold">{g.Subject?.subjectName ?? '—'}</td>
                    <td className="px-4 py-3 text-xs text-slate-500">{g.assessmentTypeLabel ?? g.assessmentType}</td>
                    <td className="num px-4 py-3 text-sm font-extrabold text-secondary">{Number(g.marks).toLocaleString('fa-IR')} <span className="text-[10px] text-slate-400">از {Number(g.maxMarks).toLocaleString('fa-IR')}</span></td>
                    <td className="px-4 py-3 text-xs text-slate-500">{g.basis ?? '—'}</td>
                    <td className="max-w-[200px] truncate px-4 py-3 text-xs text-slate-400">{g.comments ?? '—'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          )}
        </Card>
      )}

      {tab === 'finance' && (
        <div className="space-y-4">
          <Card className="overflow-hidden">
            <div className="border-b border-slate-200 p-4 font-extrabold dark:border-white/10">صورتحساب‌ها</div>
            {ledgerQuery.isLoading ? <Skeleton className="m-4 h-40" /> : (ledgerQuery.data?.data?.invoices ?? []).length === 0 ? (
              <EmptyState icon={<Icon name="finance" size={32} />} title="صورتحسابی ثبت نشده" />
            ) : (
              <table className="w-full text-right">
                <thead><tr>{['عنوان', 'مبلغ', 'سررسید', 'وضعیت', 'پرداخت‌شده'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 px-4 py-3 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
                <tbody>
                  {(ledgerQuery.data?.data?.invoices ?? []).map((inv) => {
                    const stColor = INVOICE_STATUS_COLOR[inv.status] ?? 'blue';
                    const stLabel = labels?.invoiceStatuses[inv.status] ?? inv.status;
                    return (
                      <tr key={inv.id} className="border-b border-slate-100 last:border-none dark:border-white/5">
                        <td className="px-4 py-3 text-sm font-bold">{inv.title}</td>
                        <td className="num px-4 py-3 text-sm">{Number(inv.amount).toLocaleString('fa-IR')}</td>
                        <td className="num px-4 py-3 text-xs text-slate-400">{fmtDate(inv.dueDate)}</td>
                        <td className="px-4 py-3"><Badge color={stColor}>{stLabel}</Badge></td>
                        <td className="num px-4 py-3 text-xs text-slate-500">{(inv.paid ?? 0).toLocaleString('fa-IR')}</td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            )}
          </Card>
          <Card className="overflow-hidden">
            <div className="border-b border-slate-200 p-4 font-extrabold dark:border-white/10">تاریخچه‌ی پرداخت‌ها</div>
            {(ledgerQuery.data?.data?.payments ?? []).length === 0 ? (
              <EmptyState icon={<Icon name="wallet" size={32} />} title="پرداختی ثبت نشده" />
            ) : (
              <table className="w-full text-right">
                <thead><tr>{['مبلغ', 'روش', 'شماره رسید', 'تاریخ'].map((h) => <th key={h} scope="col" className="border-b border-slate-200 px-4 py-3 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
                <tbody>
                  {(ledgerQuery.data?.data?.payments ?? []).map((p) => (
                    <tr key={p.id} className="border-b border-slate-100 last:border-none dark:border-white/5">
                      <td className="num px-4 py-3 text-sm font-bold text-emerald-600">{Number(p.amount).toLocaleString('fa-IR')}</td>
                      <td className="px-4 py-3 text-xs text-slate-500">{labels?.paymentMethods[p.method] ?? p.method ?? '—'}</td>
                      <td className="num px-4 py-3 text-xs text-slate-400">{p.receiptNo ?? '—'}</td>
                      <td className="num px-4 py-3 text-xs text-slate-400">{fmtDate(p.paidAt)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            )}
          </Card>
        </div>
      )}

      {tab === 'transport' && (
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 p-4 font-extrabold dark:border-white/10">سرویس مدرسه</div>
          {transportQuery.isLoading ? <Skeleton className="m-4 h-40" /> : (transportQuery.data?.data ?? []).length === 0 ? (
            <EmptyState icon={<Icon name="bus" size={32} />} title="سرویسی برای این دانش‌آموز ثبت نشده" />
          ) : (
            <div className="space-y-2 p-4">
              {(transportQuery.data?.data ?? []).map((a) => (
                <div key={a.id} className="flex flex-wrap items-center justify-between gap-2 rounded-xl bg-slate-50 px-4 py-3 dark:bg-white/5">
                  <div>
                    <p className="text-sm font-extrabold">{a.TransportRoute?.name ?? 'مسیر'}</p>
                    <p className="mt-0.5 text-xs text-slate-400">
                      ایستگاه: {a.TransportStop?.name ?? '—'} {a.TransportStop?.time ? `(${a.TransportStop.time.replace(/[0-9]/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[Number(d)])})` : ''}
                    </p>
                  </div>
                  <Badge color="blue">{a.direction === 'both' ? 'صبح و عصر' : a.direction === 'morning' ? 'صبح' : 'عصر'}</Badge>
                </div>
              ))}
            </div>
          )}
        </Card>
      )}

      {tab === 'messages' && (
        <Card className="overflow-hidden">
          <div className="flex items-center justify-between border-b border-slate-200 p-4 dark:border-white/10">
            <h3 className="font-extrabold">گفتگوهای مدرسه (مطالعه)</h3>
            <Button size="sm" variant="ghost" onClick={() => markRead.mutate()}><Icon name="refresh" size={13} />به‌روزرسانی</Button>
          </div>
          {conversationsQuery.isLoading ? <Skeleton className="m-4 h-40" /> : (conversationsQuery.data?.data ?? []).length === 0 ? (
            <EmptyState icon={<Icon name="communications" size={32} />} title="گفتگویی ثبت نشده" description="وقتی معلمان برای فرزند شما پیام بفرستند اینجا می‌بینید" />
          ) : (
            <div className="divide-y divide-slate-100 dark:divide-white/5">
              {(conversationsQuery.data?.data ?? []).map((c: any) => (
                <div key={c.id} className="p-4">
                  <div className="flex items-center justify-between gap-2">
                    <p className="text-sm font-extrabold">{c.name}</p>
                    <span className="text-[10px] text-slate-400">{c.type === 'channel' ? 'کانال' : 'گروه'}</span>
                  </div>
                  <div className="mt-2 max-h-48 space-y-1.5 overflow-y-auto">
                    {(c.messages ?? []).map((m: any) => (
                      <div key={m.id} className={clsx('rounded-lg px-3 py-1.5 text-xs', 'ml-8 bg-slate-50 dark:bg-white/5')}>
                        <b>{m.sender ? `${m.sender.firstName} ${m.sender.lastName}` : ''}: </b>
                        <span className="text-slate-500">{m.content || (m.attachments?.length ? `${m.attachments.length.toLocaleString('fa-IR')} پیوست` : '')}</span>
                      </div>
                    ))}
                  </div>
                </div>
              ))}
            </div>
          )}
        </Card>
      )}
    </div>
  );
}

/* ---------------- Parent: children overview ---------------- */
function ChildrenOverview({ onOpenChild }: { onOpenChild: (c: ChildSummary) => void }) {
  const { data, isLoading } = useQuery({ queryKey: ['myChildrenSummary'], queryFn: parentsApi.mySummary });
  const children = data?.data ?? [];

  if (isLoading) {
    return <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">{Array.from({ length: 2 }).map((_, i) => <Skeleton key={i} className="h-56" />)}</div>;
  }
  if (children.length === 0) {
    return <Card><EmptyState icon={<Icon name="parent" size={32} />} title="فرزندی به حساب شما متصل نیست" description="در صورت نیاز با دفتر مدرسه تماس بگیرید" /></Card>;
  }

  return (
    <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
      {children.map((c) => (
        <button key={c.id} onClick={() => onOpenChild(c)} className="group w-full rounded-2xl border border-slate-200/70 bg-white/70 p-4 text-right shadow-e2 transition-all hover:border-secondary hover:shadow-e3 dark:border-white/10 dark:bg-slate-900/50">
          <div className="flex items-center gap-3">
            <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary text-white"><Icon name="students" size={20} /></span>
            <div className="min-w-0 flex-1">
              <h3 className="truncate text-sm font-extrabold group-hover:text-secondary">{c.User?.firstName} {c.User?.lastName}</h3>
              <p className="text-xs text-slate-400">{c.Class?.className} • {c.studentId}</p>
            </div>
            <Icon name="chevronLeft" size={16} className="text-slate-300 group-hover:text-secondary" />
          </div>
          <div className="mt-3 grid grid-cols-3 gap-2 text-center">
            <div className="rounded-lg bg-white/60 p-2 dark:bg-white/5">
              <p className="text-[10px] text-slate-400">میانگین</p>
              <p className="num text-sm font-extrabold text-secondary">{c.academic.average != null ? `${c.academic.average.toLocaleString('fa-IR')}٪` : '—'}</p>
            </div>
            <div className="rounded-lg bg-white/60 p-2 dark:bg-white/5">
              <p className="text-[10px] text-slate-400">حضور</p>
              <p className="num text-sm font-extrabold text-emerald-600">{c.academic.attendanceRate != null ? `${c.academic.attendanceRate.toLocaleString('fa-IR')}٪` : '—'}</p>
            </div>
            <div className="rounded-lg bg-white/60 p-2 dark:bg-white/5">
              <p className="text-[10px] text-slate-400">افتخارات</p>
              <p className="num text-sm font-extrabold text-amber-600">{c.achievements.verifiedCount.toLocaleString('fa-IR')}</p>
            </div>
          </div>
          <div className="mt-3 flex items-center justify-between rounded-xl bg-slate-50 px-3 py-2 text-xs dark:bg-white/5">
            <span className="text-slate-500"><Icon name="finance" size={13} className="ml-1 inline text-red-400" />بدهی: <b className={c.finance.unpaidInvoices > 0 ? 'text-red-500' : 'text-emerald-600'}>{c.finance.unpaidInvoices > 0 ? fmt(c.finance.dueAmount) : 'تسویه'}</b></span>
            <span className="text-slate-400">مشاهده‌ی جزئیات</span>
          </div>
        </button>
      ))}
    </div>
  );
}

/* ---------------- Appointments ---------------- */
function AppointmentsTab() {
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const isParent = role === 'parent';
  const labels = useLookupLabels();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState<any>({});
  const { data, isLoading } = useQuery({ queryKey: ['appointments'], queryFn: parentsApi.appointments });
  const teachersQuery = useQuery({ queryKey: ['teachers'], queryFn: () => teachersApi.list(), enabled: isParent });
  const childrenQuery = useQuery({ queryKey: ['me', 'children'], queryFn: parentsApi.mySummary, enabled: isParent });

  const create = useMutation({
    mutationFn: () => parentsApi.createAppointment({
      studentId: Number(form.studentId), teacherId: form.teacherId ? Number(form.teacherId) : null,
      dateTime: form.dateTime, durationMinutes: 30, topic: form.topic, notes: form.notes,
    }),
    onSuccess: () => { toast.show('نوبت‌ملاقات ثبت شد و در انتظار تأیید است'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['appointments'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const updateStatus = useMutation({
    mutationFn: ({ id, status }: { id: number; status: string }) => parentsApi.updateAppointment(id, { status }),
    onSuccess: () => { toast.show('وضعیت نوبت به‌روزرسانی شد'); qc.invalidateQueries({ queryKey: ['appointments'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const rows = data?.data ?? [];
  return (
    <>
      {isParent && (
        <div className="mb-4 flex justify-end">
          <Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />درخواست نوبت‌ملاقات</Button>
        </div>
      )}
      {isLoading ? <Card><Skeleton className="m-4 h-40" /></Card> : rows.length === 0 ? (
        <Card><EmptyState icon={<Icon name="calendar" size={32} />} title="نوبت‌ملاقاتی ثبت نشده" /></Card>
      ) : (
        <div className="space-y-3">
          {rows.map((a: Appointment) => {
            const stColor = APPOINTMENT_STATUS_COLOR[a.status] ?? 'amber';
            const stLabel = labels?.appointmentStatuses[a.status] ?? a.status;
            return (
              <Card key={a.id} className="flex flex-wrap items-center gap-3 p-4">
                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary/10 text-primary"><Icon name="calendar" size={19} /></span>
                <div className="min-w-0 flex-1">
                  <div className="flex flex-wrap items-center gap-2">
                    <h3 className="text-sm font-extrabold">{a.topic || 'نوبت‌ملاقات'}</h3>
                    <Badge color={stColor}>{stLabel}</Badge>
                  </div>
                  <p className="mt-0.5 text-xs text-slate-400">
                    {a.Student?.User ? `${a.Student.User.firstName} ${a.Student.User.lastName}` : '—'}
                    {a.Teacher?.User ? ` با معلم ${a.Teacher.User.firstName} ${a.Teacher.User.lastName}` : ''}
                    {' • '}{new Date(a.dateTime).toLocaleDateString('fa-IR', { day: 'numeric', month: 'long', year: 'numeric' })} {new Date(a.dateTime).toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' })}
                  </p>
                </div>
                {role === 'parent' && a.status === 'requested' && (
                  <Button size="sm" variant="secondary" onClick={() => updateStatus.mutate({ id: a.id, status: 'cancelled' })}>لغو نوبت</Button>
                )}
                {role !== 'parent' && a.status === 'requested' && (
                  <div className="flex gap-1">
                    <Button size="sm" variant="accent" onClick={() => updateStatus.mutate({ id: a.id, status: 'confirmed' })}>تأیید</Button>
                    <Button size="sm" variant="secondary" onClick={() => updateStatus.mutate({ id: a.id, status: 'cancelled' })}>لغو</Button>
                  </div>
                )}
                {role !== 'parent' && a.status === 'confirmed' && (
                  <Button size="sm" variant="secondary" onClick={() => updateStatus.mutate({ id: a.id, status: 'completed' })}>انجام شد</Button>
                )}
              </Card>
            );
          })}
        </div>
      )}

      <Modal open={open} onClose={() => setOpen(false)} title="درخواست نوبت‌ملاقات">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">فرزند
            <select className="input mt-1.5" value={form.studentId ?? ''} onChange={(e) => setForm({ ...form, studentId: e.target.value ? Number(e.target.value) : '' })}>
              <option value="">انتخاب کنید</option>
              {(childrenQuery.data?.data ?? []).map((c: any) => <option key={c.id} value={c.id}>{c.User?.firstName} {c.User?.lastName}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">معلم
            <select className="input mt-1.5" value={form.teacherId ?? ''} onChange={(e) => setForm({ ...form, teacherId: e.target.value ? Number(e.target.value) : '' })}>
              <option value="">هر معلمی</option>
              {(teachersQuery.data?.data ?? []).map((t) => <option key={t.id} value={t.id}>{t.User?.firstName} {t.User?.lastName} — {t.specialization}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">زمان<input type="datetime-local" className="input mt-1.5" value={form.dateTime ?? ''} onChange={(e) => setForm({ ...form, dateTime: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">موضوع<input className="input mt-1.5" value={form.topic ?? ''} onChange={(e) => setForm({ ...form, topic: e.target.value })} placeholder="مثلاً بررسی وضعیت تحصیلی" /></label>
          <label className="block text-xs font-bold text-slate-500">توضیحات<textarea className="input mt-1.5" rows={2} value={form.notes ?? ''} onChange={(e) => setForm({ ...form, notes: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => create.mutate()} loading={create.isPending} disabled={!form.studentId || !form.dateTime}>ثبت درخواست</Button>
          </div>
        </div>
      </Modal>
    </>
  );
}

export default function Parents() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const isParent = role === 'parent';
  const [tab, setTab] = useState<'overview' | 'detail' | 'appointments'>(isParent ? 'overview' : 'appointments');
  const [selectedChild, setSelectedChild] = useState<ChildSummary | null>(null);

  function openChild(c: ChildSummary) {
    setSelectedChild(c);
    setTab('detail');
  }

  return (
    <div>
      <PageHeader
        title={isParent ? 'پورتال والدین' : 'مدیریت والدین'}
        subtitle={isParent ? 'پیگیری وضعیت تحصیلی، مالی و سرویس فرزندان' : 'نوبت‌ملاقات‌های اولیا و مربیان'}
      />
      {isParent && (
        <div className="mb-5 flex gap-1 overflow-x-auto rounded-xl border border-slate-200/70 bg-white/70 p-1 dark:border-white/10 dark:bg-slate-900/50">
          {([['overview', 'فرزندان من'], ['detail', 'جزئیات فرزند'], ['appointments', 'نوبت‌ملاقات‌ها']] as const).map(([k, l]) => (
            <button key={k} onClick={() => setTab(k)} className={clsx('flex-1 whitespace-nowrap rounded-lg px-3 py-2 text-sm font-bold', tab === k ? 'bg-primary text-white' : 'text-slate-500')}>{l}</button>
          ))}
        </div>
      )}

      {tab === 'overview' && isParent && <ChildrenOverview onOpenChild={openChild} />}

      {tab === 'detail' && isParent && (
        selectedChild ? (
          <div>
            <div className="mb-4 flex items-center justify-between">
              <div className="flex items-center gap-3">
                <span className="flex h-10 w-10 items-center justify-center rounded-xl bg-primary text-white"><Icon name="students" size={18} /></span>
                <div>
                  <h2 className="text-sm font-extrabold">{selectedChild.User?.firstName} {selectedChild.User?.lastName}</h2>
                  <p className="text-xs text-slate-400">{selectedChild.Class?.className} • {selectedChild.studentId}</p>
                </div>
              </div>
              <Button size="sm" variant="secondary" onClick={() => setTab('overview')}>بازگشت</Button>
            </div>
            <ChildDetail child={selectedChild} />
          </div>
        ) : (
          <ChildrenOverview onOpenChild={openChild} />
        )
      )}

      {tab === 'appointments' && <AppointmentsTab />}
    </div>
  );
}
