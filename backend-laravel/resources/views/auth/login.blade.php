@extends('layouts.app')

@section('title', 'Masuk — Absensi QR Sekolah & Pondok')

@section('content')
<div class="flex min-h-[75vh] items-center justify-center">
    <div class="w-full max-w-md border border-[#CBD5E1] bg-[#FFFFFF] p-6 sm:p-8">
        <div class="mb-6 border-b border-[#E2E8F0] pb-4">
            <p class="text-xs font-semibold uppercase tracking-wider text-[#334155]">Portal Manajemen</p>
            <h1 class="mt-1 text-2xl font-bold tracking-tight text-[#0F172A]">Absensi QR Sekolah &amp; Pondok</h1>
            <p class="mt-1 text-sm text-[#334155]">Masuk sebagai Admin / Kepala Sekolah atau Pengurus Pondok.</p>
        </div>

        <form method="POST" action="{{ route('login.attempt') }}" class="space-y-4">
            @csrf

            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Email</label>
                <input id="email"
                       name="email"
                       type="email"
                       value="{{ old('email') }}"
                       required
                       autofocus
                       autocomplete="email"
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A] focus:border-[#0F172A] focus:outline-none">
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-[#0F172A]">Password</label>
                <input id="password"
                       name="password"
                       type="password"
                       required
                       autocomplete="current-password"
                       class="min-h-[44px] w-full border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A] focus:border-[#0F172A] focus:outline-none">
            </div>

            <label class="flex min-h-[44px] cursor-pointer items-center gap-2 text-sm text-[#334155]">
                <input type="checkbox" name="remember" value="1" class="h-4 w-4 border border-[#CBD5E1] accent-[#0F172A]">
                <span>Ingat sesi login di perangkat ini</span>
            </label>

            <button type="submit"
                    class="flex min-h-[44px] w-full items-center justify-center bg-[#0F172A] px-4 text-sm font-semibold text-[#FFFFFF] hover:bg-[#334155]">
                Masuk ke Sistem
            </button>
        </form>
    </div>
</div>
@endsection
