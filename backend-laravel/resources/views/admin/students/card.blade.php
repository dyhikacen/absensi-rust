@extends('layouts.app')

@section('title', 'Kartu QR ' . $student->full_name . ' — Absensi QR')

@section('content')
<div class="mx-auto max-w-xl space-y-6">
    <div class="no-print flex flex-wrap items-center justify-between gap-2 border-b border-[#E2E8F0] pb-4">
        <div>
            <h1 class="text-xl font-bold text-[#0F172A]">Cetak Kartu Pelajar QR</h1>
            <p class="text-sm text-[#334155]">Siap cetak dengan format kartu standar monokrom.</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('admin.students.index') }}"
               class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A]">
                Kembali
            </a>
            <button type="button" onclick="window.print()"
                    class="min-h-[44px] bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                Cetak Kartu
            </button>
        </div>
    </div>

    <div class="mx-auto w-full max-w-sm border-2 border-[#0F172A] bg-[#FFFFFF] p-6">
        <div class="border-b border-[#CBD5E1] pb-3 text-center">
            <p class="text-xs font-bold uppercase tracking-widest text-[#334155]">Kartu Absensi Pelajar</p>
            <h2 class="mt-1 text-lg font-bold text-[#0F172A]">{{ $student->full_name }}</h2>
        </div>

        <div class="my-5 flex justify-center">
            <div id="student-qrcode" class="border border-[#E2E8F0] bg-[#FFFFFF] p-3"></div>
        </div>

        <dl class="space-y-2 border-t border-[#E2E8F0] pt-3 text-sm">
            <div class="flex justify-between">
                <dt class="text-[#334155]">NIS</dt>
                <dd class="font-mono-tabular font-semibold text-[#0F172A]">{{ $student->nis }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-[#334155]">Kelas</dt>
                <dd class="font-semibold text-[#0F172A]">{{ $student->schoolClass?->name ?? '-' }}</dd>
            </div>
            <div class="flex justify-between">
                <dt class="text-[#334155]">Kategori</dt>
                <dd class="font-semibold uppercase text-[#0F172A]">{{ $student->student_type }}</dd>
            </div>
            <div class="flex justify-between border-t border-[#F1F5F9] pt-2 text-xs">
                <dt class="text-[#334155]">Token</dt>
                <dd class="font-mono-tabular text-[#334155]">{{ $student->qr_token }}</dd>
            </div>
        </dl>
    </div>
</div>
@endsection

@push('scripts')
<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
    (function () {
        const container = document.getElementById('student-qrcode');
        if (container && typeof QRCode !== 'undefined') {
            new QRCode(container, {
                text: @json($student->qr_token),
                width: 180,
                height: 180,
                colorDark: '#0F172A',
                colorLight: '#FFFFFF',
                correctLevel: QRCode.CorrectLevel.M
            });
        }
    })();
</script>
@endpush
