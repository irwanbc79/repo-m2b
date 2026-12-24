<?php

namespace App\Livewire\Admin\HRD;

use App\Models\Employee;
use App\Models\HrdWorkSetting;
use App\Models\User;
use App\Services\HrdAttendanceCalculator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;

class HrdMonthlyReport extends Component
{
    public string $month = '';
    public string $search = '';

    // Detail modal per karyawan
    public ?int $detailUserId = null;
    public ?array $detailData = null;

    // Modal Pengaturan Flexi-Time (Khusus Admin / Direktur)
    public bool $showSettingsModal = false;
    public string $earliest_checkin = '08:00';
    public string $standard_checkin = '08:30';
    public string $flexi_limit = '09:00';
    public string $standard_checkout = '17:00';
    public int $work_duration_minutes = 510;
    public int $saturday_duration_minutes = 270;
    public bool $allow_early_checkout = true;

    public function mount(): void
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke Laporan HRD.');
        $this->month = now()->format('Y-m');
        $this->loadSettingFields();
    }

    public function canAccess(): bool
    {
        $u = Auth::user();
        return $u && $u->hasRole(['admin', 'super_admin', 'director', 'finance']);
    }

    public function canEditSettings(): bool
    {
        $u = Auth::user();
        return $u && $u->hasRole(['admin', 'super_admin', 'director']);
    }

    protected function loadSettingFields(): void
    {
        $s = HrdWorkSetting::current();
        $this->earliest_checkin = $s->earliest_checkin;
        $this->standard_checkin = $s->standard_checkin;
        $this->flexi_limit = $s->flexi_limit;
        $this->standard_checkout = $s->standard_checkout;
        $this->work_duration_minutes = (int) $s->work_duration_minutes;
        $this->saturday_duration_minutes = (int) $s->saturday_duration_minutes;
        $this->allow_early_checkout = (bool) $s->allow_early_checkout;
    }

    public function openSettings(): void
    {
        abort_unless($this->canEditSettings(), 403);
        $this->loadSettingFields();
        $this->showSettingsModal = true;
    }

    public function saveSettings(): void
    {
        abort_unless($this->canEditSettings(), 403);

        $validated = $this->validate([
            'earliest_checkin'          => 'required|date_format:H:i',
            'standard_checkin'          => 'required|date_format:H:i',
            'flexi_limit'               => 'required|date_format:H:i',
            'standard_checkout'         => 'required|date_format:H:i',
            'work_duration_minutes'     => 'required|integer|min:240|max:720',
            'saturday_duration_minutes' => 'required|integer|min:120|max:600',
            'allow_early_checkout'      => 'boolean',
        ]);

        if (Schema::hasTable('hrd_work_settings')) {
            $setting = HrdWorkSetting::query()->first() ?? new HrdWorkSetting();
            $setting->fill($validated);
            $setting->work_days = [1, 2, 3, 4, 5];
            $setting->updated_by = Auth::id();
            $setting->save();
        }

        $this->showSettingsModal = false;
        session()->flash('success', 'Pengaturan jam kerja Flexi-Time M2B berhasil diperbarui.');
    }

    public function openDetail(int $userId): void
    {
        $user = User::find($userId);
        if (!$user) {
            return;
        }
        $monthStart = Carbon::createFromFormat('Y-m', $this->month)->startOfMonth();
        $summary = app(HrdAttendanceCalculator::class)->summarizeUserMonth($user, $monthStart);

        $this->detailUserId = $userId;
        $this->detailData = [
            'name'    => $user->name,
            'role'    => $user->getRoleDisplayAttribute() ?? $user->role,
            'summary' => $summary,
        ];
    }

    public function closeDetail(): void
    {
        $this->detailUserId = null;
        $this->detailData = null;
    }

    protected function buildReportRows(): array
    {
        $monthStart = Carbon::createFromFormat('Y-m', $this->month)->startOfMonth();
        $setting = HrdWorkSetting::current();
        $calculator = app(HrdAttendanceCalculator::class);

        // Gabungkan seluruh karyawan aktif (yang punya user_id) + user staf internal agar tidak ada staf yang terlewat
        $staffUsers = User::query()
            ->whereNotIn('role', ['customer', 'auditor', 'konsultan_pajak'])
            ->when(filled($this->search), function ($q) {
                $q->where(function ($sub) {
                    $sub->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('email', 'like', '%' . $this->search . '%');
                });
            })
            ->orderBy('name')
            ->get();

        $employeeMap = Schema::hasTable('employees')
            ? Employee::with('jabatan')->whereNotNull('user_id')->get()->keyBy('user_id')
            : collect();

        $rows = [];
        $totals = [
            'employees'      => 0,
            'present_days'   => 0,
            'tepat_waktu'    => 0,
            'flexi_lunas'    => 0,
            'kurang_jam'     => 0,
            'terlambat'      => 0,
            'leave_days'     => 0,
            'alpha_days'     => 0,
            'visits_count'   => 0,
            'expenses_total' => 0.0,
        ];

        foreach ($staffUsers as $user) {
            $summary = $calculator->summarizeUserMonth($user, $monthStart, $setting);
            $emp = $employeeMap->get($user->id);

            $rows[] = [
                'user_id'   => $user->id,
                'name'      => $emp?->nama ?: $user->name,
                'jabatan'   => $emp?->jabatan?->nama_jabatan ?: ($user->getRoleDisplayAttribute() ?? $user->role),
                'summary'   => $summary,
            ];

            $totals['employees']++;
            $totals['present_days']   += $summary['present_days'];
            $totals['tepat_waktu']    += $summary['tepat_waktu'];
            $totals['flexi_lunas']    += $summary['flexi_lunas'];
            $totals['kurang_jam']     += $summary['kurang_jam'];
            $totals['terlambat']      += $summary['terlambat'];
            $totals['leave_days']     += $summary['leave_days'];
            $totals['alpha_days']     += $summary['alpha_days'];
            $totals['visits_count']   += $summary['visits_count'];
            $totals['expenses_total'] += $summary['approved_expenses_total'];
        }

        return [
            'rows'    => $rows,
            'totals'  => $totals,
            'setting' => $setting,
        ];
    }

    public function exportCsv()
    {
        $data = $this->buildReportRows();
        $filename = 'laporan-hrd-m2b-' . $this->month . '.csv';

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, [
                'Nama Karyawan',
                'Jabatan / Role',
                'Hari Kerja (Sen-Jum)',
                'Total Hadir',
                'Hadir Sabtu',
                'Tepat Waktu',
                'Flexi Lunas',
                'Kurang Jam (Hari)',
                'Total Defisit (Menit)',
                'Terlambat >09:00 (Hari)',
                'Total Telat (Menit)',
                'Cuti / Izin (Hari)',
                'Alpha (Hari)',
                'Kunjungan Klien',
                'Klaim Disetujui (Rp)',
            ]);

            foreach ($data['rows'] as $row) {
                $s = $row['summary'];
                fputcsv($out, [
                    $row['name'],
                    $row['jabatan'],
                    $s['work_days_elapsed'],
                    $s['present_days'],
                    $s['saturday_days'],
                    $s['tepat_waktu'],
                    $s['flexi_lunas'],
                    $s['kurang_jam'],
                    $s['total_deficit_minutes'],
                    $s['terlambat'],
                    $s['total_late_minutes'],
                    $s['leave_days'],
                    $s['alpha_days'],
                    $s['visits_count'],
                    $s['approved_expenses_total'],
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function render()
    {
        $report = $this->buildReportRows();

        return view('livewire.admin.h-r-d.hrd-monthly-report', [
            'rows'    => $report['rows'],
            'totals'  => $report['totals'],
            'setting' => $report['setting'],
        ])->layout('layouts.admin');
    }
}
