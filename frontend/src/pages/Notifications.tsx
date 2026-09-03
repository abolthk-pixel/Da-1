import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { communicationsApi } from '@/api/communications';
import { Card } from '@/components/ui/Card';
import { Button } from '@/components/ui/Button';
import { EmptyState } from '@/components/ui/EmptyState';
import { Skeleton } from '@/components/ui/Skeleton';
import { Icon, type IconName } from '@/components/icons/Icon';
import { formatDateTime } from '@/utils/formatDateTime';

const TYPE_ICON: Record<string, IconName> = {
  grade_posted: 'grades',
  assignment_due: 'assignments',
  attendance_alert: 'attendance',
  message: 'communications',
  announcement: 'megaphone',
};
const TYPE_LABEL: Record<string, string> = {
  grade_posted: 'نمره',
  assignment_due: 'تکلیف',
  attendance_alert: 'حضور و غیاب',
  message: 'پیام',
  announcement: 'اطلاعیه',
};

export default function Notifications() {
  const qc = useQueryClient();
  const { data, isLoading } = useQuery({
    queryKey: ['notifications'],
    queryFn: communicationsApi.notifications,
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

  const markAllRead = async () => {
    const unread = notifications.filter((n: any) => !n.isRead);
    for (const n of unread) await communicationsApi.markNotificationRead(n.id);
    qc.invalidateQueries({ queryKey: ['notifications'] });
  };

  return (
    <div>
      <div className="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">همه‌ی اعلان‌ها</h1>
          <p className="mt-1 text-sm text-slate-400 num">{unreadCount.toLocaleString('fa-IR')} اعلان خوانده‌نشده از {notifications.length.toLocaleString('fa-IR')}</p>
        </div>
        {unreadCount > 0 && <Button variant="secondary" onClick={markAllRead}><Icon name="check" size={15} /> علامت‌گذاری همه به‌عنوان خوانده‌شده</Button>}
      </div>

      {isLoading ? (
        <div className="space-y-2">{Array.from({ length: 6 }).map((_, i) => <Skeleton key={i} className="h-16 rounded-xl" />)}</div>
      ) : notifications.length === 0 ? (
        <Card><EmptyState icon={<Icon name="bell" size={32} />} title="اعلانی وجود ندارد" /></Card>
      ) : (
        <Card className="divide-y divide-slate-100 dark:divide-white/5 overflow-hidden">
          {notifications.map((n: any) => (
            <button
              key={n.id}
              onClick={() => !n.isRead && markRead.mutate(n.id)}
              className={`flex w-full items-start gap-3 px-5 py-4 text-right transition-colors hover:bg-slate-50 dark:hover:bg-white/5 ${!n.isRead ? 'bg-secondary/5' : ''}`}
            >
              <span className="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary/8 text-primary dark:text-secondary">
                <Icon name={TYPE_ICON[n.type] ?? 'bell'} size={18} />
              </span>
              <span className="min-w-0 flex-1">
                <span className="flex items-center gap-2">
                  <b className="text-sm font-bold">{n.title}</b>
                  <span className="rounded-full bg-slate-100 dark:bg-white/10 px-2 py-0.5 text-[10px] font-bold text-slate-500">{TYPE_LABEL[n.type] ?? n.type}</span>
                </span>
                {n.message && <span className="mt-1 block text-xs text-slate-400">{n.message}</span>}
                <span className="num mt-1.5 block text-[11px] text-slate-300">{formatDateTime(n.createdAt)}</span>
              </span>
              {!n.isRead && <span className="mt-2 h-2 w-2 shrink-0 rounded-full bg-secondary" />}
            </button>
          ))}
        </Card>
      )}
    </div>
  );
}
