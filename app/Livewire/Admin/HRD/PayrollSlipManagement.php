<?php

namespace App\Livewire\Admin\HRD;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\PayrollPeriod;
use App\Models\PayrollSlip;
use App\Models\PayrollDeductionItem;
use App\Models\Employee;
use App\Services\HrdAttendanceCalculator;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;

class PayrollSlipManagement extends Component
{
    use WithPagination;

    public int $periodId;
    public ?PayrollPeriod $period = null;

    public $search = '';
    public $perPage = 25;

    // Modal state
    public $isModalOpen = false;
    public $isEditing = false;
    public $slipId = null;

    // Form fields
    public $employee_id = '';
    public $gaji_pokok = 0;
    public $tunjangan_transport = 0;
    public $tunjangan_jabatan = 0;
    public $tunjangan_lainnya = 0;
    public $lembur_jam = 0;
    public $lembur_nominal = 0;
    public $potongan_bpjs_kes = 0;
    public $potongan_bpjs_tk = 0;
    public $potongan_lainnya = 0;
    public $catatan = '';

    // Computed total (reactive display only)
    public float $computed_total = 0;

    // Delete confirm
    public $showDeleteConfirm = false;
    public $deleteId = null;

    // Bulk create confirm
    public $showBulkCreateConfirm = false;

    // --- Deduction items modal ---
    public $showDeductionModal = false;
    public $deductionSlipId   = null;
    public $deductionSlip     = null;      // loaded PayrollSlip with items
    public $deductionItems    = [];        // current items for display

    // New deduction item form
    public $new_nama_potongan = '';
    public $new_nominal       = 0;
    public $new_catatan       = '';

    protected $queryString = ['search'];

    protected function rules(): array
    {
        $employeeRule = $this->isEditing
            ? 'required|exists:employees,id'
            : 'required|exists:employees,id|unique:payroll_slips,employee_id,NULL,id,period_id,' . $this->periodId;

        return [
            'employee_id'         => $employeeRule,
            'gaji_pokok'          => 'required|numeric|min:0',
            'tunjangan_transport' => 'required|numeric|min:0',
            'tunjangan_jabatan'   => 'required|numeric|min:0',
            'tunjangan_lainnya'   => 'required|numeric|min:0',
            'lembur_jam'          => 'required|numeric|min:0',
            'lembur_nominal'      => 'required|numeric|min:0',
            'potongan_bpjs_kes'   => 'required|numeric|min:0',
            'potongan_bpjs_tk'    => 'required|numeric|min:0',
            'potongan_lainnya'    => 'required|numeric|min:0',
            'catatan'             => 'nullable|string',
        ];
    }

    public function mount(int $periodId): void
    {
        $this->periodId = $periodId;
        $this->period = PayrollPeriod::findOrFail($periodId);
        abort_unless($this->canViewAny(), 403, 'Anda tidak memiliki akses ke data penggajian.');
    }

    public function updatingSearch(): void { $this->resetPage(); }

    // Reactive total calculation
    public function updated($field): void
    {
        $numericFields = [
            'gaji_pokok', 'tunjangan_transport', 'tunjangan_jabatan', 'tunjangan_lainnya',
            'lembur_nominal', 'potongan_bpjs_kes', 'potongan_bpjs_tk', 'potongan_lainnya',
        ];
        if (in_array($field, $numericFields)) {
            $this->recalculateTotal();
        }
    }

    private function recalculateTotal(): void
    {
        $this->computed_total = (float) $this->gaji_pokok
            + (float) $this->tunjangan_transport
            + (float) $this->tunjangan_jabatan
            + (float) $this->tunjangan_lainnya
            + (float) $this->lembur_nominal
            - (float) $this->potongan_bpjs_kes
            - (float) $this->potongan_bpjs_tk
            - (float) $this->potongan_lainnya;
    }

    // --- Access Control ---
    public function canViewAny(): bool
    {
        return Auth::user()->hasRole(['admin', 'super_admin', 'director', 'finance', 'konsultan_pajak']);
    }

    public function canCreate(): bool
    {
        return Auth::user()->hasRole(['admin', 'super_admin', 'finance'])
            && in_array($this->period?->status, ['draft']);
    }

    public function canEdit(): bool
    {
        return Auth::user()->hasRole(['admin', 'super_admin', 'finance'])
            && in_array($this->period?->status, ['draft']);
    }

    public function canDelete(): bool
    {
        return Auth::user()->hasRole(['admin', 'super_admin'])
            && $this->period?->status === 'draft';
    }

    // --- CRUD ---
    public function openCreate(): void
    {
        abort_unless($this->canCreate(), 403);
        $this->reset(['slipId', 'employee_id', 'gaji_pokok', 'tunjangan_transport', 'tunjangan_jabatan',
            'tunjangan_lainnya', 'lembur_jam', 'lembur_nominal', 'potongan_bpjs_kes',
            'potongan_bpjs_tk', 'potongan_lainnya', 'catatan']);
        $this->computed_total = 0;
        $this->isEditing = false;
        $this->isModalOpen = true;
    }

    public function openEdit(int $id): void
    {
        abort_unless($this->canEdit(), 403);
        $slip = PayrollSlip::findOrFail($id);
        $this->slipId              = $slip->id;
        $this->employee_id         = $slip->employee_id;
        $this->gaji_pokok          = $slip->gaji_pokok;
        $this->tunjangan_transport = $slip->tunjangan_transport;
        $this->tunjangan_jabatan   = $slip->tunjangan_jabatan;
        $this->tunjangan_lainnya   = $slip->tunjangan_lainnya;
        $this->lembur_jam          = $slip->lembur_jam;
        $this->lembur_nominal      = $slip->lembur_nominal;
        $this->potongan_bpjs_kes   = $slip->potongan_bpjs_kes;
        $this->potongan_bpjs_tk    = $slip->potongan_bpjs_tk;
        $this->potongan_lainnya    = $slip->potongan_lainnya;
        $this->catatan             = $slip->catatan;
        $this->recalculateTotal();
        $this->isEditing = true;
        $this->isModalOpen = true;
    }

    public function fillFromJabatan(): void
    {
        if ($this->employee_id) {
            $emp = Employee::with('jabatan')->find($this->employee_id);
            if ($emp && $emp->jabatan) {
                $this->gaji_pokok        = $emp->jabatan->gaji_pokok_default;
                $this->tunjangan_jabatan = $emp->jabatan->tunjangan_jabatan_default;
                $this->recalculateTotal();
            }
        }
    }

    public function save(): void
    {
        $this->validate();

        $data = [
            'employee_id'         => $this->employee_id,
            'period_id'           => $this->periodId,
            'gaji_pokok'          => $this->gaji_pokok,
            'tunjangan_transport' => $this->tunjangan_transport,
            'tunjangan_jabatan'   => $this->tunjangan_jabatan,
            'tunjangan_lainnya'   => $this->tunjangan_lainnya,
            'lembur_jam'          => $this->lembur_jam,
            'lembur_nominal'      => $this->lembur_nominal,
            'potongan_bpjs_kes'   => $this->potongan_bpjs_kes,
            'potongan_bpjs_tk'    => $this->potongan_bpjs_tk,
            'potongan_lainnya'    => $this->potongan_lainnya,
            'catatan'             => $this->catatan,
        ];

        if ($this->isEditing) {
            abort_unless($this->canEdit(), 403);
            PayrollSlip::findOrFail($this->slipId)->update($data);
            session()->flash('success', 'Slip gaji berhasil diperbarui.');
        } else {
            abort_unless($this->canCreate(), 403);
            PayrollSlip::create($data);
            session()->flash('success', 'Slip gaji berhasil ditambahkan.');
        }

        $this->isModalOpen = false;
    }

    public function confirmDelete(int $id): void
    {
        abort_unless($this->canDelete(), 403);
        $this->deleteId = $id;
        $this->showDeleteConfirm = true;
    }

    public function delete(): void
    {
        abort_unless($this->canDelete(), 403);
        PayrollSlip::findOrFail($this->deleteId)->delete();
        $this->showDeleteConfirm = false;
        session()->flash('success', 'Slip gaji berhasil dihapus.');
    }

    /**
     * Bulk-create slips for all active employees not yet added to this period.
     */
    public function bulkCreate(): void
    {
        abort_unless($this->canCreate(), 403);

        $existingIds = PayrollSlip::where('period_id', $this->periodId)
            ->pluck('employee_id')
            ->toArray();

        $employees = Employee::with('jabatan')
            ->where('status', 'active')
            ->whereNotIn('id', $existingIds)
            ->get();

        $count = 0;
        foreach ($employees as $emp) {
            PayrollSlip::create([
                'employee_id'        => $emp->id,
                'period_id'          => $this->periodId,
                'gaji_pokok'         => $emp->jabatan->gaji_pokok_default ?? 0,
                'tunjangan_jabatan'  => $emp->jabatan->tunjangan_jabatan_default ?? 0,
                'tunjangan_transport'=> 0,
                'tunjangan_lainnya'  => 0,
                'lembur_jam'         => 0,
                'lembur_nominal'     => 0,
                'potongan_bpjs_kes'  => 0,
                'potongan_bpjs_tk'   => 0,
                'potongan_lainnya'   => 0,
            ]);
            $count++;
        }

        $this->showBulkCreateConfirm = false;
        session()->flash('success', "{$count} slip gaji berhasil dibuat untuk karyawan aktif.");
    }

    /**
     * Tarik rekap kehadiran Flexi-Time & klaim biaya disetujui dari Portal Karyawan ke catatan & tunjangan slip gaji.
     */
    public function syncFromHrdData(): void
    {
        abort_unless($this->canEdit(), 403);

        $monthStart = Carbon::create($this->period->tahun, $this->period->bulan, 1)->startOfMonth();
        $calculator = app(HrdAttendanceCalculator::class);

        $slips = PayrollSlip::with('employee.user')
            ->where('period_id', $this->periodId)
            ->get();

        $synced = 0;
        foreach ($slips as $slip) {
            $user = $slip->employee?->user;
            if (!$user) {
                continue;
            }

            $s = $calculator->summarizeUserMonth($user, $monthStart);
            $summaryLine = sprintf(
                '[HRD %s] Hadir: %d (Tepat: %d, Flexi: %d, Kurang: %d/%dm, Telat>09:00: %d/%dm) | Cuti: %d | Alpha: %d | Klaim: Rp %s',
                $monthStart->format('m/Y'),
                $s['present_days'],
                $s['tepat_waktu'],
                $s['flexi_lunas'],
                $s['kurang_jam'],
                $s['total_deficit_minutes'],
                $s['terlambat'],
                $s['total_late_minutes'],
                $s['leave_days'],
                $s['alpha_days'],
                number_format($s['approved_expenses_total'], 0, ',', '.')
            );

            // Hapus baris [HRD ...] sebelumnya agar idempotent jika tombol diklik ulang
            $existingNotes = preg_replace('/^\[HRD [^\]]+\].*(?:\r?\n)?/m', '', (string) $slip->catatan);
            $slip->catatan = trim($summaryLine . ($existingNotes !== '' ? "\n" . trim($existingNotes) : ''));

            // Jika tunjangan_lainnya masih 0 dan ada klaim disetujui, isi otomatis sebagai reimbursement
            if ((float) $slip->tunjangan_lainnya == 0 && $s['approved_expenses_total'] > 0) {
                $slip->tunjangan_lainnya = $s['approved_expenses_total'];
            }

            $slip->save();
            $slip->syncTotal();
            $synced++;
        }

        session()->flash('success', "Berhasil sinkronisasi rekap Flexi-Time & klaim biaya ke {$synced} slip gaji.");
    }

    public function closeModal(): void
    {
        $this->isModalOpen           = false;
        $this->showDeleteConfirm     = false;
        $this->showBulkCreateConfirm = false;
        $this->showDeductionModal    = false;
    }

    // --- Deduction Items ---

    public function openDeductionModal(int $slipId): void
    {
        abort_unless(Auth::user()->hasRole(['admin', 'super_admin', 'finance']), 403);
        $this->deductionSlipId    = $slipId;
        $this->deductionSlip      = PayrollSlip::with(['employee', 'deductionItems'])->findOrFail($slipId);
        $this->deductionItems     = $this->deductionSlip->deductionItems->toArray();
        $this->new_nama_potongan  = '';
        $this->new_nominal        = 0;
        $this->new_catatan        = '';
        $this->showDeductionModal = true;
    }

    public function addDeductionItem(): void
    {
        abort_unless(Auth::user()->hasRole(['admin', 'super_admin', 'finance']), 403);
        abort_unless($this->period?->status === 'draft', 403);

        $this->validateOnly('new_nama_potongan', [
            'new_nama_potongan' => 'required|string|max:100',
        ]);
        $this->validateOnly('new_nominal', [
            'new_nominal' => 'required|numeric|min:1',
        ]);

        PayrollDeductionItem::create([
            'payroll_slip_id' => $this->deductionSlipId,
            'nama_potongan'   => $this->new_nama_potongan,
            'nominal'         => $this->new_nominal,
            'catatan'         => $this->new_catatan ?: null,
        ]);

        // Recalculate slip total
        PayrollSlip::findOrFail($this->deductionSlipId)->syncTotal();

        // Refresh displayed items
        $this->deductionSlip  = PayrollSlip::with(['employee', 'deductionItems'])->findOrFail($this->deductionSlipId);
        $this->deductionItems = $this->deductionSlip->deductionItems->toArray();

        $this->new_nama_potongan = '';
        $this->new_nominal       = 0;
        $this->new_catatan       = '';

        session()->flash('deduction_success', 'Potongan berhasil ditambahkan.');
    }

    public function removeDeductionItem(int $itemId): void
    {
        abort_unless(Auth::user()->hasRole(['admin', 'super_admin', 'finance']), 403);
        abort_unless($this->period?->status === 'draft', 403);

        $item = PayrollDeductionItem::findOrFail($itemId);
        $slipId = $item->payroll_slip_id;
        $item->delete();

        // Recalculate slip total
        PayrollSlip::findOrFail($slipId)->syncTotal();

        // Refresh displayed items
        $this->deductionSlip  = PayrollSlip::with(['employee', 'deductionItems'])->findOrFail($slipId);
        $this->deductionItems = $this->deductionSlip->deductionItems->toArray();

        session()->flash('deduction_success', 'Potongan berhasil dihapus.');
    }

    public function render()
    {
        abort_unless($this->canViewAny(), 403, 'Anda tidak memiliki akses ke data penggajian.');

        $slips = PayrollSlip::with(['employee.jabatan', 'deductionItems'])
            ->where('period_id', $this->periodId)
            ->when($this->search, fn($q) => $q->whereHas('employee', fn($eq) =>
                $eq->where('nama', 'like', "%{$this->search}%")
                   ->orWhere('nik', 'like', "%{$this->search}%")
            ))
            ->orderBy('created_at')
            ->paginate($this->perPage);

        $availableEmployees = Employee::with('jabatan')
            ->where('status', 'active')
            ->when($this->isEditing, fn($q) => $q)
            ->orderBy('nama')
            ->get();

        $totalGajiAll = PayrollSlip::where('period_id', $this->periodId)->sum('total_gaji');

        return view('livewire.admin.hrd.payroll-slip-management', [
            'slips'              => $slips,
            'availableEmployees' => $availableEmployees,
            'totalGajiAll'       => $totalGajiAll,
        ])->layout('layouts.admin');
    }
}
