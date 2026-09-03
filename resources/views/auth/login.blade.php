<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>ورود | مدرسان</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-surface-light p-4">
    <div class="animate-fade-up w-full max-w-md">
        {{-- brand --}}
        <div class="mb-8 flex flex-col items-center gap-3">
            <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-primary text-white shadow-e3">
                <svg viewBox="0 0 24 24" class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 1 8l11 5 9-4.09V17h2V8L12 3ZM5 13.18v3.64L12 20l7-3.18v-3.64L12 16l-7-2.82Z"/></svg>
            </span>
            <div class="text-center">
                <div class="text-xl font-extrabold text-primary">{{ $settings['school_name'] ?? 'دبیرستان فرزانگان' }}</div>
                <div class="mt-1 text-sm text-slate-400">برای ورود به سامانه، اطلاعات حساب خود را وارد کنید</div>
            </div>
        </div>

        <div class="card p-6 shadow-e3">
            @if ($errors->any())
                <div class="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-600">
                    {{ $errors->first() }}
                </div>
            @endif
            <form method="POST" action="/login" class="space-y-4">
                @csrf
                <div>
                    <label class="mb-1.5 block text-xs font-bold text-slate-500">ایمیل</label>
                    <input type="email" name="email" required autofocus value="{{ old('email') }}"
                           placeholder="you@school.ir" class="input" />
                </div>
                <div>
                    <label class="mb-1.5 block text-xs font-bold text-slate-500">رمز عبور</label>
                    <input type="password" name="password" required placeholder="••••••••" class="input" />
                </div>
                <button type="submit" class="btn-primary w-full !py-3">ورود به سامانه</button>
            </form>
        </div>

        <p class="mt-6 text-center text-xs text-slate-400">
            حساب کاربری ندارید؟ با مدیر مدرسه تماس بگیرید.
        </p>
    </div>
</body>
</html>
