import { useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { formatDate } from '@/utils/formatDateTime';
import { classesApi } from '@/api/classes';
import { attendanceApi } from '@/api/attendance';
import { studentsApi } from '@/api/students';
import { meApi } from '@/api/me';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { EmptyState } from '@/components/ui/EmptyState';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { useStatusColors } from '@/hooks/useStatusColors';
import type { AttendanceRecord } from '@/types';
import clsx from 'clsx';

// Mirrors AttendanceRecord['status'] (the backend attendanceStatuses keys).
type Status = AttendanceRecord['status'];
// The Persian label for each ATTENDANCE RECORD comes from the backend
// (`r.statusLabel`). STATUS_OPTIONS is only the static UI chrome — the
// summary legend and the marking buttons, which iterate status KEYS, not
// records — and badge colors come from `useStatusColors().attendanceStatuses`.
const STATUS_OPTIONS: { value: Status; label: string }[] = [
  { value: 'present', label: 'حاضر' },
  { value: 'absent', label: 'غایب' },
  { value: 'leave', label: 'مرخصی' },
];
// Solid classes for the active marking button (UI chrome only — not a
// status→Badge-color map, so it stays local to this page).
const STATUS_ACTIVE_CLASS: Record<Status, string> = {
  present: 'bg-emerald-600 text-white',
  absent: 'bg-red-600 text-white',
  leave: 'bg-amber-500 text-white',
};

/** Read-only attendance history for the logged-in student. No marking
 * controls exist in this component at all — there is nothing to remove
 * or disable, the interactive marking UI is a structurally separate
 * component (Marker) only ever rendered for admin/teacher. */
function MyAttendance() {
  const { data, isLoading } = useQuery({ queryKey: ['me', 'attendance'], queryFn: meApi.attendance });
  const statuses = useStatusColors();
  const records = data?.data.records ?? [];
  const rate = data?.data.rate ?? 0;

  return (
    <div>
      <Card className="p-5 mb-4 flex items-center gap-4">
        <div className="flex h-14 w-14 items-center justify-center rounded-full text-sm font-extrabold num" style={{ background: `conic-gradient(#10B981 ${rate * 3.6}deg, rgba(148,163,184,.15) 0deg)` }}>
          <span className="flex h-10 w-10 items-center justify-center rounded-full bg-white dark:bg-[#0B1120]">{Math.round(rate).toLocaleString('fa-IR')}٪</span>
        </div>
        <div>
          <b className="block text-sm font-extrabold text-slate-800 dark:text-white">نرخ حضور کلی</b>
          <span className="text-xs text-slate-400">بر اساس {records.length.toLocaleString('fa-IR')} روز ثبت‌شده</span>
        </div>
      </Card>
      <Card className="max-h-[460px] overflow-y-auto p-3">
        {isLoading ? null : records.length === 0 ? (
          <EmptyState icon={<Icon name="attendance" size={32} />} title="سابقه‌ای ثبت نشده" />
        ) : records.map((r: any) => (
          <div key={r.id} className="mb-2 flex items-center justify-between rounded-lg bg-slate-50 dark:bg-white/5 px-3.5 py-2.5">
            <span className="num text-xs text-slate-500">{formatDate(r.attendanceDate)}</span>
            <Badge color={statuses.attendanceStatuses[r.status as Status] ?? 'gray'}>{r.statusLabel ?? r.status}</Badge>
          </div>
        ))}
      </Card>
    </div>
  );
}

function ParentAttendance() {
  const [childId, setChildId] = useState<number | ''>('');
  const statuses = useStatusColors();
  const childrenQuery = useQuery({ queryKey: ['me', 'children'], queryFn: meApi.children });
  const attQuery = useQuery({
    queryKey: ['studentAttendance', childId],
    queryFn: () => studentsApi.attendance(Number(childId)),
    enabled: !!childId, // only fetch once a child is actually selected
  });
  const records = (attQuery.data as any)?.data ?? [];

  return (
    <div>
      <Card className="p-5 mb-4">
        <label className="block text-xs font-bold text-slate-500">
          فرزند
          <select className="input mt-1.5" value={childId} onChange={(e) => setChildId(e.target.value ? Number(e.target.value) : '')}>
            <option value="">انتخاب کنید</option>
            {childrenQuery.data?.data.map((c) => <option key={c.id} value={c.id}>{c.User?.firstName} {c.User?.lastName}</option>)}
          </select>
        </label>
      </Card>
      <Card className="max-h-[460px] overflow-y-auto p-3">
        {!childId ? (
          <EmptyState icon={<Icon name="users" size={32} />} title="ابتدا فرزند خود را انتخاب کنید" />
        ) : records.length === 0 ? (
          <EmptyState icon={<Icon name="attendance" size={32} />} title="سابقه‌ای ثبت نشده" />
        ) : records.map((r: any) => (
          <div key={r.id} className="mb-2 flex items-center justify-between rounded-lg bg-slate-50 dark:bg-white/5 px-3.5 py-2.5">
            <span className="num text-xs text-slate-500">{formatDate(r.attendanceDate)}</span>
            <Badge color={statuses.attendanceStatuses[r.status as Status] ?? 'gray'}>{r.statusLabel ?? r.status}</Badge>
          </div>
        ))}
      </Card>
    </div>
  );
}

/** Interactive marking grid — rendered ONLY for admin/teacher. */
function Marker() {
  const toast = useToast();
  const qc = useQueryClient();
  const [classId, setClassId] = useState<number | ''>('');
  const [draft, setDraft] = useState<Record<number, Status>>({});
  const today = new Date().toISOString().slice(0, 10);

  const classesQuery = useQuery({ queryKey: ['classes'], queryFn: classesApi.list });
  const studentsQuery = useQuery({
    queryKey: ['classStudents', classId],
    queryFn: () => classesApi.students(Number(classId)),
    enabled: !!classId, // only fetch once a class is actually selected
  });

  const markMutation = useMutation({
    mutationFn: attendanceApi.mark,
    onSuccess: () => {
      toast.show('حضور و غیاب با موفقیت ثبت شد');
      qc.invalidateQueries({ queryKey: ['attendance'] });
    },
    onError: (err: any) => toast.show(err?.response?.data?.message || 'خطا در ثبت حضور و غیاب', 'error'),
  });

  const students = studentsQuery.data?.data ?? [];
  const counts = students.reduce(
    (acc, s) => { acc[draft[s.id] || 'present']++; return acc; },
    { present: 0, absent: 0, leave: 0 } as Record<Status, number>
  );

  function submit() {
    if (!classId) return toast.show('ابتدا یک کلاس انتخاب کنید', 'error');
    const entries = students.map((s) => ({ studentId: s.id, status: draft[s.id] || 'present' }));
    markMutation.mutate({ classId: Number(classId), attendanceDate: today, entries });
  }

  return (
    <>
      <div className="mb-5 flex justify-end"><Button onClick={submit} loading={markMutation.isPending}>ثبت نهایی</Button></div>
      <div className="grid grid-cols-1 lg:grid-cols-[280px_1fr] gap-4">
        <Card className="p-5 h-fit">
          <label className="block text-xs font-bold text-slate-500">
            کلاس
            <select className="input mt-1.5" value={classId} onChange={(e) => setClassId(e.target.value ? Number(e.target.value) : '')}>
              <option value="">انتخاب کنید</option>
              {classesQuery.data?.data.map((c) => <option key={c.id} value={c.id}>{c.className}</option>)}
            </select>
          </label>
          <div className="mt-4 space-y-2">
            {STATUS_OPTIONS.map((o) => (
              <div key={o.value} className="flex items-center justify-between rounded-lg bg-slate-50 dark:bg-white/5 px-3.5 py-2.5">
                <span className="text-xs font-bold">{o.label}</span>
                <span className="num text-sm font-extrabold">{counts[o.value].toLocaleString('fa-IR')}</span>
              </div>
            ))}
          </div>
        </Card>

        <Card className="max-h-[560px] overflow-y-auto p-3">
          {students.length === 0 && <EmptyState icon={<Icon name="classes" size={32} />} title="ابتدا یک کلاس انتخاب کنید" />}
          {students.map((s) => {
            const status = draft[s.id] || 'present';
            return (
              <div key={s.id} className="mb-2 flex items-center justify-between rounded-lg bg-slate-50 dark:bg-white/5 px-3.5 py-2.5">
                <div className="flex items-center gap-2.5">
                  <div className="flex h-8 w-8 items-center justify-center rounded-md bg-primary/80 text-[11px] font-bold text-white">
                    {(s.User?.firstName?.[0] || '')}
                  </div>
                  <b className="text-xs">{s.User?.firstName} {s.User?.lastName}</b>
                </div>
                <div className="flex gap-1 rounded-lg bg-white dark:bg-[#0B1120] p-1">
                  {STATUS_OPTIONS.map((o) => (
                    <button
                      key={o.value}
                      onClick={() => setDraft((d) => ({ ...d, [s.id]: o.value }))}
                      className={clsx('rounded-md px-2.5 py-1 text-[11px] font-bold transition-colors', status === o.value ? STATUS_ACTIVE_CLASS[o.value] : 'text-slate-400')}
                    >
                      {o.label}
                    </button>
                  ))}
                </div>
              </div>
            );
          })}
        </Card>
      </div>
    </>
  );
}

export default function Attendance() {
  const role = useAppSelector((s) => s.auth.user?.role);
  const canMark = role === 'admin' || role === 'teacher';

  return (
    <div>
      <div className="mb-5">
        <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">{canMark ? 'حضور و غیاب' : role === 'parent' ? 'حضور فرزندم' : 'حضور و غیاب من'}</h1>
        <p className="mt-1 text-sm text-slate-400">{canMark ? 'ثبت حضور امروز' : 'مشاهده‌ی سابقه — فقط قابل مشاهده است'}</p>
      </div>
      {canMark ? <Marker /> : role === 'parent' ? <ParentAttendance /> : <MyAttendance />}
    </div>
  );
}
