@extends('layouts.app')

@section('title', ($student ? 'Edit Siswa' : 'Tambah Siswa') . ' — Absensi QR')

@section('content')
<div class="mx-auto max-w-2xl space-y-6">
    <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-4">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">{{ $student ? 'Edit Data Siswa' : 'Tambah Siswa Baru' }}</h1>
            <p class="mt-1 text-sm text-[#334155]">
                {{ $student ? 'Perbarui informasi siswa atau status aktif.' : 'Token QR acak 32 karakter akan dibuat otomatis saat disimpan.' }}
            </p>
        </div>
        <a href="{{ route('admin.students.index') }}"
           class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A]">
            Kembali
        </a>
    </div>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-6">
        <form method="POST"
              action="{{ $student ? route('admin.students.update', $student) : route('admin.students.store') }}"
              class="space-y-4">
            @csrf
            @if ($student)
                @method('PUT')
            @endif

            <div>
                <label for="nis" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Nomor Induk Siswa (NIS)</label>
                <input id="nis" name="nis" type="text" value="{{ old('nis', $student?->nis) }}" required maxlength="30"
                       class="font-mono-tabular min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>

            <div>
                <label for="full_name" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Nama Lengkap</label>
                <input id="full_name" name="full_name" type="text" value="{{ old('full_name', $student?->full_name) }}" required maxlength="150"
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="birth_date" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Tanggal Lahir</label>
                    <input id="birth_date" name="birth_date" type="date"
                           value="{{ old('birth_date', $student?->birth_date?->format('Y-m-d')) }}"
                           class="font-mono-tabular min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <p class="mt-1 text-xs text-[#334155]">Menjadi PIN default login wali format 6 digit <code class="font-mono-tabular">DDMMYY</code> (misal 2007-08-17 menjadi <code class="font-mono-tabular">170807</code>).</p>
                </div>

                <div>
                    <label for="parent_pin" class="mb-1.5 block text-sm font-medium text-[#0F172A]">PIN Override Wali (Opsional)</label>
                    <input id="parent_pin" name="parent_pin" type="text" inputmode="numeric" maxlength="6" pattern="\d{6}"
                           value="{{ old('parent_pin', $student?->parent_pin) }}"
                           placeholder="Kosongkan untuk pakai DDMMYY"
                           class="font-mono-tabular min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <p class="mt-1 text-xs text-[#334155]">Isi 6 digit angka hanya jika admin ingin menimpa PIN tanggal lahir.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div>
                    <label for="class_id" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Kelas</label>
                    <select id="class_id" name="class_id" required
                            class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                        <option value="">-- Pilih Kelas --</option>
                        @foreach ($classes as $class)
                            <option value="{{ $class->id }}" @selected(old('class_id', $student?->class_id) == $class->id)>
                                {{ $class->name }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="student_type" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Status Tempat Tinggal</label>
                    <select id="student_type" name="student_type" required
                            class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                        <option value="reguler" @selected(old('student_type', $student?->student_type) === 'reguler')>Siswa Reguler</option>
                        <option value="pondok" @selected(old('student_type', $student?->student_type) === 'pondok')>Santri Pondok</option>
                    </select>
                </div>
            </div>

            <label class="flex min-h-[44px] cursor-pointer items-center gap-2 border border-[#E2E8F0] bg-[#F8FAFC] px-3 text-sm text-[#0F172A]">
                <input type="checkbox" name="is_active" value="1"
                       @checked((bool) old('is_active', $student?->is_active ?? true))
                       class="h-4 w-4 accent-[#0F172A]">
                <span>Siswa masih aktif bersekolah (termasuk dalam scan &amp; Auto-Alpa)</span>
            </label>

            <div class="pt-2">
                <button type="submit"
                        class="flex min-h-[44px] w-full items-center justify-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                    {{ $student ? 'Simpan Perubahan' : 'Simpan Siswa Baru' }}
                </button>
            </div>
        </form>

        @if ($student)
            <div class="mt-6 border-t border-[#E2E8F0] pt-4">
                <form method="POST" action="{{ route('admin.students.destroy', $student) }}"
                      onsubmit="return confirm('Hapus permanen siswa {{ $student->full_name }} beserta seluruh riwayat kehadirannya?')">
                    @csrf
                    @method('DELETE')
                    <button type="submit"
                            class="min-h-[44px] border border-[#DC2626] bg-[#FFFFFF] px-4 text-sm font-medium text-[#991B1B] hover:bg-[#FEE2E2]">
                        Hapus Data Siswa
                    </button>
                </form>
            </div>
        @endif
    </section>
</div>
@endsection
