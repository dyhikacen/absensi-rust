@extends('layouts.app')

@section('title', 'Statistik Kehadiran ' . $student->full_name . ' — Absensi QR')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 border-b border-[#E2E8F0] pb-4 lg:flex-row lg:items-center lg:justify-between">
        <div>
            <p class="text-xs font-semibold uppercase tracking-wider text-[#334155]">Statistik Kehadiran Per Individu</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-[#0F172A]">{{ $student->full_name }}</h1>
            <p class="mt-1 text-sm text-[#334155]">
                Evaluasi kedisiplinan harian periode
                <span class="font-mono-tabular font-medium text-[#0F172A]">{{ $period['start_date'] }}</span>
                s/d
                <span class="font-mono-tabular font-medium text-[#0F172A]">{{ $period['end_date'] }}</span>
            </p>
        </div>

        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.attendances.index') }}"
               class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                Rekap Harian
            </a>
            <a href="{{ route('admin.students.index') }}"
               class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                Daftar Siswa
            </a>
            <a href="{{ route('admin.students.card', $student) }}"
               class="inline-flex min-h-[44px] items-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                Kartu QR
            </a>
        </div>
    </div>

    <section class="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-5 lg:col-span-5">
            <label for="quick-student-search" class="mb-1.5 block text-xs font-semibold uppercase tracking-wide text-[#334155]">
                Pindah Cepat Antar-Siswa
            </label>
            <div class="space-y-2">
                <input id="quick-student-search"
                       type="search"
                       placeholder="Ketik nama atau NIS untuk menyaring daftar..."
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#F8FAFC] px-3 text-sm text-[#0F172A] focus:border-[#0F172A] focus:outline-none">
                <select id="quick-student-select"
                        aria-label="Pilih siswa lain"
                        onchange="if (this.value) { window.location.href = this.value; }"
                        class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    @foreach ($allStudents as $item)
                        <option value="{{ route('admin.students.stats', array_merge(['student' => $item], $period['query'])) }}"
                                data-search="{{ strtolower($item->full_name . ' ' . $item->nis . ' ' . ($item->schoolClass?->name ?? '')) }}"
                                @selected($item->id === $student->id)>
                            {{ $item->full_name }} ({{ $item->nis }} &bull; {{ $item->schoolClass?->name ?? '-' }})
                        </option>
                    @endforeach
                </select>
            </div>
        </div>

        <div class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-5 lg:col-span-7">
            <h2 class="mb-3 text-xs font-semibold uppercase tracking-wide text-[#334155]">Profil Singkat Siswa</h2>
            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div>
                    <dt class="text-xs text-[#334155]">NIS / NISN</dt>
                    <dd class="font-mono-tabular mt-1 text-sm font-bold text-[#0F172A]">{{ $student->nis }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-[#334155]">Kelas</dt>
                    <dd class="mt-1 text-sm font-bold text-[#0F172A]">{{ $student->schoolClass?->name ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-[#334155]">Tipe Siswa</dt>
                    <dd class="mt-1">
                        <span class="inline-block border border-[#CBD5E1] bg-[#F1F5F9] px-2.5 py-0.5 text-xs font-semibold uppercase text-[#334155]">
                            {{ $student->student_type === 'pondok' ? 'Santri Pondok' : 'Reguler' }}
                        </span>
                    </dd>
                </div>
                <div>
                    <dt class="text-xs text-[#334155]">Status Akun</dt>
                    <dd class="mt-1 flex flex-wrap gap-1">
                        @if (! $student->is_active)
                            <span class="inline-block border border-[#CBD5E1] bg-[#F1F5F9] px-2 py-0.5 text-xs font-semibold text-[#334155]">NONAKTIF</span>
                        @elseif ($student->is_suspended)
                            <span class="inline-block border border-[#DC2626] bg-[#FEE2E2] px-2 py-0.5 text-xs font-semibold text-[#991B1B]">SKORSING</span>
                        @else
                            <span class="inline-block border border-[#16A34A] bg-[#DCFCE7] px-2 py-0.5 text-xs font-semibold text-[#166534]">AKTIF</span>
                        @endif
                    </dd>
                </div>
            </dl>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-[#E2E8F0] pt-3">
                <div class="space-y-1">
                    <div class="flex flex-wrap items-center gap-4">
                        <div>
                            <span class="block text-xs text-[#334155]">Tanggal Lahir Siswa</span>
                            <span class="font-mono-tabular mt-0.5 inline-block text-sm font-semibold text-[#0F172A]">
                                {{ $student->birth_date ? $student->birth_date->format('d/m/Y') . ' (' . $student->birth_date->format('Y-m-d') . ')' : 'Belum diisi' }}
                            </span>
                        </div>
                        <div>
                            <span class="block text-xs text-[#334155]">PIN Login Wali Aktif (bersama NIS)</span>
                            <div class="mt-0.5 flex flex-wrap items-center gap-2">
                                <span class="font-mono-tabular inline-block border border-[#CBD5E1] bg-[#F8FAFC] px-3 py-1 text-base font-bold tracking-widest text-[#0F172A]">
                                    {{ $student->effective_parent_pin ?? 'Belum Aktif' }}
                                </span>
                                @if ($student->hasCustomParentPinOverride())
                                    <span class="inline-block border border-[#0F172A] bg-[#F1F5F9] px-2 py-0.5 text-[11px] font-semibold uppercase text-[#0F172A]">
                                        Override Kustom
                                    </span>
                                @elseif ($student->birth_date !== null)
                                    <span class="inline-block border border-[#CBD5E1] bg-[#F8FAFC] px-2 py-0.5 text-[11px] font-semibold uppercase text-[#334155]">
                                        Default DDMMYY
                                    </span>
                                @else
                                    <span class="inline-block border border-[#DC2626] bg-[#FEE2E2] px-2 py-0.5 text-[11px] font-semibold text-[#991B1B]">
                                        Lengkapi Tanggal Lahir
                                    </span>
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('admin.students.edit', $student) }}"
                       class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-xs font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                        Edit Tgl Lahir / PIN
                    </a>
                    @if ($student->hasCustomParentPinOverride())
                        <form method="POST" action="{{ route('admin.students.reset-parent-pin', $student) }}"
                              onsubmit="return confirm('Hapus override kustom dan kembalikan PIN ' + @js($student->full_name) + ' ke tanggal lahir DDMMYY?')">
                            @csrf
                            <input type="hidden" name="redirect_to" value="stats">
                            <input type="hidden" name="mode" value="default">
                            <button type="submit"
                                    class="min-h-[44px] border border-[#0F172A] bg-[#FFFFFF] px-3 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC]">
                                Pakai DDMMYY
                            </button>
                        </form>
                    @endif
                    <form method="POST" action="{{ route('admin.students.reset-parent-pin', $student) }}"
                          onsubmit="return confirm('Buat PIN override acak baru untuk ' + @js($student->full_name) + '? Sesi login wali sebelumnya akan dicabut.')">
                        @csrf
                        <input type="hidden" name="redirect_to" value="stats">
                        <input type="hidden" name="mode" value="random">
                        <button type="submit"
                                class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-xs font-semibold text-[#334155] hover:bg-[#F8FAFC]">
                            Override Acak
                        </button>
                    </form>
                </div>
            </div>

            @if ($student->is_suspended && $student->suspension_reason)
                <p class="mt-3 border-t border-[#E2E8F0] pt-2 text-xs font-medium text-[#991B1B]">
                    Catatan Skorsing: {{ $student->suspension_reason }}
                </p>
            @endif
        </div>
    </section>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-4">
        <form id="stats-period-form" method="GET" action="{{ route('admin.students.stats', $student) }}"
              class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
            <input type="hidden" name="mode" id="period-mode" value="{{ $period['mode'] }}">

            <div>
                <label for="month" class="mb-1 block text-xs font-medium text-[#334155]">Bulan</label>
                <select id="month" name="month"
                        onchange="document.getElementById('period-mode').value='month'; this.form.submit();"
                        class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    @foreach ($monthNames as $num => $label)
                        <option value="{{ $num }}" @selected($period['month'] === $num)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="year" class="mb-1 block text-xs font-medium text-[#334155]">Tahun</label>
                <select id="year" name="year"
                        onchange="document.getElementById('period-mode').value='month'; this.form.submit();"
                        class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    @foreach ($years as $yr)
                        <option value="{{ $yr }}" @selected($period['year'] === $yr)>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="start_date" class="mb-1 block text-xs font-medium text-[#334155]">Dari Tanggal (Opsional)</label>
                <input id="start_date" name="start_date" type="date" value="{{ $period['start_date'] }}"
                       onchange="document.getElementById('period-mode').value='range'; this.form.submit();"
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>

            <div>
                <label for="end_date" class="mb-1 block text-xs font-medium text-[#334155]">Sampai Tanggal (Opsional)</label>
                <input id="end_date" name="end_date" type="date" value="{{ $period['end_date'] }}"
                       onchange="document.getElementById('period-mode').value='range'; this.form.submit();"
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>

            <div class="flex items-end gap-2 sm:col-span-2">
                <button type="submit"
                        class="min-h-[44px] flex-1 bg-[#0F172A] px-4 text-sm font-medium text-[#FFFFFF] hover:bg-[#334155]">
                    Terapkan Periode
                </button>
                <a href="{{ route('admin.students.stats', $student) }}"
                   class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#334155] hover:bg-[#F8FAFC]">
                    Bulan Ini
                </a>
            </div>
        </form>
    </section>

    <section class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
        <div class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:col-span-2 lg:col-span-1">
            <p class="text-xs font-medium uppercase tracking-wide text-[#334155]">Persentase Kehadiran</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#0F172A]">{{ number_format($stats['attendance_rate'], 1) }}%</p>
            <div class="mt-2 h-2.5 w-full border border-[#CBD5E1] bg-[#E2E8F0]">
                <div class="h-full bg-[#0F172A]" style="width: {{ min(100, max(0, $stats['attendance_rate'])) }}%"></div>
            </div>
            <p class="mt-1.5 text-xs text-[#334155]">
                {{ $stats['hadir'] + $stats['telat'] }} hadir/telat dari {{ $stats['total_recorded'] }} hari tercatat
            </p>
        </div>

        <div class="border border-[#16A34A] bg-[#DCFCE7] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#166534]">Total Hadir</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#166534]">{{ $stats['hadir'] }}</p>
            <p class="mt-1 text-xs text-[#166534]">Tepat waktu</p>
        </div>

        <div class="border border-[#D97706] bg-[#FEF3C7] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#92400E]">Total Terlambat</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#92400E]">{{ $stats['telat'] }}</p>
            <p class="font-mono-tabular mt-1 text-xs text-[#92400E]">
                Akumulasi {{ $stats['late_minutes'] }} menit (batas {{ $lateThresholdShort }})
            </p>
        </div>

        <div class="border border-[#CBD5E1] bg-[#F1F5F9] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#334155]">Total Izin / Sakit</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#0F172A]">{{ $stats['izin_sakit'] }}</p>
            <p class="mt-1 text-xs text-[#334155]">{{ $stats['izin'] }} Izin &bull; {{ $stats['sakit'] }} Sakit</p>
        </div>

        <div class="border border-[#DC2626] bg-[#FEE2E2] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#991B1B]">Total Alpa</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#991B1B]">{{ $stats['alpa'] }}</p>
            <p class="mt-1 text-xs text-[#991B1B]">Tanpa keterangan</p>
        </div>
    </section>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF]">
        <div class="border-b border-[#E2E8F0] px-4 py-3 sm:px-5">
            <h2 class="text-base font-semibold text-[#0F172A]">Riwayat Kehadiran Harian ({{ $stats['total_recorded'] }} Catatan)</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                <tr class="border-b border-[#CBD5E1] bg-[#F8FAFC] text-xs uppercase text-[#334155]">
                    <th class="px-4 py-3">Tanggal</th>
                    <th class="px-4 py-3">Hari</th>
                    <th class="px-4 py-3">Jam Scan Masuk</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Sumber / Metode</th>
                    <th class="px-4 py-3">Keterangan / Catatan</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                @forelse ($historyRows as $row)
                    @php
                        $badgeClass = match($row['status']) {
                            'hadir' => 'border-[#16A34A] bg-[#DCFCE7] text-[#166534]',
                            'telat' => 'border-[#D97706] bg-[#FEF3C7] text-[#92400E]',
                            'alpa' => 'border-[#DC2626] bg-[#FEE2E2] text-[#991B1B]',
                            default => 'border-[#CBD5E1] bg-[#F1F5F9] text-[#334155]',
                        };
                    @endphp
                    <tr>
                        <td class="font-mono-tabular px-4 py-3 font-medium text-[#0F172A]">{{ $row['attendance_date'] }}</td>
                        <td class="px-4 py-3 text-[#334155]">{{ $row['day_name'] }}</td>
                        <td class="font-mono-tabular px-4 py-3 text-[#0F172A]">
                            {{ $row['check_in_time'] ?? '-' }}
                            @if ($row['late_minutes'] !== null && $row['late_minutes'] > 0)
                                <span class="block text-xs text-[#92400E]">+{{ $row['late_minutes'] }} menit</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-block border px-2.5 py-1 text-xs font-semibold uppercase {{ $badgeClass }}">
                                {{ $row['status'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-xs text-[#334155]">
                            <span class="block font-semibold text-[#0F172A]">{{ $row['source_label'] }}</span>
                            <span>{{ $row['verifier_name'] ?? 'Sistem Otomatis' }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-[#334155]">{{ $row['notes'] ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-sm text-[#334155]">
                            Belum ada riwayat kehadiran untuk siswa ini pada periode yang dipilih.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const searchInput = document.getElementById('quick-student-search');
        const selectEl = document.getElementById('quick-student-select');
        if (!searchInput || !selectEl) {
            return;
        }

        const allOptions = Array.from(selectEl.options).map(function (opt) {
            return {
                value: opt.value,
                text: opt.text,
                search: opt.getAttribute('data-search') || opt.text.toLowerCase(),
                selected: opt.selected
            };
        });

        searchInput.addEventListener('input', function () {
            const term = searchInput.value.trim().toLowerCase();
            selectEl.innerHTML = '';

            const filtered = allOptions.filter(function (item) {
                return term === '' || item.search.includes(term);
            });

            if (filtered.length === 0) {
                const emptyOpt = document.createElement('option');
                emptyOpt.value = '';
                emptyOpt.textContent = '-- Siswa tidak ditemukan --';
                selectEl.appendChild(emptyOpt);
                return;
            }

            if (term !== '') {
                const promptOpt = document.createElement('option');
                promptOpt.value = '';
                promptOpt.textContent = '-- Pilih (' + filtered.length + ' siswa cocok) --';
                selectEl.appendChild(promptOpt);
            }

            filtered.forEach(function (item) {
                const opt = document.createElement('option');
                opt.value = item.value;
                opt.textContent = item.text;
                if (term === '' && item.selected) {
                    opt.selected = true;
                }
                selectEl.appendChild(opt);
            });
        });
    })();
</script>
@endpush
