@extends('layouts.app')

@section('title', 'Import Siswa CSV / Excel — Absensi QR')

@section('content')
<div class="mx-auto max-w-2xl space-y-6">
    <div class="flex flex-col gap-3 border-b border-[#E2E8F0] pb-4 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Import Data Siswa (CSV / Excel)</h1>
            <p class="mt-1 text-sm text-[#334155]">Unggah data siswa beserta kolom tanggal lahir untuk mengaktifkan login Portal Orang Tua (`DDMMYY`).</p>
        </div>
        <a href="{{ route('admin.students.index') }}"
           class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
            Kembali
        </a>
    </div>

    @if (session('import_errors') && count(session('import_errors')) > 0)
        <section class="border border-[#DC2626] bg-[#FEE2E2] p-4 text-xs text-[#991B1B]">
            <p class="font-bold">Catatan Baris yang Dilewati:</p>
            <ul class="mt-2 list-disc space-y-1 pl-4">
                @foreach (session('import_errors') as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="border border-[#CBD5E1] bg-[#FFFFFF] p-6 space-y-5">
        <div class="border border-[#E2E8F0] bg-[#F8FAFC] p-4 text-xs text-[#334155] space-y-2">
            <p class="font-semibold text-[#0F172A]">Panduan Kolom &amp; Format Tanggal Lahir:</p>
            <ul class="list-disc space-y-1 pl-4">
                <li>Header wajib: <code class="font-mono-tabular">nis</code>, <code class="font-mono-tabular">nama_lengkap</code>, <code class="font-mono-tabular">kelas</code>.</li>
                <li>Header opsional: <code class="font-mono-tabular">tipe_siswa</code> (<code class="font-mono-tabular">reguler</code> / <code class="font-mono-tabular">pondok</code>), <code class="font-mono-tabular">tanggal_lahir</code> (atau <code class="font-mono-tabular">birth_date</code>), <code class="font-mono-tabular">parent_pin</code> (override 6 digit), <code class="font-mono-tabular">aktif</code> (<code class="font-mono-tabular">1</code> / <code class="font-mono-tabular">0</code>).</li>
                <li>Format tanggal lahir yang didukung otomatis: <code class="font-mono-tabular">YYYY-MM-DD</code>, <code class="font-mono-tabular">DD/MM/YYYY</code>, maupun serial numerik tanggal Excel (<code class="font-mono-tabular">.xlsx</code>).</li>
            </ul>
            <div class="pt-1">
                <a href="{{ route('admin.students.import.template') }}"
                   class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-xs font-semibold text-[#0F172A] hover:bg-[#F8FAFC]">
                    Download Template CSV
                </a>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.students.import.store') }}" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div>
                <label for="file" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Pilih File (.csv atau .xlsx)</label>
                <input id="file" name="file" type="file" accept=".csv,.txt,.xlsx" required
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] p-2 text-sm text-[#0F172A]">
            </div>

            <button type="submit"
                    class="flex min-h-[44px] w-full items-center justify-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                Proses Import Data Siswa
            </button>
        </form>
    </section>
</div>
@endsection
