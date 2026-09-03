@extends('layouts.app')

@section('title', 'کلاس‌ها | مدرسان')

@php
    $gradeColors = ['10' => '#0F2A4A', '11' => '#2563EB', '12' => '#10B981'];
    $teacherRoles = ['معلم اصلی', 'معلم درس', 'معلم کمکی', 'معلم جایگزین', 'مشاور', 'سایر'];
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-primary">کلاس‌ها</h1>
                <p class="mt-1 text-sm text-slate-400 num">{{ number_format(count($classes), 0, '.', '') }} کلاس فعال</p>
            </div>
            <button id="cl-new" class="btn-primary">+ کلاس جدید</button>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($classes as $c)
                <div class="card p-5 transition-shadow hover:shadow-e2" data-class-card="{{ $c->id }}">
                    <div class="flex items-start justify-between">
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg text-sm font-extrabold text-white"
                              style="background: {{ $gradeColors[$c->grade] ?? '#0F2A4A' }}">{{ $c->class_name }}</span>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-600">
                            {{ $c->class_teacher ? ($c->class_teacher->user->first_name ?? '').' '.($c->class_teacher->user->last_name ?? '') : 'بدون معلم' }}
                        </span>
                    </div>
                    <b class="mt-3 block text-sm font-extrabold text-primary">{{ $c->class_name }}</b>
                    <p class="mt-0.5 text-[11px] text-slate-400">پایه {{ $c->grade }} • ظرفیت {{ $c->total_capacity ?? '—' }} نفر</p>
                    <div class="mt-4 flex gap-1.5 border-t border-slate-100 pt-3">
                        <button data-detail="{{ $c->id }}" data-name="{{ $c->class_name }}" class="flex h-8 flex-1 items-center justify-center rounded-md border border-slate-200 text-xs font-bold text-slate-600 transition-colors hover:border-secondary hover:text-secondary">جزئیات</button>
                        <button data-edit="{{ $c->id }}" data-name="{{ $c->class_name }}" data-grade="{{ $c->grade }}" data-teacher="{{ $c->class_teacher_id ?? '' }}" data-cap="{{ $c->total_capacity ?? 32 }}"
                            class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 transition-colors hover:border-secondary hover:text-secondary" title="ویرایش">✏️</button>
                        <button data-del="{{ $c->id }}" class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 transition-colors hover:border-red-400 hover:text-red-500" title="حذف">🗑️</button>
                    </div>
                </div>
            @empty
                <div class="card p-10 text-center text-sm text-slate-400 sm:col-span-2 lg:col-span-3">کلاسی ثبت نشده</div>
            @endforelse
        </div>
    </div>

    {{-- ============ Create/edit modal ============ --}}
    <div id="class-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 id="cl-title" class="mb-4 text-sm font-extrabold text-primary">کلاس جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">نام کلاس<span class="text-red-500">*</span>
                    <input id="cl-name" class="input mt-1.5" placeholder="مثلاً 10A" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">پایه
                        <select id="cl-grade" class="input mt-1.5">
                            <option value="10">۱۰</option>
                            <option value="11">۱۱</option>
                            <option value="12">۱۲</option>
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">ظرفیت
                        <input id="cl-cap" type="number" class="input mt-1.5 num" value="32" min="1" max="60" />
                    </label>
                </div>
                <label class="block text-xs font-bold text-slate-500">معلم مسئول
                    <select id="cl-teacher" class="input mt-1.5">
                        <option value="">بدون معلم</option>
                        @foreach ($teachers as $t)
                            <option value="{{ $t->id }}">{{ ($t->user->first_name ?? '').' '.($t->user->last_name ?? '') }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="class-modal">انصراف</button>
                <button id="cl-save" class="btn-primary">ذخیره</button>
            </div>
        </div>
    </div>

    {{-- ============ Detail modal ============ --}}
    <div id="detail-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card flex max-h-[90vh] w-full max-w-2xl animate-fade-in flex-col overflow-hidden">
            <div class="flex items-center justify-between border-b border-slate-200/70 p-4">
                <h2 id="dt-title" class="text-sm font-extrabold text-primary">جزئیات کلاس</h2>
                <button class="rounded-lg p-1.5 text-slate-400 hover:bg-surface-light" data-close="detail-modal">✕</button>
            </div>
            <div class="flex gap-1 border-b border-slate-200/70 p-3">
                <button id="dt-tab-students" class="flex-1 rounded-lg bg-secondary px-3 py-2 text-sm font-bold text-white">دانش‌آموزان</button>
                <button id="dt-tab-teachers" class="flex-1 rounded-lg px-3 py-2 text-sm font-bold text-slate-500 hover:bg-surface-light">معلمان</button>
            </div>
            <div id="dt-students" class="scroll-thin flex-1 overflow-y-auto p-3">
                <p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>
            </div>
            <div id="dt-teachers" class="hidden flex-1 overflow-y-auto p-3">
                <div class="mb-3 flex justify-end">
                    <button id="dt-add-teacher" class="btn-primary !px-3 !py-1.5 text-xs">+ اختصاص معلم</button>
                </div>
                <p id="dt-teachers-list" class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>
            </div>
        </div>
    </div>

    {{-- ============ Assign teacher modal ============ --}}
    <div id="assign-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">اختصاص معلم به کلاس</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">معلم<span class="text-red-500">*</span>
                    <select id="as-teacher" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($teachers as $t)
                            <option value="{{ $t->id }}">{{ ($t->user->first_name ?? '').' '.($t->user->last_name ?? '') }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-500">نقش
                    <select id="as-role" class="input mt-1.5">
                        @foreach ($teacherRoles as $r)
                            <option value="{{ $r }}">{{ $r }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block text-xs font-bold text-slate-500">درس
                    <select id="as-subject" class="input mt-1.5">
                        <option value="">بدون درس</option>
                        @foreach ($subjects as $s)
                            <option value="{{ $s->id }}">{{ $s->subject_name }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="assign-modal">انصراف</button>
                <button id="as-save" class="btn-primary">اختصاص</button>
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
    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
    const openModal = id => document.getElementById(id).classList.remove('hidden');
    const closeModal = id => document.getElementById(id).classList.add('hidden');
    document.querySelectorAll('[data-close]').forEach(b => b.addEventListener('click', () => closeModal(b.dataset.close)));
    document.querySelectorAll('#class-modal, #detail-modal, #assign-modal').forEach(m => m.addEventListener('click', e => { if (e.target === m) m.classList.add('hidden'); }));

    /* ---------- create/edit ---------- */
    let editingClassId = null;
    document.getElementById('cl-new').addEventListener('click', () => {
        editingClassId = null;
        document.getElementById('cl-title').textContent = 'کلاس جدید';
        document.getElementById('cl-name').value = '';
        document.getElementById('cl-grade').value = '10';
        document.getElementById('cl-cap').value = '32';
        document.getElementById('cl-teacher').value = '';
        openModal('class-modal');
    });
    document.querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => {
        editingClassId = b.dataset.edit;
        document.getElementById('cl-title').textContent = 'ویرایش کلاس';
        document.getElementById('cl-name').value = b.dataset.name || '';
        document.getElementById('cl-grade').value = b.dataset.grade || '10';
        document.getElementById('cl-cap').value = b.dataset.cap || '32';
        document.getElementById('cl-teacher').value = b.dataset.teacher || '';
        openModal('class-modal');
    }));
    document.getElementById('cl-save').addEventListener('click', async () => {
        const payload = {
            className: document.getElementById('cl-name').value.trim(),
            grade: Number(document.getElementById('cl-grade').value),
            totalCapacity: Number(document.getElementById('cl-cap').value) || 32,
            classTeacherId: document.getElementById('cl-teacher').value ? Number(document.getElementById('cl-teacher').value) : null,
        };
        if (!payload.className) return alert('نام کلاس را وارد کنید');
        const btn = document.getElementById('cl-save');
        btn.disabled = true;
        btn.textContent = 'در حال ذخیره…';
        try {
            if (editingClassId) await api('/classes/' + editingClassId, { method: 'PUT', body: payload });
            else await api('/classes', { method: 'POST', body: payload });
            alert(editingClassId ? 'کلاس به‌روزرسانی شد' : 'کلاس جدید ایجاد شد');
            closeModal('class-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا در ذخیره‌سازی');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ذخیره';
        }
    });

    /* ---------- delete ---------- */
    document.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('آیا از حذف این کلاس مطمئن هستید؟')) return;
        try {
            await api('/classes/' + b.dataset.del, { method: 'DELETE' });
            alert('کلاس حذف شد');
            location.reload();
        } catch (e) {
            alert(e.message || 'خطا در حذف — احتمالاً این کلاس دانش‌آموز فعال دارد');
        }
    }));

    /* ---------- detail ---------- */
    let detailClassId = null;
    document.querySelectorAll('[data-detail]').forEach(b => b.addEventListener('click', () => {
        detailClassId = b.dataset.detail;
        document.getElementById('dt-title').textContent = 'جزئیات — ' + b.dataset.name;
        openModal('detail-modal');
        showDetailTab('students');
        loadStudents();
        loadTeachers();
    }));
    document.getElementById('dt-tab-students').addEventListener('click', () => showDetailTab('students'));
    document.getElementById('dt-tab-teachers').addEventListener('click', () => showDetailTab('teachers'));
    function showDetailTab(tab) {
        const isSt = tab === 'students';
        document.getElementById('dt-students').classList.toggle('hidden', !isSt);
        document.getElementById('dt-teachers').classList.toggle('hidden', isSt);
        const stBtn = document.getElementById('dt-tab-students');
        const tBtn = document.getElementById('dt-tab-teachers');
        stBtn.className = 'flex-1 rounded-lg px-3 py-2 text-sm font-bold ' + (isSt ? 'bg-secondary text-white' : 'text-slate-500 hover:bg-surface-light');
        tBtn.className = 'flex-1 rounded-lg px-3 py-2 text-sm font-bold ' + (!isSt ? 'bg-secondary text-white' : 'text-slate-500 hover:bg-surface-light');
    }
    async function loadStudents() {
        const el = document.getElementById('dt-students');
        el.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>';
        try {
            const res = await api('/classes/' + detailClassId + '/students');
            const students = res.data || [];
            if (!students.length) { el.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">دانش‌آموزی در این کلاس نیست</p>'; return; }
            el.innerHTML = students.map(s => `
                <div class="mb-2 flex items-center justify-between rounded-lg bg-surface-light px-3.5 py-2.5">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-md bg-primary/80 text-[11px] font-bold text-white">${esc((s.User?.firstName || '?')[0])}</span>
                        <b class="text-xs">${esc((s.User?.firstName || '') + ' ' + (s.User?.lastName || ''))}</b>
                    </div>
                    <span class="num text-[11px] text-slate-400">${esc(s.studentId || s.student_id || '')}</span>
                </div>`).join('');
        } catch (e) {
            el.innerHTML = '<p class="px-3 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
        }
    }
    async function loadTeachers() {
        const el = document.getElementById('dt-teachers-list');
        el.innerHTML = 'در حال بارگذاری…';
        try {
            const res = await api('/classes/' + detailClassId + '/teachers');
            const rows = res.data || [];
            if (!rows.length) { el.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">معلمی اختصاص نیافته</p>'; return; }
            el.innerHTML = rows.map(a => `
                <div class="mb-2 flex items-center justify-between rounded-lg bg-surface-light px-3.5 py-2.5">
                    <div>
                        <b class="block text-xs">${esc(a.Teacher?.User ? (a.Teacher.User.firstName || '') + ' ' + (a.Teacher.User.lastName || '') : '—')}</b>
                        <span class="text-[10px] text-slate-400">${esc(a.role || '')} ${a.Subject ? '• ' + esc(a.Subject.subjectName) : ''}</span>
                    </div>
                    <button data-rm-teacher="${a.id}" class="rounded-md px-2 py-1 text-[11px] font-bold text-red-500 hover:bg-red-50">حذف</button>
                </div>`).join('');
            el.querySelectorAll('[data-rm-teacher]').forEach(b => b.addEventListener('click', async () => {
                if (!confirm('معلم از کلاس حذف شود؟')) return;
                try { await api('/classes/teachers/' + b.dataset.rmTeacher, { method: 'DELETE' }); loadTeachers(); }
                catch (e) { alert(e.message); }
            }));
        } catch (e) {
            el.innerHTML = '<p class="px-3 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
        }
    }
    document.getElementById('dt-add-teacher').addEventListener('click', () => openModal('assign-modal'));
    document.getElementById('as-save').addEventListener('click', async () => {
        const teacherId = document.getElementById('as-teacher').value;
        if (!teacherId) return alert('معلم را انتخاب کنید');
        const btn = document.getElementById('as-save');
        btn.disabled = true;
        btn.textContent = 'در حال ذخیره…';
        try {
            await api('/classes/' + detailClassId + '/teachers', {
                method: 'POST',
                body: {
                    teacherId: Number(teacherId),
                    role: document.getElementById('as-role').value,
                    subjectId: document.getElementById('as-subject').value ? Number(document.getElementById('as-subject').value) : null,
                    status: 'active',
                },
            });
            alert('معلم به کلاس اختصاص یافت');
            closeModal('assign-modal');
            document.getElementById('as-teacher').value = '';
            loadTeachers();
        } catch (e) {
            alert(e.message || 'خطا در ذخیره‌سازی');
        } finally {
            btn.disabled = false;
            btn.textContent = 'اختصاص';
        }
    });
})();
</script>
@endpush
