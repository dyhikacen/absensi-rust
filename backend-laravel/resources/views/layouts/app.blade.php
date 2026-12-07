<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Absensi QR Sekolah & Pondok')</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        body {
            background-color: #F8FAFC;
            color: #0F172A;
            font-family: Inter, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .font-mono-tabular {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-variant-numeric: tabular-nums;
        }
        @media print {
            .no-print {
                display: none !important;
            }
            body {
                background-color: #FFFFFF !important;
            }
        }
    </style>
    @stack('head')
</head>
<body class="min-h-screen bg-[#F8FAFC] text-[#0F172A] antialiased">
@auth
    <header class="no-print border-b border-[#CBD5E1] bg-[#FFFFFF]">
        <div class="mx-auto max-w-7xl px-4 sm:px-6">
            <div class="flex min-h-[60px] items-center justify-between gap-3 py-2">
                <div class="flex items-center gap-3">
                    <a href="{{ auth()->user()->isAdmin() ? route('admin.dashboard') : route('pondok.izin.index') }}"
                       class="inline-flex min-h-[44px] items-center text-base font-bold tracking-tight text-[#0F172A]">
                        ABSENSI QR
                    </a>
                    <span class="hidden border border-[#CBD5E1] bg-[#F8FAFC] px-2 py-1 text-xs font-medium uppercase tracking-wide text-[#334155] sm:inline-block">
                        {{ auth()->user()->role === 'admin' ? 'Admin / Kepala Sekolah' : 'Pengurus Pondok' }}
                    </span>
                </div>

                <div class="flex items-center gap-2">
                    <span class="hidden text-sm text-[#334155] md:inline">{{ auth()->user()->name }}</span>
                    <button type="button"
                            id="mobile-nav-toggle"
                            class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm font-medium text-[#0F172A] md:hidden"
                            aria-expanded="false"
                            aria-controls="main-nav">
                        Menu
                    </button>
                    <form method="POST" action="{{ route('logout') }}" class="hidden md:block">
                        @csrf
                        <button type="submit"
                                class="inline-flex min-h-[44px] items-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A] hover:bg-[#F8FAFC]">
                            Keluar
                        </button>
                    </form>
                </div>
            </div>

            <nav id="main-nav" class="hidden border-t border-[#E2E8F0] py-2 md:block">
                <div class="flex flex-col gap-1 md:flex-row md:flex-wrap md:items-center md:gap-2">
                    @if (auth()->user()->isAdmin())
                        <a href="{{ route('admin.dashboard') }}"
                           class="inline-flex min-h-[44px] items-center px-3 text-sm font-medium {{ request()->routeIs('admin.dashboard') ? 'bg-[#0F172A] text-[#FFFFFF]' : 'text-[#334155] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
                            Dashboard
                        </a>
                        <a href="{{ route('admin.attendances.index') }}"
                           class="inline-flex min-h-[44px] items-center px-3 text-sm font-medium {{ request()->routeIs('admin.attendances.*') ? 'bg-[#0F172A] text-[#FFFFFF]' : 'text-[#334155] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
                            Rekap Harian
                        </a>
                        <a href="{{ route('admin.students.index') }}"
                           class="inline-flex min-h-[44px] items-center px-3 text-sm font-medium {{ request()->routeIs('admin.students.*') ? 'bg-[#0F172A] text-[#FFFFFF]' : 'text-[#334155] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
                            Siswa &amp; Kartu QR
                        </a>
                        <a href="{{ route('admin.classes.index') }}"
                           class="inline-flex min-h-[44px] items-center px-3 text-sm font-medium {{ request()->routeIs('admin.classes.*') ? 'bg-[#0F172A] text-[#FFFFFF]' : 'text-[#334155] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
                            Kelas
                        </a>
                        <a href="{{ route('admin.settings.edit') }}"
                           class="inline-flex min-h-[44px] items-center px-3 text-sm font-medium {{ request()->routeIs('admin.settings.*') ? 'bg-[#0F172A] text-[#FFFFFF]' : 'text-[#334155] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
                            Jam Sekolah
                        </a>
                    @elseif (auth()->user()->isPengurusPondok())
                        <a href="{{ route('pondok.izin.index') }}"
                           class="inline-flex min-h-[44px] items-center px-3 text-sm font-medium {{ request()->routeIs('pondok.izin.*') ? 'bg-[#0F172A] text-[#FFFFFF]' : 'text-[#334155] hover:bg-[#F8FAFC] hover:text-[#0F172A]' }}">
                            Input Izin / Sakit Santri
                        </a>
                    @endif

                    <form method="POST" action="{{ route('logout') }}" class="mt-1 border-t border-[#E2E8F0] pt-2 md:hidden">
                        @csrf
                        <button type="submit"
                                class="flex min-h-[44px] w-full items-center justify-center border border-[#CBD5E1] bg-[#FFFFFF] px-4 text-sm font-medium text-[#0F172A]">
                            Keluar ({{ auth()->user()->name }})
                        </button>
                    </form>
                </div>
            </nav>
        </div>
    </header>
@endauth

<main class="mx-auto max-w-7xl px-4 py-6 sm:px-6">
    @if (session('status'))
        <div class="no-print mb-4 border border-[#16A34A] bg-[#DCFCE7] px-4 py-3 text-sm font-medium text-[#166534]">
            {{ session('status') }}
        </div>
    @endif

    @if (session('error'))
        <div class="no-print mb-4 border border-[#DC2626] bg-[#FEE2E2] px-4 py-3 text-sm font-medium text-[#991B1B]">
            {{ session('error') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="no-print mb-4 border border-[#DC2626] bg-[#FEE2E2] px-4 py-3 text-sm text-[#991B1B]">
            <p class="font-semibold">Periksa kembali isian formulir:</p>
            <ul class="mt-1 list-disc pl-5">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @yield('content')
</main>

<script>
    const navToggle = document.getElementById('mobile-nav-toggle');
    const mainNav = document.getElementById('main-nav');
    if (navToggle && mainNav) {
        navToggle.addEventListener('click', function () {
            const isHidden = mainNav.classList.contains('hidden');
            mainNav.classList.toggle('hidden', !isHidden);
            navToggle.setAttribute('aria-expanded', String(isHidden));
        });
    }
</script>
@stack('scripts')
</body>
</html>
