import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { BarChart, Bar, XAxis, YAxis, Tooltip, ResponsiveContainer, CartesianGrid } from 'recharts';
import { financeApi } from '@/api/finance';
import { studentsApi } from '@/api/students';
import { PageHeader } from '@/components/ui/PageHeader';
import { StatCard } from '@/components/ui/StatCard';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { NumInput } from '@/components/ui/NumInput';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton, TableSkeleton } from '@/components/ui/Skeleton';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { useMoney } from '@/hooks/useBranding';
import { useLookupLabels } from '@/hooks/useLabels';
import { fmtAxis, yTickStyle, xTickStyle, tooltipStyle } from '@/utils/chart';
import type { Invoice, Payment } from '@/types';
import clsx from 'clsx';

// Badge color per invoice status — a UI concern, so it stays client-side
// while the Persian labels come from the backend lookup (invoiceStatuses).
const INVOICE_STATUS_COLOR: Record<string, 'gray' | 'blue' | 'amber' | 'green' | 'red'> = {
  draft: 'gray',
  issued: 'blue',
  partial: 'amber',
  paid: 'green',
  overdue: 'red',
  cancelled: 'gray',
};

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

/* ---------------- Dashboard ---------------- */
function DashboardTab() {
  const fmt = useMoney();
  const { data, isLoading } = useQuery({ queryKey: ['financeDashboard'], queryFn: financeApi.dashboard });
  const { data: reports } = useQuery({ queryKey: ['financeReports'], queryFn: () => financeApi.reports() });
  const d = data?.data;
  const months = (reports?.data.months ?? []).map((m) => ({ ...m, name: m.month }));
  return (
    <>
      <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
        <StatCard label="درآمد وصولی" value={fmt(d?.collected)} icon={<Icon name="finance" size={20} />} loading={isLoading} tone="green" />
        <StatCard label="بدهی معوق" value={fmt(d?.outstanding)} icon={<Icon name="wallet" size={20} />} loading={isLoading} tone="red" />
        <StatCard label="هزینه‌ها" value={fmt(d?.expenseTotal)} icon={<Icon name="chart" size={20} />} loading={isLoading} tone="amber" />
        <StatCard label="خالص نقدینگی" value={fmt(d?.netCash)} icon={<Icon name="target" size={20} />} loading={isLoading} tone="blue" />
      </div>
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-3">
        <Card className="p-4 lg:col-span-2">
          <h2 className="mb-3 font-extrabold">جریان نقدی ماهانه</h2>
          <ResponsiveContainer width="100%" height={260}>
            <BarChart data={months}>
              <CartesianGrid strokeDasharray="3 3" stroke="rgba(100,116,139,0.15)" />
              <XAxis dataKey="name" tick={xTickStyle} tickMargin={6} />
              {/* yTickStyle uses textAnchor 'start': in RTL, 'end'-anchored ticks extend right over the bars — keep them in the axis gutter */}
              <YAxis width={78} tickFormatter={fmtAxis} tick={yTickStyle} />
              <Tooltip contentStyle={tooltipStyle} formatter={(v: any) => Math.round(Number(v)).toLocaleString('fa-IR')} />
              <Bar dataKey="revenue" name="درآمد" fill="#10B981" radius={[4, 4, 0, 0]} />
              <Bar dataKey="expenses" name="هزینه" fill="#F59E0B" radius={[4, 4, 0, 0]} />
              <Bar dataKey="net" name="خالص" fill="#2563EB" radius={[4, 4, 0, 0]} />
            </BarChart>
          </ResponsiveContainer>
        </Card>
        <Card className="p-4">
          <h2 className="mb-3 font-extrabold">هزینه‌ها به تفکیک دسته</h2>
          {(reports?.data.expenseByCategory ?? []).length === 0 ? (
            <EmptyState title="هزینه‌ای ثبت نشده" />
          ) : (
            <ul className="space-y-3">
              {(reports?.data.expenseByCategory ?? []).map((c) => (
                <li key={c.category} className="flex items-center justify-between text-sm">
                  <span className="font-bold">{c.category}</span>
                  <span className="num font-extrabold">{Math.round(c.total).toLocaleString('fa-IR')}</span>
                </li>
              ))}
            </ul>
          )}
          <div className="mt-4 grid grid-cols-2 gap-2 border-t border-slate-200 dark:border-white/10 pt-3 text-center">
            <div><p className="text-[11px] text-slate-400">صورتحساب‌های ماه جاری</p><p className="num text-lg font-extrabold">{(d?.monthlyInvoices ?? 0).toLocaleString('fa-IR')}</p></div>
            <div><p className="text-[11px] text-slate-400">سررسید گذشته</p><p className="num text-lg font-extrabold text-red-500">{(d?.overdueCount ?? 0).toLocaleString('fa-IR')}</p></div>
          </div>
        </Card>
      </div>
    </>
  );
}

/* ---------------- Invoices ---------------- */
function InvoicesTab() {
  const fmt = useMoney();
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const isAdmin = role === 'admin';
  // Finance labels (invoiceStatuses / paymentMethods / paymentTypes) from the
  // shared backend lookup — no local Persian copies.
  const labels = useLookupLabels();
  const [status, setStatus] = useState('');
  const [open, setOpen] = useState(false);
  const [detail, setDetail] = useState<Invoice | null>(null);
  const [payInvoice, setPayInvoice] = useState<{ id: number; title: string; due: number } | null>(null);
  const [refundInvoice, setRefundInvoice] = useState<{ id: number; title: string } | null>(null);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<any>({});
  const [pay, setPay] = useState({ amount: '', method: 'cash', reference: '' });
  const [refund, setRefund] = useState({ amount: '', method: 'cash', reason: '' });
  const [planOpen, setPlanOpen] = useState(false);
  const [plan, setPlan] = useState({ count: 3, firstDue: new Date(Date.now() + 30 * 86400000).toISOString().slice(0, 10), interval: 30 });

  const { data, isLoading } = useQuery({ queryKey: ['invoices', status], queryFn: () => financeApi.invoices({ status: status || undefined, limit: 100 }) });
  // Dropdown uses the unpaginated options endpoint so every student shows up.
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options(), enabled: isAdmin });
  const detailQuery = useQuery({ queryKey: ['invoiceDetail', detail?.id], queryFn: () => financeApi.invoice(detail!.id), enabled: !!detail?.id });

  const create = useMutation({
    mutationFn: financeApi.createInvoice,
    onSuccess: () => { toast.show('صورتحساب ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['invoices'] }); qc.invalidateQueries({ queryKey: ['financeDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const issue = useMutation({ mutationFn: financeApi.issueInvoice, onSuccess: () => { toast.show('صورتحساب صادر شد'); qc.invalidateQueries({ queryKey: ['invoices'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const cancel = useMutation({ mutationFn: financeApi.cancelInvoice, onSuccess: () => { toast.show('صورتحساب لغو شد'); qc.invalidateQueries({ queryKey: ['invoices'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const remove = useMutation({ mutationFn: financeApi.deleteInvoice, onSuccess: () => { toast.show('حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['invoices'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const payMut = useMutation({
    mutationFn: () => financeApi.recordPayment({ invoiceId: payInvoice!.id, amount: Number(pay.amount), method: pay.method, reference: pay.reference }),
    onSuccess: () => { toast.show('پرداخت ثبت شد'); setPayInvoice(null); setPay({ amount: '', method: 'cash', reference: '' }); qc.invalidateQueries({ queryKey: ['invoices'] }); qc.invalidateQueries({ queryKey: ['payments'] }); qc.invalidateQueries({ queryKey: ['financeDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const refundMut = useMutation({
    mutationFn: () => financeApi.recordRefund({ invoiceId: refundInvoice!.id, amount: Number(refund.amount), method: refund.method, reason: refund.reason }),
    onSuccess: () => { toast.show('استرداد ثبت شد'); setRefundInvoice(null); setRefund({ amount: '', method: 'cash', reason: '' }); qc.invalidateQueries({ queryKey: ['invoices'] }); qc.invalidateQueries({ queryKey: ['payments'] }); qc.invalidateQueries({ queryKey: ['financeDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const createPlan = useMutation({
    mutationFn: () => {
      // Equal parts, the last part takes the rounding remainder — the
      // server verifies the total matches the remaining balance exactly.
      const dueCents = Math.round((detailData?.due ?? 0) * 100);
      const count = Math.max(2, Math.min(24, Number(plan.count) || 2));
      const base = Math.floor(dueCents / count);
      const parts = Array.from({ length: count }, (_, i) => {
        const d = new Date(plan.firstDue);
        d.setDate(d.getDate() + i * (Number(plan.interval) || 30));
        return {
          amount: (i === count - 1 ? dueCents - base * (count - 1) : base) / 100,
          dueDate: d.toISOString().slice(0, 10),
        };
      });
      return financeApi.createInstallmentPlan(detail!.id, { parts });
    },
    onSuccess: (r: any) => { toast.show(r?.message || 'برنامه اقساط ثبت شد'); setPlanOpen(false); qc.invalidateQueries({ queryKey: ['invoiceDetail'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const payInst = useMutation({
    mutationFn: (id: number) => financeApi.payInstallment(id, { method: 'cash' }),
    onSuccess: (r: any) => { toast.show(r?.message || 'قسط پرداخت شد'); qc.invalidateQueries({ queryKey: ['invoiceDetail'] }); qc.invalidateQueries({ queryKey: ['invoices'] }); qc.invalidateQueries({ queryKey: ['payments'] }); qc.invalidateQueries({ queryKey: ['financeDashboard'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });

  const rows = data?.data ?? [];
  const detailData = detailQuery.data?.data;
  return (
    <>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div className="flex gap-2 overflow-x-auto">
          {['', 'issued', 'partial', 'paid', 'overdue'].map((s) => (
            <button key={s} onClick={() => setStatus(s)} className={clsx('rounded-lg px-3 py-1.5 text-xs font-bold transition-colors', status === s ? 'bg-primary text-white' : 'bg-white/70 dark:bg-white/5 text-slate-500 border border-slate-200 dark:border-white/10')}>
              {s === '' ? 'همه' : (labels?.invoiceStatuses[s] ?? s)}
            </button>
          ))}
        </div>
        {isAdmin && <Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />صورتحساب جدید</Button>}
      </div>

      <Card className="overflow-hidden">
        {isLoading ? <TableSkeleton cols={6} /> : rows.length === 0 ? (
          <EmptyState icon={<Icon name="finance" size={32} />} title="صورتحسابی یافت نشد" />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-right">
              <thead><tr>{['شماره', 'دانش‌آموز', 'عنوان', 'مبلغ', 'بدهی', 'سررسید', 'سال', 'وضعیت', 'عملیات'].map((h) => <th key={h} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {rows.map((inv) => {
                  const stColor = INVOICE_STATUS_COLOR[inv.status] ?? 'gray';
                  const stLabel = labels?.invoiceStatuses[inv.status] ?? inv.status;
                  return (
                    <tr key={inv.id} className="border-b border-slate-100 dark:border-white/5 last:border-none hover:bg-slate-50 dark:hover:bg-white/5">
                      <td className="num px-4 py-3 text-xs text-slate-400">{inv.invoiceNo}</td>
                      <td className="px-4 py-3 text-sm font-bold">{inv.Student?.User?.firstName} {inv.Student?.User?.lastName}</td>
                      <td className="px-4 py-3 text-sm">{inv.title}</td>
                      <td className="num px-4 py-3 text-sm font-bold">{fmt(inv.amount)}</td>
                      <td className="num px-4 py-3 text-sm">{inv.status === 'paid' ? '—' : fmt(inv.due ?? inv.amount - inv.discountAmount)}</td>
                      <td className="num px-4 py-3 text-sm">{inv.dueDate}</td>
                      <td className="num px-4 py-3 text-xs text-slate-400">{inv.academicYear ?? '—'}</td>
                      <td className="px-4 py-3"><Badge color={stColor}>{stLabel}</Badge></td>
                      <td className="px-4 py-3">
                        <div className="flex gap-1">
                          <Button size="sm" variant="ghost" onClick={() => setDetail(inv)}><Icon name="eye" size={14} /></Button>
                          {isAdmin && ['issued', 'partial', 'overdue'].includes(inv.status) && (
                            <Button size="sm" variant="secondary" onClick={() => { setPayInvoice({ id: inv.id, title: inv.title, due: inv.due ?? 0 }); setPay({ amount: String(inv.due ?? 0), method: 'cash', reference: '' }); }}>پرداخت</Button>
                          )}
                          {isAdmin && inv.status === 'paid' && (
                            <Button size="sm" variant="secondary" onClick={() => { setRefundInvoice({ id: inv.id, title: inv.title }); setRefund({ amount: String(inv.paid ?? inv.amount), method: 'cash', reason: '' }); }}>استرداد</Button>
                          )}
                          {isAdmin && inv.status === 'draft' && <Button size="sm" variant="secondary" onClick={() => issue.mutate(inv.id)}>صدور</Button>}
                          {isAdmin && ['issued', 'partial', 'overdue'].includes(inv.status) && <Button size="sm" variant="ghost" onClick={() => cancel.mutate(inv.id)}><Icon name="x" size={14} /></Button>}
                          {isAdmin && <Button size="sm" variant="ghost" onClick={() => setDelId(inv.id)}><Icon name="trash" size={14} /></Button>}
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

      <Modal open={open} onClose={() => setOpen(false)} title="صورتحساب جدید" size="lg">
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">عنوان<span className="text-red-500">*</span>
            <input className="input mt-1.5" value={form.title ?? ''} onChange={(e) => setForm({ ...form, title: e.target.value })} placeholder="مثلاً شهریه ترم اول" /></label>
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز<span className="text-red-500">*</span>
            <select className="input mt-1.5" value={form.studentId ?? ''} onChange={(e) => setForm({ ...form, studentId: Number(e.target.value) })}>
              <option value="">انتخاب کنید</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName} — {s.Class?.className}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">مبلغ<span className="text-red-500">*</span>
            <NumInput min={0} className="input mt-1.5" value={form.amount ?? ''} onChange={(e) => setForm({ ...form, amount: Number(e.target.value) })} /></label>
          <label className="block text-xs font-bold text-slate-500">سررسید<span className="text-red-500">*</span>
            <input type="date" className="input mt-1.5" value={form.dueDate ?? ''} onChange={(e) => setForm({ ...form, dueDate: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">تخفیف
            <NumInput min={0} className="input mt-1.5" value={form.discountAmount ?? 0} onChange={(e) => setForm({ ...form, discountAmount: Number(e.target.value) })} /></label>
          <label className="block text-xs font-bold text-slate-500">سال تحصیلی
            <NumInput className="input mt-1.5" value={form.academicYear ?? new Date().getFullYear()} onChange={(e) => setForm({ ...form, academicYear: Number(e.target.value) })} /></label>
          <label className="block text-xs font-bold text-slate-500 sm:col-span-2">یادداشت
            <input className="input mt-1.5" value={form.notes ?? ''} onChange={(e) => setForm({ ...form, notes: e.target.value })} /></label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
          <Button onClick={() => create.mutate(form)} loading={create.isPending}>ثبت</Button>
        </div>
      </Modal>

      {/* Invoice detail — payment/refund history (receipts) */}
      <Modal open={detail !== null} onClose={() => setDetail(null)} title={`صورتحساب ${detailData?.invoiceNo ?? ''}`} size="lg">
        {detailData && (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
              <div><p className="text-[11px] text-slate-400">دانش‌آموز</p><p className="font-bold">{detailData.Student?.User?.firstName} {detailData.Student?.User?.lastName}</p></div>
              <div><p className="text-[11px] text-slate-400">مبلغ</p><p className="num font-bold">{fmt(detailData.amount)}</p></div>
              <div><p className="text-[11px] text-slate-400">تخفیف</p><p className="num font-bold text-emerald-600">{fmt(detailData.discountAmount)}</p></div>
              <div><p className="text-[11px] text-slate-400">بدهی</p><p className="num font-extrabold text-red-500">{fmt(detailData.due)}</p></div>
            </div>
            {detailData.feeStructure && <p className="text-xs text-slate-400">منبع: <b>{detailData.feeStructure.title}</b> {detailData.academicYear ? `• سال ${detailData.academicYear.toLocaleString('fa-IR')}` : ''}</p>}
            <div>
              <h3 className="mb-2 text-sm font-extrabold">سوابق پرداخت و استرداد</h3>
              {(detailData.Payments ?? []).length === 0 ? (
                <p className="text-xs text-slate-400">پرداختی ثبت نشده است.</p>
              ) : (
                <table className="w-full text-right text-sm">
                  <thead><tr>{['رسید', 'نوع', 'مبلغ', 'روش', 'تاریخ', 'ثبت‌کننده'].map((h) => <th key={h} className="border-b border-slate-200 px-3 py-2 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
                  <tbody>
                    {(detailData.Payments ?? []).map((p: Payment) => (
                      <tr key={p.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                        <td className="num px-3 py-2 text-xs text-slate-400">{p.receiptNo ?? '—'}</td>
                        <td className="px-3 py-2">{p.type === 'refund' ? <Badge color="amber">{labels?.paymentTypes.refund ?? 'refund'}</Badge> : <Badge color="green">{labels?.paymentTypes.payment ?? 'payment'}</Badge>}</td>
                        <td className="num px-3 py-2 font-bold">{fmt(p.amount)}</td>
                        <td className="px-3 py-2 text-xs text-slate-400">{labels?.paymentMethods[p.method] ?? p.method}</td>
                        <td className="num px-3 py-2 text-xs">{new Date(p.paidAt).toLocaleDateString('fa-IR')}</td>
                        <td className="px-3 py-2 text-xs text-slate-400">{p.receiver ? `${p.receiver.firstName} ${p.receiver.lastName}` : '—'}</td>
                      </tr>
                    ))}
                  </tbody>
                </table>
              )}
            </div>
            {/* Installment plan — structured payment schedule */}
            <div>
              <div className="mb-2 flex items-center justify-between">
                <h3 className="text-sm font-extrabold">برنامه اقساط</h3>
                {isAdmin && (detailData.Installments ?? []).length === 0 && (detailData.due ?? 0) > 0 && (
                  <Button size="sm" variant="secondary" onClick={() => setPlanOpen(true)}><Icon name="plus" size={14} />ایجاد برنامه اقساط</Button>
                )}
              </div>
              {(detailData.Installments ?? []).length === 0 ? (
                <p className="text-xs text-slate-400">برنامه اقساطی برای این صورتحساب ثبت نشده است.</p>
              ) : (
                <table className="w-full text-right text-sm">
                  <thead><tr>{['قسط', 'مبلغ', 'سررسید', 'وضعیت', ''].map((h) => <th key={h} className="border-b border-slate-200 px-3 py-2 text-[11px] font-bold text-slate-400 dark:border-white/10">{h}</th>)}</tr></thead>
                  <tbody>
                    {(detailData.Installments ?? []).map((inst) => {
                      const firstUnpaid = (detailData.Installments ?? []).find((x) => !x.isPaid);
                      const payable = isAdmin && !inst.isPaid && firstUnpaid?.id === inst.id;
                      return (
                        <tr key={inst.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                          <td className="num px-3 py-2 text-xs text-slate-400">قسط {inst.partNo.toLocaleString('fa-IR')}</td>
                          <td className="num px-3 py-2 font-bold">{fmt(inst.amount)}</td>
                          <td className="num px-3 py-2 text-xs">{inst.dueDate}</td>
                          <td className="px-3 py-2">{inst.isPaid ? <Badge color="green">پرداخت‌شده</Badge> : <Badge color="amber">در انتظار</Badge>}</td>
                          <td className="px-3 py-2 text-left">
                            {payable && (
                              <Button size="sm" variant="secondary" onClick={() => payInst.mutate(inst.id)} loading={payInst.isPending && payInst.variables === inst.id}>پرداخت قسط</Button>
                            )}
                          </td>
                        </tr>
                      );
                    })}
                  </tbody>
                </table>
              )}
            </div>
            <div className="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-white/10">
              {isAdmin && ['issued', 'partial', 'overdue'].includes(detailData.status) && (
                <Button size="sm" variant="secondary" onClick={() => { setPayInvoice({ id: detailData.id, title: detailData.title, due: detailData.due ?? 0 }); setPay({ amount: String(detailData.due ?? 0), method: 'cash', reference: '' }); }}>ثبت پرداخت</Button>
              )}
              {isAdmin && detailData.status === 'paid' && (
                <Button size="sm" variant="secondary" onClick={() => { setRefundInvoice({ id: detailData.id, title: detailData.title }); setRefund({ amount: String(detailData.paid ?? detailData.amount), method: 'cash', reason: '' }); }}>استرداد</Button>
              )}
              <Button size="sm" variant="secondary" onClick={() => setDetail(null)}>بستن</Button>
            </div>
          </div>
        )}
      </Modal>

      <Modal open={payInvoice !== null} onClose={() => setPayInvoice(null)} title={`ثبت پرداخت — ${payInvoice?.title ?? ''}`}>
        <p className="mb-3 text-xs text-slate-400">بدهی باقی‌مانده: <b className="num">{fmt(payInvoice?.due)}</b></p>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">مبلغ<NumInput className="input mt-1.5" value={pay.amount} onChange={(e) => setPay({ ...pay, amount: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">روش پرداخت
            <select className="input mt-1.5" value={pay.method} onChange={(e) => setPay({ ...pay, method: e.target.value })}>
              {Object.entries(labels?.paymentMethods ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">شماره مرجع<input className="input mt-1.5" value={pay.reference} onChange={(e) => setPay({ ...pay, reference: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setPayInvoice(null)}>انصراف</Button>
            <Button onClick={() => payMut.mutate()} loading={payMut.isPending} disabled={!pay.amount || Number(pay.amount) <= 0}>ثبت پرداخت</Button>
          </div>
        </div>
      </Modal>

      <Modal open={refundInvoice !== null} onClose={() => setRefundInvoice(null)} title={`استرداد — ${refundInvoice?.title ?? ''}`}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">مبلغ<NumInput className="input mt-1.5" value={refund.amount} onChange={(e) => setRefund({ ...refund, amount: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">دلیل<input className="input mt-1.5" value={refund.reason} onChange={(e) => setRefund({ ...refund, reason: e.target.value })} /></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setRefundInvoice(null)}>انصراف</Button>
            <Button variant="danger" onClick={() => refundMut.mutate()} loading={refundMut.isPending} disabled={!refund.amount || Number(refund.amount) <= 0}>ثبت استرداد</Button>
          </div>
        </div>
      </Modal>

      {/* Create installment plan */}
      <Modal open={planOpen} onClose={() => setPlanOpen(false)} title="ایجاد برنامه اقساط" size="lg">
        <p className="mb-3 text-xs text-slate-400">مانده بدهی: <b className="num">{fmt(detailData?.due)}</b> — مبلغ اقساط به‌صورت مساوی تقسیم می‌شود (قسط آخر باقی‌مانده را می‌گیرد).</p>
        <div className="grid grid-cols-3 gap-3">
          <label className="block text-xs font-bold text-slate-500">تعداد اقساط<NumInput min={2} max={24} className="input mt-1.5" value={plan.count} onChange={(e) => setPlan({ ...plan, count: Number(e.target.value) })} /></label>
          <label className="block text-xs font-bold text-slate-500">اولین سررسید<input type="date" className="input mt-1.5" value={plan.firstDue} onChange={(e) => setPlan({ ...plan, firstDue: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">فاصله (روز)<NumInput min={1} className="input mt-1.5" value={plan.interval} onChange={(e) => setPlan({ ...plan, interval: Number(e.target.value) })} /></label>
        </div>
        <div className="mt-6 flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={() => setPlanOpen(false)}>انصراف</Button>
          <Button onClick={() => createPlan.mutate()} loading={createPlan.isPending} disabled={!plan.count || !plan.firstDue || (detailData?.due ?? 0) <= 0}>ایجاد برنامه</Button>
        </div>
      </Modal>

      <ConfirmDialog open={delId !== null} title="حذف صورتحساب" description="این صورتحساب برای همیشه حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </>
  );
}

/* ---------------- Payments & receipts ---------------- */
function PaymentsTab() {
  const fmt = useMoney();
  const labels = useLookupLabels();
  const [studentId, setStudentId] = useState<number | ''>('');
  const [type, setType] = useState('');
  const { data, isLoading } = useQuery({
    queryKey: ['payments', studentId, type],
    queryFn: () => financeApi.payments({ studentId: studentId || undefined, type: type || undefined, limit: 100 }),
  });
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options() });
  const rows = data?.data ?? [];
  return (
    <>
      <div className="mb-4 flex flex-wrap items-center gap-2">
        <select className="input !w-auto" value={studentId} onChange={(e) => setStudentId(e.target.value ? Number(e.target.value) : '')}>
          <option value="">همه دانش‌آموزان</option>
          {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName}</option>)}
        </select>
        <select className="input !w-auto" value={type} onChange={(e) => setType(e.target.value)}>
          <option value="">همه انواع</option>
          {Object.entries(labels?.paymentTypes ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
        </select>
      </div>
      <Card className="overflow-hidden">
        {isLoading ? <TableSkeleton cols={6} /> : rows.length === 0 ? (
          <EmptyState icon={<Icon name="finance" size={32} />} title="پرداختی ثبت نشده" />
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full text-right">
              <thead><tr>{['شماره رسید', 'دانش‌آموز', 'صورتحساب', 'نوع', 'مبلغ', 'روش', 'تاریخ'].map((h) => <th key={h} scope="col" className="whitespace-nowrap border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {rows.map((p) => (
                  <tr key={p.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="num px-4 py-3 text-xs text-slate-400">{p.receiptNo ?? '—'}</td>
                    <td className="px-4 py-3 text-sm font-bold">{p.Student?.User?.firstName} {p.Student?.User?.lastName}</td>
                    <td className="px-4 py-3 text-sm">{p.Invoice?.title ?? '—'}</td>
                    <td className="px-4 py-3">{p.type === 'refund' ? <Badge color="amber">{labels?.paymentTypes.refund ?? 'refund'}</Badge> : <Badge color="green">{labels?.paymentTypes.payment ?? 'payment'}</Badge>}</td>
                    <td className="num px-4 py-3 text-sm font-extrabold">{fmt(p.amount)}</td>
                    <td className="px-4 py-3 text-xs text-slate-400">{labels?.paymentMethods[p.method] ?? p.method}</td>
                    <td className="num px-4 py-3 text-sm">{new Date(p.paidAt).toLocaleDateString('fa-IR')}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
    </>
  );
}

/* ---------------- Expenses + vendors ---------------- */
function ExpensesTab() {
  const fmt = useMoney();
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [delId, setDelId] = useState<number | null>(null);
  const [form, setForm] = useState<any>({});
  const { data, isLoading } = useQuery({ queryKey: ['expenses'], queryFn: () => financeApi.expenses({ limit: 100 }) });
  const vendorsQuery = useQuery({ queryKey: ['vendors'], queryFn: financeApi.vendors });
  const budgetsQuery = useQuery({ queryKey: ['budgets'], queryFn: financeApi.budgets });

  const create = useMutation({
    mutationFn: financeApi.createExpense,
    onSuccess: () => { toast.show('هزینه ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['expenses'] }); qc.invalidateQueries({ queryKey: ['financeDashboard'] }); qc.invalidateQueries({ queryKey: ['financeReports'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const remove = useMutation({ mutationFn: financeApi.deleteExpense, onSuccess: () => { toast.show('حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['expenses'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  const rows = data?.data ?? [];
  return (
    <>
      <div className="mb-4 flex justify-end">
        <Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />هزینه جدید</Button>
      </div>
      <Card className="overflow-hidden">
        {isLoading ? <TableSkeleton cols={5} /> : rows.length === 0 ? <EmptyState icon={<Icon name="chart" size={32} />} title="هزینه‌ای ثبت نشده" /> : (
          <div className="overflow-x-auto">
            <table className="w-full text-right">
              <thead><tr>{['عنوان', 'دسته', 'مبلغ', 'تاریخ', 'تأمین‌کننده', ''].map((h) => <th key={h} scope="col" className="border-b border-slate-200 dark:border-white/10 px-4 py-3 text-[11px] font-bold text-slate-400">{h}</th>)}</tr></thead>
              <tbody>
                {rows.map((e) => (
                  <tr key={e.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                    <td className="px-4 py-3 text-sm font-bold">{e.title}</td>
                    <td className="px-4 py-3 text-xs text-slate-400">{e.category}</td>
                    <td className="num px-4 py-3 text-sm font-extrabold text-red-500">{fmt(e.amount)}</td>
                    <td className="num px-4 py-3 text-sm">{e.expenseDate}</td>
                    <td className="px-4 py-3 text-sm">{e.Vendor?.name ?? '—'}</td>
                    <td className="px-4 py-3"><Button size="sm" variant="ghost" onClick={() => setDelId(e.id)}><Icon name="trash" size={14} /></Button></td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Card>
      <Modal open={open} onClose={() => setOpen(false)} title="هزینه جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">عنوان<input className="input mt-1.5" value={form.title ?? ''} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">دسته<input className="input mt-1.5" value={form.category ?? ''} onChange={(e) => setForm({ ...form, category: e.target.value })} placeholder="مثلاً اداری" /></label>
            <label className="block text-xs font-bold text-slate-500">مبلغ<NumInput className="input mt-1.5" value={form.amount ?? ''} onChange={(e) => setForm({ ...form, amount: Number(e.target.value) })} /></label>
          </div>
          <label className="block text-xs font-bold text-slate-500">بودجه (خالی = بدون کسر از بودجه)
            <select className="input mt-1.5" value={form.budgetId ?? ''} onChange={(e) => setForm({ ...form, budgetId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">— بدون بودجه —</option>
              {(budgetsQuery.data?.data ?? []).map((b) => (
                <option key={b.id} value={b.id}>{b.title} — مانده {fmt(b.remaining ?? b.amount)}</option>
              ))}
            </select>
            {form.budgetId != null && (
              <span className="mt-1 block text-[11px] font-normal text-slate-400">
                این هزینه از سقف بودجهٔ انتخاب‌شده کسر می‌شود و اگر از ماندهٔ آن بیشتر باشد ثبت نمی‌شود.
              </span>
            )}
          </label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">تأمین‌کننده
              <select className="input mt-1.5" value={form.vendorId ?? ''} onChange={(e) => setForm({ ...form, vendorId: e.target.value ? Number(e.target.value) : null })}>
                <option value="">—</option>
                {(vendorsQuery.data?.data ?? []).map((v) => <option key={v.id} value={v.id}>{v.name}</option>)}
              </select></label>
            <label className="block text-xs font-bold text-slate-500">تاریخ<input type="date" className="input mt-1.5" value={form.expenseDate ?? new Date().toISOString().slice(0, 10)} onChange={(e) => setForm({ ...form, expenseDate: e.target.value })} /></label>
          </div>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => create.mutate(form)} loading={create.isPending}>ثبت</Button>
          </div>
        </div>
      </Modal>
      <ConfirmDialog open={delId !== null} title="حذف هزینه" description="این هزینه حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </>
  );
}

/* ---------------- Budgets ---------------- */
function BudgetsTab() {
  const fmt = useMoney();
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [form, setForm] = useState<any>({});
  const [reportYear, setReportYear] = useState(new Date().getFullYear());
  const { data, isLoading } = useQuery({ queryKey: ['budgets'], queryFn: financeApi.budgets });
  const reportQuery = useQuery({ queryKey: ['budgetReport', reportYear], queryFn: () => financeApi.budgetReport(reportYear) });
  const report = reportQuery.data?.data;
  const create = useMutation({
    // The year input visually defaults to the current year but form.year stays
    // undefined unless the user types in it — send the default explicitly so
    // the required `year` never fails server validation.
    mutationFn: (payload: any) => financeApi.createBudget({ ...payload, year: payload.year ?? new Date().getFullYear() }),
    onSuccess: () => { toast.show('بودجه ثبت شد'); setOpen(false); setForm({}); qc.invalidateQueries({ queryKey: ['budgets'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  return (
    <>
      <div className="mb-4 flex justify-end">
        <Button size="sm" onClick={() => { setForm({}); setOpen(true); }}><Icon name="plus" size={15} />بودجه جدید</Button>
      </div>

      {/* Monthly budget consumption report */}
      <Card className="mb-4 p-4">
        <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
          <h2 className="font-extrabold">گزارش ماهانهٔ مصرف بودجه</h2>
          <label className="flex items-center gap-2 text-xs font-bold text-slate-500">سال
            <NumInput className="input w-28" value={reportYear} onChange={(e) => setReportYear(Number(e.target.value) || new Date().getFullYear())} />
          </label>
        </div>
        {reportQuery.isLoading ? (
          <Skeleton className="h-72" />
        ) : report ? (
          <>
            <div className="mb-4 grid grid-cols-1 gap-2 text-center sm:grid-cols-3">
              <div className="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p className="text-[11px] text-slate-400">کل بودجه</p><p className="num break-words text-lg font-extrabold leading-tight">{fmt(report.totals.amount)}</p></div>
              <div className="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p className="text-[11px] text-slate-400">کل مصرف</p><p className="num break-words text-lg font-extrabold leading-tight text-amber-600">{fmt(report.totals.spent)}</p></div>
              <div className="rounded-xl bg-slate-50 p-3 dark:bg-white/5"><p className="text-[11px] text-slate-400">ماندهٔ کل</p><p className="num break-words text-lg font-extrabold leading-tight text-emerald-600">{fmt(report.totals.remaining)}</p></div>
            </div>
            <div className="grid grid-cols-1 gap-5 lg:grid-cols-2">
              <div>
                <h3 className="mb-2 text-sm font-extrabold">مقایسهٔ بودجه‌ها</h3>
                <ResponsiveContainer width="100%" height={230}>
                  <BarChart data={report.byBudget}>
                    <CartesianGrid strokeDasharray="3 3" stroke="rgba(100,116,139,0.15)" />
                    <XAxis dataKey="title" tick={xTickStyle} tickMargin={6} interval={0} />
                    <YAxis width={78} tickFormatter={fmtAxis} tick={yTickStyle} />
                    <Tooltip contentStyle={tooltipStyle} formatter={(v: any) => Math.round(Number(v)).toLocaleString('fa-IR')} />
                    <Bar dataKey="amount" name="سقف بودجه" fill="#2563EB" radius={[4, 4, 0, 0]} />
                    <Bar dataKey="spent" name="مصرف" fill="#10B981" radius={[4, 4, 0, 0]} />
                  </BarChart>
                </ResponsiveContainer>
              </div>
              <div>
                <h3 className="mb-2 text-sm font-extrabold">مصرف ماهانه (جمع بودجه‌ها)</h3>
                <ResponsiveContainer width="100%" height={230}>
                  <BarChart data={report.monthly}>
                    <CartesianGrid strokeDasharray="3 3" stroke="rgba(100,116,139,0.15)" />
                    <XAxis dataKey="month" tick={xTickStyle} tickMargin={6} interval="preserveStartEnd" />
                    <YAxis width={78} tickFormatter={fmtAxis} tick={yTickStyle} />
                    <Tooltip contentStyle={tooltipStyle} formatter={(v: any) => Math.round(Number(v)).toLocaleString('fa-IR')} />
                    <Bar dataKey="spent" name="مصرف" fill="#F59E0B" radius={[4, 4, 0, 0]} />
                  </BarChart>
                </ResponsiveContainer>
              </div>
            </div>
            <p className="mt-3 text-[11px] text-slate-400">فقط هزینه‌هایی که به بودجه متصل شده‌اند در این گزارش محاسبه می‌شوند.</p>
          </>
        ) : null}
      </Card>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        {(data?.data ?? []).map((b) => {
          const used = Math.min(100, Math.round(((b.spent ?? 0) / Math.max(b.amount, 1)) * 100));
          return (
            <Card key={b.id} className="p-4">
              <div className="flex items-center justify-between">
                <h3 className="font-extrabold">{b.title}</h3>
                <Badge color={used >= 90 ? 'red' : used >= 60 ? 'amber' : 'green'}>{used.toLocaleString('fa-IR')} ٪</Badge>
              </div>
              <p className="mt-1 text-xs text-slate-400">{b.category} • {b.year.toLocaleString('fa-IR', { useGrouping: false })}</p>
              <div className="mt-3 h-2 overflow-hidden rounded-full bg-slate-100 dark:bg-white/5">
                <div className={clsx('h-full rounded-full', used >= 90 ? 'bg-red-500' : used >= 60 ? 'bg-amber-500' : 'bg-emerald-500')} style={{ width: `${used}%` }} />
              </div>
              <div className="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-slate-400">
                <span className="num leading-tight">مصرف: <b className="text-slate-600 dark:text-slate-300">{Math.round(b.spent ?? 0).toLocaleString('fa-IR')}</b></span>
                <span className="num leading-tight">مانده: <b className={clsx(b.overSpent ? 'text-red-500' : 'text-emerald-600')}>{Math.round(b.remaining ?? 0).toLocaleString('fa-IR')}</b></span>
                <span className="num leading-tight">از: {Math.round(b.amount).toLocaleString('fa-IR')}</span>
              </div>
            </Card>
          );
        })}
        {!isLoading && (data?.data ?? []).length === 0 && <Card className="p-8 sm:col-span-2 lg:col-span-3"><EmptyState icon={<Icon name="target" size={32} />} title="بودجه‌ای تعریف نشده" /></Card>}
      </div>
      <Modal open={open} onClose={() => setOpen(false)} title="بودجه جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">عنوان<input className="input mt-1.5" value={form.title ?? ''} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
          <div className="grid grid-cols-3 gap-3">
            <label className="block text-xs font-bold text-slate-500">دسته<input className="input mt-1.5" value={form.category ?? ''} onChange={(e) => setForm({ ...form, category: e.target.value })} /></label>
            <label className="block text-xs font-bold text-slate-500">سال<NumInput className="input mt-1.5" value={form.year ?? new Date().getFullYear()} onChange={(e) => setForm({ ...form, year: Number(e.target.value) })} /></label>
            <label className="block text-xs font-bold text-slate-500">مبلغ<NumInput className="input mt-1.5" value={form.amount ?? ''} onChange={(e) => setForm({ ...form, amount: Number(e.target.value) })} /></label>
          </div>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => create.mutate(form)} loading={create.isPending}>ثبت</Button>
          </div>
        </div>
      </Modal>
    </>
  );
}

/* ---------------- Fee structures & scholarships ---------------- */
function FeesTab() {
  const fmt = useMoney();
  const toast = useToast();
  const qc = useQueryClient();
  const [open, setOpen] = useState(false);
  const [feeForm, setFeeForm] = useState<any>({});
  const [scholarshipForm, setScholarshipForm] = useState<any>({});
  const [sOpen, setSOpen] = useState(false);
  const [indiv, setIndiv] = useState<any>(null); // { feeId, title } — per-student issuance
  const [indivForm, setIndivForm] = useState<any>({});
  const [dueDate, setDueDate] = useState(new Date().toISOString().slice(0, 10));
  const [issueYear, setIssueYear] = useState(new Date().getFullYear());
  const { data: fees } = useQuery({ queryKey: ['feeStructures'], queryFn: financeApi.feeStructures });
  const { data: scholarships } = useQuery({ queryKey: ['scholarships'], queryFn: financeApi.scholarships });
  const studentsQuery = useQuery({ queryKey: ['studentOptions'], queryFn: () => studentsApi.options() });

  const createFee = useMutation({ mutationFn: financeApi.createFeeStructure, onSuccess: () => { toast.show('قلم شهریه ثبت شد'); setOpen(false); setFeeForm({}); qc.invalidateQueries({ queryKey: ['feeStructures'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const generate = useMutation({ mutationFn: (id: number) => financeApi.generateInvoices(id, { dueDate, academicYear: issueYear }), onSuccess: (r: any) => { toast.show(r?.message || 'صورتحساب‌ها صادر شد'); qc.invalidateQueries({ queryKey: ['invoices'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });
  const generateOne = useMutation({
    mutationFn: () => financeApi.generateInvoiceForStudent(indiv.feeId, { ...indivForm, dueDate }),
    onSuccess: (r: any) => { toast.show(r?.message || 'صورتحساب صادر شد'); setIndiv(null); setIndivForm({}); qc.invalidateQueries({ queryKey: ['invoices'] }); },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error'),
  });
  const createS = useMutation({ mutationFn: financeApi.createScholarship, onSuccess: () => { toast.show('تخفیف ثبت شد'); setSOpen(false); setScholarshipForm({}); qc.invalidateQueries({ queryKey: ['scholarships'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  return (
    <>
      <div className="mb-4 flex justify-end gap-2">
        <Button size="sm" variant="secondary" onClick={() => setSOpen(true)}><Icon name="plus" size={15} />تخفیف/بورسیه</Button>
        <Button size="sm" onClick={() => { setFeeForm({}); setOpen(true); }}><Icon name="plus" size={15} />قلم شهریه</Button>
      </div>
      <Card className="mb-4 flex flex-wrap items-center gap-3 p-4">
        <span className="text-xs font-bold text-slate-500">صدور گروهی — سال تحصیلی:</span>
        <NumInput className="input w-28" value={issueYear} onChange={(e) => setIssueYear(Number(e.target.value))} />
        <span className="text-xs font-bold text-slate-500">سررسید:</span>
        <input type="date" className="input w-auto" value={dueDate} onChange={(e) => setDueDate(e.target.value)} />
      </Card>
      <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">قلم‌های شهریه</div>
          <table className="w-full text-right">
            <tbody>
              {(fees?.data ?? []).map((f) => (
                <tr key={f.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{f.title}</td>
                  <td className="px-4 py-3 text-xs text-slate-400">{f.Class?.className ?? 'همه کلاس‌ها'}{f.academicYear ? ` • ${f.academicYear.toLocaleString('fa-IR')}` : ''}</td>
                  <td className="num px-4 py-3 text-sm font-extrabold">{fmt(f.amount)}</td>
                  <td className="px-4 py-3 text-left">
                    <div className="flex gap-1">
                      <Button size="sm" variant="secondary" onClick={() => { setIndiv({ feeId: f.id, title: f.title }); setIndivForm({}); }}>صدور فردی</Button>
                      <Button size="sm" variant="secondary" onClick={() => generate.mutate(f.id)} loading={generate.isPending}>صدور برای همه</Button>
                    </div>
                  </td>
                </tr>
              ))}
              {(fees?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">قلمی تعریف نشده</td></tr>}
            </tbody>
          </table>
        </Card>
        <Card className="overflow-hidden">
          <div className="border-b border-slate-200 dark:border-white/10 p-4 font-extrabold">تخفیف‌ها و بورسیه‌ها</div>
          <table className="w-full text-right">
            <tbody>
              {(scholarships?.data ?? []).map((s) => (
                <tr key={s.id} className="border-b border-slate-100 dark:border-white/5 last:border-none">
                  <td className="px-4 py-3 text-sm font-bold">{s.title}</td>
                  <td className="px-4 py-3 text-xs text-slate-400">{s.Student ? `${s.Student.User?.firstName} ${s.Student.User?.lastName}` : 'عمومی'}</td>
                  <td className="num px-4 py-3 text-sm font-extrabold text-emerald-600">{s.type === 'percent' ? `${s.value.toLocaleString('fa-IR')} ٪` : fmt(s.value)}</td>
                </tr>
              ))}
              {(scholarships?.data ?? []).length === 0 && <tr><td className="p-10 text-center text-sm text-slate-400">تخفیفی تعریف نشده</td></tr>}
            </tbody>
          </table>
        </Card>
      </div>

      <Modal open={open} onClose={() => setOpen(false)} title="قلم شهریه جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">عنوان<input className="input mt-1.5" value={feeForm.title ?? ''} onChange={(e) => setFeeForm({ ...feeForm, title: e.target.value })} /></label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">مبلغ<NumInput className="input mt-1.5" value={feeForm.amount ?? ''} onChange={(e) => setFeeForm({ ...feeForm, amount: Number(e.target.value) })} /></label>
            <label className="block text-xs font-bold text-slate-500">سال تحصیلی<NumInput className="input mt-1.5" value={feeForm.academicYear ?? new Date().getFullYear()} onChange={(e) => setFeeForm({ ...feeForm, academicYear: Number(e.target.value) })} /></label>
            <label className="block text-xs font-bold text-slate-500">دوره
              <select className="input mt-1.5" value={feeForm.recurrence ?? 'yearly'} onChange={(e) => setFeeForm({ ...feeForm, recurrence: e.target.value })}>
                <option value="yearly">سالانه</option><option value="termly">ترمی</option><option value="monthly">ماهانه</option><option value="one_time">یک‌بار</option>
              </select></label>
            <label className="block text-xs font-bold text-slate-500">کلاس (خالی = همه)
              <select className="input mt-1.5" value={feeForm.classId ?? ''} onChange={(e) => setFeeForm({ ...feeForm, classId: e.target.value ? Number(e.target.value) : null })}>
                <option value="">همه کلاس‌ها</option>
                {(studentsQuery.data?.data ?? []).filter((s, i, arr) => arr.findIndex((x) => x.Class?.id === s.Class?.id) === i).map((s) => s.Class && <option key={s.Class.id} value={s.Class.id}>{s.Class.className}</option>)}
              </select></label>
          </div>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setOpen(false)}>انصراف</Button>
            <Button onClick={() => createFee.mutate(feeForm)} loading={createFee.isPending} disabled={!feeForm.title?.trim() || !feeForm.amount}>ثبت</Button>
          </div>
        </div>
      </Modal>

      <Modal open={sOpen} onClose={() => setSOpen(false)} title="تخفیف/بورسیه جدید">
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">عنوان<input className="input mt-1.5" value={scholarshipForm.title ?? ''} onChange={(e) => setScholarshipForm({ ...scholarshipForm, title: e.target.value })} /></label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">نوع
              <select className="input mt-1.5" value={scholarshipForm.type ?? 'percent'} onChange={(e) => setScholarshipForm({ ...scholarshipForm, type: e.target.value })}>
                <option value="percent">درصدی</option><option value="fixed">مبلغ ثابت</option>
              </select></label>
            <label className="block text-xs font-bold text-slate-500">مقدار<NumInput className="input mt-1.5" value={scholarshipForm.value ?? ''} onChange={(e) => setScholarshipForm({ ...scholarshipForm, value: Number(e.target.value) })} /></label>
          </div>
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز (خالی = عمومی)
            <select className="input mt-1.5" value={scholarshipForm.studentId ?? ''} onChange={(e) => setScholarshipForm({ ...scholarshipForm, studentId: e.target.value ? Number(e.target.value) : null })}>
              <option value="">عمومی</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName}</option>)}
            </select></label>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setSOpen(false)}>انصراف</Button>
            <Button onClick={() => createS.mutate(scholarshipForm)} loading={createS.isPending} disabled={!scholarshipForm.title?.trim() || !scholarshipForm.value}>ثبت</Button>
          </div>
        </div>
      </Modal>

      <Modal open={indiv !== null} onClose={() => setIndiv(null)} title={`صدور صورتحساب فردی — ${indiv?.title ?? ''}`}>
        <div className="space-y-4">
          <label className="block text-xs font-bold text-slate-500">دانش‌آموز<span className="text-red-500">*</span>
            <select className="input mt-1.5" value={indivForm.studentId ?? ''} onChange={(e) => setIndivForm({ ...indivForm, studentId: e.target.value ? Number(e.target.value) : '' })}>
              <option value="">انتخاب کنید</option>
              {(studentsQuery.data?.data ?? []).map((s) => <option key={s.id} value={s.id}>{s.User?.firstName} {s.User?.lastName} — {s.Class?.className}</option>)}
            </select></label>
          <div className="grid grid-cols-2 gap-3">
            <label className="block text-xs font-bold text-slate-500">سال تحصیلی<NumInput className="input mt-1.5" value={indivForm.academicYear ?? issueYear} onChange={(e) => setIndivForm({ ...indivForm, academicYear: Number(e.target.value) })} /></label>
            <label className="block text-xs font-bold text-slate-500">سررسید<input type="date" className="input mt-1.5" value={indivForm.dueDate ?? dueDate} onChange={(e) => setIndivForm({ ...indivForm, dueDate: e.target.value })} /></label>
          </div>
          <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
            <Button variant="secondary" onClick={() => setIndiv(null)}>انصراف</Button>
            <Button onClick={() => generateOne.mutate()} loading={generateOne.isPending} disabled={!indivForm.studentId}>صدور</Button>
          </div>
        </div>
      </Modal>
    </>
  );
}

export default function Finance() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const isAdmin = role === 'admin';
  const [tab, setTab] = useState(isAdmin ? 'dashboard' : 'invoices');
  return (
    <div>
      <PageHeader
        title="مدیریت مالی"
        subtitle={isAdmin ? 'درآمد، هزینه، صورتحساب، بودجه و گزارش‌های مالی' : 'صورتحساب‌ها و پرداخت‌های فرزندان'}
      />
      <Tabs
        tabs={[
          ...(isAdmin ? [{ key: 'dashboard', label: 'داشبورد' }] : []),
          { key: 'invoices', label: 'صورتحساب‌ها' },
          { key: 'payments', label: 'پرداخت‌ها' },
          ...(isAdmin ? [
            { key: 'expenses', label: 'هزینه‌ها' },
            { key: 'budgets', label: 'بودجه' },
            { key: 'fees', label: 'شهریه و تخفیف' },
          ] : []),
        ]}
        active={tab}
        onChange={setTab}
      />
      {tab === 'dashboard' && <DashboardTab />}
      {tab === 'invoices' && <InvoicesTab />}
      {tab === 'payments' && <PaymentsTab />}
      {tab === 'expenses' && <ExpensesTab />}
      {tab === 'budgets' && <BudgetsTab />}
      {tab === 'fees' && <FeesTab />}
    </div>
  );
}
