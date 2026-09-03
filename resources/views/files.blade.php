@extends('layouts.app')

@section('title', 'فایل‌ها | مدرسان')

@php
    $role = \Illuminate\Support\Facades\Session::get('web_user.role') ?? 'admin';
    $canManage = in_array($role, ['admin', 'teacher']);
    $icons = [
        'image' => '🖼️', 'video' => '🎬', 'audio' => '🎵', 'document' => '📄', 'spreadsheet' => '📊',
        'presentation' => '📽️', 'archive' => '🗜️', 'pdf' => '📕', 'other' => '📎',
    ];
@endphp

@section('content')
    <div class="animate-fade-in space-y-4">
        <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-xl font-extrabold text-primary">فایل‌ها</h1>
                <p class="mt-1 text-sm text-slate-400 num">{{ number_format(count($items), 0, '.', '') }} فایل در ریشه</p>
            </div>
            @if ($canManage)
                <div class="flex gap-2">
                    <button id="fl-folder" class="btn-ghost !border !border-slate-200">+ پوشه جدید</button>
                    <label class="btn-primary cursor-pointer">+ بارگذاری فایل
                        <input id="fl-upload" type="file" multiple class="hidden" />
                    </label>
                </div>
            @endif
        </div>

        {{-- ============ Folders ============ --}}
        <div class="card p-4">
            <h2 class="mb-3 text-sm font-extrabold text-primary">پوشه‌ها</h2>
            <div class="flex flex-wrap gap-2">
                @forelse ($folders as $f)
                    <div class="flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2">
                        <span class="text-lg">📁</span>
                        <b class="text-xs text-primary">{{ $f->name }}</b>
                    </div>
                @empty
                    <p class="text-xs text-slate-400">پوشه‌ای در ریشه نیست</p>
                @endforelse
            </div>
        </div>

        {{-- ============ Files ============ --}}
        <div class="card scroll-thin overflow-x-auto">
            <table class="w-full min-w-[640px] text-right text-sm">
                <thead>
                    <tr class="border-b border-slate-200/70 bg-surface-light text-right text-xs font-bold text-slate-400">
                        <th class="px-4 py-3">فایل</th>
                        <th class="px-4 py-3">نوع</th>
                        <th class="px-4 py-3">اندازه</th>
                        <th class="px-4 py-3">تاریخ</th>
                        <th class="px-4 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($items as $f)
                        <tr>
                            <td class="px-4 py-3">
                                <div class="flex items-center gap-2.5">
                                    <span class="text-lg">{{ $icons[$f->kind] ?? $icons['other'] }}</span>
                                    <b class="text-primary">{{ $f->original_name ?? $f->name }}</b>
                                </div>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-400">{{ $f->kind ?? '—' }}</td>
                            <td class="num px-4 py-3 text-xs text-slate-500">{{ $f->size_bytes ? number_format($f->size_bytes / 1024, 1, '.', '').' KB' : '—' }}</td>
                            <td class="num px-4 py-3 text-xs text-slate-500">{{ $f->created_at ? \Carbon\Carbon::parse($f->created_at)->format('Y/m/d') : '—' }}</td>
                            <td class="px-4 py-3">
                                <a href="{{ '/uploads/'.($f->url ?? $f->path) }}" target="_blank" class="rounded-md border border-slate-200 px-2 py-1 text-[11px] font-bold text-slate-600 transition-colors hover:border-secondary hover:text-secondary">دانلود</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-12 text-center text-sm text-slate-400">فایلی در ریشه نیست</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- ============ Folder modal ============ --}}
    <div id="fl-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4">
        <div class="card w-full max-w-sm animate-fade-in p-6">
            <h2 class="mb-4 text-sm font-extrabold text-primary">پوشه جدید</h2>
            <label class="block text-xs font-bold text-slate-500">نام پوشه<span class="text-red-500">*</span>
                <input id="fl-name" class="input mt-1.5" placeholder="مثلاً مستندات اداری" />
            </label>
            <div class="mt-6 flex justify-end gap-2 border-t border-slate-200/70 pt-4">
                <button class="btn-ghost" data-close="fl-modal">انصراف</button>
                <button id="fl-save" class="btn-primary">ایجاد</button>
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
    document.getElementById('fl-modal').addEventListener('click', e => { if (e.target === document.getElementById('fl-modal')) closeModal('fl-modal'); });

    /* folder */
    const folderBtn = document.getElementById('fl-folder');
    if (folderBtn) {
        folderBtn.addEventListener('click', () => { document.getElementById('fl-name').value = ''; openModal('fl-modal'); });
        document.getElementById('fl-save').addEventListener('click', async () => {
            const name = document.getElementById('fl-name').value.trim();
            if (!name) return alert('نام پوشه را وارد کنید');
            const btn = document.getElementById('fl-save');
            btn.disabled = true; btn.textContent = 'در حال ایجاد…';
            try {
                await api('/files/folders', { method: 'POST', body: { name } });
                alert('پوشه ایجاد شد'); closeModal('fl-modal'); setTimeout(() => location.reload(), 400);
            } catch (e) { alert(e.message || 'خطا'); }
            finally { btn.disabled = false; btn.textContent = 'ایجاد'; }
        });
    }

    /* upload */
    const uploadInput = document.getElementById('fl-upload');
    if (uploadInput) {
        uploadInput.addEventListener('change', async () => {
            if (!uploadInput.files.length) return;
            const form = new FormData();
            Array.from(uploadInput.files).forEach(f => form.append('files', f));
            try {
                await fetch('/api/files/upload', {
                    method: 'POST',
                    headers: { Authorization: 'Bearer ' + token },
                    body: form,
                }).then(async r => { const j = await r.json(); if (!r.ok) throw new Error(j.message || 'خطا'); return j; });
                alert('فایل‌ها بارگذاری شد');
                setTimeout(() => location.reload(), 400);
            } catch (e) {
                alert(e.message || 'خطا در بارگذاری');
            } finally {
                uploadInput.value = '';
            }
        });
    }
})();
</script>
@endpush
