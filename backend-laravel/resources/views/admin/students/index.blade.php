@extends('layouts.app')

@section('title', 'Manajemen Siswa & Kartu QR — Absensi QR')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-3 border-b border-[#E2E8F0] pb-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Manajemen Siswa &amp; Kartu QR</h1>
            <p class="mt-1 text-sm text-[#334155]">Kelola data siswa reguler/pondok, status skorsing, reset token QR, dan cetak kartu.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="{{ route('admin.students.import') }}"
               class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                Import CSV / Excel
            </a>
            <a href="{{ route('admin.students.print-cards', request()->only(['q', 'class_id', 'student_type'])) }}"
               class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                Cetak Kartu QR
            </a>
            <a href="{{ route('admin.students.create') }}"
               class="inline-flex min-h-[44px] items-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                + Tambah Siswa
            </a>
        </div>
    </div>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-4">
        <form method="GET" action="{{ route('admin.students.index') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label for="q" class="mb-1 block text-xs font-medium text-[#334155]">Cari Nama / NIS</label>
                <input id="q" name="q" type="text" value="{{ $filters['q'] ?? '' }}" placeholder="Nama atau NIS..."
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>
            <div>
                <label for="class_id" class="mb-1 block text-xs font-medium text-[#334155]">Kelas</label>
                <select id="class_id" name="class_id" class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <option value="">Semua Kelas</option>
                    @foreach ($classes as $class)
                        <option value="{{ $class->id }}" @selected(($filters['class_id'] ?? '') == $class->id)>
                            {{ $class->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="student_type" class="mb-1 block text-xs font-medium text-[#334155]">Tipe Siswa</label>
                <select id="student_type" name="student_type" class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <option value="">Semua Tipe</option>
                    <option value="reguler" @selected(($filters['student_type'] ?? '') === 'reguler')>Reguler</option>
                    <option value="pondok" @selected(($filters['student_type'] ?? '') === 'pondok')>Santri Pondok</option>
                </select>
            </div>
            <div>
                <label for="suspended" class="mb-1 block text-xs font-medium text-[#334155]">Status Skorsing</label>
                <select id="suspended" name="suspended" class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                    <option value="">Semua Status</option>
                    <option value="1" @selected(($filters['suspended'] ?? '') === '1')>Sedang Skorsing</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="min-h-[44px] flex-1 bg-[#0F172A] px-4 text-sm font-medium text-[#FFFFFF] hover:bg-[#334155]">
                    Filter
                </button>
                <a href="{{ route('admin.students.index') }}"
                   class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#334155] hover:bg-[#F8FAFC]">
                    Reset
                </a>
            </div>
        </form>
    </section>

    <section class="border border-[#CBD5E1] bg-[#FFFFFF]">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead>
                <tr class="border-b border-[#CBD5E1] bg-[#F8FAFC] text-xs uppercase text-[#334155]">
                    <th class="px-4 py-3">Siswa &amp; NIS</th>
                    <th class="px-4 py-3">Kelas</th>
                    <th class="px-4 py-3">Tipe</th>
                    <th class="px-4 py-3">QR Token</th>
                    <th class="px-4 py-3">PIN Orang Tua</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3 text-right">Aksi Cepat</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-[#E2E8F0]">
                @forelse ($students as $student)
                    <tr>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.students.stats', $student) }}"
                               class="font-semibold text-[#0F172A] underline decoration-[#CBD5E1] underline-offset-4 hover:decoration-[#0F172A]">
                                {{ $student->full_name }}
                            </a>
                            <div class="font-mono-tabular text-xs text-[#334155]">NIS: {{ $student->nis }}</div>
                            @if ($student->is_suspended && $student->suspension_reason)
                                <div class="mt-1 text-xs font-medium text-[#991B1B]">
                                    Alasan: {{ $student->suspension_reason }}
                                </div>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-[#0F172A]">{{ $student->schoolClass?->name ?? '-' }}</td>
                        <td class="px-4 py-3">
                            <span class="inline-block border border-[#CBD5E1] bg-[#F1F5F9] px-2.5 py-1 text-xs font-semibold uppercase text-[#334155]">
                                {{ $student->student_type }}
                            </span>
                        </td>
                        <td class="font-mono-tabular px-4 py-3 text-xs text-[#334155]">
                            {{ $student->qr_token }}
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex items-center gap-2">
                                <div>
                                    <span class="font-mono-tabular inline-block border border-[#CBD5E1] bg-[#F8FAFC] px-2.5 py-1 text-xs font-bold tracking-wider text-[#0F172A]">
                                        {{ $student->effective_parent_pin ?? 'Belum Diisi' }}
                                    </span>
                                    <div class="mt-0.5 text-[10px] font-semibold uppercase text-[#334155]">
                                        @if ($student->hasCustomParentPinOverride())
                                            Override Kustom
                                        @elseif ($student->birth_date !== null)
                                            DDMMYY ({{ $student->birth_date->format('d/m/y') }})
                                        @else
                                            Tgl Lahir Kosong
                                        @endif
                                    </div>
                                </div>
                                <form method="POST" action="{{ route('admin.students.reset-parent-pin', $student) }}"
                                      onsubmit="return confirm('{{ $student->hasCustomParentPinOverride() ? 'Kembalikan ke DDMMYY tanggal lahir untuk ' : 'Buat PIN override acak untuk ' }}' + @js($student->full_name) + '?')">
                                    @csrf
                                    <input type="hidden" name="mode" value="{{ $student->hasCustomParentPinOverride() ? 'default' : 'random' }}">
                                    <button type="submit"
                                            class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-2.5 text-xs font-medium text-[#334155] hover:bg-[#F8FAFC]">
                                        {{ $student->hasCustomParentPinOverride() ? 'Pakai DDMMYY' : 'Override' }}
                                    </button>
                                </form>
                            </div>
                        </td>
                        <td class="px-4 py-3">
                            @if (! $student->is_active)
                                <span class="inline-block border border-[#CBD5E1] bg-[#F1F5F9] px-2.5 py-1 text-xs font-semibold text-[#334155]">Nonaktif</span>
                            @elseif ($student->is_suspended)
                                <span class="inline-block border border-[#DC2626] bg-[#FEE2E2] px-2.5 py-1 text-xs font-semibold text-[#991B1B]">SKORSING</span>
                            @else
                                <span class="inline-block border border-[#16A34A] bg-[#DCFCE7] px-2.5 py-1 text-xs font-semibold text-[#166534]">AKTIF</span>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="flex flex-wrap justify-end gap-2">
                                <a href="{{ route('admin.students.stats', $student) }}"
                                   class="inline-flex min-h-[44px] items-center border border-[#0F172A] bg-[#FFFFFF] px-3 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC]">
                                    Statistik
                                </a>

                                <a href="{{ route('admin.students.card', $student) }}"
                                   class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-xs font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                                    Kartu QR
                                </a>

                                <form method="POST" action="{{ route('admin.students.reset-qr', $student) }}"
                                      onsubmit="return confirm('Reset QR Token untuk {{ $student->full_name }}? Kartu lama tidak akan berlaku lagi.')">
                                    @csrf
                                    <button type="submit"
                                            class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-xs font-medium text-[#334155] hover:bg-[#F8FAFC]">
                                        Reset QR
                                    </button>
                                </form>

                                @if ($student->is_suspended)
                                    <form method="POST" action="{{ route('admin.students.suspend', $student) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="is_suspended" value="0">
                                        <button type="submit"
                                                class="min-h-[44px] border border-[#16A34A] bg-[#DCFCE7] px-3 text-xs font-semibold text-[#166534] hover:bg-[#FFFFFF]">
                                            Izinkan Masuk
                                        </button>
                                    </form>
                                @else
                                    <button type="button"
                                            onclick="openSuspendModal({{ $student->id }}, @js($student->full_name))"
                                            class="min-h-[44px] border border-[#DC2626] bg-[#FFFFFF] px-3 text-xs font-semibold text-[#991B1B] hover:bg-[#FEE2E2]">
                                        Skorsing
                                    </button>
                                @endif

                                <a href="{{ route('admin.students.edit', $student) }}"
                                   class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-xs font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                                    Edit
                                </a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-sm text-[#334155]">Tidak ada siswa ditemukan.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="border-t border-[#E2E8F0] px-4 py-3">
            {{ $students->links() }}
        </div>
    </section>
</div>

<div id="suspend-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/50 p-4">
    <div class="w-full max-w-md border border-[#CBD5E1] bg-[#FFFFFF] p-6">
        <h2 class="text-lg font-bold text-[#0F172A]">Konfirmasi Skorsing Siswa</h2>
        <p id="suspend-student-name" class="mt-1 text-sm text-[#334155]"></p>

        <form id="suspend-form" method="POST" action="" class="mt-4 space-y-4">
            @csrf
            @method('PATCH')
            <input type="hidden" name="is_suspended" value="1">
            <div>
                <label for="suspension_reason" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Alasan Skorsing</label>
                <input id="suspension_reason" name="suspension_reason" type="text" required maxlength="255"
                       placeholder="Contoh: Masa skorsing 3 hari"
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>
            <div class="flex gap-2">
                <button type="button" onclick="closeSuspendModal()"
                        class="min-h-[44px] flex-1 border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A]">
                    Batal
                </button>
                <button type="submit"
                        class="min-h-[44px] flex-1 bg-[#DC2626] px-4 text-sm font-semibold text-[#FFFFFF]">
                    Terapkan Skorsing
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function openSuspendModal(studentId, fullName) {
        const modal = document.getElementById('suspend-modal');
        const form = document.getElementById('suspend-form');
        const nameLabel = document.getElementById('suspend-student-name');
        const reasonInput = document.getElementById('suspension_reason');

        form.action = "{{ url('/admin/students') }}/" + studentId + "/suspend";
        nameLabel.textContent = 'Siswa: ' + fullName + ' akan ditolak masuk saat scan kartu QR.';
        reasonInput.value = '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        reasonInput.focus();
    }

    function closeSuspendModal() {
        const modal = document.getElementById('suspend-modal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>
@endpush
