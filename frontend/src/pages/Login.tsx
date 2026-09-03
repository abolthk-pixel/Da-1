import { useState, type FormEvent } from 'react';
import { useNavigate, useLocation } from 'react-router-dom';
import { useMutation } from '@tanstack/react-query';
import { authApi } from '@/api/auth';
import { useAppDispatch } from '@/store/hooks';
import { setCredentials } from '@/store/authSlice';
import { Button } from '@/components/ui/Button';
import { useToast } from '@/components/ui/Toast';
import { Icon } from '@/components/icons/Icon';

export default function Login() {
  // Deliberately empty — never pre-fill credentials (even demo ones) on
  // a login form that ships to production.
  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [showPw, setShowPw] = useState(false);
  const dispatch = useAppDispatch();
  const navigate = useNavigate();
  const location = useLocation();
  const toast = useToast();

  const mutation = useMutation({
    mutationFn: authApi.login,
    onSuccess: (res) => {
      dispatch(setCredentials(res.data));
      toast.show(`خوش آمدید، ${res.data.user.firstName}`, 'success');
      const from = (location.state as any)?.from?.pathname || '/dashboard';
      navigate(from, { replace: true });
    },
    onError: (err: any) => {
      toast.show(err?.response?.data?.message || 'ورود ناموفق بود. اطلاعات را بررسی کنید.', 'error');
    },
  });

  const onSubmit = (e: FormEvent) => {
    e.preventDefault();
    mutation.mutate({ email, password });
  };

  return (
    <div className="flex min-h-screen items-stretch bg-[#F7F8FA] dark:bg-[#0B1120]">
      {/* Brand panel — flat navy, no gradients/blobs: calm and corporate */}
      <div className="hidden md:flex md:w-[42%] flex-col justify-between bg-primary p-12 text-white">
        <div className="flex items-center gap-3 text-lg font-extrabold">
          <span className="flex h-11 w-11 items-center justify-center rounded-lg bg-white/10">
            <Icon name="building" size={22} />
          </span>
          مدرسان
        </div>
        <div>
          <h2 className="text-2xl font-extrabold leading-relaxed">سامانه جامع مدیریت مدرسه</h2>
          <p className="mt-3 text-sm leading-8 text-white/70">
            مدیریت دانش‌آموزان، معلمان، نمرات و حضور و غیاب، با دسترسی امن و متناسب با نقش هر کاربر.
          </p>
          <ul className="mt-8 space-y-3 text-sm text-white/80">
            {['کنترل دسترسی نقش‌محور واقعی', 'گزارش‌گیری و تحلیل زنده', 'زیرساخت آماده‌ی اتصال به بک‌اند'].map((t) => (
              <li key={t} className="flex items-center gap-2.5">
                <Icon name="check" size={16} className="text-accent" />
                {t}
              </li>
            ))}
          </ul>
        </div>
        <div className="text-xs text-white/50">نسخه‌ی نمایشی — به بک‌اند واقعی متصل می‌شود.</div>
      </div>

      <div className="flex flex-1 items-center justify-center p-6 sm:p-10">
        <form onSubmit={onSubmit} className="w-full max-w-sm">
          <h1 className="text-xl font-extrabold text-slate-800 dark:text-white">ورود به سامانه</h1>
          <p className="mt-1 mb-7 text-sm text-slate-400">اطلاعات حساب خود را وارد کنید.</p>

          <label htmlFor="email" className="mb-1.5 block text-xs font-bold text-slate-500">ایمیل</label>
          <input
            id="email" type="email" required autoComplete="username" value={email}
            onChange={(e) => setEmail(e.target.value)}
            className="input mb-4"
          />

          <label htmlFor="password" className="mb-1.5 block text-xs font-bold text-slate-500">رمز عبور</label>
          <div className="relative mb-2">
            <input
              id="password" type={showPw ? 'text' : 'password'} required autoComplete="current-password" value={password}
              onChange={(e) => setPassword(e.target.value)}
              className="input pl-10"
            />
            <button
              type="button" onClick={() => setShowPw((v) => !v)}
              aria-label={showPw ? 'پنهان کردن رمز عبور' : 'نمایش رمز عبور'}
              className="absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"
            >
              <Icon name="eye" size={18} />
            </button>
          </div>

          <Button type="submit" loading={mutation.isPending} className="mt-4 w-full">ورود به سامانه</Button>

          <p className="mt-4 text-center text-[11px] text-slate-400">
            حساب نمونه: admin@madresan.ir / Admin@12345
          </p>
        </form>
      </div>
    </div>
  );
}
