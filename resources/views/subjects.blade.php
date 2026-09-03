@extends('layouts.app')

@section('title', 'دروس | مدرسان')

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-primary">مدیریت دروس</h1>
                <p class="mt-1 text-sm text-slate-400 num">{{ number_format(count($subjects), 0, '.', '') }} درس در برنامه‌ی آموزشی</p>
            </div>
            <button id="sb-new" class="btn-primary">+ درس جدید</button>
        </div>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($subjects as $s)
                <div class="card p-5 transition-shadow hover:shadow-e2">
                    <div class="flex items-start justify-between">
                        <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary/8 text-primary">
                            <svg viewBox="0 0 24 24" class="h-[18px] w-[18px]" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M4.5 19V5a2.5 2.5 0 0 1 2.5-2.5h12.5V19H7A2.5 2.5 0 0 0 4.5 21.5"/></svg>
                        </span>
                        <span class="rounded-full bg-blue-100 px-2.5 py-1 text-[11px] font-bold text-blue-700">{{ number_format($s->credit_hours, 0, '.', '') }} واحد</span>
                    </div>
                    <b class="mt-3 block text-sm font-extrabold text-primary">{{ $s->subject_name }}</b>
                    <span class="num text-[11px] text-slate-400">{{ $s->subject_code }}</span>
                    <div class="mt-4 flex gap-1.5 border-t border-slate-100 pt-3">
                        <button data-edit="{{ $s->id }}" data-name="{{ $s->subject_name }}" data-code="{{ $s->subject_code }}" data-hours="{{ $s->credit_hours }}" data-desc="{{ $s->description }}"
                            class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 transition-colors hover:border-secondary hover:text-secondary" title="ویرایش">✏️</button>
                        <button data-del="{{ $s->id }}" data-name="{{ $s->subject_name }}" class="flex h-8 w-8 items-center justify-center rounded-md border border-slate-200 transition-colors hover:border-red-400 hover:text-red-500" title="حذف">🗑️</button>
                    </div>
                </div>
            @empty
                <div class="card p-10 text-center text-sm text-slate-400 sm:col-span-2 lg:col-span-3">درسی ثبت نشده</div>
            @endforelse
        </div>
    </div>

    {{-- ============ Create/edit modal ============ --}}
    <div id="sb-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-md animate-fade-in p-6">
            <h2 id="sb-title" class="mb-4 text-sm font-extrabold text-primary">درس جدید</h2>
            <div class="space-y-4">
                <label class="block text-xs font-bold text-slate-500">نام درس<span class="text-red-500">*</span>
                    <input id="sb-name" class="input mt-1.5" />
                </label>
                <div class="grid grid-cols-2 gap-4">
                    <label class="block text-xs font-bold text-slate-500">کد درس
                        <input id="sb-code" class="input mt-1.5" />
                    </label>
                    <label class="block text-xs font-bold text-slate-500">تعداد واحد
                        <input id="sb-hours" type="number" class="input mt-1.5 num" value="2" min="1" max="10" />
                    </label>
                </div>
                <label class="block text-xs font-bold text-slate-500">توضیحات
                    <textarea id="sb-desc" rows="3" class="input mt-1.5 resize-none"></textarea>
                </label>
            </div>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="sb-modal">انصراف</button>
                <button id="sb-save" class="btn-primary">افزودن</button>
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
    document.getElementById('sb-modal').addEventListener('click', e => { if (e.target === document.getElementById('sb-modal')) closeModal('sb-modal'); });

    let editingId = null;
    document.getElementById('sb-new').addEventListener('click', () => {
        editingId = null;
        document.getElementById('sb-title').textContent = 'درس جدید';
        document.getElementById('sb-name').value = '';
        document.getElementById('sb-code').value = '';
        document.getElementById('sb-hours').value = '2';
        document.getElementById('sb-desc').value = '';
        openModal('sb-modal');
    });
    document.querySelectorAll('[data-edit]').forEach(b => b.addEventListener('click', () => {
        editingId = b.dataset.edit;
        document.getElementById('sb-title').textContent = 'ویرایش درس';
        document.getElementById('sb-name').value = b.dataset.name || '';
        document.getElementById('sb-code').value = b.dataset.code || '';
        document.getElementById('sb-hours').value = b.dataset.hours || '2';
        document.getElementById('sb-desc').value = b.dataset.desc || '';
        openModal('sb-modal');
    }));
    document.getElementById('sb-save').addEventListener('click', async () => {
        const payload = {
            subjectName: document.getElementById('sb-name').value.trim(),
            subjectCode: document.getElementById('sb-code').value.trim(),
            creditHours: Number(document.getElementById('sb-hours').value) || 2,
            description: document.getElementById('sb-desc').value.trim(),
        };
        if (!payload.subjectName) return alert('نام درس را وارد کنید');
        const btn = document.getElementById('sb-save');
        btn.disabled = true;
        btn.textContent = 'در حال ذخیره…';
        try {
            if (editingId) await api('/subjects/' + editingId, { method: 'PUT', body: payload });
            else await api('/subjects', { method: 'POST', body: payload });
            alert(editingId ? 'درس به‌روزرسانی شد' : 'درس جدید افزوده شد');
            closeModal('sb-modal');
            setTimeout(() => location.reload(), 400);
        } catch (e) {
            alert(e.message || 'خطا در ذخیره‌سازی');
        } finally {
            btn.disabled = false;
            btn.textContent = 'افزودن';
        }
    });
    document.querySelectorAll('[data-del]').forEach(b => b.addEventListener('click', async () => {
        if (!confirm('آیا از حذف «' + b.dataset.name + '» مطمئن هستید؟')) return;
        try {
            await api('/subjects/' + b.dataset.del, { method: 'DELETE' });
            alert('درس حذف شد');
            location.reload();
        } catch (e) {
            alert(e.message || 'خطا در حذف');
        }
    }));
})();
</script>
@endpush
