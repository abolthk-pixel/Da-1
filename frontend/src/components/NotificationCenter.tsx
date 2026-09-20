import { useEffect, useRef, useState } from 'react';
import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useNavigate } from 'react-router-dom';
import { communicationsApi } from '@/api/communications';
import { Icon } from '@/components/icons/Icon';
import { EmptyState } from '@/components/ui/EmptyState';
import { formatDateTime } from '@/utils/formatDateTime';
import clsx from 'clsx';

const TYPE_ICON: Record<string, 'grades' | 'assignments' | 'attendance' | 'communications' | 'megaphone'> = {
  grade_posted: 'grades',
  assignment_due: 'assignments',
  attendance_alert: 'attendance',
  message: 'communications',
  announcement: 'megaphone',
};

/**
 * Bell dropdown wired to real backend data. The panel is now always kept
 * in the DOM and its visibility toggled purely via CSS (opacity/scale/
 * pointer-events) instead of being conditionally mounted — that's what
 * makes BOTH the open and the close transitions actually animate; a
 * conditionally-mounted `{open && (...)}` element has no close animation
 * because React removes it from the DOM the instant `open` flips, before
 * any transition can run.
 */
export function NotificationCenter() {
  const [open, setOpen] = useState(false);
  const panelRef = useRef<HTMLDivElement>(null);
  const qc = useQueryClient();
  const navigate = useNavigate();

  const { data, isLoading } = useQuery({
    queryKey: ['notifications'],
    queryFn: communicationsApi.notifications,
    // Overrides the app-wide staleTime/refetchOnWindowFocus defaults
    // (30s stale, no refetch-on-focus) specifically for this query.
    // Real-time updates arrive over Socket.io (see useRealtimeNotifications)
    // which invalidates this query the instant a notification is created
    // or read; the polling below is only a fallback for when the socket
    // is disconnected, so open tabs still catch up within ~20s.
    staleTime: 0,
    refetchInterval: 20_000,
    refetchOnWindowFocus: true,
  });
  const notifications = (data as any)?.data ?? [];
  const unreadCount = notifications.filter((n: any) => !n.isRead).length;

  const markRead = useMutation({
    mutationFn: (id: number) => communicationsApi.markNotificationRead(id),
    onSuccess: () => qc.invalidateQueries({ queryKey: ['notifications'] }),
  });

  useEffect(() => {
    if (!open) return;
    const onClickOutside = (e: MouseEvent) => {
      if (panelRef.current && !panelRef.current.contains(e.target as Node)) setOpen(false);
    };
    const onEscape = (e: KeyboardEvent) => { if (e.key === 'Escape') setOpen(false); };
    document.addEventListener('mousedown', onClickOutside);
    document.addEventListener('keydown', onEscape);
    return () => {
      document.removeEventListener('mousedown', onClickOutside);
      document.removeEventListener('keydown', onEscape);
    };
  }, [open]);

  return (
    <div className="relative" ref={panelRef}>
      <button
        onClick={() => setOpen((v) => !v)}
        aria-label="اعلان‌ها"
        aria-expanded={open}
        className="relative h-10 w-10 rounded-lg border border-slate-200 dark:border-white/10 flex items-center justify-center text-slate-500"
      >
        <Icon name="bell" />
        {unreadCount > 0 && (
          <span className="absolute -top-1 -left-1 flex h-4 min-w-4 items-center justify-center rounded-full bg-secondary px-1 text-[9px] font-bold text-white num">
            {unreadCount > 9 ? '۹+' : unreadCount.toLocaleString('fa-IR')}
          </span>
        )}
      </button>

      <div
        role="menu"
        aria-hidden={!open}
        className={clsx(
          // Mobile: a fixed sheet pinned inside the viewport (the bell sits near
          // the left edge in the RTL topbar, so a left-anchored 320px dropdown
          // would spill past the right edge). sm+: classic dropdown under the bell.
          'fixed left-2 right-2 top-16 z-30 max-h-[70vh] overflow-y-auto rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#0B1120] shadow-e4',
          'sm:absolute sm:left-0 sm:right-auto sm:top-12 sm:w-80 sm:max-h-96',
          'origin-top-left transition-all duration-200 ease-out',
          open ? 'opacity-100 scale-100 translate-y-0 pointer-events-auto' : 'opacity-0 scale-95 -translate-y-1 pointer-events-none'
        )}
      >
        <div className="flex items-center justify-between border-b border-slate-100 dark:border-white/10 px-4 py-3">
          <b className="text-xs font-extrabold">اعلان‌ها</b>
          {unreadCount > 0 && <span className="num text-[11px] text-slate-400">{unreadCount.toLocaleString('fa-IR')} خوانده‌نشده</span>}
        </div>

        {isLoading ? null : notifications.length === 0 ? (
          <div className="p-2"><EmptyState icon={<Icon name="bell" size={26} />} title="اعلانی وجود ندارد" /></div>
        ) : (
          notifications.slice(0, 5).map((n: any) => (
            <button
              key={n.id}
              tabIndex={open ? 0 : -1}
              onClick={() => !n.isRead && markRead.mutate(n.id)}
              className={`flex w-full items-start gap-3 border-b border-slate-50 dark:border-white/5 px-4 py-3 text-right last:border-none hover:bg-slate-50 dark:hover:bg-white/5 ${!n.isRead ? 'bg-secondary/5' : ''}`}
            >
              <span className="mt-0.5 flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-primary/8 text-primary dark:text-secondary">
                <Icon name={TYPE_ICON[n.type] ?? 'bell'} size={15} />
              </span>
              <span className="min-w-0 flex-1">
                <b className="block text-xs font-bold">{n.title}</b>
                {n.message && <span className="mt-0.5 block truncate text-[11px] text-slate-400">{n.message}</span>}
                <span className="num mt-1 block text-[10px] text-slate-300">{formatDateTime(n.createdAt)}</span>
              </span>
              {!n.isRead && <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-secondary" />}
            </button>
          ))
        )}
        {notifications.length > 0 && (
          <button
            tabIndex={open ? 0 : -1}
            onClick={() => { setOpen(false); navigate('/notifications'); }}
            className="w-full border-t border-slate-100 dark:border-white/10 px-4 py-2.5 text-center text-[11px] font-bold text-secondary hover:bg-slate-50 dark:hover:bg-white/5"
          >
            مشاهده‌ی همه‌ی اعلان‌ها
          </button>
        )}
      </div>
    </div>
  );
}
