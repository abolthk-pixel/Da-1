@php
    $nav = [
        'اصلی' => [
            ['label' => 'داشبورد', 'icon' => 'dashboard', 'to' => '/dashboard'],
            ['label' => 'دانش‌آموزان', 'icon' => 'students', 'to' => '/students'],
            ['label' => 'معلمان', 'icon' => 'teachers', 'to' => '/teachers'],
            ['label' => 'کلاس‌ها', 'icon' => 'classes', 'to' => '/classes'],
            ['label' => 'دروس', 'icon' => 'subjects', 'to' => '/subjects'],
        ],
        'آموزش' => [
            ['label' => 'نمرات', 'icon' => 'grades', 'to' => '/grades'],
            ['label' => 'حضور و غیاب', 'icon' => 'attendance', 'to' => '/attendance'],
            ['label' => 'تکالیف', 'icon' => 'assignments', 'to' => '/assignments'],
            ['label' => 'آزمون‌ها', 'icon' => 'exam', 'to' => '/exams'],
        ],
        'تعامل' => [
            ['label' => 'پیام‌رسان', 'icon' => 'communications', 'to' => '/messenger'],
            ['label' => 'اطلاعیه‌ها', 'icon' => 'megaphone', 'to' => '/communications'],
            ['label' => 'افتخارات', 'icon' => 'award', 'to' => '/achievements'],
            ['label' => 'والدین', 'icon' => 'parent', 'to' => '/parents'],
        ],
        'محتوا' => [
            ['label' => 'مرکز دانش', 'icon' => 'article', 'to' => '/articles'],
            ['label' => 'گالری', 'icon' => 'gallery', 'to' => '/gallery'],
            ['label' => 'تقویم', 'icon' => 'calendar', 'to' => '/calendar'],
        ],
        'مدیریت' => [
            ['label' => 'مالی', 'icon' => 'finance', 'to' => '/finance'],
            ['label' => 'کتابخانه', 'icon' => 'book', 'to' => '/library'],
            ['label' => 'سرویس مدرسه', 'icon' => 'bus', 'to' => '/transport'],
            ['label' => 'فایل‌ها', 'icon' => 'files', 'to' => '/files'],
            ['label' => 'گزارش‌ها', 'icon' => 'reports', 'to' => '/reports'],
        ],
        'سیستم' => [
            ['label' => 'تنظیمات', 'icon' => 'settings', 'to' => '/settings'],
        ],
    ];

    // Lucide-style 24x24 stroke paths, identical to the React icon set
    $icons = [
        'dashboard' => 'M3 13h8V3H3v10Zm0 8h8v-6H3v6Zm10 0h8V11h-8v10Zm0-18v6h8V3h-8Z',
        'students' => 'M12 3 1 8l11 5 9-4.09V17h2V8L12 3ZM5 13.18v3.64L12 20l7-3.18v-3.64L12 16l-7-2.82Z',
        'teachers' => 'M12 12a4.5 4.5 0 1 0 0-9 4.5 4.5 0 0 0 0 9ZM4 21v-1.2c0-3.09 3.58-5.8 8-5.8s8 2.71 8 5.8V21',
        'classes' => 'M3.5 4.5h17v13h-17zM8 20.5h8M12 17.5v3',
        'subjects' => 'M4.5 19V5a2.5 2.5 0 0 1 2.5-2.5h12.5V19H7A2.5 2.5 0 0 0 4.5 21.5',
        'grades' => 'm9 11 3 3 8.5-8.5M20.5 12v7a2 2 0 0 1-2 2H5.5a2 2 0 0 1-2-2V5.5a2 2 0 0 1 2-2H15',
        'attendance' => 'M3.5 4.5h17v16h-17zM16 2.5v4M8 2.5v4M3.5 10.5h17M9 16l2 2 4-4',
        'assignments' => 'M14 2.5H7A2.5 2.5 0 0 0 4.5 5v14A2.5 2.5 0 0 0 7 21.5h10a2.5 2.5 0 0 0 2.5-2.5V8.5L14 2.5ZM14 2.5v6h6M8.5 13h7M8.5 17h7',
        'exam' => 'M7.5 3.5h9a2 2 0 0 1 2 2v15l-6.5-3-6.5 3v-15a2 2 0 0 1 2-2ZM9.5 8.5h5M9.5 12h5',
        'communications' => 'M20.5 15a2 2 0 0 1-2 2H8l-4 4V6a2 2 0 0 1 2-2h12.5a2 2 0 0 1 2 2Z',
        'megaphone' => 'M3 10v4h3.5L15.5 19.5V4.5L6.5 9H3Z M5 14v3.5a1.5 1.5 0 0 0 3 0V14 M18.5 8.5a5 5 0 0 1 0 7',
        'award' => 'M12 14.5a6 6 0 1 0 0-12 6 6 0 0 0 0 12ZM15.4 19.5 17 22l-5-3-5 3 1.6-4.5',
        'parent' => 'M12 12a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM4 21v-1.5c0-2.5 2-4.5 4.5-4.5h7c2.5 0 4.5 2 4.5 4.5V21M17.5 5.5a2.5 2.5 0 1 1 0-5 2.5 2.5 0 0 1 0 5ZM17.5 9a5 5 0 0 1 3 1.5',
        'article' => 'M5 3.5h11l3.5 3.5v13.5a1 1 0 0 1-1 1H5a1 1 0 0 1-1-1v-16a1 1 0 0 1 1-1ZM16 3.5v3.5h3.5M8 11h8M8 14.5h8M8 8h3',
        'gallery' => 'M3.5 4.5h17v15h-17zM3.5 16l4.5-4.5 3.5 3.5 4-4 5 5M16 8.5h.01',
        'calendar' => 'M3.5 4.5h17v16h-17zM16 2.5v4M8 2.5v4M3.5 10.5h17M8 14.5h.01M12 14.5h.01M16 14.5h.01',
        'finance' => 'M2.5 6.5h19v11h-19zM6.5 10.5h3M14.5 10.5h3M12 14.5a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5Z',
        'book' => 'M4.5 19.5A2.5 2.5 0 0 1 7 17h13.5V4a1 1 0 0 0-1-1H7a2.5 2.5 0 0 0-2.5 2.5Z',
        'bus' => 'M3.5 7.5A2.5 2.5 0 0 1 6 5h12a2.5 2.5 0 0 1 2.5 2.5V16a2 2 0 0 1-2 2h-1v2h-2.5v-2h-6v2H6.5v-2h-1a2 2 0 0 1-2-2ZM6 13h12M6 13v-3h12v3M7.5 16.5h.01M16.5 16.5h.01',
        'files' => 'M3.5 5.5A2 2 0 0 1 5.5 3.5h5l2 2.5h6a2 2 0 0 1 2 2v11a1.5 1.5 0 0 1-1.5 1.5h-14A1.5 1.5 0 0 1 3.5 19Z',
        'reports' => 'M3.5 3.5v17h17M8 17.5V10M12.5 17.5V6M17 17.5v-4',
        'settings' => 'M12 15.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 1 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 1 1-2.83-2.83l.06-.06A1.65 1.65 0 0 0 4.68 15a1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 1 1 2.83-2.83l.06.06A1.65 1.65 0 0 0 9 4.6a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 1 1 2.83 2.83l-.06.06A1.65 1.65 0 0 0 19.4 9c.14.36.35.68.62.96',
    ];
    $current = request()->path();
    $user = \Illuminate\Support\Facades\Session::get('web_user');
    $roleLabel = ['admin' => 'مدیر ارشد', 'teacher' => 'معلم', 'student' => 'دانش‌آموز'][$user['role'] ?? 'admin'] ?? $user['role'] ?? '';
    $initial = mb_substr(($user['firstName'] ?? 'م'), 0, 1);
@endphp
<!DOCTYPE html>
<html lang="fa" dir="rtl" class="scroll-smooth">
<head>
    <meta charset="UTF-8" />
    <meta name="viewport" content="width=device-width, initial-scale=1.0" />
    <title>@yield('title', 'مدرسان | سامانه مدیریت مدرسه')</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <meta name="web-token" content="{{ \Illuminate\Support\Facades\Session::get('web_token') }}">
</head>
<body class="min-h-screen bg-surface-light">
    <div class="flex min-h-screen">

        {{-- ============ Sidebar ============ --}}
        <aside id="sidebar" aria-label="منوی اصلی"
            class="fixed inset-y-0 right-0 z-40 flex w-[264px] flex-col border-l border-slate-200/70 bg-white px-3 py-5 shadow-e1 transition-transform duration-200 max-lg:-translate-x-full max-lg:translate-x-0 max-lg:border-r">
            <div class="mb-6 flex items-center gap-2.5 px-2">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-primary text-white">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icons['students'] }}"/></svg>
                </span>
                <div class="min-w-0">
                    <div class="truncate text-sm font-extrabold text-primary">{{ $settings['school_name'] ?? 'دبیرستان فرزانگان' }}</div>
                    <div class="truncate text-[11px] text-slate-400">سامانه مدیریت مدرسه</div>
                </div>
            </div>

            <nav class="scroll-thin flex-1 space-y-1 overflow-y-auto px-1">
                @foreach ($nav as $section => $items)
                    <div class="mt-4 mb-1.5 px-2 text-[10px] font-bold uppercase tracking-wide text-slate-400">{{ $section }}</div>
                    @foreach ($items as $item)
                        @php
                            $active = $current === trim($item['to'], '/') || str_starts_with($current, trim($item['to'], '/').'/');
                        @endphp
                        <a href="{{ $item['to'] }}"
                           class="flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm font-semibold transition-colors {{ $active ? 'bg-primary/8 text-primary' : 'text-slate-500 hover:bg-slate-100 hover:text-primary' }}">
                            <svg viewBox="0 0 24 24" class="h-[18px] w-[18px] shrink-0 {{ $active ? 'text-secondary' : 'text-slate-400' }}" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icons[$item['icon']] }}"/></svg>
                            <span class="truncate">{{ $item['label'] }}</span>
                            @if ($active)
                                <span class="mr-auto h-1.5 w-1.5 rounded-full bg-secondary"></span>
                            @endif
                        </a>
                    @endforeach
                @endforeach
            </nav>
        </aside>

        {{-- overlay for mobile sidebar --}}
        <div id="sidebar-overlay" class="fixed inset-0 z-30 hidden bg-black/30 backdrop-blur-sm"></div>

        {{-- ============ Main column ============ --}}
        <div class="flex min-h-screen w-full flex-1 flex-col lg:pr-[264px]">
            {{-- topbar --}}
            <header class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200/70 bg-white/90 px-4 backdrop-blur-md lg:px-6">
                <button id="menu-toggle" aria-label="باز کردن منو" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </button>
                <div class="flex flex-1 items-center gap-2">
                    <span class="hidden text-sm text-slate-400 sm:block">جست‌وجوی سراسری…</span>
                    <kbd class="hidden rounded-md border border-slate-200 bg-surface-light px-1.5 py-0.5 text-[10px] text-slate-400 sm:block">Ctrl K</kbd>
                </div>
                <button id="theme-toggle" aria-label="تغییر حالت روشن/تاریک" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>
                </button>
                <button aria-label="اعلان‌ها" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M18 8a6 6 0 1 0-12 0c0 7-3 9-3 9h18s-3-2-3-9M13.7 21a2 2 0 0 1-3.4 0"/></svg>
                </button>
                <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white py-1.5 pl-3 pr-1.5">
                    <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-secondary text-xs font-extrabold text-white">{{ $initial }}</span>
                    <div class="hidden sm:block">
                        <div class="text-xs font-bold text-primary">{{ ($user['firstName'] ?? '').' '.($user['lastName'] ?? '') }}</div>
                        <div class="text-[10px] text-slate-400">{{ $roleLabel }}</div>
                    </div>
                </div>
                <a href="/logout" aria-label="خروج از حساب" class="rounded-lg p-2 text-slate-400 hover:bg-red-50 hover:text-red-500">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                </a>
            </header>

            {{-- page content --}}
            <main class="flex-1 p-4 lg:p-6">
                @yield('content')
            </main>
        </div>
    </div>

    <script>
        // mobile sidebar
        const toggle = document.getElementById('menu-toggle');
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('sidebar-overlay');
        if (toggle && sidebar && overlay) {
            const open = () => { sidebar.classList.remove('max-lg:-translate-x-full'); overlay.classList.remove('hidden'); };
            const close = () => { sidebar.classList.add('max-lg:-translate-x-full'); overlay.classList.add('hidden'); };
            toggle.addEventListener('click', open);
            overlay.addEventListener('click', close);
        }
        // dark mode (matches the React app's sms_theme storage)
        const themeBtn = document.getElementById('theme-toggle');
        const applyTheme = (dark) => {
            document.documentElement.classList.toggle('dark', dark);
            localStorage.setItem('sms_theme', dark ? 'dark' : 'light');
        };
        applyTheme(localStorage.getItem('sms_theme') === 'dark');
        if (themeBtn) themeBtn.addEventListener('click', () => {
            applyTheme(!document.documentElement.classList.contains('dark'));
        });
    </script>
    @stack('scripts')
</body>
</html>
