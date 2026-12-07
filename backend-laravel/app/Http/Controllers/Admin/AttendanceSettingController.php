<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\UpdateAttendanceSettingRequest;
use App\Models\AttendanceSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AttendanceSettingController extends Controller
{
    public function edit(): View
    {
        $setting = AttendanceSetting::query()->orderBy('id')->firstOrCreate(
            ['id' => 1],
            [
                'check_in_start' => '06:00:00',
                'late_threshold_time' => '07:00:00',
                'auto_alpa_time' => '14:00:00',
                'is_school_day' => true,
            ]
        );

        return view('admin.settings.edit', compact('setting'));
    }

    public function update(UpdateAttendanceSettingRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $setting = AttendanceSetting::query()->orderBy('id')->firstOrNew(['id' => 1]);
        $setting->fill([
            'check_in_start' => $this->normalizeTime($validated['check_in_start']),
            'late_threshold_time' => $this->normalizeTime($validated['late_threshold_time']),
            'auto_alpa_time' => $this->normalizeTime($validated['auto_alpa_time']),
            'is_school_day' => (bool) ($validated['is_school_day'] ?? false),
        ]);
        $setting->save();

        return redirect()
            ->route('admin.settings.edit')
            ->with('status', 'Pengaturan jam operasional sekolah berhasil disimpan.');
    }

    private function normalizeTime(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
