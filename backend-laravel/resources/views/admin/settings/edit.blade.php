@extends('layouts.app')

@section('title', 'Pengaturan Jam Sekolah — Absensi QR')

@section('content')
<div class="mx-auto max-w-2xl space-y-6">
    <div class="border-b border-[#E2E8F0] pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Pengaturan Jam Operasional Sekolah</h1>
        <p class="mt-1 text-sm text-[#334155]">
            Acuan jam masuk, batas terlambat (dipakai oleh <code>engine-rust</code>), dan jadwal Auto-Alpa.
        </p>
    </div>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-6">
        <form method="POST" action="{{ route('admin.settings.update') }}" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label for="check_in_start" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Jam Mulai Gerbang Dibuka</label>
                <input id="check_in_start" name="check_in_start" type="time" step="1"
                       value="{{ old('check_in_start', $setting->check_in_start) }}" required
                       class="font-mono-tabular min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>

            <div>
                <label for="late_threshold_time" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Batas Jam Terlambat</label>
                <input id="late_threshold_time" name="late_threshold_time" type="time" step="1"
                       value="{{ old('late_threshold_time', $setting->late_threshold_time) }}" required
                       class="font-mono-tabular min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                <p class="mt-1 text-xs text-[#334155]">Scan melewati jam ini otomatis berstatus <strong>telat</strong>.</p>
            </div>

            <div>
                <label for="auto_alpa_time" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Jam Auto-Alpa (Pulang Sekolah)</label>
                <input id="auto_alpa_time" name="auto_alpa_time" type="time" step="1"
                       value="{{ old('auto_alpa_time', $setting->auto_alpa_time) }}" required
                       class="font-mono-tabular min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                <p class="mt-1 text-xs text-[#334155]">Siswa aktif tanpa catatan kehadiran setelah jam ini akan ditandai <strong>alpa</strong>.</p>
            </div>

            <label class="flex min-h-[44px] cursor-pointer items-center gap-2 border border-[#E2E8F0] bg-[#F8FAFC] px-3 text-sm text-[#0F172A]">
                <input type="checkbox" name="is_school_day" value="1"
                       @checked((bool) old('is_school_day', $setting->is_school_day))
                       class="h-4 w-4 accent-[#0F172A]">
                <span>Hari ini adalah hari sekolah aktif (nonaktifkan saat hari libur agar Auto-Alpa tidak berjalan)</span>
            </label>

            <div class="pt-2">
                <button type="submit"
                        class="flex min-h-[44px] w-full items-center justify-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                    Simpan Pengaturan Jam
                </button>
            </div>
        </form>
    </section>
</div>
@endsection
