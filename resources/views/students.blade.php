@extends('layouts.app')

@section('title', 'دانش‌آموزان | مدرسان')

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="flex items-center justify-between">
            <div>
                <h1 class="text-xl font-extrabold text-primary">دانش‌آموزان</h1>
                <p class="mt-1 text-sm text-slate-400">مدیریت دانش‌آموزان مدرسه</p>
            </div>
            <a href="#" class="btn-primary" onclick="return false;">+ دانش‌آموز جدید</a>
        </div>

        <div class="card overflow-hidden">
            <div class="border-b border-slate-200/70 p-4">
                <input type="text" placeholder="جست‌وجوی دانش‌آموز…" class="input !w-72 max-w-full" />
            </div>
            <div class="scroll-thin overflow-x-auto">
                <table class="w-full min-w-[640px] text-sm">
                    <thead>
                        <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                            <th class="px-4 py-3">دانش‌آموز</th>
                            <th class="px-4 py-3">شماره دانش‌آموزی</th>
                            <th class="px-4 py-3">کلاس</th>
                            <th class="px-4 py-3">ایمیل</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse ($students as $s)
                            <tr class="transition-colors hover:bg-surface-light/60">
                                <td class="px-4 py-3">
                                    <div class="flex items-center gap-2.5">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-secondary/10 text-xs font-extrabold text-secondary">
                                            {{ mb_substr($s->user->first_name ?? '?', 0, 1) }}
                                        </span>
                                        <span class="font-bold text-primary">{{ ($s->user->first_name ?? '').' '.($s->user->last_name ?? '') }}</span>
                                    </div>
                                </td>
                                <td class="num px-4 py-3 text-slate-500">{{ $s->student_id }}</td>
                                <td class="px-4 py-3">
                                    <span class="rounded-lg bg-primary/8 px-2 py-1 text-xs font-bold text-primary">{{ $s->klass->class_name ?? '—' }}</span>
                                </td>
                                <td class="px-4 py-3 text-slate-500" dir="ltr">{{ $s->user->email ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-12 text-center text-sm text-slate-400">هنوز دانش‌آموزی ثبت نشده است</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($students->hasPages())
                <div class="border-t border-slate-200/70 p-4">{{ $students->links() }}</div>
            @endif
        </div>
    </div>
@endsection
