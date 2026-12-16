<div>
    <div class="panel-header">
        <div>
            <p class="eyebrow">PESERTA DIDIK & ROMBEL</p>
            <h1 style="font-size: 24px; font-weight: 800; color: var(--dark);">Data Siswa & Penempatan Kelas</h1>
            <p style="color: var(--slate-500); font-size: 13px;">Kelola akun siswa, nomor induk (NISN), dan penempatan ke kelas aktif per semester.</p>
        </div>
        <div style="display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
            <button type="button" class="btn btn-secondary" wire:click="downloadTemplate" title="Unduh template format file Excel">
                📥 Template Excel
            </button>
            <button type="button" class="btn btn-secondary" wire:click="openImport" title="Import data siswa dari berkas Excel atau CSV">
                📤 Import Excel
            </button>
            <button type="button" class="btn btn-primary" wire:click="openCreate">
                + Tambah Siswa Baru
            </button>
        </div>
    </div>

    @if ($message)
        <div class="alert-box alert-success" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 16px;">✓</span>
                <span>{{ $message }}</span>
            </div>
            <button type="button" wire:click="$set('message', null)" style="background: none; border: none; color: inherit; cursor: pointer; font-size: 16px; line-height: 1; padding: 0 4px;" title="Tutup">✕</button>
        </div>
    @endif

    @if ($errorMessage)
        <div class="alert-box alert-danger" style="display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 20px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <span style="font-size: 16px;">⚠</span>
                <span>{{ $errorMessage }}</span>
            </div>
            <button type="button" wire:click="$set('errorMessage', null)" style="background: none; border: none; color: inherit; cursor: pointer; font-size: 16px; line-height: 1; padding: 0 4px;" title="Tutup">✕</button>
        </div>
    @endif

    <!-- Search & Filter Bar -->
    <div class="panel" style="padding: 16px 20px; margin-bottom: 20px;">
        <div style="display: flex; gap: 16px; align-items: center; flex-wrap: wrap;">
            <div style="flex: 2; min-width: 240px;">
                <label style="font-size: 12px; font-weight: 700; color: var(--slate-700); display: block; margin-bottom: 4px;">Cari Siswa</label>
                <input type="text" class="form-control" placeholder="Cari nama, NISN, atau email..." wire:model.live.debounce.300ms="search">
            </div>

            <div style="flex: 1; min-width: 180px;">
                <label style="font-size: 12px; font-weight: 700; color: var(--slate-700); display: block; margin-bottom: 4px;">Filter Kelas</label>
                <select class="form-control" wire:model.live="filterClass">
                    <option value="all">Semua Kelas</option>
                    @foreach ($classes as $c)
                        <option value="{{ $c->id }}">{{ $c->name }}</option>
                    @endforeach
                </select>
            </div>

            <div style="flex: 1; min-width: 160px;">
                <label style="font-size: 12px; font-weight: 700; color: var(--slate-700); display: block; margin-bottom: 4px;">Status Siswa</label>
                <select class="form-control" wire:model.live="filterStatus">
                    <option value="active">Siswa Aktif</option>
                    <option value="graduated">Sudah Lulus / Alumni</option>
                    <option value="all">Semua Siswa</option>
                </select>
            </div>
        </div>
    </div>

    <div class="panel">
        <div class="table-responsive" style="border: none;">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Nama Siswa</th>
                        <th>NISN (Login Siswa)</th>
                        <th>Status</th>
                        <th>Kelas Aktif</th>
                        <th>Total Poin</th>
                        <th style="text-align: right;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($students as $st)
                        @php
                            $currentClass = $st->currentClass($activeSemester);
                            $isGraduated = ! empty($st->graduated_at);
                        @endphp
                        <tr>
                            <td>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <div class="user-avatar">{{ strtoupper(substr($st->name, 0, 2)) }}</div>
                                    <div>
                                        <strong style="color: var(--dark);">{{ $st->name }}</strong>
                                        @if ($isGraduated)
                                            <div style="font-size: 11px; color: var(--slate-400);">Lulus: {{ $st->graduated_at->format('d/m/Y') }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span style="font-family: monospace; font-size: 13px; font-weight: 700; color: var(--emerald-dark); background: var(--emerald-light); padding: 4px 8px; border-radius: 6px; border: 1px solid var(--emerald-border);">
                                    {{ $st->student_number ?? '-' }}
                                </span>
                            </td>
                            <td>
                                @if ($isGraduated)
                                    <span class="badge" style="background: #e0e7ff; color: #4338ca; border: 1px solid #c7d2fe;">🎓 Lulus / Alumni</span>
                                @else
                                    <span class="badge badge-success">● Aktif</span>
                                @endif
                            </td>
                            <td>
                                @if ($isGraduated)
                                    <span class="badge badge-neutral">Alumni</span>
                                @elseif ($currentClass)
                                    <span class="badge badge-success">{{ $currentClass->name }}</span>
                                @else
                                    <span class="badge badge-warning">Belum ada kelas</span>
                                @endif
                            </td>
                            <td>
                                <b style="color: var(--emerald-dark);">{{ number_format($st->totalVerifiedPoints(), 0, ',', '.') }}</b>
                                <small style="color: var(--slate-400);">pts</small>
                            </td>
                            <td style="text-align: right;">
                                <div style="display: inline-flex; gap: 6px; justify-content: flex-end; align-items: center; flex-wrap: wrap;">
                                    @if ($isGraduated)
                                        <button 
                                            type="button" 
                                            class="btn btn-sm btn-secondary" 
                                            wire:click="ungraduateStudent({{ $st->id }})" 
                                            wire:confirm="Batalkan status kelulusan untuk siswa {{ $st->name }}?"
                                            title="Batalkan status kelulusan dan kembalikan ke siswa aktif"
                                        >
                                            ↩ Batal Lulus
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-sm btn-secondary" wire:click="openAssign({{ $st->id }})">
                                            Pindah / Set Kelas
                                        </button>
                                        <button 
                                            type="button" 
                                            class="btn btn-sm" 
                                            style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1;" 
                                            wire:click="graduateStudent({{ $st->id }})" 
                                            wire:confirm="Yakin ingin menandai siswa {{ $st->name }} sebagai LULUS? Penempatan kelas aktif akan ditutup."
                                            title="Tandai siswa telah lulus"
                                        >
                                            🎓 Luluskan
                                        </button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align: center; color: var(--slate-400); padding: 32px;">
                                Tidak ada data siswa ditemukan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div style="margin-top: 16px;">
            {{ $students->links('vendor.pagination.compact') }}
        </div>
    </div>

    <!-- Create Student Modal -->
    @if ($showCreateModal)
        <div class="modal-overlay">
            <div class="modal-dialog">
                <div class="modal-header">
                    <h3 class="modal-title">Tambah Siswa Baru</h3>
                    <button type="button" class="sidebar-close-btn" style="display:grid;" wire:click="$set('showCreateModal', false)">✕</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Nama Lengkap Siswa</label>
                        <input type="text" class="form-control" placeholder="Contoh: Naila Azzahra" wire:model="name">
                        @error('name') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label>NISN / Nomor Induk Siswa <span style="color: var(--rose);">*</span></label>
                        <input type="text" class="form-control" placeholder="Contoh: 0081234567" wire:model="studentNumber">
                        <p class="form-hint">Wajib diisi karena NISN digunakan sebagai username saat siswa login.</p>
                        @error('studentNumber') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label>Penempatan Kelas Awal</label>
                        <select class="form-control" wire:model="initialClassId">
                            <option value="">-- Pilih Kelas --</option>
                            @foreach ($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} (Tingkat {{ $c->grade_level }})</option>
                            @endforeach
                        </select>
                        @error('initialClassId') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label>Password Akun</label>
                        <input type="password" class="form-control" wire:model="password">
                        <p class="form-hint">Default: password.</p>
                        @error('password') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" wire:click="$set('showCreateModal', false)">Batal</button>
                    <button type="button" class="btn btn-primary" wire:click="saveStudent">Daftarkan Siswa</button>
                </div>
            </div>
        </div>
    @endif

    <!-- Assign Student Modal -->
    @if ($showAssignModal)
        <div class="modal-overlay">
            <div class="modal-dialog">
                <div class="modal-header">
                    <h3 class="modal-title">Penempatan Kelas Siswa</h3>
                    <button type="button" class="sidebar-close-btn" style="display:grid;" wire:click="$set('showAssignModal', false)">✕</button>
                </div>
                <div class="modal-body">
                    <div class="form-group">
                        <label>Pilih Kelas Tujuan</label>
                        <select class="form-control" wire:model="selectedClassId">
                            @foreach ($classes as $cl)
                                <option value="{{ $cl->id }}">{{ $cl->name }} (Tingkat {{ $cl->grade_level }})</option>
                            @endforeach
                        </select>
                        @error('selectedClassId') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                    <div class="form-group">
                        <label>Semester</label>
                        <select class="form-control" wire:model="selectedSemesterId">
                            @foreach ($semesters as $s)
                                <option value="{{ $s->id }}">{{ $s->name }} (TA {{ $s->academicYear?->name }})</option>
                            @endforeach
                        </select>
                        @error('selectedSemesterId') <span class="form-error">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" wire:click="$set('showAssignModal', false)">Batal</button>
                    <button type="button" class="btn btn-primary" wire:click="saveAssignment">Simpan Penempatan</button>
                </div>
            </div>
        </div>
    @endif

    <!-- Import Students Modal -->
    @if ($showImportModal)
        <div class="modal-overlay" x-data="{ importing: false, selectedFile: null }">
            <div class="modal-dialog" style="max-width: 600px;">
                <div class="modal-header">
                    <div>
                        <h3 class="modal-title">Import Data Siswa dari Excel</h3>
                        <p style="font-size: 12px; color: var(--slate-500); margin: 2px 0 0 0;">
                            Unggah berkas spreadsheet (.xlsx, .xls, .csv) untuk memasukkan data siswa secara massal.
                        </p>
                    </div>
                    <button type="button" class="sidebar-close-btn" style="display:grid;" wire:click="closeImportModal" :disabled="importing">✕</button>
                </div>
                <div class="modal-body">
                    @if ($errorMessage)
                        <div class="alert-box alert-danger" style="margin-bottom: 16px; display: flex; align-items: flex-start; gap: 10px;">
                            <span style="font-size: 16px; line-height: 1;">⚠</span>
                            <div style="font-size: 12.5px; font-weight: 600;">{{ $errorMessage }}</div>
                        </div>
                    @endif

                    <!-- Template Download Shortcut Banner -->
                    <div style="background: var(--slate-50); border: 1px dashed var(--slate-300); border-radius: var(--radius-md); padding: 12px 16px; margin-bottom: 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap;">
                        <div>
                            <strong style="font-size: 13px; color: var(--dark);">Belum punya format Excel?</strong>
                            <p style="font-size: 12px; color: var(--slate-500); margin: 2px 0 0 0;">Gunakan template resmi kami agar penataan kolom sesuai.</p>
                        </div>
                        <button type="button" class="btn btn-sm btn-secondary" wire:click="downloadTemplate" :disabled="importing">
                            📥 Unduh Template (.xlsx)
                        </button>
                    </div>

                    <!-- File Picker -->
                    <div class="form-group">
                        <label>Pilih File Excel / CSV <span style="color: var(--rose);">*</span></label>
                        <input type="file" class="form-control" accept=".xlsx,.xls,.csv" style="padding: 8px;" :disabled="importing" @change="selectedFile = $event.target.files[0]">
                        
                        @error('excelFile') 
                            <div class="alert-box alert-danger" style="margin-top: 8px; margin-bottom: 0; padding: 8px 12px; font-size: 12px;">
                                ⚠ {{ $message }}
                            </div>
                        @enderror
                    </div>

                    <!-- Default Class Selection -->
                    <div class="form-group">
                        <label>Kelas Default (Jika kolom kelas di Excel kosong)</label>
                        <select class="form-control" wire:model="importClassId" :disabled="importing">
                            <option value="">-- Jangan tempatkan ke kelas --</option>
                            @foreach ($classes as $c)
                                <option value="{{ $c->id }}">{{ $c->name }} (Tingkat {{ $c->grade_level }})</option>
                            @endforeach
                        </select>
                        <p class="form-hint">Jika baris di file Excel memiliki kolom 'Nama Kelas', sistem akan memprioritaskan kelas pada baris tersebut.</p>
                    </div>

                    <!-- Format Column Guidance -->
                    <div style="background: #f8fafc; border: 1px solid var(--line); border-radius: var(--radius-md); padding: 12px 14px; font-size: 12px; color: var(--slate-600); margin-top: 14px;">
                        <b style="color: var(--dark); display: block; margin-bottom: 6px;">Petunjuk Format Kolom Spreadsheet:</b>
                        <ul style="padding-left: 18px; margin: 0; line-height: 1.6;">
                            <li><b>Nama Siswa</b> (Wajib): Nama lengkap peserta didik.</li>
                            <li><b>NISN</b> (Wajib): Nomor Induk Siswa Nasional, digunakan siswa untuk login.</li>
                            <li><b>Nama Kelas</b> (Opsional): Contoh: <code>5A</code>, <code>1B</code>. Otomatis ditempatkan pada semester aktif.</li>
                            <li><b>Password</b> (Opsional): Kata sandi login awal, default: <code>password</code>.</li>
                        </ul>
                    </div>

                    <!-- Import Progress Loading Indicator (Alpine-controlled, only shown after button click) -->
                    <div x-show="importing" x-cloak style="margin-top: 16px; background: #f0fdf4; border: 1.5px solid var(--emerald-border); border-radius: var(--radius-md); padding: 18px 20px; display: flex; align-items: center; gap: 16px;">
                        <div style="width: 32px; height: 32px; border: 3px solid rgba(5, 150, 105, 0.2); border-top-color: var(--emerald); border-radius: 50%; animation: spin 0.8s linear infinite; flex-shrink: 0;"></div>
                        <div>
                            <strong style="color: var(--emerald-dark); font-size: 13.5px; display: block;">Sedang Mengimpor & Memproses Data Siswa...</strong>
                            <span style="font-size: 12px; color: var(--slate-600); line-height: 1.4; display: block; margin-top: 3px;">
                                Sistem sedang membaca baris spreadsheet, memvalidasi NISN, mendaftarkan akun siswa, dan menempatkan ke rombel kelas. Mohon tunggu sejenak dan jangan tutup jendela ini.
                            </span>
                        </div>
                    </div>

                    <!-- Import Result Summary -->
                    @if ($importSummary)
                        @php
                            $hasImported = ($importSummary['imported'] > 0 || $importSummary['updated'] > 0);
                            $hasErrors = !empty($importSummary['errors']);
                        @endphp
                        <div style="margin-top: 18px;">
                            @if ($hasImported && !$hasErrors)
                                <div class="alert-box alert-success" style="margin-bottom: 12px; display: flex; align-items: flex-start; gap: 10px;">
                                    <span style="font-size: 18px; line-height: 1;">✓</span>
                                    <div>
                                        <strong style="display: block; font-size: 13px;">Import Berhasil Sempurna!</strong>
                                        <span style="font-size: 12px; font-weight: 500;">
                                            {{ $importSummary['imported'] }} siswa baru ditambahkan, {{ $importSummary['updated'] }} siswa diperbarui (total {{ $importSummary['total'] }} baris).
                                        </span>
                                    </div>
                                </div>
                            @elseif ($hasImported && $hasErrors)
                                <div class="alert-box alert-warning" style="margin-bottom: 12px; display: flex; align-items: flex-start; gap: 10px;">
                                    <span style="font-size: 18px; line-height: 1;">⚠</span>
                                    <div>
                                        <strong style="display: block; font-size: 13px;">Import Selesai dengan Catatan:</strong>
                                        <span style="font-size: 12px; font-weight: 500;">
                                            {{ $importSummary['imported'] }} siswa baru ditambahkan, {{ $importSummary['updated'] }} siswa diperbarui, namun terdapat {{ count($importSummary['errors']) }} baris yang memiliki kendala/dilewati.
                                        </span>
                                    </div>
                                </div>
                            @else
                                <div class="alert-box alert-danger" style="margin-bottom: 12px; display: flex; align-items: flex-start; gap: 10px;">
                                    <span style="font-size: 18px; line-height: 1;">✕</span>
                                    <div>
                                        <strong style="display: block; font-size: 13px;">Import Gagal:</strong>
                                        <span style="font-size: 12px; font-weight: 500;">
                                            Tidak ada data siswa yang berhasil disimpan. Silakan periksa daftar kesalahan di bawah ini dan perbaiki berkas spreadsheet Anda.
                                        </span>
                                    </div>
                                </div>
                            @endif

                            @if ($hasErrors)
                                <div style="background: var(--rose-light); border: 1px solid var(--rose-border); border-radius: var(--radius-md); padding: 12px 16px;">
                                    <div style="display: flex; align-items: center; justify-content: space-between;">
                                        <strong style="color: var(--rose); font-size: 12.5px;">
                                            Catatan Kesalahan Baris ({{ count($importSummary['errors']) }} baris):
                                        </strong>
                                        <small style="color: var(--rose); font-weight: 600;">Harap sesuaikan data berkas</small>
                                    </div>
                                    <ul style="margin: 8px 0 0 0; padding-left: 20px; font-size: 12px; color: var(--rose); max-height: 140px; overflow-y: auto; line-height: 1.6;">
                                        @foreach ($importSummary['errors'] as $err)
                                            <li>{{ $err }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif
                        </div>
                    @endif
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" wire:click="closeImportModal" :disabled="importing">
                        {{ $importSummary ? 'Selesai & Tutup' : 'Batal' }}
                    </button>
                    @if (! $importSummary)
                        <button
                            type="button"
                            class="btn btn-primary"
                            :disabled="importing || !selectedFile"
                            @click="
                                importing = true;
                                $wire.upload('excelFile', selectedFile,
                                    () => { $wire.importExcel().then(() => { importing = false }).catch(() => { importing = false }) },
                                    () => { importing = false },
                                    () => {}
                                )
                            "
                        >
                            <span x-show="!importing">📤 Mulai Import Data</span>
                            <span x-show="importing" x-cloak style="display: inline-flex; align-items: center; gap: 8px;">
                                <span style="width: 14px; height: 14px; border: 2px solid rgba(255,255,255,0.4); border-top-color: #ffffff; border-radius: 50%; animation: spin 0.8s linear infinite; display: inline-block;"></span>
                                Memproses Data Siswa...
                            </span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
