import { useQuery } from '@tanstack/react-query';
import { Card } from '@/components/ui/Card';
import { studentsApi } from '@/api/students';
import { teachersApi } from '@/api/teachers';
import { classesApi } from '@/api/classes';
import { useAppSelector } from '@/store/hooks';
import { faNum, yTickStyle, xTickStyle, tooltipStyle } from '@/utils/chart';
import { Skeleton } from '@/components/ui/Skeleton';
import { Icon, type IconName } from '@/components/icons/Icon';
import {
  ResponsiveContainer, LineChart, Line, XAxis, YAxis, CartesianGrid, Tooltip,
  BarChart, Bar,
} from 'recharts';

const ATT_TREND = [92, 94, 90, 95, 93, 96, 94, 97, 95, 93, 96, 98].map((v, i) => ({
  month: ['مهر', 'آبان', 'آذر', 'دی', 'بهمن', 'اسفند', 'فروردین', 'اردیبهشت', 'خرداد', 'تیر', 'مرداد', 'شهریور'][i],
  rate: v,
}));

function KpiCard({ label, value, icon, loading }: { label: string; value: string | number; icon: IconName; loading?: boolean }) {
  return (
    <Card className="p-5">
      <div className="mb-3 flex h-11 w-11 items-center justify-center rounded-lg bg-primary/8 text-primary dark:text-secondary">
        <Icon name={icon} size={20} />
      </div>
      {loading ? <Skeleton className="h-7 w-16" /> : <b className="num block text-2xl font-extrabold text-slate-800 dark:text-white">{value}</b>}
      <span className="text-xs font-semibold text-slate-400">{label}</span>
    </Card>
  );
}

export default function Dashboard() {
  const user = useAppSelector((s) => s.auth.user);

  const studentsQ = useQuery({ queryKey: ['students', 'count'], queryFn: () => studentsApi.list({ limit: 1 })
});
  const teachersQ = useQuery({ queryKey: ['teachers', 'count'], queryFn: () => teachersApi.list({ limit: 1 })
});
  const classesQ = useQuery({ queryKey: ['classes'], queryFn: classesApi.list
});

  return (
    <div>
      <div className="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">سلام {user?.firstName}،</h1>
          <p className="mt-1 text-sm text-slate-400">خلاصه‌ای از وضعیت مدرسه در نگاه اول</p>
        </div>
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
        <KpiCard label="دانش‌آموزان فعال" value={(studentsQ.data?.pagination.total ?? 0).toLocaleString('fa-IR')} icon="students" loading={studentsQ.isLoading} />
        <KpiCard label="معلمان" value={(teachersQ.data?.pagination.total ?? 0).toLocaleString('fa-IR')} icon="teachers" loading={teachersQ.isLoading} />
        <KpiCard label="کلاس‌های فعال" value={(classesQ.data?.data.length ?? 0).toLocaleString('fa-IR')} icon="classes" loading={classesQ.isLoading} />
        <KpiCard label="نرخ حضور امروز" value="۹۴٪" icon="attendance" />
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <Card className="p-5">
          <h3 className="mb-4 text-sm font-extrabold text-slate-700 dark:text-slate-100">روند حضور و غیاب (۱۲ ماه اخیر)</h3>
          <div className="h-56">
            <ResponsiveContainer width="100%" height="100%">
              <LineChart data={ATT_TREND}>
                <CartesianGrid strokeDasharray="3 3" stroke="rgba(148,163,184,.2)" />
                {/* textAnchor 'start': in RTL, 'end'-anchored Y ticks extend right over the plot — keep them in the axis gutter. preserveStartEnd stops the 12 Persian month labels from colliding on narrow widths. */}
                <XAxis dataKey="month" tick={xTickStyle} tickMargin={6} interval="preserveStartEnd" />
                <YAxis domain={[80, 100]} width={48} tickFormatter={faNum} tick={yTickStyle} />
                <Tooltip contentStyle={tooltipStyle} formatter={(v: any) => faNum(Number(v))} />
                <Line type="monotone" dataKey="rate" stroke="#2563EB" strokeWidth={2.5} dot={false} />
              </LineChart>
            </ResponsiveContainer>
          </div>
        </Card>

        <Card className="p-5">
          <h3 className="mb-4 text-sm font-extrabold text-slate-700 dark:text-slate-100">عملکرد کلاس‌ها</h3>
          <div className="h-56">
            <ResponsiveContainer width="100%" height="100%">
              <BarChart data={[{ n: '10A', v: 16.2 }, { n: '10B', v: 15.4 }, { n: '11A', v: 14.8 }, { n: '12A', v: 17.1 }]}>
                <CartesianGrid strokeDasharray="3 3" stroke="rgba(148,163,184,.2)" />
                <XAxis dataKey="n" tick={xTickStyle} tickMargin={6} />
                <YAxis domain={[0, 20]} width={48} tickFormatter={faNum} tick={yTickStyle} />
                <Tooltip contentStyle={tooltipStyle} formatter={(v: any) => faNum(Number(v))} />
                <Bar dataKey="v" fill="#10B981" radius={[4, 4, 0, 0]} />
              </BarChart>
            </ResponsiveContainer>
          </div>
        </Card>
      </div>
    </div>
  );
}
