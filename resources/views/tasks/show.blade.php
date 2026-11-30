<x-layouts.app>
    <x-slot:title>{{ $task->document_number }} — {{ $task->title }}</x-slot:title>
    <x-slot:pageHeading>Rincian Tugas {{ $task->category_label }}</x-slot:pageHeading>

    <div class="max-w-5xl mx-auto space-y-6">
        <!-- Top Navigation -->
        <div class="flex items-center justify-between">
            @php
                $defaultBackRoute = route('tasks.category', $task->category);
                $backCandidate = request()->query('back_to') ?: (request()->query('return_to') ?: url()->previous());
                $backUrl = \App\Services\UrlSecurity::getSafeInternalUrl($backCandidate, $defaultBackRoute);
            @endphp
            <a href="{{ $backUrl }}" 
               onclick="if (window.history.length > 1 && document.referrer && document.referrer.includes(new URL('{{ $backUrl }}', window.location.origin).pathname)) { window.history.back(); return false; }"
               class="inline-flex items-center gap-1 text-xs font-semibold text-blue-500 hover:opacity-80">
                &larr; Kembali ke {{ $task->category_label }}
            </a>

            @if(auth()->user()->isAdmin())
            <div class="flex items-center gap-2">
                <a href="{{ route('tasks.edit', ['task' => $task, 'back_to' => request()->fullUrl(), 'return_to' => request()->fullUrl()]) }}" class="px-3 py-1.5 rounded-lg bg-[var(--surface-2)] hover:bg-[var(--surface-3)] text-[var(--text)] text-xs font-semibold transition-colors">
                    Edit Tugas
                </a>
                <form method="POST" action="{{ route('tasks.destroy', $task) }}" onsubmit="return confirm('Apakah Anda yakin ingin menghapus tugas ini?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-500/10 hover:bg-rose-500/20 text-rose-500 text-xs font-semibold transition-colors">
                        Hapus
                    </button>
                </form>
            </div>
            @endif
        </div>

        <!-- Task Main Header Card -->
        <div class="theme-card p-6">
            <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4">
                <div class="space-y-2">
                    <div class="flex flex-wrap items-center gap-2">
                        <!-- Category Badge -->
                        <span class="px-2.5 py-1 rounded-md text-xs font-extrabold uppercase
                            {{ $task->category === 'sso_open' ? 'bg-cyan-500/15 text-cyan-400 border border-cyan-500/20' : '' }}
                            {{ $task->category === 'baa' ? 'bg-amber-500/15 text-amber-500 border border-amber-500/20' : '' }}
                            {{ $task->category === 'bai' ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : '' }}
                            {{ $task->category === 'exception' ? 'bg-rose-500/15 text-rose-500 border border-rose-500/20' : '' }}
                            {{ $task->category === 'kontrak_exp' ? 'bg-purple-500/15 text-purple-400 border border-purple-500/20' : '' }}">
                            {{ $task->category_label }}
                        </span>

                        <!-- Document Number -->
                        <span class="px-2.5 py-1 rounded-md bg-[var(--surface-2)] font-mono text-xs font-bold text-[var(--text)] border border-[var(--border)]">
                            {{ $task->document_number }}
                        </span>

                        @if($task->mutation)
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[var(--surface-2)] text-[var(--text)] border border-[var(--border)]">
                            {{ $task->mutation->nama }}
                        </span>
                        @endif

                        @if($task->kp)
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-[var(--surface-2)] text-[var(--text)] border border-[var(--border)]">
                            🏢 KP {{ $task->kp_label }}
                        </span>
                        @endif

                        @if($task->kategori_segmen && $task->category !== 'contract_verification')
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $task->kategori_segmen === 'pln' ? 'bg-sky-500/15 text-sky-400' : 'bg-emerald-500/15 text-emerald-400' }}">
                            🏷️ {{ $task->kategori_segmen_label }}
                        </span>
                        @endif
                    </div>

                    <h1 class="text-xl sm:text-2xl font-black text-[var(--text)] leading-tight">
                        {{ $task->title }}
                    </h1>

                    @if($task->customer_name || $task->service_type)
                    <div class="flex flex-wrap items-center gap-4 text-xs text-[var(--text-muted)] pt-1">
                        @if($task->customer_name)
                            <span class="flex items-center gap-1 font-medium">
                                🏢 Pelanggan: <strong class="text-[var(--text)]">{{ $task->customer_name }}</strong>
                                @if($task->is_ppb)
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-sky-100 text-sky-700 border border-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:border-sky-800">
                                        PPB
                                    </span>
                                @endif
                            </span>
                        @endif
                        @if($task->service_type)
                            <span class="flex items-center gap-1 font-medium">
                                🌐 Layanan: <strong class="text-[var(--text)]">{{ $task->service_type }}</strong>
                            </span>
                        @endif
                    </div>
                    @endif
                </div>

                <!-- Status Pill Box -->
                <div class="text-left md:text-right shrink-0">
                    <span class="inline-block px-3.5 py-1.5 rounded-full text-xs font-bold
                        {{ $task->status === 'pending' ? 'bg-[var(--surface-2)] text-[var(--text-muted)] border border-[var(--border)]' : '' }}
                        {{ $task->status === 'in_progress' ? 'bg-blue-500/15 text-blue-500 border border-blue-500/20' : '' }}
                        {{ $task->status === 'submitted' ? 'bg-purple-500/15 text-purple-400 border border-purple-500/20' : '' }}
                        {{ $task->status === 'approved' ? 'bg-emerald-500/15 text-emerald-400 border border-emerald-500/20' : '' }}
                        {{ $task->status === 'rejected' ? 'bg-rose-500/15 text-rose-500 border border-rose-500/20' : '' }}">
                        {{ $task->status_label }}
                    </span>
                    <p class="text-[11px] text-[var(--text-muted)] mt-1">Dibuat: {{ $task->created_at->format('d/m/Y H:i') }}</p>
                </div>
            </div>

            @if($task->verification_note)
            <div class="mt-6 pt-5 border-t border-[var(--border)]">
                <h4 class="text-xs font-bold text-amber-500 uppercase tracking-wider mb-2">Catatan Verifikasi Kontrak</h4>
                <div class="p-4 rounded-xl bg-amber-500/10 border border-amber-500/25 text-sm font-semibold text-[var(--text)] whitespace-pre-line">{{ $task->verification_note }}</div>
            </div>
            @endif

            <!-- Description -->
            @if($task->description)
            <div class="mt-6 pt-5 border-t border-[var(--border)]">
                <h4 class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wider mb-2">Instruksi Pengerjaan</h4>
                <div class="p-4 rounded-xl bg-[var(--surface-2)] border border-[var(--border)] text-sm text-[var(--text)] whitespace-pre-line">
                    {{ $task->description }}
                </div>
            </div>
            @endif
        </div>

        <!-- Task Metadata Grid: PIC, Dates, Timeline -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <!-- PIC Card -->
            <div class="theme-card p-5">
                <p class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wider mb-2">Karyawan Penanggung Jawab</p>
                @if($task->user)
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-blue-600 text-white font-bold flex items-center justify-center text-sm shadow-xs">
                        {{ strtoupper(substr($task->user->name, 0, 1)) }}
                    </div>
                    <div>
                        <p class="text-sm font-bold text-[var(--text)]">{{ $task->user->name }}</p>
                        <p class="text-xs text-[var(--text-muted)]">{{ $task->user->nip ? 'NIP: '.$task->user->nip : $task->user->email }}</p>
                        @if($task->user->department)
                            <p class="text-[11px] text-blue-500">{{ $task->user->department }}</p>
                        @endif
                    </div>
                </div>
                @else
                <p class="text-xs text-amber-600 dark:text-amber-400 italic font-semibold">Belum ada PIC</p>
                @endif
            </div>

            <!-- Sales Card -->
            <div class="theme-card p-5">
                <p class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wider mb-2">Sales (dari Excel)</p>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-emerald-500/15 text-emerald-400 font-bold flex items-center justify-center text-sm shadow-xs">
                        💼
                    </div>
                    <div>
                        @if($task->sales_name && strtolower(trim($task->sales_name)) !== 'not' && trim($task->sales_name) !== '-')
                            <p class="text-sm font-bold text-[var(--text)]">{{ $task->sales_name }}</p>
                            <p class="text-xs text-[var(--text-muted)]">Nama Sales Asli</p>
                        @else
                            <p class="text-xs text-amber-600 dark:text-amber-400 italic font-semibold">Belum ada PIC</p>
                        @endif
                    </div>
                </div>
            </div>

            <!-- Due Date Card -->
            <div class="theme-card p-5">
                <p class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wider mb-2">Batas Waktu (Deadline)</p>
                <div class="space-y-1">
                    <p class="text-base font-extrabold {{ $task->is_overdue ? 'text-rose-500' : ($task->is_due_soon ? 'text-amber-500' : 'text-[var(--text)]') }}">
                        {{ $task->due_date ? $task->due_date->translatedFormat('l, d F Y') : 'Tidak ditentukan' }}
                    </p>
                    @if($task->status !== 'approved' && $task->due_date)
                    <p class="text-xs font-semibold {{ $task->is_overdue ? 'text-rose-500' : ($task->is_due_soon ? 'text-amber-500' : 'text-[var(--text-muted)]') }}">
                        @if($task->is_overdue)
                            🚨 Telah melewati batas waktu ({{ $task->due_date->diffForHumans() }})
                        @elseif($task->is_due_soon)
                            ⚠️ Deadline Segera! ({{ $task->due_date->diffForHumans() }})
                        @else
                            ⏳ {{ $task->due_date->diffForHumans() }}
                        @endif
                    </p>
                    @endif
                    @if($task->comments)
                    <div class="mt-2 pt-2 border-t border-[var(--border)]">
                        <p class="text-[11px] font-bold text-[var(--text-muted)] uppercase tracking-wider mb-1">Komentar:</p>
                        <p class="text-xs text-rose-500 bg-rose-500/10 p-2 rounded-lg border border-rose-500/20">{{ $task->comments }}</p>
                    </div>
                    @endif
                </div>
            </div>

            <!-- Assigner Card -->
            <div class="theme-card p-5">
                <p class="text-xs font-bold text-[var(--text-muted)] uppercase tracking-wider mb-2">Diberikan Oleh</p>
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-full bg-[var(--surface-2)] text-amber-500 font-bold flex items-center justify-center text-sm border border-[var(--border)]">
                        ⚡
                    </div>
                    <div>
                        <p class="text-sm font-bold text-[var(--text)]">{{ $task->assigner ? $task->assigner->name : 'Administrator' }}</p>
                        <p class="text-xs text-[var(--text-muted)]">Mulai: {{ $task->start_date ? $task->start_date->format('d/m/Y') : '-' }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Submission History & Feedback (If already submitted, approved, or rejected) -->
        @if($task->submission_notes || $task->admin_notes)
        <div class="theme-card p-6 space-y-4">
            <h3 class="text-sm font-bold text-[var(--text)]">Riwayat Penyerahan & Verifikasi</h3>

            @if($task->submission_notes)
            <div class="p-4 rounded-xl bg-purple-500/10 border border-purple-500/20 space-y-2">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold text-purple-400">Catatan Pengerjaan Karyawan:</span>
                    <span class="text-[var(--text-muted)]">{{ $task->completed_at ? $task->completed_at->format('d/m/Y H:i') : '' }}</span>
                </div>
                <p class="text-sm text-[var(--text)] whitespace-pre-line">{{ $task->submission_notes }}</p>

                @if($task->submission_attachment)
                <div class="pt-2">
                    <a href="{{ asset('storage/'.$task->submission_attachment) }}" target="_blank"
                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-[var(--surface)] border border-[var(--border)] text-xs font-semibold text-purple-400 hover:bg-[var(--surface-2)] shadow-2xs">
                        📎 Unduh Lampiran Bukti
                    </a>
                </div>
                @endif
            </div>
            @endif

            @if($task->admin_notes)
            <div class="p-4 rounded-xl {{ $task->status === 'approved' ? 'bg-emerald-500/10 border-emerald-500/20 text-emerald-400' : 'bg-rose-500/10 border-rose-500/20 text-rose-500' }} border space-y-1">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-bold {{ $task->status === 'approved' ? 'text-emerald-400' : 'text-rose-500' }}">
                        {{ $task->status === 'approved' ? '✅ Catatan Persetujuan Admin:' : '❌ Catatan Revisi Admin:' }}
                    </span>
                    <span class="text-[var(--text-muted)]">{{ $task->reviewed_at ? $task->reviewed_at->format('d/m/Y H:i') : '' }}</span>
                </div>
                <p class="text-sm whitespace-pre-line">{{ $task->admin_notes }}</p>
            </div>
            @endif
        </div>
        @endif

        <!-- WORKFLOW ACTIONS -->

        <!-- 1. ADMIN ACTIONS: APPROVE OR REJECT (IF USER SUBMITTED) -->
        @if(auth()->user()->isAdmin() && $task->status !== 'approved')
        <div class="theme-card p-6 border-2 border-blue-500/40">
            <div class="flex items-center gap-2 mb-4">
                <span class="p-1 rounded-lg bg-[var(--primary-soft)] text-blue-500 font-bold">⚡</span>
                <div>
                    <h3 class="text-base font-bold text-[var(--text)]">Panel Keputusan Administrator</h3>
                    <p class="text-xs text-[var(--text-muted)]">Anda dapat menerima tugas ini atau menolaknya untuk diperbaiki oleh karyawan.</p>
                </div>
            </div>

            <form method="POST" action="{{ route('tasks.review', $task) }}" class="space-y-4">
                @csrf

                <div>
                    <label for="admin_notes" class="block text-xs font-bold text-[var(--text)] uppercase tracking-wider mb-1.5">
                        Catatan Verifikasi Admin (Opsional / Alasan Revisi)
                    </label>
                    <textarea id="admin_notes" name="admin_notes" rows="3"
                        placeholder="Berikan apresiasi jika disetujui, atau tuliskan poin-poin yang perlu diperbaiki jika ditolak..."
                        class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--surface-2)] border border-[var(--border)] text-[var(--text)] text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('admin_notes', $task->admin_notes) }}</textarea>
                </div>

                <div class="flex flex-wrap items-center gap-3 pt-2">
                    <button type="submit" name="action" value="approve"
                        class="px-5 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-sm shadow-sm transition-colors flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path></svg>
                        Setujui Tugas (Approve & Selesai)
                    </button>

                    <button type="submit" name="action" value="reject"
                        class="px-5 py-2.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-sm shadow-sm transition-colors flex items-center gap-2">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path></svg>
                        Tolak Tugas (Minta Revisi)
                    </button>
                </div>
            </form>
        </div>
        @endif

        <!-- 2. USER ACTIONS: COMPLETE CHECKBOX & SUBMIT WORK (IF ASSIGNED TO CURRENT USER) -->
        @if(!auth()->user()->isAdmin() && $task->user_id === auth()->id())
            @include('tasks.partials.complete-checkbox', ['task' => $task, 'mode' => 'detail'])

            @if($task->status === 'pending')
            <div class="bg-[var(--primary-soft)] rounded-2xl border border-[var(--border)] p-6 flex items-center justify-between">
                <div>
                    <h4 class="text-sm font-bold text-[var(--text)]">Mulai Mengerjakan Tugas Ini?</h4>
                    <p class="text-xs text-[var(--text-muted)] mt-0.5">Tandai bahwa Anda sedang aktif memproses tugas ini.</p>
                </div>
                <form method="POST" action="{{ route('tasks.start', $task) }}">
                    @csrf
                    <button type="submit" class="px-5 py-2.5 rounded-xl theme-btn-primary text-white font-bold text-xs shadow-md transition-all">
                        Mulai Kerjakan
                    </button>
                </form>
            </div>
            @endif

            @if(in_array($task->status, ['pending', 'in_progress', 'rejected']))
            <div class="theme-card p-6">
                <h3 class="text-base font-bold text-[var(--text)] mb-1">Kirim Hasil Pengerjaan Tugas</h3>
                <p class="text-xs text-[var(--text-muted)] mb-4">Jika tugas telah selesai dikerjakan, berikan keterangan dan lampiran untuk ditinjau oleh Admin.</p>

                <form method="POST" action="{{ route('tasks.submit', $task) }}" enctype="multipart/form-data" class="space-y-4">
                    @csrf

                    <div class="p-4 rounded-xl {{ $task->is_overdue ? 'bg-rose-500/10 border border-rose-500/20' : 'bg-[var(--surface-2)] border border-[var(--border)]' }}">
                        <label for="comments" class="block text-xs font-bold {{ $task->is_overdue ? 'text-rose-500' : 'text-[var(--text)]' }} uppercase tracking-wider mb-1.5 flex items-center gap-1.5">
                            @if($task->is_overdue)
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"></path></svg>
                            @endif
                            Komentar {{ $task->is_overdue ? '(Wajib - Terlambat)' : '(Opsional)' }}
                        </label>
                        @if($task->is_overdue)
                        <p class="text-[11px] text-rose-500 mb-2">Tugas ini telah melewati batas waktu ({{ $task->due_date->format('d/m/Y') }}). Silakan berikan alasan keterlambatan.</p>
                        @endif
                        <textarea id="comments" name="comments" rows="2" {{ $task->is_overdue ? 'required' : '' }}
                            placeholder="{{ $task->is_overdue ? 'Tuliskan alasan mengapa tugas ini terlambat...' : 'Tambahkan komentar opsional...' }}"
                            class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--surface)] border {{ $task->is_overdue ? 'border-rose-400 focus:ring-rose-500' : 'border-[var(--border)] focus:ring-blue-500' }} text-[var(--text)] text-sm focus:outline-none focus:ring-2">{{ old('comments', $task->comments) }}</textarea>
                    </div>

                    <div>
                        <label for="submission_notes" class="block text-xs font-bold text-[var(--text)] uppercase tracking-wider mb-1.5">
                            Catatan Pengerjaan / Penjelasan <span class="text-rose-500">*</span>
                        </label>
                        <textarea id="submission_notes" name="submission_notes" rows="3" required
                            placeholder="Jelaskan tindakan yang sudah dilakukan, nomor referensi dokumen, hasil pengujian, dll..."
                            class="w-full px-3.5 py-2.5 rounded-xl bg-[var(--surface-2)] border border-[var(--border)] text-[var(--text)] text-sm focus:outline-none focus:ring-2 focus:ring-blue-500">{{ old('submission_notes') }}</textarea>
                    </div>

                    <div>
                        <label for="attachment" class="block text-xs font-bold text-[var(--text)] uppercase tracking-wider mb-1.5">
                            Upload Bukti Dokumen / Scan / Foto (Opsional)
                        </label>
                        <input type="file" id="attachment" name="attachment"
                            class="w-full text-xs text-[var(--text-muted)] file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[var(--primary-soft)] file:text-blue-500 hover:file:opacity-90">
                        <p class="text-[11px] text-[var(--text-muted)] mt-1">Format: PDF, PNG, JPG, ZIP, DOCX, XLSX (Maks. 10MB)</p>
                    </div>

                    <div class="pt-2">
                        <button type="submit"
                            class="px-6 py-2.5 rounded-xl theme-btn-primary text-white font-bold text-sm shadow-md transition-all">
                            Serahkan Tugas ke Admin untuk Diverifikasi &rarr;
                        </button>
                    </div>
                </form>
            </div>
            @endif
        @endif
    </div>
</x-layouts.app>

