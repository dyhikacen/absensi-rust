@extends('layouts.app')

@section('title', 'Manajemen Kelas — Absensi QR')

@section('content')
<div class="space-y-6">
    <div class="border-b border-[#E2E8F0] pb-4">
        <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Manajemen Kelas</h1>
        <p class="mt-1 text-sm text-[#334155]">Kelola rombongan belajar dan tingkat kelas siswa.</p>
    </div>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-6">
            <h2 class="mb-4 text-base font-semibold text-[#0F172A]">Tambah Kelas Baru</h2>
            <form method="POST" action="{{ route('admin.classes.store') }}" class="space-y-4">
                @csrf
                <div>
                    <label for="name" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Nama Kelas</label>
                    <input id="name" name="name" type="text" value="{{ old('name') }}" placeholder="Contoh: X-A atau XI-IPA-1" required
                           class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                </div>
                <div>
                    <label for="grade_level" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Tingkat (Angka)</label>
                    <input id="grade_level" name="grade_level" type="number" min="1" max="12" value="{{ old('grade_level', 10) }}" required
                           class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                </div>
                <button type="submit"
                        class="flex min-h-[44px] w-full items-center justify-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                    Simpan Kelas
                </button>
            </form>
        </section>

        <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-6 lg:col-span-2">
            <h2 class="mb-4 text-base font-semibold text-[#0F172A]">Daftar Kelas ({{ $classes->count() }})</h2>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                    <tr class="border-b border-[#CBD5E1] bg-[#F8FAFC] text-xs uppercase text-[#334155]">
                        <th class="px-3 py-2.5">Nama Kelas</th>
                        <th class="px-3 py-2.5">Tingkat</th>
                        <th class="px-3 py-2.5">Siswa</th>
                        <th class="px-3 py-2.5 text-right">Aksi</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse ($classes as $class)
                        <tr>
                            <td class="px-3 py-3">
                                <form method="POST" action="{{ route('admin.classes.update', $class) }}" class="flex flex-col gap-2 sm:flex-row sm:items-center">
                                    @csrf
                                    @method('PUT')
                                    <input name="name" type="text" value="{{ $class->name }}" required
                                           class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-2.5 text-sm text-[#0F172A] sm:w-36">
                                    <input name="grade_level" type="number" min="1" max="12" value="{{ $class->grade_level }}" required
                                           class="font-mono-tabular min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-2.5 text-sm text-[#0F172A] sm:w-20">
                                    <button type="submit"
                                            class="min-h-[44px] border border-[#0F172A] bg-[#FFFFFF] px-3 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC]">
                                        Simpan
                                    </button>
                                </form>
                            </td>
                            <td class="font-mono-tabular px-3 py-3 text-[#334155]">Kelas {{ $class->grade_level }}</td>
                            <td class="font-mono-tabular px-3 py-3 text-[#0F172A]">{{ $class->students_count }}</td>
                            <td class="px-3 py-3 text-right">
                                <form method="POST" action="{{ route('admin.classes.destroy', $class) }}"
                                      onsubmit="return confirm('Hapus kelas {{ $class->name }}?')">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit"
                                            class="min-h-[44px] border border-[#DC2626] bg-[#FFFFFF] px-3 text-xs font-semibold text-[#991B1B] hover:bg-[#FEE2E2]">
                                        Hapus
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-3 py-6 text-center text-sm text-[#334155]">Belum ada data kelas.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection
