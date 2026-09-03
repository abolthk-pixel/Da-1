@extends('layouts.app')

@section('title', 'معلمان | مدرسان')

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-extrabold text-primary">معلمان</h1>
                <p class="mt-1 text-sm text-slate-400">مدیریت معلمان مدرسه</p>
            </div>
            <a href="#" class="btn-primary" onclick="return false;">+ معلم جدید</a>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-slate-200/70 p-4">
                <input type="text" placeholder="جست‌وجوی معلم…" class="input !w-72 max-w-full" />
            </div>
            <div class="scroll-thin overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">معلم</th>
                            <th class="px-4 py-3">شماره پرسنلی</th>
                            <th class="px-4 py-3">تخصص</th>
                            <th class="px-4 py-3">ایمیل</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($teachers as $t)
                            <tr class="transition-colors hover:bg-surface-light/60">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2.5">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-accent/10 text-xs font-extrabold text-accent">
                                            {{ mb_substr($t->user->first_name ?? '?', 0, 1) }}
                                        </span>
                                        <span class="font-bold text-primary">{{ ($t->user->first_name ?? '').' '.($t->user->last_name ?? '') }}</span>
                                    </div>
                                </td>
                                <td class="num px-4 py-3 text-slate-500">{{ $t->teacher_id }}</td>
                                <td class="px-4 py-3 text-slate-500">{{ $t->specialization ?? '—' }}</td>
                                <td class="px-4 py-3 text-slate-500" dir="ltr">{{ $t->user->email ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center text-sm text-slate-400">هنوز معلمی ثبت نشده است</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($teachers->hasPages())
                <div class="border-t border-slate-200/70 p-4">{{ $teachers->links() }}</div>
            @endif
        </div>
    </div>
@endsection
