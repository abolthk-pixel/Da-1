import { Link } from 'react-router-dom';
import { Icon } from '@/components/icons/Icon';

export default function NotFound() {
  return (
    <div className="flex min-h-screen flex-col items-center justify-center gap-3 bg-[#F7F8FA] dark:bg-[#0B1120] p-6 text-center">
      <span className="flex h-16 w-16 items-center justify-center rounded-xl bg-primary/8 text-primary dark:text-secondary">
        <Icon name="search" size={28} />
      </span>
      <h1 className="text-lg font-extrabold text-slate-800 dark:text-white">صفحه یافت نشد</h1>
      <Link to="/dashboard" className="text-sm font-bold text-secondary">بازگشت به داشبورد</Link>
    </div>
  );
}
