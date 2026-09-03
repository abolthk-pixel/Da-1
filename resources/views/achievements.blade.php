@extends('layouts.app')

@section('title', 'افتخارات و جوایز | مدرسان')

@php
    $levels = [
        'school' => ['مدرسه', 'bg-slate-100 text-slate-600'],
        'district' => ['منطقه', 'bg-blue-100 text-blue-700'],
        'province' => ['استان', 'bg-amber-100 text-amber-700'],
        'national' => ['کشوری', 'bg-emerald-100 text-emerald-700'],
        'international' => ['بین‌المللی', 'bg-red-100 text-red-700'],
    ];
    $types = ['academic' => 'آموزشی', 'sports' => 'ورزشی', 'artistic' => 'هنری', 'scientific' => 'علمی', 'extracurricular' => 'فوق‌برنامه'];
    $role = \Illuminate\Support\Facades\Session::get('web_user.role') ?? 'admin';
    $canEdit = in_array($role, ['admin', 'teacher']);
    $isAdmin = $role === 'admin';
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-primary">افتخارات و جوایز</h1>
                <p class="mt-1 text-sm text-slate-400">موفقیت‌های آموزشی، ورزشی، هنری و علمی</p>
            </div>
            @if ($canEdit)
                <div class="flex gap-2">
                    <button id="ac-cat" class="btn-ghost !border !border-slate-200">دسته‌بندی</button>
                    <button id="ac-new" class="btn-primary">+ افتخار جدید</button>
                </div>
            @endif
        </div>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
            <div class="lg:col-span-2">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    @forelse ($items as $a)
                        @php $lvl = $levels[$a->level] ?? $levels['school']; @endphp
                        <div class="card overflow-hidden">
                            <div class="flex items-start justify-between p-4">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl"
                                          style="background: {{ ($a->category->color ?? '#10B981').'22' }}; color: {{ $a->category->color ?? '#10B981' }}">
                                        <svg viewBox="0 0 24 24" class="h-5 w-5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 14.5a6 6 0 1 0 0-12 6 6 0 0 0 0 12ZM15.4 19.5 17 22l-5-3-5 3 1.6-4.5"/></svg>
                                    </span>
                                    <div>
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <h3 class="text-sm font-extrabold leading-6 text-primary">{{ $a->title }}</h3>
                                            @if ($a->is_verified)
                                                <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">تأییدشده</span>
                                            @else
                                                <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-700">در انتظار تأیید</span>
                                            @endif
                                        </div>
                                        <p class="mt-0.5 text-xs text-slate-400">
                                            {{ ($a->student->user->first_name ?? '').' '.($a->student->user->last_name ?? '') }}
                                            {{ $a->teacher_id ? '• '.($a->teacher->user->first_name ?? '').' '.($a->teacher->user->last_name ?? '') : '' }}
                                            • {{ $types[$a->achievement_type] ?? $a->achievement_type }}
                                        </p>
                                        <p class="mt-1 text-[11px] text-slate-400">{{ $a->description }}</p>
                                    </div>
                                </div>
                                <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $lvl[1] }}">{{ $lvl[0] }}</span>
                            </div>
                            @if (!$a->is_verified && $isAdmin)
                                <div class="border-t border-slate-100 p-3">
                                    <button data-verify="{{ $a->id }}" class="rounded-lg bg-emerald-500/10 px-3 py-1.5 text-[11px] font-bold text-emerald-700 transition-colors hover:bg-emerald-500/20">تأیید افتخار</button>
                                    <button data-del-ach="{{ $a->id }}" class="mr-2 rounded-lg bg-red-500/10 px-3 py-1.5 text-[11px] font-bold text-red-600 transition-colors hover:bg-red-500/20">حذف</button>
                                </div>
                            @endif
                        </div>
                    @empty
                        <div class="card p-10 text-center text-sm text-slate-400 sm:col-span-2">افتخاری ثبت نشده</div>
                    @endforelse
                </div>
            </div>

            {{-- ============ Rankings sidebar ============ --}}
            <div class="card h-fit overflow-hidden">
                <div class="border-b border-slate-200/70 p-4 font-extrabold text-primary">برترین دانش‌آموزان</div>
                <div class="divide-y divide-slate-100">
                    @forelse ($rankings as $i => $r)
                        <div class="flex items-center gap-3 px-4 py-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-lg text-xs font-extrabold {{ $i === 0 ? 'bg-amber-100 text-amber-700' : 'bg-slate-100 text-slate-600' }}">{{ number_format($i + 1, 0, '.', '') }}</span>
                            <b class="flex-1 truncate text-xs text-primary">{{ $r['studentName'] }}</b>
                            <span class="num text-xs font-bold text-secondary">{{ $r['count'] }} افتخار</span>
                        </div>
                    @empty
                        <p class="px-4 py-8 text-center text-sm text-slate-400">رتبه‌ای ثبت نشده</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    {{-- ============ Create modal ============ --}}
    <div id="ac-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">افتخار جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">عنوان<span class="text-red-500">*</span>
                    <input id="ac-title" class="input mt-1.5" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">دانش‌آموز
                        <select id="ac-student" class="input mt-1.5">
                            <option value="">—</option>
                            @foreach (\App\Models\Student::with('user')->orderBy('id')->limit(200)->get() as $st)
                                <option value="{{ $st->id }}">{{ ($st->user->first_name ?? '').' '.($st->user->last_name ?? '') }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">نوع
                        <select id="ac-type" class="input mt-1.5">
                            @foreach ($types as $v => $l)
                                <option value="{{ $v }}">{{ $l }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">سطح
                        <select id="ac-level" class="input mt-1.5">
                            @foreach ($levels as $v => $l)
                                <option value="{{ $v }}">{{ $l[0] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">دسته‌بندی
                        <select id="ac-cat-sel" class="input mt-1.5">
                            <option value="">—</option>
                            @foreach ($categories as $c)
                                <option value="{{ $c->id }}">{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label class="block text-xs font-bold text-slate-500">توضیحات
                    <textarea id="ac-desc" rows="3" class="input mt-1.5 resize-none"></textarea>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="ac-modal">انصراف</button>
                <button id="ac-save" class="btn-primary">ثبت</button>
            </div>
        </div>
    </div>

    {{-- ============ Category modal ============ --}}
    <div id="cat-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-sm animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">دسته‌بندی جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">نام<span class="text-red-500">*</span>
                    <input id="cat-name" class="input mt-1.5" />
                </label>
                <label class="block text-xs font-bold text-slate-500">رنگ
                    <input id="cat-color" type="color" class="input mt-1.5 h-11" value="#10B981" />
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="cat-modal">انصراف</button>
                <button id="cat-save" class="btn-primary">ثبت</button>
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
    document.querySelectorAll('#ac-modal, #cat-modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); }));

    document.getElementById('ac-new').addEventListener('click', () => {
        document.getElementById('ac-title').value = '';
        document.getElementById('ac-student').value = '';
        document.getElementById('ac-type').value = 'academic';
        document.getElementById('ac-level').value = 'school';
        document.getElementById('ac-cat-sel').value = '';
        document.getElementById('ac-desc').value = '';
        openModal('ac-modal');
    });
    document.getElementById('ac-save').addEventListener('click', async () => {
        const title = document.getElementById('ac-title').value.trim();
        if (!title) return alert('عنوان را وارد کنید');
        const btn = document.getElementById('ac-save');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت…';
        try {
            await api('/achievements', {
                method: 'POST',
                body: {
                    title,
                    studentId: document.getElementById('ac-student').value ? Number(document.getElementById('ac-student').value) : null,
                    achievementType: document.getElementById('ac-type').value,
                    level: document.getElementById('ac-level').value,
                    categoryId: document.getElementById('ac-cat-sel').value ? Number(document.getElementById('ac-cat-sel').value) : null,
                    description: document.getElementById('ac-desc').value.trim(),
                },
            });
            alert('افتخار ثبت شد');
            closeModal('ac-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ثبت';
        }
    });

    document.querySelectorAll('[data-verify]').forEach(b => b.addEventListener('click', async () => {
        try {
            await api('/achievements/' + b.dataset.verify + '/verify', { method: 'POST', body: { isVerified: true } });
            alert('افتخار تأیید شد');
            location.reload();
        } catch (e) { alert(e.message || 'خطا'); }
    }));
    document.querySelectorAll('[data-del-ach]').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('افتخار حذف شود؟')) return;
        try {
            await api('/achievements/' + b.dataset.delAch, { method: 'DELETE' });
            alert('افتخار حذف شد');
            location.reload();
        } catch (e) { alert(e.message || 'خطا'); }
    }));

    document.getElementById('ac-cat').addEventListener('click', () => {
        document.getElementById('cat-name').value = '';
        document.getElementById('cat-color').value = '#10B981';
        openModal('cat-modal');
    });
    document.getElementById('cat-save').addEventListener('click', async () => {
        const name = document.getElementById('cat-name').value.trim();
        if (!name) return alert('نام را وارد کنید');
        const btn = document.getElementById('cat-save');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت…';
        try {
            await api('/achievements/categories', { method: 'POST', body: { name, color: document.getElementById('cat-color').value } });
            alert('دسته‌بندی ایجاد شد');
            closeModal('cat-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ثبت';
        }
    });
})();
</script>
@endpush
