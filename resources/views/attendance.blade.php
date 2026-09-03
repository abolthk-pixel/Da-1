@extends('layouts.app')

@section('title', 'حضور و غیاب | مدرسان')

@php
    $canMark = in_array($role, ['admin', 'teacher']);
    $statuses = [
        'present' => ['label' => 'حاضر', 'active' => 'bg-emerald-600 text-white', 'badge' => 'bg-emerald-100 text-emerald-700'],
        'absent' => ['label' => 'غایب', 'active' => 'bg-red-600 text-white', 'badge' => 'bg-red-100 text-red-700'],
        'leave' => ['label' => 'مرخصی', 'active' => 'bg-amber-500 text-white', 'badge' => 'bg-amber-100 text-amber-700'],
    ];
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5">
            <h1 class="text-xl font-extrabold text-primary">
                {{ $canMark ? 'حضور و غیاب' : ($role === 'parent' ? 'حضور فرزندم' : 'حضور و غیاب من') }}
            </h1>
            <p class="mt-1 text-sm text-slate-400">{{ $canMark ? 'ثبت حضور امروز' : 'مشاهده‌ی سابقه — فقط قابل مشاهده است' }}</p>
        </div>

        @if ($canMark)
            {{-- ============ Admin/Teacher: marker ============ --}}
            <div class="mb-5 flex justify-end">
                <button id="a-submit" class="btn-primary">ثبت نهایی</button>
            </div>
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-[280px_1fr]">
                <div class="card h-fit p-5">
                    <label class="block text-xs font-bold text-slate-500">کلاس
                        <select id="a-class" class="input mt-1.5">
                            <option value="">انتخاب کنید</option>
                            @foreach ($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->class_name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <div class="mt-4 space-y-2">
                        @foreach ($statuses as $key => $st)
                            <div class="flex items-center justify-between rounded-lg bg-surface-light px-3.5 py-2.5">
                                <span class="text-xs font-bold">{{ $st['label'] }}</span>
                                <span class="num text-sm font-extrabold" data-count="{{ $key }}">۰</span>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="card scroll-thin max-h-[560px] overflow-y-auto p-3">
                    <p id="a-empty" class="px-3 py-12 text-center text-sm text-slate-400">ابتدا یک کلاس انتخاب کنید</p>
                    <div id="a-list"></div>
                </div>
            </div>
        @elseif ($role === 'parent')
            {{-- ============ Parent: pick child ============ --}}
            <div class="card p-5">
                <label class="block text-xs font-bold text-slate-500">فرزند
                    <select id="p-child" class="input mt-1.5">
                        <option value="">انتخاب کنید</option>
                        @foreach ($children as $ch)
                            <option value="{{ $ch->id }}">{{ ($ch->user->first_name ?? '').' '.($ch->user->last_name ?? '') }}</option>
                        @endforeach
                    </select>
                </label>
            </div>
            <div class="card scroll-thin max-h-[460px] overflow-y-auto p-3">
                <p id="p-rows" class="px-3 py-12 text-center text-sm text-slate-400">ابتدا فرزند خود را انتخاب کنید</p>
            </div>
        @else
            {{-- ============ Student: my history ============ --}}
            <div class="card mb-4 flex items-center gap-4 p-5">
                <div class="relative flex h-14 w-14 items-center justify-center rounded-full text-sm font-extrabold num"
                     style="background: conic-gradient(#10B981 {{ $rate * 3.6 }}deg, rgba(148,163,184,.15) 0deg)">
                    <span class="flex h-10 w-10 items-center justify-center rounded-full bg-white">{{ number_format($rate, 0, '.', '').'٪' }}</span>
                </div>
                <div>
                    <b class="block text-sm font-extrabold text-primary">نرخ حضور کلی</b>
                    <span class="text-xs text-slate-400">بر اساس {{ number_format($records->count(), 0, '.', '') }} روز ثبت‌شده</span>
                </div>
            </div>
            <div class="card scroll-thin max-h-[460px] overflow-y-auto p-3">
                @forelse ($records as $r)
                    @php $st = $statuses[$r->status] ?? $statuses['present']; @endphp
                    <div class="mb-2 flex items-center justify-between rounded-lg bg-surface-light px-3.5 py-2.5">
                        <span class="num text-xs text-slate-500">{{ $r->attendance_date->format('Y/m/d') }}</span>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold {{ $st['badge'] }}">{{ $st['label'] }}</span>
                    </div>
                @empty
                    <p class="px-3 py-12 text-center text-sm text-slate-400">سابقه‌ای ثبت نشده</p>
                @endforelse
            </div>
        @endif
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
    const fa = n => Number(n || 0).toLocaleString('fa-IR');
    const faDate = iso => { if (!iso) return ''; const d = new Date(iso + (iso.length === 10 ? 'T00:00:00' : '')); return d.toLocaleDateString('fa-IR'); };
    const STATUSES = @json($statuses);

    /* ---------- Admin/Teacher marker ---------- */
    const classEl = document.getElementById('a-class');
    if (classEl) {
        const listEl = document.getElementById('a-list');
        const emptyEl = document.getElementById('a-empty');
        const submitBtn = document.getElementById('a-submit');
        let students = [];
        let draft = {};
        const today = new Date().toISOString().slice(0, 10);

        function updateCounts() {
            const counts = { present: 0, absent: 0, leave: 0 };
            students.forEach(s => { counts[draft[s.id] || 'present']++; });
            Object.keys(counts).forEach(k => {
                const el = document.querySelector('[data-count="' + k + '"]');
                if (el) el.textContent = fa(counts[k]);
            });
        }

        function render() {
            if (!students.length) {
                listEl.innerHTML = '';
                emptyEl.style.display = 'block';
                return;
            }
            emptyEl.style.display = 'none';
            listEl.innerHTML = students.map(s => {
                const status = draft[s.id] || 'present';
                const name = esc((s.User?.firstName ?? '') + ' ' + (s.User?.lastName ?? ''));
                const initial = esc((s.User?.firstName ?? '?')[0] || '?');
                const btns = Object.keys(STATUSES).map(k =>
                    `<button data-st="${k}" data-sid="${s.id}" class="rounded-md px-2.5 py-1 text-[11px] font-bold transition-colors ${status === k ? STATUSES[k].active : 'text-slate-400'}">${STATUSES[k].label}</button>`
                ).join('');
                return `<div class="mb-2 flex items-center justify-between rounded-lg bg-surface-light px-3.5 py-2.5">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-8 w-8 items-center justify-center rounded-md bg-secondary/80 text-[11px] font-bold text-white">${initial}</span>
                        <b class="text-xs">${name}</b>
                    </div>
                    <div class="flex gap-1 rounded-lg bg-white p-1">${btns}</div>
                </div>`;
            }).join('');
            listEl.querySelectorAll('button[data-st]').forEach(btn => {
                btn.addEventListener('click', () => {
                    draft[btn.dataset.sid] = btn.dataset.st;
                    render();
                    updateCounts();
                });
            });
        }

        classEl.addEventListener('change', async () => {
            const classId = classEl.value;
            students = [];
            draft = {};
            if (!classId) { listEl.innerHTML = ''; emptyEl.style.display = 'block'; updateCounts(); return; }
            emptyEl.style.display = 'none';
            listEl.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>';
            try {
                const res = await api('/classes/' + classId + '/students');
                students = res.data || [];
                render();
                updateCounts();
            } catch (e) {
                listEl.innerHTML = '<p class="px-3 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
            }
        });

        submitBtn.addEventListener('click', async () => {
            const classId = classEl.value;
            if (!classId) return alert('ابتدا یک کلاس انتخاب کنید');
            if (!students.length) return alert('دانش‌آموزی در این کلاس نیست');
            const entries = students.map(s => ({ studentId: s.id, status: draft[s.id] || 'present' }));
            submitBtn.disabled = true;
            submitBtn.textContent = 'در حال ثبت…';
            try {
                await api('/attendance', {
                    method: 'POST',
                    body: { classId: Number(classId), attendanceDate: today, entries },
                });
                alert('حضور و غیاب با موفقیت ثبت شد');
            } catch (e) {
                alert(e.message || 'خطا در ثبت حضور و غیاب');
            } finally {
                submitBtn.disabled = false;
                submitBtn.textContent = 'ثبت نهایی';
            }
        });
    }

    /* ---------- Parent: child history ---------- */
    const pChild = document.getElementById('p-child');
    if (pChild) {
        const pRows = document.getElementById('p-rows');
        pChild.addEventListener('change', async () => {
            const childId = pChild.value;
            pRows.innerHTML = '<p class="px-3 py-8 text-center text-sm text-slate-400">در حال بارگذاری…</p>';
            if (!childId) {
                pRows.innerHTML = '<p class="px-3 py-12 text-center text-sm text-slate-400">ابتدا فرزند خود را انتخاب کنید</p>';
                return;
            }
            try {
                const res = await api('/students/' + childId + '/attendance');
                const records = (res.data && res.data.records) || res.data || [];
                if (!records.length) {
                    pRows.innerHTML = '<p class="px-3 py-12 text-center text-sm text-slate-400">سابقه‌ای ثبت نشده</p>';
                    return;
                }
                pRows.innerHTML = records.map(r => {
                    const st = STATUSES[r.status] || STATUSES.present;
                    return `<div class="mb-2 flex items-center justify-between rounded-lg bg-surface-light px-3.5 py-2.5">
                        <span class="num text-xs text-slate-500">${faDate(r.attendanceDate || r.attendance_date)}</span>
                        <span class="rounded-full px-2.5 py-1 text-[11px] font-bold ${st.badge}">${st.label}</span>
                    </div>`;
                }).join('');
            } catch (e) {
                pRows.innerHTML = '<p class="px-3 py-8 text-center text-sm text-red-500">' + esc(e.message) + '</p>';
            }
        });
    }
})();
</script>
@endpush
