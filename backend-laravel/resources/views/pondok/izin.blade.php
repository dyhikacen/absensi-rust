@extends('layouts.app')

@section('title', 'Izin & Sakit Santri Pondok — Absensi QR')

@section('content')
<div class="space-y-6">
    <div class="border-b border-[#E2E8F0] pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Portal Izin &amp; Sakit Santri Pondok</h1>
        <p class="mt-1 text-sm text-[#334155]">
            Input perizinan khusus santri berstatus <span class="font-semibold text-[#0F172A]">pondok</span>.
            Data otomatis tercatat ke kehadiran harian agar santri tidak terhitung alpa.
        </p>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-6">
            <h2 class="mb-4 text-base font-semibold text-[#0F172A]">Catat Izin / Sakit Santri</h2>
            <form method="POST" action="{{ route('pondok.izin.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="student_id" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Pilih Santri Pondok</label>
                    <select id="student_id" name="student_id" required
                            class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                        <option value="">-- Pilih Santri --</option>
                        @foreach ($santriList as $santri)
                            <option value="{{ $santri->id }}" @selected(old('student_id') == $santri->id)>
                                {{ $santri->full_name }} ({{ $santri->nis }} &bull; {{ $santri->schoolClass?->name }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <span class="mb-1.5 block text-sm font-medium text-[#0F172A]">Jenis Keterangan</span>
                    <div class="grid grid-cols-2 gap-2">
                        <label class="flex min-h-[44px] cursor-pointer items-center justify-center gap-2 border border-[#CBD5E1] bg-[#F8FAFC] px-3 text-sm font-medium text-[#0F172A]">
                            <input type="radio" name="type" value="izin" @checked(old('type', 'izin') === 'izin') class="accent-[#0F172A]">
                            <span>Izin</span>
                        </label>
                        <label class="flex min-h-[44px] cursor-pointer items-center justify-center gap-2 border border-[#CBD5E1] bg-[#F8FAFC] px-3 text-sm font-medium text-[#0F172A]">
                            <input type="radio" name="type" value="sakit" @checked(old('type') === 'sakit') class="accent-[#0F172A]">
                            <span>Sakit</span>
                        </label>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <div>
                        <label for="start_date" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Tanggal Mulai</label>
                        <input id="start_date" name="start_date" type="date" value="{{ old('start_date', $today) }}" required
                               class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    </div>
                    <div>
                        <label for="end_date" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Tanggal Selesai</label>
                        <input id="end_date" name="end_date" type="date" value="{{ old('end_date', $today) }}" required
                               class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    </div>
                </div>

                <div>
                    <label for="reason" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Alasan / Keterangan</label>
                    <textarea id="reason" name="reason" rows="3" required
                              placeholder="Contoh: Sakit demam di UKP asrama / izin pulang keperluan keluarga"
                              class="w-full border border-[#CBD5E1] bg-[#FFFFFF] p-3 text-sm text-[#0F172A]">{{ old('reason') }}</textarea>
                </div>

                <button type="submit"
                        class="flex min-h-[44px] w-full items-center justify-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                    Simpan &amp; Setujui Izin
                </button>
            </form>
        </section>

        <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-6 lg:col-span-2">
            <h2 class="mb-4 text-base font-semibold text-[#0F172A]">Riwayat Izin / Sakit Santri</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                    <tr class="border-b border-[#CBD5E1] bg-[#F8FAFC] text-xs uppercase text-[#334155]">
                        <th class="px-3 py-2.5">Santri</th>
                        <th class="px-3 py-2.5">Jenis</th>
                        <th class="px-3 py-2.5">Rentang Tanggal</th>
                        <th class="px-3 py-2.5">Keterangan</th>
                        <th class="px-3 py-2.5">Status</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse ($permissions as $permission)
                        <tr>
                            <td class="px-3 py-3">
                                <div class="font-medium text-[#0F172A]">{{ $permission->student?->full_name }}</div>
                                <div class="font-mono-tabular text-xs text-[#334155]">
                                    {{ $permission->student?->nis }} &bull; {{ $permission->student?->schoolClass?->name }}
                                </div>
                            </td>
                            <td class="px-3 py-3">
                                <span class="inline-block border border-[#CBD5E1] bg-[#F1F5F9] px-2.5 py-1 text-xs font-semibold uppercase text-[#334155]">
                                    {{ $permission->type }}
                                </span>
                            </td>
                            <td class="font-mono-tabular px-3 py-3 text-xs text-[#0F172A]">
                                {{ $permission->start_date->format('Y-m-d') }} s/d {{ $permission->end_date->format('Y-m-d') }}
                            </td>
                            <td class="px-3 py-3 text-sm text-[#334155]">{{ $permission->reason }}</td>
                            <td class="px-3 py-3">
                                <span class="inline-block border border-[#16A34A] bg-[#DCFCE7] px-2 py-1 text-xs font-semibold uppercase text-[#166534]">
                                    {{ $permission->status }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-3 py-6 text-center text-sm text-[#334155]">Belum ada riwayat izin pondok.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $permissions->links() }}
            </div>
        </section>
    </div>
</div>
@endsection
