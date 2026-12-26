<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use App\Models\MoraLeadNotification;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Invoice;
use App\Models\Quotation;
use Carbon\Carbon;

class NotificationDropdown extends Component
{
    public $ceisaUpdates           = [];
    public $vesselArrivals         = [];
    public $moraLeads              = [];
    public $newBookings            = [];
    public $newCustomers           = [];
    public $dueInvoices            = [];
    public $approvedQuotations     = [];
    public $signedDocUploads       = [];
    public $totalNotif             = 0;

    public function mount()
    {
        $this->loadNotifications();
    }

    public function openCeisaNotification(int $shipmentId)
    {
        $userId = auth()->id();
        $shipment = Shipment::find($shipmentId);
        if ($shipment && $userId) {
            $payload = is_array($shipment->ceisa_payload) ? $shipment->ceisa_payload : [];
            if (!empty($payload['_change'])) {
                $readBy = (array) ($payload['_change']['read_by'] ?? []);
                if (!in_array($userId, $readBy, true)) {
                    $readBy[] = $userId;
                    $payload['_change']['read_by'] = $readBy;
                    $shipment->update(['ceisa_payload' => $payload]);
                }
            }
        }

        return redirect()->route('admin.shipments.show', $shipmentId);
    }

    public function openVesselNotification(int $shipmentId)
    {
        $userId = auth()->id();
        $shipment = Shipment::find($shipmentId);
        if ($shipment && $userId) {
            $payload = is_array($shipment->tracking_payload) ? $shipment->tracking_payload : [];
            if (!empty($payload['_alert'])) {
                $readBy = (array) ($payload['_alert']['read_by'] ?? []);
                if (!in_array($userId, $readBy, true)) {
                    $readBy[] = $userId;
                    $payload['_alert']['read_by'] = $readBy;
                    $shipment->update(['tracking_payload' => $payload]);
                }
            }
        }

        return redirect()->route('admin.shipments.show', $shipmentId);
    }

    // Polling setiap 30 detik
    public function loadNotifications()
    {
        // -1. Update Status CEISA 4.0 terbaru (< 48 jam, belum dibaca user ini)
        $this->ceisaUpdates = [];
        try {
            $userId = auth()->id();
            $cutoff = Carbon::now()->subHours(48);
            $candidates = Shipment::with('customer:id,company_name')
                ->whereNotNull('ceisa_nomor_aju')
                ->where('ceisa_last_synced_at', '>=', $cutoff)
                ->orderByDesc('ceisa_last_synced_at')
                ->take(15)
                ->get();

            foreach ($candidates as $s) {
                $change = is_array($s->ceisa_payload) ? ($s->ceisa_payload['_change'] ?? null) : null;
                if (!is_array($change) || empty($change['changed_at'])) {
                    continue;
                }
                $changedAt = Carbon::parse($change['changed_at']);
                if ($changedAt->lt($cutoff)) {
                    continue;
                }
                $readBy = (array) ($change['read_by'] ?? []);
                if ($userId && in_array($userId, $readBy, true)) {
                    continue;
                }
                $this->ceisaUpdates[] = [
                    'shipment_id' => $s->id,
                    'awb_number'  => $s->awb_number,
                    'customer'    => $s->customer?->company_name ?? '-',
                    'doc_type'    => strtoupper((string) ($s->ceisa_doc_type ?: 'BC20/30')),
                    'from_status' => $change['from_status'] ?? null,
                    'to_status'   => $change['to_status'] ?? ($s->ceisa_status ?: '-'),
                    'to_lane'     => $change['to_lane'] ?? $s->lane_status,
                    'nopen'       => $change['nopen'] ?? $s->ceisa_nomor_daftar,
                    'changed_at'  => $changedAt->diffForHumans(),
                ];
                if (count($this->ceisaUpdates) >= 5) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            $this->ceisaUpdates = [];
        }

        // -0.5. Notifikasi Kapal Tiba / Kontainer Bongkar (< 48 jam, belum dibaca user ini)
        $this->vesselArrivals = [];
        try {
            $userId = auth()->id();
            $cutoff = Carbon::now()->subHours(48);
            $shipCandidates = Shipment::with('customer:id,company_name')
                ->whereNotNull('tracking_container_no')
                ->where('tracking_last_synced_at', '>=', $cutoff)
                ->orderByDesc('tracking_last_synced_at')
                ->take(15)
                ->get();

            foreach ($shipCandidates as $s) {
                $alert = is_array($s->tracking_payload) ? ($s->tracking_payload['_alert'] ?? null) : null;
                if (!is_array($alert) || empty($alert['created_at'])) {
                    continue;
                }
                $createdAt = Carbon::parse($alert['created_at']);
                if ($createdAt->lt($cutoff)) {
                    continue;
                }
                $readBy = (array) ($alert['read_by'] ?? []);
                if ($userId && in_array($userId, $readBy, true)) {
                    continue;
                }
                $this->vesselArrivals[] = [
                    'shipment_id' => $s->id,
                    'awb_number'  => $s->awb_number,
                    'customer'    => $s->customer?->company_name ?? '-',
                    'kind'        => $alert['kind'] ?? 'arrived',
                    'title'       => $alert['title'] ?? 'Update Kapal',
                    'detail'      => $alert['detail'] ?? ($s->tracking_status ?: '-'),
                    'created_at'  => $createdAt->diffForHumans(),
                ];
                if (count($this->vesselArrivals) >= 5) {
                    break;
                }
            }
        } catch (\Throwable $e) {
            $this->vesselArrivals = [];
        }

        // 0. MORA Lead baru (unread, max 5)
        $this->moraLeads = MoraLeadNotification::whereNull('read_at')
            ->latest()->take(5)->get();

        // 1. Booking Baru (Status Pending)
        $this->newBookings = Shipment::where('status', 'pending')
            ->latest()
            ->take(5)
            ->get();

        // 2. Customer Baru (< 3 hari)
        $this->newCustomers = User::where('role', 'customer')
            ->where('created_at', '>=', Carbon::now()->subDays(3))
            ->latest()
            ->take(5)
            ->get();

        // 3. Tagihan Jatuh Tempo (Unpaid & Due Date <= H+3)
        try {
            $this->dueInvoices = Invoice::where('status', 'unpaid')
                ->where('due_date', '<=', Carbon::now()->addDays(3))
                ->orderBy('due_date', 'asc')
                ->take(5)
                ->get();
        } catch (\Exception $e) {
            $this->dueInvoices = collect([]);
        }

        // 4. Quotation yang baru disetujui customer (< 24 jam)
        try {
            $this->approvedQuotations = Quotation::where('approval_status', 'approved')
                ->where('approved_at', '>=', Carbon::now()->subHours(24))
                ->orderByDesc('approved_at')
                ->take(5)
                ->get();
        } catch (\Exception $e) {
            $this->approvedQuotations = collect([]);
        }

        // 5. Dokumen TTD baru diupload customer (< 24 jam)
        try {
            $this->signedDocUploads = Quotation::whereNotNull('signed_document_path')
                ->where('signed_document_at', '>=', Carbon::now()->subHours(24))
                ->orderByDesc('signed_document_at')
                ->take(5)
                ->get();
        } catch (\Exception $e) {
            $this->signedDocUploads = collect([]);
        }

        $this->totalNotif = count($this->ceisaUpdates)
            + count($this->vesselArrivals)
            + count($this->moraLeads)
            + count($this->newBookings)
            + count($this->newCustomers)
            + count($this->dueInvoices)
            + count($this->approvedQuotations)
            + count($this->signedDocUploads);
    }

    public function render()
    {
        return view('livewire.admin.notification-dropdown');
    }
}