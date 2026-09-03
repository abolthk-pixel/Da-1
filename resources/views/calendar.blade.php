@extends('layouts.app')

@section('title', 'تقویم | مدرسان')

@php
    $eventTypes = [
        'general' => ['عمومی', '#2563EB'],
        'class' => ['کلاس', '#10B981'],
        'exam' => ['آزمون', '#EF4444'],
        'meeting' => ['جلسه', '#8B5CF6'],
        'holiday' => ['تعطیل', '#F59E0B'],
        'deadline' => ['مهلت', '#EC4899'],
        'assignment' => ['تکلیف', '#14B8A6'],
    ];
    $grouped = $events->groupBy(fn ($e) => \Carbon\Carbon::parse($e->start_at)->format('Y-m'));
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-primary">تقویم مدرسه</h1>
                <p class="mt-1 text-sm text-slate-400 num">{{ number_format(count($events), 0, '.', '') }} رویداد</p>
            </div>
            <button id="ev-new" class="btn-primary">+ رویداد جدید</button>
        </div>

        <div class="space-y-5">
            @forelse ($grouped as $month => $monthEvents)
                <div class="card overflow-hidden">
                    <div class="border-b border-slate-200/70 bg-surface-light p-3 font-extrabold text-primary">
                        {{ \Carbon\Carbon::parse($month)->format('F Y') }}
                    </div>
                    <div class="divide-y divide-slate-100">
                        @foreach ($monthEvents as $e)
                            @php $et = $eventTypes[$e->event_type] ?? $eventTypes['general']; @endphp
                            <div class="flex items-center gap-3 px-4 py-3">
                                <span class="h-9 w-1 shrink-0 rounded-full" style="background: {{ $et[1] }}"></span>
                                <div class="min-w-0 flex-1">
                                    <b class="block truncate text-sm font-extrabold text-primary">{{ $e->title }}</b>
                                    <span class="text-[11px] text-slate-400">
                                        {{ $et[0] }}
                                        @if ($e->room) • {{ $e->room->name }} @endif
                                    </span>
                                </div>
                                <span class="num shrink-0 text-xs text-slate-500">
                                    {{ \Carbon\Carbon::parse($e->start_at)->format('Y/m/d H:i') }}
                                </span>
                                <button data-del-event="{{ $e->id }}" class="shrink-0 rounded-md border border-slate-200 px-2 py-1 text-[11px] font-bold text-red-500 transition-colors hover:border-red-400">حذف</button>
                            </div>
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="card p-10 text-center text-sm text-slate-400">رویدادی ثبت نشده</div>
            @endforelse
        </div>
    </div>

    {{-- ============ Event modal ============ --}}
    <div id="ev-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">رویداد جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">عنوان<span class="text-red-500">*</span>
                    <input id="ev-title" class="input mt-1.5" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">نوع
                        <select id="ev-type" class="input mt-1.5">
                            @foreach ($eventTypes as $v => $et)
                                <option value="{{ $v }}">{{ $et[0] }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block text-xs font-bold text-slate-500">اتاق
                        <select id="ev-room" class="input mt-1.5">
                            <option value="">بدون اتاق</option>
                            @foreach ($rooms as $r)
                                <option value="{{ $r->id }}">{{ $r->name }}</option>
                            @endforeach
                        </select>
                    </label>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">شروع
                        <input id="ev-start" type="datetime-local" class="input mt-1.5" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">پایان
                        <input id="ev-end" type="datetime-local" class="input mt-1.5" />
                    </label>
                </div>
                <label class="block text-xs font-bold text-slate-500">توضیحات
                    <textarea id="ev-desc" rows="3" class="input mt-1.5 resize-none"></textarea>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="ev-modal">انصراف</button>
                <button id="ev-save" class="btn-primary">ثبت</button>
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
    document.getElementById('ev-modal').addEventListener('click', e => { if (e.target === document.getElementById('ev-modal')) closeModal('ev-modal'); });

    document.getElementById('ev-new').addEventListener('click', () => {
        document.getElementById('ev-title').value = '';
        document.getElementById('ev-type').value = 'general';
        document.getElementById('ev-room').value = '';
        document.getElementById('ev-start').value = '';
        document.getElementById('ev-end').value = '';
        document.getElementById('ev-desc').value = '';
        openModal('ev-modal');
    });
    document.getElementById('ev-save').addEventListener('click', async () => {
        const title = document.getElementById('ev-title').value.trim();
        if (!title) return alert('عنوان را وارد کنید');
        const btn = document.getElementById('ev-save');
        btn.disabled = true;
        btn.textContent = 'در حال ثبت…';
        try {
            await api('/calendar', {
                method: 'POST',
                body: {
                    title,
                    eventType: document.getElementById('ev-type').value,
                    roomId: document.getElementById('ev-room').value ? Number(document.getElementById('ev-room').value) : null,
                    startAt: document.getElementById('ev-start').value || null,
                    endAt: document.getElementById('ev-end').value || null,
                    description: document.getElementById('ev-desc').value.trim(),
                },
            });
            alert('رویداد ثبت شد');
            closeModal('ev-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا در ثبت رویداد');
        } finally {
            btn.disabled = false;
            btn.textContent = 'ثبت';
        }
    });
    document.querySelectorAll('[data-del-event]').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('رویداد حذف شود؟')) return;
        try {
            await api('/calendar/' + b.dataset.delEvent, { method: 'DELETE' });
            alert('رویداد حذف شد');
            location.reload();
        } catch (e) {
            alert(e.message || 'خطا');
        }
    }));
})();
</script>
@endpush
