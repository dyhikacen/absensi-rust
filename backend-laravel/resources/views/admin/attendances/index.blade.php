@extends('layouts.app')

@section('title', 'Rekap Kehadiran Harian — Absensi QR')

@section('content')
<div class="space-y-6">
    <div class="border-b border-[#E2E8F0] pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Rekap Kehadiran Harian</h1>
        <p class="mt-1 text-sm text-[#334155]">Pantau catatan masuk QR real-time, batch offline, izin pondok, dan auto-alpa.</p>
    </div>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-4">
        <form method="GET" action="{{ route('admin.attendances.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label for="date" class="mb-1 block text-xs font-medium text-[#334155]">Tanggal</label>
                <input id="date" name="date" type="date" value="{{ $filters['date'] }}"
                       onchange="this.form.submit()"
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>
            <div>
                <label for="status" class="mb-1 block text-xs font-medium text-[#334155]">Status</label>
                <select id="status" name="status" onchange="this.form.submit()" class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <option value="">Semua Status</option>
                    @foreach (['hadir', 'telat', 'izin', 'sakit', 'alpa'] as $st)
                        <option value="{{ $st }}" @selected($filters['status'] === $st)>{{ ucfirst($st) }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="class_id" class="mb-1 block text-xs font-medium text-[#334155]">Kelas</label>
                <select id="class_id" name="class_id" onchange="this.form.submit()" class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <option value="">Semua Kelas</option>
                    @foreach ($classes as $class)
                        <option value="{{ $class->id }}" @selected($filters['class_id'] == $class->id)>{{ $class->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="student_type" class="mb-1 block text-xs font-medium text-[#334155]">Tipe Siswa</label>
                <select id="student_type" name="student_type" onchange="this.form.submit()" class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <option value="">Semua Tipe</option>
                    <option value="reguler" @selected($filters['student_type'] === 'reguler')>Reguler</option>
                    <option value="pondok" @selected($filters['student_type'] === 'pondok')>Santri Pondok</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="min-h-[44px] flex-1 bg-[#0F172A] px-4 text-sm font-medium text-[#FFFFFF] hover:bg-[#334155]">
                    Tampilkan
                </button>
                <a href="{{ route('admin.attendances.index') }}"
                   class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#334155]">
                    Hari Ini
                </a>
            </div>
        </form>
    </section>

    <section class="grid grid-cols-2 gap-3 sm:grid-cols-5">
        <div class="border border-[#16A34A] bg-[#DCFCE7] p-3">
            <span class="text-xs font-medium uppercase text-[#166534]">Hadir</span>
            <p class="font-mono-tabular text-xl font-bold text-[#166534]">{{ (int) ($dateSummary['hadir'] ?? 0) }}</p>
        </div>
        <div class="border border-[#D97706] bg-[#FEF3C7] p-3">
            <span class="text-xs font-medium uppercase text-[#92400E]">Telat</span>
            <p class="font-mono-tabular text-xl font-bold text-[#92400E]">{{ (int) ($dateSummary['telat'] ?? 0) }}</p>
        </div>
        <div class="border border-[#CBD5E1] bg-[#F1F5F9] p-3">
            <span class="text-xs font-medium uppercase text-[#334155]">Izin</span>
            <p class="font-mono-tabular text-xl font-bold text-[#0F172A]">{{ (int) ($dateSummary['izin'] ?? 0) }}</p>
        </div>
        <div class="border border-[#CBD5E1] bg-[#F1F5F9] p-3">
            <span class="text-xs font-medium uppercase text-[#334155]">Sakit</span>
            <p class="font-mono-tabular text-xl font-bold text-[#0F172A]">{{ (int) ($dateSummary['sakit'] ?? 0) }}</p>
        </div>
        <div class="col-span-2 border border-[#DC2626] bg-[#FEE2E2] p-3 sm:col-span-1">
            <span class="text-xs font-medium uppercase text-[#991B1B]">Alpa</span>
            <p class="font-mono-tabular text-xl font-bold text-[#991B1B]">{{ (int) ($dateSummary['alpa'] ?? 0) }}</p>
        </div>
    </section>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF]">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                <tr class="border-b border-[#CBD5E1] bg-[#F8FAFC] text-xs uppercase text-[#334155]">
                    <th class="px-4 py-3">Siswa</th>
                    <th class="px-4 py-3">Kelas &amp; Tipe</th>
                    <th class="px-4 py-3">Jam Masuk</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Sumber &amp; Verifikator</th>
                    <th class="px-4 py-3">Catatan</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                @forelse ($attendances as $row)
                    @php
                        $badgeClass = match($row->status) {
                            'hadir' => 'border-[#16A34A] bg-[#DCFCE7] text-[#166534]',
                            'telat' => 'border-[#D97706] bg-[#FEF3C7] text-[#92400E]',
                            'alpa' => 'border-[#DC2626] bg-[#FEE2E2] text-[#991B1B]',
                            default => 'border-[#CBD5E1] bg-[#F1F5F9] text-[#334155]',
                        };
                    @endphp
                    <tr>
                        <td class="px-4 py-3">
                            @if ($row->student)
                                <a href="{{ route('admin.students.stats', $row->student) }}"
                                   class="font-semibold text-[#0F172A] underline decoration-[#CBD5E1] underline-offset-4 hover:decoration-[#0F172A]">
                                    {{ $row->student->full_name }}
                                </a>
                            @else
                                <div class="font-semibold text-[#0F172A]">-</div>
                            @endif
                            <div class="font-mono-tabular text-xs text-[#334155]">{{ $row->student?->nis ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3 text-[#334155]">
                            {{ $row->student?->schoolClass?->name ?? '-' }}
                            <span class="block text-xs uppercase">{{ $row->student?->student_type ?? '-' }}</span>
                        </td>
                        <td class="font-mono-tabular px-4 py-3 text-[#0F172A]">
                            {{ $row->check_in_time ?? '-' }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="inline-block border px-2.5 py-1 text-xs font-semibold uppercase {{ $badgeClass }}">
                                {{ $row->status }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-xs text-[#334155]">
                            <span class="font-mono-tabular block font-medium text-[#0F172A]">{{ $row->source }}</span>
                            <span>{{ $row->verifier?->name ?? 'Sistem Otomatis' }}</span>
                        </td>
                        <td class="px-4 py-3 text-xs text-[#334155]">{{ $row->notes ?? '-' }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-8 text-center text-sm text-[#334155]">
                            Belum ada data kehadiran untuk filter tanggal ini.
                        </td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="border-t border-[#E2E8F0] px-4 py-3">
            {{ $attendances->links() }}
        </div>
    </section>
</div>
@endsection
