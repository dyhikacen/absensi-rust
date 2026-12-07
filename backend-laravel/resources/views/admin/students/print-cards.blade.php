@extends('layouts.app')

@section('title', 'Cetak Massal Kartu QR — Absensi QR')

@section('content')
<div class="space-y-6">
    <div class="no-print flex flex-col gap-3 border-b border-[#E2E8F0] pb-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Cetak Massal Kartu QR ({{ $students->count() }} Kartu)</h1>
            <p class="mt-1 text-sm text-[#334155]">Menampilkan seluruh siswa aktif sesuai filter.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('admin.students.index') }}"
               class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A]">
                Kembali
            </a>
            <button type="button" onclick="window.print()"
                    class="min-h-[44px] bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                Print Semua Kartu
            </button>
        </div>
    </div>

    <section class="no-print border border-[#CBD5E1] bg-[#FFFFFF] p-4">
        <form method="GET" action="{{ route('admin.students.print-cards') }}" class="grid grid-cols-1 gap-3 sm:grid-cols-4">
            <input name="q" type="text" value="{{ $filters['q'] ?? '' }}" placeholder="Cari Nama / NIS..."
                   class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            <select name="class_id" class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                <option value="">Semua Kelas</option>
                @foreach ($classes as $class)
                    <option value="{{ $class->id }}" @selected(($filters['class_id'] ?? '') == $class->id)>{{ $class->name }}</option>
                @endforeach
            </select>
            <select name="student_type" class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
                <option value="">Semua Tipe</option>
                <option value="reguler" @selected(($filters['student_type'] ?? '') === 'reguler')>Reguler</option>
                <option value="pondok" @selected(($filters['student_type'] ?? '') === 'pondok')>Santri Pondok</option>
            </select>
            <button type="submit" class="min-h-[44px] bg-[#0F172A] px-4 text-sm font-medium text-[#FFFFFF]">
                Terapkan Filter
            </button>
        </form>
    </section>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
        @forelse ($students as $student)
            <div class="break-inside-avoid border border-[#0F172A] bg-[#FFFFFF] p-4">
                <div class="flex items-start justify-between border-b border-[#E2E8F0] pb-2">
                    <div>
                        <p class="text-[11px] font-bold uppercase tracking-wider text-[#334155]">Kartu Absensi</p>
                        <h2 class="text-sm font-bold text-[#0F172A]">{{ $student->full_name }}</h2>
                    </div>
                    <span class="border border-[#CBD5E1] bg-[#F8FAFC] px-2 py-0.5 text-[11px] font-semibold uppercase text-[#334155]">
                        {{ $student->student_type }}
                    </span>
                </div>

                <div class="mt-3 flex items-center gap-4">
                    <div class="qr-card-box shrink-0 border border-[#E2E8F0] bg-[#FFFFFF] p-1.5"
                         data-qr-token="{{ $student->qr_token }}"></div>
                    <div class="min-w-0 flex-1 space-y-1 text-xs">
                        <p class="text-[#334155]">NIS: <span class="font-mono-tabular font-semibold text-[#0F172A]">{{ $student->nis }}</span></p>
                        <p class="text-[#334155]">Kelas: <span class="font-semibold text-[#0F172A]">{{ $student->schoolClass?->name ?? '-' }}</span></p>
                        <p class="font-mono-tabular break-all text-[10px] text-[#334155]">{{ $student->qr_token }}</p>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-span-full border border-[#CBD5E1] bg-[#FFFFFF] p-8 text-center text-sm text-[#334155]">
                Tidak ada siswa aktif untuk dicetak.
            </div>
        @endforelse
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    (function () {
        if (typeof QRCode === 'undefined') {
            return;
        }
        document.querySelectorAll('.qr-card-box').forEach(function (el) {
            const token = el.getAttribute('data-qr-token');
            if (token) {
                new QRCode(el, {
                    text: token,
                    width: 96,
                    height: 96,
                    colorDark: '#0F172A',
                    colorLight: '#FFFFFF',
                    correctLevel: QRCode.CorrectLevel.M
                });
            }
        });
    })();
</script>
@endpush
