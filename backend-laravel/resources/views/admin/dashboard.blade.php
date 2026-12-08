@extends('layouts.app')

@section('title', 'Dashboard Kepala Sekolah — Absensi QR')

@section('content')
<div class="space-y-6">
    <div class="flex flex-col gap-4 border-b border-[#E2E8F0] pb-4 lg:flex-row lg:items-end lg:justify-between">
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-[#0F172A]">Dashboard Kepala Sekolah</h1>
            <p class="mt-1 text-sm text-[#334155]">
                Ringkasan kehadiran hari ini (<span class="font-mono-tabular">{{ $today }}</span>) &bull;
                Status hari:
                <span class="font-semibold text-[#0F172A]">
                    {{ ($setting?->is_school_day ?? true) ? 'Hari Sekolah Aktif' : 'Hari Libur' }}
                </span>
            </p>
        </div>

        <form method="GET" action="{{ route('admin.dashboard') }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
            <div>
                <label for="start_date" class="mb-1 block text-xs font-medium text-[#334155]">Dari Tanggal</label>
                <input id="start_date" name="start_date" type="date" value="{{ $startDate }}"
                       class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>
            <div>
                <label for="end_date" class="mb-1 block text-xs font-medium text-[#334155]">Sampai Tanggal</label>
                <input id="end_date" name="end_date" type="date" value="{{ $endDate }}"
                       class="min-h-[44px] border border-[#CBD5E1] bg-[#FFFFFF] px-3 text-sm text-[#0F172A]">
            </div>
            <button type="submit"
                    class="min-h-[44px] bg-[#0F172A] px-4 text-sm font-medium text-[#FFFFFF] hover:bg-[#334155]">
                Terapkan Periode
            </button>
        </form>
    </div>

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="border border-[#CBD5E1] bg-[#FFFFFF] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#334155]">Siswa Aktif</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#0F172A]">{{ $summary['total_active_students'] }}</p>
        </div>
        <div class="border border-[#16A34A] bg-[#DCFCE7] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#166534]">Hadir Hari Ini</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#166534]">{{ $summary['hadir'] }}</p>
        </div>
        <div class="border border-[#D97706] bg-[#FEF3C7] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#92400E]">Telat Hari Ini</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#92400E]">{{ $summary['telat'] }}</p>
        </div>
        <div class="border border-[#CBD5E1] bg-[#F1F5F9] p-4">
            <p class="text-xs font-medium uppercase tracking-wide text-[#334155]">Izin / Sakit</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#0F172A]">{{ $summary['izin_sakit'] }}</p>
        </div>
        <div class="col-span-2 border border-[#DC2626] bg-[#FEE2E2] p-4 lg:col-span-1">
            <p class="text-xs font-medium uppercase tracking-wide text-[#991B1B]">Alpa Hari Ini</p>
            <p class="font-mono-tabular mt-2 text-2xl font-bold text-[#991B1B]">{{ $summary['alpa'] }}</p>
        </div>
    </section>

    <section class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <div class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-6">
            <div class="mb-4 border-b border-[#E2E8F0] pb-3">
                <h2 class="text-base font-semibold text-[#0F172A]">Top 10 Siswa Paling Sering Terlambat</h2>
                <p class="text-xs text-[#334155]">Periode <span class="font-mono-tabular">{{ $startDate }}</span> s/d <span class="font-mono-tabular">{{ $endDate }}</span></p>
            </div>
            <div class="h-64">
                <canvas id="topLateChart"></canvas>
            </div>
            <div class="mt-4 overflow-x-auto border-t border-[#E2E8F0] pt-3">
                <table class="w-full text-left text-sm">
                    <thead>
                    <tr class="border-b border-[#E2E8F0] text-xs uppercase text-[#334155]">
                        <th class="py-2 pr-3">Siswa</th>
                        <th class="py-2 pr-3">Kelas</th>
                        <th class="py-2 text-right">Total Telat</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse ($topLateStudents as $row)
                        <tr>
                            <td class="py-2 pr-3 font-medium text-[#0F172A]">
                                <a href="{{ route('admin.students.stats', $row['student_id']) }}"
                                   class="underline decoration-[#CBD5E1] underline-offset-4 hover:decoration-[#0F172A]">
                                    {{ $row['name'] }}
                                </a>
                                <span class="font-mono-tabular block text-xs text-[#334155]">{{ $row['nis'] }}</span>
                            </td>
                            <td class="py-2 pr-3 text-[#334155]">{{ $row['class_name'] }}</td>
                            <td class="font-mono-tabular py-2 text-right font-semibold text-[#92400E]">{{ $row['total'] }}x</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="py-4 text-center text-sm text-[#334155]">Tidak ada data keterlambatan pada periode ini.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="border border-[#CBD5E1] bg-[#FFFFFF] p-4 sm:p-6">
            <div class="mb-4 border-b border-[#E2E8F0] pb-3">
                <h2 class="text-base font-semibold text-[#0F172A]">Top 10 Siswa Paling Sering Alpa</h2>
                <p class="text-xs text-[#334155]">Periode <span class="font-mono-tabular">{{ $startDate }}</span> s/d <span class="font-mono-tabular">{{ $endDate }}</span></p>
            </div>
            <div class="h-64">
                <canvas id="topAlpaChart"></canvas>
            </div>
            <div class="mt-4 overflow-x-auto border-t border-[#E2E8F0] pt-3">
                <table class="w-full text-left text-sm">
                    <thead>
                    <tr class="border-b border-[#E2E8F0] text-xs uppercase text-[#334155]">
                        <th class="py-2 pr-3">Siswa</th>
                        <th class="py-2 pr-3">Kelas</th>
                        <th class="py-2 text-right">Total Alpa</th>
                    </tr>
                    </thead>
                    <tbody class="divide-y divide-[#E2E8F0]">
                    @forelse ($topAlpaStudents as $row)
                        <tr>
                            <td class="py-2 pr-3 font-medium text-[#0F172A]">
                                <a href="{{ route('admin.students.stats', $row['student_id']) }}"
                                   class="underline decoration-[#CBD5E1] underline-offset-4 hover:decoration-[#0F172A]">
                                    {{ $row['name'] }}
                                </a>
                                <span class="font-mono-tabular block text-xs text-[#334155]">{{ $row['nis'] }}</span>
                            </td>
                            <td class="py-2 pr-3 text-[#334155]">{{ $row['class_name'] }}</td>
                            <td class="font-mono-tabular py-2 text-right font-semibold text-[#991B1B]">{{ $row['total'] }}x</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="3" class="py-4 text-center text-sm text-[#334155]">Tidak ada data alpa pada periode ini.</td>
                        </tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    (function () {
        const lateLabels = @json($lateChartLabels);
        const lateCounts = @json($lateChartCounts);
        const alpaLabels = @json($alpaChartLabels);
        const alpaCounts = @json($alpaChartCounts);

        const baseOptions = {
            responsive: true,
            maintainAspectRatio: false,
            indexAxis: 'y',
            plugins: {
                legend: { display: false },
            },
            scales: {
                x: {
                    beginAtZero: true,
                    ticks: { precision: 0, color: '#334155' },
                    grid: { color: '#E2E8F0' }
                },
                y: {
                    ticks: { color: '#0F172A' },
                    grid: { display: false }
                }
            }
        };

        const lateCanvas = document.getElementById('topLateChart');
        if (lateCanvas) {
            new Chart(lateCanvas, {
                type: 'bar',
                data: {
                    labels: lateLabels.length ? lateLabels : ['Belum ada data'],
                    datasets: [{
                        label: 'Jumlah Terlambat',
                        data: lateCounts.length ? lateCounts : [0],
                        backgroundColor: '#334155',
                        borderWidth: 0
                    }]
                },
                options: baseOptions
            });
        }

        const alpaCanvas = document.getElementById('topAlpaChart');
        if (alpaCanvas) {
            new Chart(alpaCanvas, {
                type: 'bar',
                data: {
                    labels: alpaLabels.length ? alpaLabels : ['Belum ada data'],
                    datasets: [{
                        label: 'Jumlah Alpa',
                        data: alpaCounts.length ? alpaCounts : [0],
                        backgroundColor: '#0F172A',
                        borderWidth: 0
                    }]
                },
                options: baseOptions
            });
        }
    })();
</script>
@endpush
