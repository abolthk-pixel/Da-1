@extends('layouts.app')

@section('title', 'تکالیف | مدرسان')

@php
    $canManage = in_array($role, ['admin', 'teacher']);
    $isStudent = $role === 'student';
    $basises = ['امتحان میان‌ترم', 'امتحان پایان‌ترم', 'تکلیف', 'فعالیت کلاسی', 'پروژه', 'آزمون کلاسی', 'مشارکت', 'حضور و فعالیت', 'ارزیابی عملی', 'سایر'];
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-primary">تکالیف</h1>
                <p class="mt-1 text-sm text-slate-400 num">{{ number_format(count($items), 0, '.', '') }} تکلیف</p>
            </div>
            @if ($canManage)
                <button id="new-assign-btn" class="btn-primary">+ تکلیف جدید</button>
            @endif
        </div>

        @if (count($items) === 0)
            <div class="card p-10 text-center text-sm text-slate-400">تکلیفی ثبت نشده</div>
        @else
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($items as $a)
                    @php
                        $due = \Carbon\Carbon::parse(\Carbon\Carbon::parse($a->due_date)->format('Y-m-d') . ($a->due_time ? 'T' . $a->due_time : 'T23:59'));
                        $overdue = $due->isPast();
                    @endphp
                    <div class="card p-5 transition-shadow hover:shadow-e2">
                        <div class="mb-3 flex items-start justify-between">
                            <span class="rounded-full bg-blue-100 px-2.5 py-1 text-[11px] font-bold text-blue-700">{{ $a->subject->subject_name ?? '—' }}</span>
                            <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $overdue ? 'bg-red-100 text-red-700' : 'bg-amber-100 text-amber-700' }}">{{ $overdue ? 'مهلت گذشته' : 'باز' }}</span>
                        </div>
                        <b class="block text-sm font-extrabold leading-7 text-primary">{{ $a->title }}</b>
                        <div class="mt-3 flex items-center justify-between text-[11px] text-slate-400">
                            <span>{{ $a->klass->class_name ?? '—' }}</span>
                            <span class="num">{{ \Carbon\Carbon::parse($a->due_date)->format('Y/m/d') }} — {{ $a->due_time ?: '۲۳:۵۹' }}</span>
                        </div>
                        @if ($isStudent)
                            <button data-submit-id="{{ $a->id }}" class="btn-primary mt-4 w-full !py-2 text-xs">ارسال تکلیف</button>
                        @endif
                        @if ($canManage)
                            <button data-view-id="{{ $a->id }}" data-view-title="{{ $a->title }}" class="btn-primary mt-4 w-full !py-2 text-xs">مشاهده و نمره‌دهی ارسال‌ها</button>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- ============ Create modal ============ --}}
    <div id="create-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">تکلیف جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">عنوان تکلیف
                    <input id="as-title" class="input mt-1.5" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">کلاس
                        <select id="as-class" class="input mt-1.5">
                            <option value="">انتخاب کنید</option>
                            @foreach ($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">درس
                        <select id="as-subject" class="input mt-1.5">
                            <option value="">انتخاب کنید</option>
                            @foreach ($subjects as $s)
                                <option value="{{ $s->id }}">{{ $s->subject_name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <label class="block text-xs font-bold text-slate-500">مهلت ارسال
                    <div class="mt-1.5 grid grid-cols-2 gap-2">
                        <input id="as-due" type="date" class="input" />
                        <input id="as-time" type="time" class="input num" value="23:59" />
                    </div>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="create-modal">انصراف</button>
                <button id="as-save" class="btn-primary">انتشار تکلیف</button>
            </div>
        </div>
    </div>

    {{-- ============ Submissions modal ============ --}}
    <div id="sub-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-2xl animate-fade-in overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200/70 p-4">
                <h2 id="sub-title" class="text-sm font-extrabold text-primary">ارسال‌ها</h2>
                <button class="rounded-lg p-1.5 text-slate-400 hover:bg-surface-light" data-close="sub-modal">✕</button>
            </div>
            <div id="sub-body" class="scroll-thin max-h-96 overflow-y-auto p-4">
                <p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const token = document.querySelector('meta[name="web-token"]');
    if (!token) return;
    const api = (path, opts = {}) => {
        opts.headers = Object.assign({ Authorization: 'Bearer ' + token.content }, opts.headers || {});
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
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const faNum = s => String(s == null ? '' : s).replace(/\d/g, d => '۰۱۲۳۴۵۶۷۸۹'[d]);
    const faDateTime = iso => { if (!iso) return '—'; const d = new Date(iso); return d.toLocaleDateString('fa-IR') + ' ' + d.toLocaleTimeString('fa-IR', { hour: '2-digit', minute: '2-digit' }); };
    const basises = @json($basises);
    const role = @json($role);

    const openModal = id => document.getElementById(id).classList.remove('hidden');
    const closeModal = id => document.getElementById(id).classList.add('hidden');
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset.close)));
    document.querySelectorAll('#create-modal, #sub-modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); }));

    /* ---------- student: submit ---------- */
    document.querySelectorAll('[data-submit-id]').forEach(b => {
        b.addEventListener('click', async () => {
            b.disabled = true;
            const old = b.textContent;
            b.textContent = 'در حال ارسال…';
            try {
                await api('/assignments/' + b.dataset.submitId + '/submit', { method: 'POST', body: {} });
                alert('تکلیف با موفقیت ارسال شد');
            } catch (e) {
                alert(e.message || 'خطا در ارسال تکلیف');
            } finally {
                b.disabled = false;
                b.textContent = old;
            }
        });
    });

    /* ---------- admin/teacher: create ---------- */
    const newBtn = document.getElementById('new-assign-btn');
    if (newBtn) {
        newBtn.addEventListener('click', () => {
            document.getElementById('as-title').value = '';
            document.getElementById('as-class').value = '';
            document.getElementById('as-subject').value = '';
            document.getElementById('as-due').value = '';
            document.getElementById('as-time').value = '23:59';
            openModal('create-modal');
        });
        document.getElementById('as-save').addEventListener('click', async () => {
            const title = document.getElementById('as-title').value.trim();
            const classId = document.getElementById('as-class').value;
            const subjectId = document.getElementById('as-subject').value;
            const dueDate = document.getElementById('as-due').value;
            const dueTime = document.getElementById('as-time').value || '23:59';
            if (!title) return alert('عنوان تکلیف را وارد کنید');
            if (!classId) return alert('کلاس را انتخاب کنید');
            if (!subjectId) return alert('درس را انتخاب کنید');
            if (!dueDate) return alert('مهلت ارسال را انتخاب کنید');
            const btn = document.getElementById('as-save');
            btn.disabled = true;
            btn.textContent = 'در حال انتشار…';
            try {
                await api('/assignments', {
                    method: 'POST',
                    body: { title, classId: Number(classId), subjectId: Number(subjectId), dueDate, dueTime },
                });
                alert('تکلیف با موفقیت منتشر شد');
                closeModal('create-modal');
                setTimeout(() => location.reload(), 400);
            } catch (e) {
                alert(e.message || 'خطا در انتشار تکلیف');
            } finally {
                btn.disabled = false;
                btn.textContent = 'انتشار تکلیف';
            }
        });
    }

    /* ---------- admin/teacher: view submissions + grade ---------- */
    let activeAssignmentId = null;
    document.querySelectorAll('[data-view-id]').forEach(b => {
        b.addEventListener('click', async () => {
            activeAssignmentId = b.dataset.viewId;
            document.getElementById('sub-title').textContent = 'ارسال‌های «' + b.dataset.viewTitle + '»';
            openModal('sub-modal');
            const body = document.getElementById('sub-body');
            body.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>';
            try {
                const res = await api('/assignments/' + activeAssignmentId + '/submissions');
                const subs = res.data || [];
                if (!subs.length) {
                    body.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">هنوز کسی این تکلیف را ارسال نکرده</p>';
                    return;
                }
                body.innerHTML = `<table class="w-full text-right text-sm">
                    <thead><tr class="border-b border-slate-200/70 text-xs font-bold text-slate-400">
                        <th class="px-3 py-2">دانش‌آموز</th>
                        <th class="px-3 py-2">زمان ارسال</th>
                        <th class="px-3 py-2">وضعیت</th>
                        <th class="px-3 py-2">مبنای ارزیابی</th>
                        <th class="px-3 py-2">نمره (از ۲۰)</th>
                    </tr></thead>
                    <tbody class="divide-y divide-slate-100">${subs.map(sub => {
                        const name = esc(((sub.Student?.User?.firstName || '') + ' ' + (sub.Student?.User?.lastName || '')).trim() || '—');
                        const status = sub.status === 'late' ? ['bg-amber-100 text-amber-700', 'دیرارسال'] : sub.status === 'submitted' ? ['bg-emerald-100 text-emerald-700', 'ارسال‌شده'] : ['bg-slate-100 text-slate-600', 'ارسال‌نشده'];
                        return `<tr>
                            <td class="px-3 py-2 font-bold text-primary">${name}</td>
                            <td class="num px-3 py-2 text-xs text-slate-500">${faDateTime(sub.submissionDate || sub.submission_date)}</td>
                            <td class="px-3 py-2"><span class="rounded-full px-2.5 py-1 text-[11px] font-bold ${status[0]}">${status[1]}</span></td>
                            <td class="px-3 py-2">
                                <select data-basis="${sub.id}" class="rounded-xl border border-slate-200 bg-white/80 px-1.5 py-1 text-xs outline-none">
                                    ${basises.map(b => `<option value="${esc(b)}" ${(sub.basis || 'تکلیف') === b ? 'selected' : ''}>${esc(b)}</option>`).join('')}
                                </select>
                            </td>
                            <td class="px-3 py-2">
                                <div class="flex items-center gap-2">
                                    <input data-grade="${sub.id}" type="number" min="0" max="20" step="0.5" value="${sub.grade ?? ''}"
                                        class="num w-16 rounded-xl border border-slate-200 bg-white/80 px-2 py-1 text-xs outline-none focus:border-primary" placeholder="نمره" />
                                    <button data-grade-btn="${sub.id}" class="flex h-7 w-7 items-center justify-center rounded-md border border-slate-200 text-slate-500 transition-colors hover:border-secondary hover:text-secondary" title="ثبت نمره">✓</button>
                                </div>
                            </td>
                        </tr>`;
                    }).join('')}</tbody></table>`;
                body.querySelectorAll('[data-grade-btn]').forEach(btn => {
                    btn.addEventListener('click', async () => {
                        const sid = btn.dataset.gradeBtn;
                        const raw = body.querySelector('[data-grade="' + sid + '"]').value;
                        if (raw === '' || raw == null) return alert('نمره‌ای وارد نشده');
                        const n = Number(raw);
                        if (n < 0 || n > 20) return alert('نمره باید بین ۰ و ۲۰ باشد.');
                        const basis = body.querySelector('[data-basis="' + sid + '"]').value;
                        btn.disabled = true;
                        try {
                            await api('/assignments/' + activeAssignmentId + '/grade', {
                                method: 'PUT',
                                body: { submissionId: Number(sid), grade: n, basis },
                            });
                            alert('نمره‌ی تکلیف ثبت شد');
                        } catch (e) {
                            alert(e.message || 'خطا در ثبت نمره');
                        } finally {
                            btn.disabled = false;
                        }
                    });
                });
            } catch (e) {
                body.innerHTML = '<p class="px-3 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
            }
        });
    });
})();
</script>
@endpush
