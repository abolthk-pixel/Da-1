@extends('layouts.app')

@section('title', 'کتابخانه | مدرسان')

@php
    $role = \Illuminate\Support\Facades\Session::get('web_user.role') ?? 'admin';
    $canManage = in_array($role, ['admin', 'teacher']);
    $fa = function ($n) { return number_format((float) ($n ?: 0), 0, '.', ''); };
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5">
            <h1 class="text-xl font-extrabold text-primary">کتابخانه</h1>
            <p class="mt-1 text-sm text-slate-400">کتاب‌ها، نسخه‌ها و امانت‌ها</p>
        </div>

        {{-- ============ KPIs ============ --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <div class="kpi-card">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-primary/10 text-primary">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4.5 19.5A2.5 2.5 0 0 1 7 17h13.5V4a1 1 0 0 0-1-1H7a2.5 2.5 0 0 0-2.5 2.5Z"/></svg>
                </span>
                <div><b class="num block text-lg font-extrabold text-primary">{{ $fa($stats['books']) }}</b><span class="text-xs text-slate-400">عنوان کتاب</span></div>
            </div>
            <div class="kpi-card">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-secondary/10 text-secondary">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M2 12h4l3-8 4 16 3-8h6"/></svg>
                </span>
                <div><b class="num block text-lg font-extrabold text-primary">{{ $fa($stats['copies']) }}</b><span class="text-xs text-slate-400">نسخه موجود</span></div>
            </div>
            <div class="kpi-card">
                <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600">
                    <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3.5 4.5h17v13h-17zM8 20.5h8M12 17.5v3"/></svg>
                </span>
                <div><b class="num block text-lg font-extrabold text-primary">{{ $fa($stats['borrowed']) }}</b><span class="text-xs text-slate-400">امانت فعال</span></div>
            </div>
        </div>

        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {{-- ============ Books ============ --}}
            <div class="card overflow-hidden">
                <div class="flex items-center justify-between border-b border-slate-200/70 p-4">
                    <h2 class="font-extrabold text-primary">کتاب‌ها</h2>
                    @if ($canManage)
                        <button id="bk-new" class="btn-primary !px-3 !py-1.5 text-xs">+ کتاب جدید</button>
                    @endif
                </div>
                <div class="scroll-thin max-h-[480px] overflow-y-auto">
                    <table class="w-full text-right text-sm">
                        <thead class="sticky top-0 bg-surface-light">
                            <tr class="border-b border-slate-200/70 text-right text-xs font-bold text-slate-400">
                                <th class="px-4 py-3">عنوان</th>
                                <th class="px-4 py-3">نویسنده</th>
                                <th class="px-4 py-3">شابک</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse ($books as $b)
                                <tr>
                                    <td class="px-4 py-3 font-bold text-primary">{{ $b->title }}</td>
                                    <td class="px-4 py-3 text-slate-500">{{ $b->author->name ?? '—' }}</td>
                                    <td class="num px-4 py-3 text-xs text-slate-400" dir="ltr">{{ $b->isbn ?? '—' }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="3" class="px-4 py-10 text-center text-sm text-slate-400">کتابی ثبت نشده</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- ============ Active loans ============ --}}
            <div class="card overflow-hidden">
                <div class="border-b border-slate-200/70 p-4 font-extrabold text-primary">امانت‌های فعال</div>
                <div class="scroll-thin max-h-[480px] overflow-y-auto">
                    @forelse ($loans as $l)
                        @php $late = $l->due_date && \Carbon\Carbon::parse($l->due_date)->isPast(); @endphp
                        <div class="flex items-center justify-between border-b border-slate-100 px-4 py-3 last:border-none">
                            <div class="min-w-0">
                                <b class="block truncate text-sm font-bold text-primary">{{ $l->copy->book->title ?? '—' }}</b>
                                <span class="text-[11px] text-slate-400">{{ ($l->student->user->first_name ?? '').' '.($l->student->user->last_name ?? '') }}</span>
                            </div>
                            <div class="shrink-0 text-left">
                                <span class="num block text-[11px] {{ $late ? 'text-red-500' : 'text-slate-400' }}">
                                    {{ $l->due_date ? 'بازگشت: '.\Carbon\Carbon::parse($l->due_date)->format('Y/m/d') : '' }}
                                </span>
                                @if ($late)
                                    <span class="rounded-full bg-red-100 px-2 py-0.5 text-[10px] font-bold text-red-700">دیرکرد</span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <p class="px-4 py-10 text-center text-sm text-slate-400">امانت فعالی نیست</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- ============ Book modal ============ --}}
    <div id="bk-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">کتاب جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">عنوان<span class="text-red-500">*</span>
                    <input id="bk-title" class="input mt-1.5" />
                </label>
                <label class="block text-xs font-bold text-slate-500">نویسنده
                    <input id="bk-author" class="input mt-1.5" placeholder="نام نویسنده" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">شابک
                        <input id="bk-isbn" class="input mt-1.5 num" dir="ltr" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">تعداد نسخه
                        <input id="bk-copies" type="number" class="input mt-1.5 num" value="1" min="1" />
                    </label>
                </div>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="bk-modal">انصراف</button>
                <button id="bk-save" class="btn-primary">ثبت</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const token = document.querySelector('meta[name="web-token"]').content;
    const api = (path, opts = {}) => {
        opts.headers = Object.assign({ Authorization: 'Bearer ' + token }, opts.headers || {});
        if (opts.body && !(opts.body instanceof FormData)) {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(opts.body);
        }
        return fetch('/api' + path, opts).then(async r => {
            const j = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(j.message || 'خطا');
            return j;
        });
    };
    const openModal = id => document.getElementById(id).classList.remove('hidden');
    const closeModal = id => document.getElementById(id).classList.add('hidden');
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset.close)));
    document.getElementById('bk-modal').addEventListener('click', e => { if (e.target === document.getElementById('bk-modal')) closeModal('bk-modal'); });

    const newBtn = document.getElementById('bk-new');
    if (newBtn) {
        newBtn.addEventListener('click', () => {
            document.getElementById('bk-title').value = '';
            document.getElementById('bk-author').value = '';
            document.getElementById('bk-isbn').value = '';
            document.getElementById('bk-copies').value = '1';
            openModal('bk-modal');
        });
        document.getElementById('bk-save').addEventListener('click', async () => {
            const title = document.getElementById('bk-title').value.trim();
            if (!title) return alert('عنوان را وارد کنید');
            const btn = document.getElementById('bk-save');
            btn.disabled = true;
            btn.textContent = 'در حال ثبت…';
            try {
                await api('/library/books', {
                    method: 'POST',
                    body: {
                        title,
                        authorName: document.getElementById('bk-author').value.trim(),
                        isbn: document.getElementById('bk-isbn').value.trim(),
                        copyCount: Number(document.getElementById('bk-copies').value) || 1,
                    },
                });
                alert('کتاب ثبت شد');
                closeModal('bk-modal');
                setTimeout(() => location.reload(), 400);
            } catch (e) {
                alert(e.message || 'خطا');
            } finally {
                btn.disabled = false;
                btn.textContent = 'ثبت';
            }
        });
    }
})();
</script>
@endpush
