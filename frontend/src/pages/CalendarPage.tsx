import { useMemo, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { calendarApi } from '@/api/calendar';
import { PageHeader } from '@/components/ui/PageHeader';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { Badge } from '@/components/ui/Badge';
import { Modal } from '@/components/ui/Modal';
import { ConfirmDialog } from '@/components/ui/ConfirmDialog';
import { EmptyState } from '@/components/ui/EmptyState';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';
import { useAppSelector } from '@/store/hooks';
import { useLookupLabels } from '@/hooks/useLabels';
import type { Room, SchoolEvent } from '@/types';
import clsx from 'clsx';

// Accent color per event type — a UI concern, so it stays client-side while
// the Persian type names come from the backend lookup (calendarEventTypes).
const EVENT_TYPE_COLOR: Record<string, string> = {
  general: '#2563EB',
  class: '#10B981',
  exam: '#EF4444',
  meeting: '#8B5CF6',
  holiday: '#F59E0B',
  deadline: '#EC4899',
  assignment: '#14B8A6',
};

const WEEK_DAYS = ['ش', 'ی', 'د', 'س', 'چ', 'پ', 'ج'];

function startOfMonth(d: Date) {
  return new Date(d.getFullYear(), d.getMonth(), 1);
}

function buildMonthGrid(date: Date) {
  const first = startOfMonth(date);
  // Saturday-first (Iran): JS getDay(): 0=Sun..6=Sat → shift so Sat=0
  const lead = (first.getDay() + 1) % 7;
  const daysInMonth = new Date(date.getFullYear(), date.getMonth() + 1, 0).getDate();
  const cells: (Date | null)[] = [];
  for (let i = 0; i < lead; i++) cells.push(null);
  for (let d = 1; d <= daysInMonth; d++) cells.push(new Date(date.getFullYear(), date.getMonth(), d));
  while (cells.length % 7 !== 0) cells.push(null);
  return cells;
}

function sameDay(a: Date, b: Date) {
  return a.getFullYear() === b.getFullYear() && a.getMonth() === b.getMonth() && a.getDate() === b.getDate();
}

function EventForm({ event, onClose }: { event: SchoolEvent | null; onClose: () => void }) {
  const toast = useToast();
  const qc = useQueryClient();
  const labels = useLookupLabels();
  const { data: rooms } = useQuery({ queryKey: ['rooms'], queryFn: calendarApi.rooms });
  const [form, setForm] = useState<any>({
    title: event?.title ?? '',
    eventType: event?.eventType ?? 'general',
    startAt: event?.startAt ?? '',
    endAt: event?.endAt ?? '',
    allDay: event?.allDay ?? false,
    location: event?.location ?? '',
    roomId: event?.roomId ?? '',
    color: event?.color ?? '',
    description: event?.description ?? '',
  });

  const save = useMutation({
    mutationFn: () => {
      const payload = {
        ...form,
        roomId: form.roomId ? Number(form.roomId) : null,
        color: form.color || EVENT_TYPE_COLOR[form.eventType] || '#2563EB',
      };
      return event ? calendarApi.updateEvent(event.id, payload) : calendarApi.createEvent(payload);
    },
    onSuccess: () => {
      toast.show(event ? 'رویداد به‌روزرسانی شد' : 'رویداد ثبت شد');
      qc.invalidateQueries({ queryKey: ['events'] });
      onClose();
    },
    onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا در ثبت رویداد', 'error'),
  });

  return (
    <Modal open onClose={onClose} title={event ? 'ویرایش رویداد' : 'رویداد جدید'}>
      <div className="space-y-4">
        <label className="block text-xs font-bold text-slate-500">عنوان<span className="text-red-500">*</span><input className="input mt-1.5" value={form.title} onChange={(e) => setForm({ ...form, title: e.target.value })} /></label>
        <div className="grid grid-cols-2 gap-3">
          <label className="block text-xs font-bold text-slate-500">نوع
            <select className="input mt-1.5" value={form.eventType} onChange={(e) => setForm({ ...form, eventType: e.target.value })}>
              {Object.entries(labels?.calendarEventTypes ?? {}).map(([v, l]) => <option key={v} value={v}>{l}</option>)}
            </select></label>
          <label className="block text-xs font-bold text-slate-500">اتاق
            <select className="input mt-1.5" value={form.roomId} onChange={(e) => setForm({ ...form, roomId: e.target.value })}>
              <option value="">بدون اتاق</option>
              {(rooms?.data ?? []).map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
            </select></label>
        </div>
        <div className="grid grid-cols-2 gap-3">
          <label className="block text-xs font-bold text-slate-500">شروع<input type="datetime-local" className="input mt-1.5" value={form.startAt} onChange={(e) => setForm({ ...form, startAt: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">پایان<input type="datetime-local" className="input mt-1.5" value={form.endAt} onChange={(e) => setForm({ ...form, endAt: e.target.value })} /></label>
        </div>
        <div className="grid grid-cols-2 gap-3">
          <label className="block text-xs font-bold text-slate-500">مکان<input className="input mt-1.5" value={form.location} onChange={(e) => setForm({ ...form, location: e.target.value })} /></label>
          <label className="block text-xs font-bold text-slate-500">رنگ<input type="color" className="input mt-1.5 h-10" value={form.color || '#2563EB'} onChange={(e) => setForm({ ...form, color: e.target.value })} /></label>
        </div>
        <label className="block text-xs font-bold text-slate-500">توضیحات<textarea className="input mt-1.5" rows={2} value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} /></label>
        <label className="flex items-center gap-2 text-xs font-bold text-slate-500">
          <input type="checkbox" className="h-4 w-4" checked={form.allDay} onChange={(e) => setForm({ ...form, allDay: e.target.checked })} />تمام‌روز
        </label>
        <div className="flex justify-end gap-2 border-t border-slate-200 dark:border-white/10 pt-4">
          <Button variant="secondary" onClick={onClose}>انصراف</Button>
          <Button onClick={() => save.mutate()} loading={save.isPending} disabled={!form.title.trim() || !form.startAt}>ذخیره</Button>
        </div>
      </div>
    </Modal>
  );
}

export default function CalendarPage() {
  const toast = useToast();
  const qc = useQueryClient();
  const role = useAppSelector((s) => s.auth.user?.role);
  const labels = useLookupLabels();
  const canEdit = role === 'admin' || role === 'teacher';
  const [today] = useState(new Date());
  const [cursor, setCursor] = useState(new Date());
  const [view, setView] = useState<'month' | 'agenda'>('month');
  const [editing, setEditing] = useState<SchoolEvent | 'new' | null>(null);
  const [delId, setDelId] = useState<number | null>(null);
  const [roomsOpen, setRoomsOpen] = useState(false);

  const range = useMemo(() => {
    const start = new Date(cursor.getFullYear(), cursor.getMonth(), 1);
    const end = new Date(cursor.getFullYear(), cursor.getMonth() + 1, 0);
    return { start: start.toISOString(), end: end.toISOString() };
  }, [cursor]);

  const { data: events } = useQuery({
    queryKey: ['events', range.start.slice(0, 10)],
    queryFn: () => calendarApi.events({ start: range.start, end: range.end }),
  });
  const { data: rooms } = useQuery({ queryKey: ['rooms'], queryFn: calendarApi.rooms });

  const remove = useMutation({ mutationFn: calendarApi.deleteEvent, onSuccess: () => { toast.show('رویداد حذف شد'); setDelId(null); qc.invalidateQueries({ queryKey: ['events'] }); }, onError: (e: any) => toast.show(e?.response?.data?.message || 'خطا', 'error') });

  const allEvents = events?.data ?? [];
  const cells = buildMonthGrid(cursor);
  const monthLabel = cursor.toLocaleDateString('fa-IR', { month: 'long', year: 'numeric' });
  const agenda = [...allEvents].sort((a, b) => new Date(a.startAt).getTime() - new Date(b.startAt).getTime());

  function moveMonth(delta: number) {
    setCursor((c) => new Date(c.getFullYear(), c.getMonth() + delta, 1));
  }

  return (
    <div>
      <PageHeader
        title="تقویم و رویدادها"
        subtitle="برنامه هفتگی، جلسات، آزمون‌ها، تعطیلات و مهلت‌ها"
        actions={
          canEdit && (
            <div className="flex gap-2">
              <Button size="sm" variant="secondary" onClick={() => setRoomsOpen(true)}><Icon name="building" size={15} />اتاق‌ها</Button>
              <Button size="sm" onClick={() => setEditing('new')}><Icon name="plus" size={15} />رویداد</Button>
            </div>
          )
        }
      />

      <Card className="mb-4 flex flex-wrap items-center justify-between gap-2 p-3">
        <div className="flex items-center gap-1">
          <Button size="sm" variant="ghost" onClick={() => moveMonth(-1)}><Icon name="chevronRight" size={16} /></Button>
          <Button size="sm" variant="secondary" onClick={() => setCursor(today)}>امروز</Button>
          <Button size="sm" variant="ghost" onClick={() => moveMonth(1)}><Icon name="chevronLeft" size={16} /></Button>
          <span className="mr-2 text-sm font-extrabold">{monthLabel}</span>
        </div>
        <div className="flex gap-1 rounded-lg bg-slate-100 p-1 dark:bg-white/5">
          {([['month', 'ماه'], ['agenda', 'فهرست']] as const).map(([k, l]) => (
            <button key={k} onClick={() => setView(k)} className={clsx('rounded-md px-3 py-1 text-xs font-bold', view === k ? 'bg-white text-primary shadow-e1 dark:bg-slate-700' : 'text-slate-500')}>{l}</button>
          ))}
        </div>
      </Card>

      {view === 'month' ? (
        <Card className="overflow-hidden">
          <div className="grid grid-cols-7 border-b border-slate-200 dark:border-white/10">
            {WEEK_DAYS.map((d) => <div key={d} className="py-2 text-center text-[11px] font-bold text-slate-400">{d}</div>)}
          </div>
          <div className="grid grid-cols-7">
            {cells.map((cell, i) => {
              if (!cell) return <div key={i} className="min-h-24 border-b border-l border-slate-100 dark:border-white/5 bg-slate-50/50 dark:bg-white/[0.02]" />;
              const dayEvents = allEvents.filter((e) => sameDay(new Date(e.startAt), cell));
              const isToday = sameDay(cell, today);
              return (
                <div key={i} className={clsx('min-h-24 border-b border-l border-slate-100 p-1.5 dark:border-white/5', isToday && 'bg-secondary/5')}>
                  <span className={clsx('num flex h-6 w-6 items-center justify-center rounded-lg text-xs font-bold', isToday ? 'bg-secondary text-white' : 'text-slate-500')}>
                    {cell.getDate().toLocaleString('fa-IR')}
                  </span>
                  <div className="mt-1 space-y-1">
                    {dayEvents.slice(0, 3).map((e) => {
                      const dotColor = e.color || EVENT_TYPE_COLOR[e.eventType] || '#2563EB';
                      return (
                        <button key={e.id} onClick={() => canEdit && setEditing(e)} className="block w-full truncate rounded-md px-1.5 py-0.5 text-left text-[10px] font-bold text-white" style={{ backgroundColor: dotColor }} title={e.title}>
                          {e.title}
                        </button>
                      );
                    })}
                    {dayEvents.length > 3 && <p className="num px-1 text-[10px] text-slate-400">+{(dayEvents.length - 3).toLocaleString('fa-IR')} مورد</p>}
                  </div>
                </div>
              );
            })}
          </div>
        </Card>
      ) : (
        <div className="space-y-3">
          {agenda.length === 0 ? (
            <Card><EmptyState icon={<Icon name="calendar" size={32} />} title="رویدادی در این ماه نیست" /></Card>
          ) : (
            agenda.map((e) => {
              const typeColor = EVENT_TYPE_COLOR[e.eventType] || '#2563EB';
              const typeLabel = labels?.calendarEventTypes[e.eventType] ?? e.eventType;
              return (
                <Card key={e.id} className="flex flex-wrap items-center gap-3 p-4">
                  <span className="h-10 w-1.5 rounded-full" style={{ backgroundColor: e.color || typeColor }} />
                  <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                      <h3 className="text-sm font-extrabold">{e.title}</h3>
                      <Badge color="gray">{typeLabel}</Badge>
                    </div>
                    <p className="mt-0.5 text-xs text-slate-400">
                      {new Date(e.startAt).toLocaleDateString('fa-IR', { day: 'numeric', month: 'long' })} • {new Date(e.startAt).toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' })}
                      {e.Room ? ` • ${e.Room.name}` : ''} {e.location ? ` • ${e.location}` : ''}
                    </p>
                  </div>
                  {canEdit && (
                    <div className="flex gap-1">
                      <Button size="sm" variant="ghost" onClick={() => setEditing(e)}><Icon name="edit" size={14} /></Button>
                      <Button size="sm" variant="ghost" onClick={() => setDelId(e.id)}><Icon name="trash" size={14} /></Button>
                    </div>
                  )}
                </Card>
              );
            })
          )}
        </div>
      )}

      {editing && <EventForm event={editing === 'new' ? null : editing} onClose={() => setEditing(null)} />}

      <Modal open={roomsOpen} onClose={() => setRoomsOpen(false)} title="اتاق‌ها">
        <div className="space-y-2">
          {(rooms?.data ?? []).map((r) => (
            <div key={r.id} className="flex items-center justify-between rounded-xl border border-slate-200 dark:border-white/10 px-3 py-2.5 text-sm">
              <div><b>{r.name}</b><p className="num text-xs text-slate-400">{r.location || '—'} • ظرفیت {r.capacity.toLocaleString('fa-IR')}</p></div>
              <Badge color={r.isActive ? 'green' : 'gray'}>{r.isActive ? 'فعال' : 'غیرفعال'}</Badge>
            </div>
          ))}
          {(rooms?.data ?? []).length === 0 && <EmptyState title="اتاقی تعریف نشده" />}
        </div>
      </Modal>

      <ConfirmDialog open={delId !== null} title="حذف رویداد" description="این رویداد از تقویم حذف خواهد شد." confirmLabel="حذف" danger loading={remove.isPending} onConfirm={() => delId && remove.mutate(delId)} onCancel={() => setDelId(null)} />
    </div>
  );
}
