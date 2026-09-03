@extends('layouts.app')

@section('title', 'داشبورد | مدرسان')

@section('content')
    <div class="animate-fade-in space-y-6">
        <div>
            @php($name = \Illuminate\Support\Facades\Session::get('web_user.firstName') ?? 'مدیر')
            <h1 class="text-xl font-extrabold text-primary">سلام {{ $name }}،</h1>
            <p class="mt-1 text-sm text-slate-400">خلاصه‌ای از وضعیت مدرسه در نگاه اول</p>
        </div>

        {{-- KPI cards --}}
        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            @foreach ($kpis as $kpi)
                <div class="kpi-card">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl {{ $kpi['color'] }}">
                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $iconPaths[$kpi['icon']] }}"/></svg>
                    </span>
                    <div class="min-w-0">
                        <b class="num block text-2xl font-extrabold text-slate-800">{{ is_numeric($kpi['value']) ? number_format($kpi['value']) : $kpi['value'] }}</b>
                        <span class="block truncate text-xs font-semibold text-slate-400">{{ $kpi['label'] }}</span>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- charts --}}
        <div class="grid gap-4 lg:grid-cols-2">
            {{-- attendance trend --}}
            <div class="card p-5">
                <h2 class="mb-4 text-sm font-extrabold text-primary">روند حضور و غیاب (۱۲ ماه اخیر)</h2>
                @if ($attendance->isEmpty())
                    <div class="flex h-56 items-center justify-center text-sm text-slate-400">
                        داده‌ای برای نمایش وجود ندارد
                    </div>
                @else
                    <div class="flex h-56 items-end gap-2">
                        @foreach ($attendance as $month => $rate)
                            <div class="flex flex-1 flex-col items-center gap-1.5">
                                <span class="num text-[10px] text-slate-400">{{ $rate }}٪</span>
                                <div class="w-full rounded-t-lg bg-secondary/70 transition-all hover:bg-secondary"
                                     style="height: {{ max(4, $rate) }}%"></div>
                                <span class="text-[10px] text-slate-400">{{ \Carbon\Carbon::createFromFormat('Y-m', $month)->translatedFormat('M') }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- class performance --}}
            <div class="card p-5">
                <h2 class="mb-4 text-sm font-extrabold text-primary">عملکرد کلاس‌ها</h2>
                @if ($classPerf->isEmpty() || $classPerf->every(fn ($c) => $c['avg'] === 0.0))
                    <div class="flex h-56 items-center justify-center text-sm text-slate-400">
                        داده‌ای برای نمایش وجود ندارد
                    </div>
                @else
                    <div class="flex h-56 items-end gap-4">
                        @foreach ($classPerf as $c)
                            <div class="flex flex-1 flex-col items-center gap-1.5">
                                <span class="num text-[10px] text-slate-400">{{ $c['avg'] ?: '—' }}</span>
                                <div class="w-full rounded-t-lg bg-accent/70 transition-all hover:bg-accent"
                                     style="height: {{ max(4, min(100, $c['avg'] * 5)) }}%"></div>
                                <span class="text-[10px] font-bold text-slate-500">{{ $c['name'] }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
