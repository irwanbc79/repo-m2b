<?php

namespace App\Livewire\Admin;

use App\Models\Shipment;
use App\Services\CeisaBridgeService;
use App\Services\PanvayaTrackingService;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class ManifestManager extends Component
{
    use WithPagination;

    // Ad-hoc / Live BC 1.1 Checker (bebas tanpa harus punya shipment, atau bisa ditautkan ke shipment)
    public string $blNo = '';
    public string $blDate = '';
    public string $officeCode = '010700';
    public string $consigneeName = '';
    public ?int $linkShipmentId = null;

    public ?array $liveResult = null;
    public ?string $liveFeedback = null;
    public string $liveFeedbackType = 'info';

    // Filter & Search Daftar Monitoring Manifest Impor
    public string $filterStatus = 'all'; // all | issued | waiting | urgent
    public string $search = '';

    // Modal Detail Manifest & Kontainer
    public bool $showDetailModal = false;
    public ?int $detailShipmentId = null;

    // Inline Quick Edit B/L & Kantor untuk Shipment Impor
    public bool $showAssignModal = false;
    public ?int $assignShipmentId = null;
    public string $assignBlNo = '';
    public string $assignBlDate = '';
    public string $assignOffice = '010700';

    public function updating($property): void
    {
        if (in_array($property, ['filterStatus', 'search'], true)) {
            $this->resetPage();
        }
    }

    public function updatedLinkShipmentId($value): void
    {
        if (!$value) {
            return;
        }
        $s = Shipment::with('customer')->find((int) $value);
        if (!$s) {
            return;
        }
        $this->blNo = (string) ($s->bc11_bl_no ?: ($s->bl_number ?: PanvayaTrackingService::detectBlFromShipment($s)));
        $this->blDate = $s->bc11_bl_date ? $s->bc11_bl_date->toDateString() : '';
        $this->officeCode = (string) ($s->bc11_office_code ?: '010700');
        $this->consigneeName = (string) ($s->consignee_name ?: ($s->customer?->company_name ?? ''));
    }

    public function checkLiveBc11(CeisaBridgeService $bridge): void
    {
        $this->liveFeedback = null;
        $this->liveResult = null;

        if (trim($this->blNo) === '' || trim($this->blDate) === '') {
            $this->liveFeedbackType = 'error';
            $this->liveFeedback = 'Nomor Host B/L (atau AWB) dan Tanggal B/L wajib diisi.';
            return;
        }

        if ($this->linkShipmentId) {
            $shipment = Shipment::with('customer')->find($this->linkShipmentId);
            if ($shipment) {
                $res = $bridge->syncBc11ForShipment(
                    $shipment,
                    $this->blNo,
                    $this->blDate,
                    $this->officeCode ?: '010700',
                    $this->consigneeName
                );
                $this->applyLiveFeedback($res, $shipment->awb_number);
                return;
            }
        }

        $res = $bridge->queryBc11Standalone(
            $this->blNo,
            $this->blDate,
            $this->officeCode ?: '010700',
            $this->consigneeName
        );
        $this->applyLiveFeedback($res, null);
    }

    protected function applyLiveFeedback(array $res, ?string $linkedAwb): void
    {
        if (!$res['ok']) {
            $this->liveFeedbackType = 'error';
            $this->liveFeedback = $res['message'];
            return;
        }

        $this->liveResult = [
            'found'       => (bool) ($res['found'] ?? false),
            'message'     => (string) ($res['message'] ?? ''),
            'bl_no'       => trim($this->blNo),
            'bl_date'     => trim($this->blDate),
            'office_code' => $this->officeCode ?: '010700',
            'linked_awb'  => $linkedAwb,
            'data'        => (array) ($res['data'] ?? []),
        ];

        if (!empty($res['found'])) {
            $this->liveFeedbackType = 'success';
            $this->liveFeedback = $res['message'] . ($linkedAwb ? " — Tersimpan ke Shipment {$linkedAwb}." : '');
        } else {
            $this->liveFeedbackType = 'warning';
            $this->liveFeedback = $res['message'] . ($linkedAwb ? " — Auto-check tiap 30 menit aktif untuk {$linkedAwb}." : '');
        }
    }

    public function openAssignModal(int $shipmentId): void
    {
        $s = Shipment::findOrFail($shipmentId);
        $this->assignShipmentId = $s->id;
        $this->assignBlNo = (string) ($s->bc11_bl_no ?: ($s->bl_number ?: PanvayaTrackingService::detectBlFromShipment($s)));
        $this->assignBlDate = $s->bc11_bl_date ? $s->bc11_bl_date->toDateString() : '';
        $this->assignOffice = (string) ($s->bc11_office_code ?: '010700');
        $this->showAssignModal = true;
    }

    public function saveAndCheckShipment(CeisaBridgeService $bridge): void
    {
        $this->validate([
            'assignBlNo'   => 'required|string|max:80',
            'assignBlDate' => 'required|date',
            'assignOffice' => 'required|string|max:10',
        ]);

        $s = Shipment::with('customer')->findOrFail($this->assignShipmentId);
        $res = $bridge->syncBc11ForShipment($s, $this->assignBlNo, $this->assignBlDate, $this->assignOffice);

        $this->showAssignModal = false;
        if ($res['ok'] && $res['found']) {
            session()->flash('success', "{$s->awb_number}: {$res['message']}");
        } elseif ($res['ok']) {
            session()->flash('warning', "{$s->awb_number}: {$res['message']} (Auto-check 30 mnt aktif).");
        } else {
            session()->flash('error', "{$s->awb_number}: {$res['message']}");
        }
    }

    public function checkSingleShipment(int $shipmentId, CeisaBridgeService $bridge): void
    {
        $s = Shipment::with('customer')->findOrFail($shipmentId);
        if (empty($s->bc11_bl_no) || empty($s->bc11_bl_date)) {
            $this->openAssignModal($shipmentId);
            return;
        }

        $res = $bridge->syncBc11ForShipment(
            $s,
            (string) $s->bc11_bl_no,
            $s->bc11_bl_date->toDateString(),
            (string) ($s->bc11_office_code ?: '010700')
        );

        if ($res['ok'] && $res['found']) {
            session()->flash('success', "{$s->awb_number}: {$res['message']}");
        } elseif ($res['ok']) {
            session()->flash('warning', "{$s->awb_number}: {$res['message']}");
        } else {
            session()->flash('error', "{$s->awb_number}: {$res['message']}");
        }
    }

    public function checkAllWaitingNow(CeisaBridgeService $bridge): void
    {
        $waiting = Shipment::with('customer')
            ->where('service_type', 'import')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereNotNull('bc11_bl_no')
            ->where('bc11_bl_no', '!=', '')
            ->whereNotNull('bc11_bl_date')
            ->where(fn ($q) => $q->whereNull('bc11_status')->orWhere('bc11_status', '!=', 'issued'))
            ->limit(10)
            ->get();

        if ($waiting->isEmpty()) {
            session()->flash('warning', 'Tidak ada shipment impor aktif yang sudah diisi No. B/L & Tgl B/L dalam status menunggu BC 1.1.');
            return;
        }

        $issued = 0;
        foreach ($waiting as $s) {
            $res = $bridge->syncBc11ForShipment(
                $s,
                (string) $s->bc11_bl_no,
                $s->bc11_bl_date->toDateString(),
                (string) ($s->bc11_office_code ?: '010700')
            );
            if (!empty($res['found'])) {
                $issued++;
            }
        }

        session()->flash('success', "Pengecekan batch selesai: {$waiting->count()} shipment diperiksa ke DJBC, {$issued} BC 1.1 terbit!");
    }

    public function openDetailModal(int $shipmentId): void
    {
        $this->detailShipmentId = $shipmentId;
        $this->showDetailModal = true;
    }

    public function render()
    {
        $baseImport = Shipment::with('customer')
            ->where('service_type', 'import')
            ->whereNotIn('status', ['cancelled']);

        $activeBase = (clone $baseImport)->whereNotIn('status', ['completed']);

        $kpiActive  = (clone $activeBase)->count();
        $kpiIssued  = (clone $baseImport)->where('bc11_status', 'issued')->whereNotNull('bc11_number')->count();
        $kpiWaiting = (clone $activeBase)->where(fn ($q) => $q->whereNull('bc11_status')->orWhere('bc11_status', '!=', 'issued'))->whereNull('ceisa_nomor_aju')->count();
        $kpiUrgent  = (clone $activeBase)
            ->where(fn ($q) => $q->whereNull('bc11_status')->orWhere('bc11_status', '!=', 'issued'))
            ->whereNull('ceisa_nomor_aju')
            ->where(function ($q) {
                $q->where('tracking_eta_at', '<=', now()->addDays(2))
                  ->orWhere('estimated_arrival', '<=', now()->addDays(2));
            })
            ->count();

        $query = (clone $baseImport);

        if ($this->filterStatus === 'issued') {
            $query->where('bc11_status', 'issued')->whereNotNull('bc11_number');
        } elseif ($this->filterStatus === 'waiting') {
            $query->whereNotIn('status', ['completed'])
                ->where(fn ($q) => $q->whereNull('bc11_status')->orWhere('bc11_status', '!=', 'issued'));
        } elseif ($this->filterStatus === 'urgent') {
            $query->whereNotIn('status', ['completed'])
                ->where(fn ($q) => $q->whereNull('bc11_status')->orWhere('bc11_status', '!=', 'issued'))
                ->whereNull('ceisa_nomor_aju')
                ->where(function ($q) {
                    $q->where('tracking_eta_at', '<=', now()->addDays(2))
                      ->orWhere('estimated_arrival', '<=', now()->addDays(2));
                });
        }

        if (trim($this->search) !== '') {
            $q = trim($this->search);
            $query->where(function ($sub) use ($q) {
                $sub->where('awb_number', 'like', "%{$q}%")
                    ->orWhere('bl_number', 'like', "%{$q}%")
                    ->orWhere('bc11_bl_no', 'like', "%{$q}%")
                    ->orWhere('bc11_number', 'like', "%{$q}%")
                    ->orWhere('bc11_vessel_name', 'like', "%{$q}%")
                    ->orWhere('tracking_container_no', 'like', "%{$q}%")
                    ->orWhereHas('customer', fn ($c) => $c->where('company_name', 'like', "%{$q}%"));
            });
        }

        $shipments = $query->orderByRaw("CASE WHEN bc11_status = 'issued' THEN 0 ELSE 1 END ASC")
            ->orderByDesc('updated_at')
            ->paginate(15);

        $activeImportOptions = Shipment::with('customer')
            ->where('service_type', 'import')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->orderByDesc('id')
            ->limit(60)
            ->get(['id', 'awb_number', 'customer_id', 'bc11_bl_no']);

        $detailShipment = $this->detailShipmentId ? Shipment::with('customer')->find($this->detailShipmentId) : null;

        return view('livewire.admin.manifest-manager', [
            'shipments'           => $shipments,
            'activeImportOptions' => $activeImportOptions,
            'detailShipment'      => $detailShipment,
            'kpiActive'           => $kpiActive,
            'kpiIssued'           => $kpiIssued,
            'kpiWaiting'          => $kpiWaiting,
            'kpiUrgent'           => $kpiUrgent,
        ]);
    }
}
