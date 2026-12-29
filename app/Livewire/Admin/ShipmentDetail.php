<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Shipment;
use App\Models\Document;
use App\Models\ActivityLog;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

class ShipmentDetail extends Component
{
    use WithFileUploads;

    public $shipment;

    // State Edit
    public $isModalOpen = false;
    public $isEditing = false;
    public $form = [];
    public $mark_as_completed = false;

    // State Upload
    public $file_upload;
    public $doc_type = '';

    // Modal Preview Properties
    public $showDocPreview = false;
    public $previewDoc = null;
    public $allPublicDocs;
    public $currentDocIndex = 0;
    public $custom_note = '';
    public $custom_description = '';
    public $showInternalModal = false;

    // Modal Rename Document Properties
    public $showRenameModal = false;
    public $editingDocId = null;
    public $editingDocDescription = '';
    public $editingDocFilename = '';
    public $editingDocExtension = '';

    // Checklist Dokumen (F1)
    public $showDocReqModal = false;
    public $req_doc_type = '';
    public $req_note = '';
    public $req_due = '';

    // AI Lartas (F4)
    public $showLartasPanel = false;

    // Referensi Lartas INSW (grounding #2)
    public $showRekamInsw = false;
    public $ref_is_free = false;
    public $ref_izin_names = '';
    public $ref_izin_code = '';
    public $ref_komoditi_group = '';
    public $ref_regulation = '';
    public $ref_description = '';
    public $ref_keterangan = '';
    public $ref_doc_types = [];

    // Linked Shipment / Re-Ekspor / Re-Impor (Dossier Terpadu)
    public $showFollowUpModal = false;
    public $followUpRegime = '';
    public $followUpAwb = '';
    public $followUpOrigin = '';
    public $followUpDestination = '';
    public $followUpReference = '';
    public $followUpDeadline = '';
    public $followUpPieces = null;
    public $followUpWeight = null;
    public $followUpVolume = null;
    public $followUpNotes = '';
    public $markParentReExport = false;
    public $createdFollowUpId = null;
    public $createdFollowUpAwb = null;

    // Modal Rezim Kepabeanan & Tenggat
    public $showRegimeModal = false;
    public $regimeType = 'regular';
    public $regimeDeadline = '';
    public $regimeReference = '';
    public $regimeNotes = '';

    public function canAccess(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel() ||
            $user->hasRole(['super_admin', 'director', 'admin', 'manager', 'supervisor', 'staff_operations', 'staff_sales', 'staff_ppjk', 'staff_documentation', 'staff', 'shipment']) ||
            $user->hasPermission('shipment.view') ||
            $user->hasPermission('documentation.view')
        );
    }

    public function canManage(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel() ||
            $user->hasRole(['super_admin', 'director', 'admin', 'manager', 'supervisor', 'staff_operations', 'staff_ppjk', 'staff_documentation', 'shipment']) ||
            $user->hasPermission('shipment.edit') ||
            $user->hasPermission('documentation.upload') ||
            $user->hasPermission('documentation.edit')
        );
    }

    public function canDeleteDoc(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel() ||
            $user->hasRole(['super_admin', 'director', 'admin', 'manager', 'staff_operations', 'staff_ppjk', 'staff_documentation']) ||
            $user->hasPermission('shipment.edit') ||
            $user->hasPermission('shipment.delete') ||
            $user->hasPermission('documentation.edit')
        );
    }

    // ===== CEISA 4.0 H2H Bridge =====
    public string $ceisaNomorAjuInput = '';
    public array $ceisaRecentDocs = [];
    public int $ceisaHiddenUsedCount = 0;
    public bool $showCeisaPicker = false;
    public bool $showCeisaDetailModal = false;

    // ===== BC 1.1 Inward Manifest Live (DJBC) =====
    public string $bc11BlInput = '';
    public string $bc11BlDateInput = '';
    public string $bc11OfficeInput = '020100';
    public string $bc11ConsigneeInput = '';
    public ?string $bc11Feedback = null;
    public string $bc11FeedbackType = 'info';

    // ===== Panvaya Live Container / B/L / Air Cargo (MAWB) Tracking =====
    public string $trackingContainerInput = '';
    public string $trackingScacInput = '';
    public string $trackingRefType = 'container'; // container | bol | bk | awb
    public bool $trackingUnlocked = false;

    public function mount($id)
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke detail pengiriman.');

        // Pastikan ringkasan operasional dan riwayat ETA siap tanpa query berulang.
        $this->shipment = Shipment::with([
            'customer.user',
            'documents',
            'parentShipment.documents',
            'childShipments.documents',
            'etaRevisions.creator',
            'etaRevisions.sourceDocument',
        ])->findOrFail($id);

        $this->ceisaNomorAjuInput = (string) ($this->shipment->ceisa_nomor_aju ?? '');

        // Pre-fill input Cek BC 1.1 (khusus impor)
        $detectedBl = $this->shipment->bc11_bl_no
            ?: ($this->shipment->bl_number
                ?: \App\Services\PanvayaTrackingService::detectBlFromShipment($this->shipment));
        $this->bc11BlInput = (string) ($detectedBl ?? '');
        $this->bc11BlDateInput = $this->shipment->bc11_bl_date
            ? $this->shipment->bc11_bl_date->toDateString()
            : '';
        $this->bc11OfficeInput = (string) ($this->shipment->bc11_office_code ?: '020100');
        $this->bc11ConsigneeInput = (string) ($this->shipment->consignee_name ?: ($this->shipment->customer?->company_name ?? ''));
        $isAir = strtolower((string) ($this->shipment->shipment_type ?? '')) === 'air';
        $savedRefType = data_get($this->shipment->tracking_payload, 'ref_type');
        $this->trackingRefType = $savedRefType ?: ($isAir ? 'awb' : 'container');
        $this->trackingContainerInput = $isAir
            ? \App\Services\PanvayaTrackingService::detectMawbFromShipment($this->shipment)
            : (\App\Services\PanvayaTrackingService::detectContainerFromShipment($this->shipment)
                ?: \App\Services\PanvayaTrackingService::detectBlFromShipment($this->shipment));
        if (!$isAir && !$savedRefType && $this->trackingContainerInput !== '' && !preg_match('/^[A-Z]{4}\d{7}$/', $this->trackingContainerInput)) {
            $this->trackingRefType = 'bol';
        }
        $this->trackingScacInput = \App\Services\PanvayaTrackingService::detectScacFromShipment($this->shipment);

        // Bangun checklist dokumen sekali (aditif; aman bila tabel belum ada).
        try {
            if (\App\Models\DocumentRequirement::where('shipment_id', $this->shipment->id)->doesntExist()) {
                app(\App\Services\DocumentChecklistService::class)->buildForShipment($this->shipment);
            }
        } catch (\Throwable $e) {
            \Log::warning('buildForShipment gagal: ' . $e->getMessage());
        }
    }

    public function loadCeisaRecentDocs(): void
    {
        abort_unless($this->canManage(), 403);
        $svc = strtolower((string) ($this->shipment->service_type ?? ''));
        $docType = $svc === 'export' ? 'BC30' : ($svc === 'import' ? 'BC20' : null);

        $bridge = app(\App\Services\CeisaBridgeService::class);
        $rawDocs = $bridge->fetchRecentDocuments('', $docType);
        $ranked = $bridge->rankDocumentsForShipment($this->shipment, $rawDocs);

        $this->ceisaRecentDocs = $ranked['docs'];
        $this->ceisaHiddenUsedCount = $ranked['hidden_used_count'];
        $this->showCeisaPicker = true;
    }

    public function openCeisaDetail(): void
    {
        $this->showCeisaDetailModal = true;
    }

    public function checkBc11Live(): void
    {
        abort_unless($this->canManage(), 403);
        $this->bc11Feedback = null;

        $bridge = app(\App\Services\CeisaBridgeService::class);
        $res = $bridge->syncBc11ForShipment(
            $this->shipment,
            $this->bc11BlInput,
            $this->bc11BlDateInput,
            $this->bc11OfficeInput ?: '020100',
            $this->bc11ConsigneeInput
        );

        $this->shipment->refresh();

        if (!$res['ok']) {
            $this->bc11FeedbackType = 'error';
            $this->bc11Feedback = $res['message'];
            return;
        }

        if ($res['found']) {
            $this->bc11FeedbackType = 'success';
            $this->bc11Feedback = $res['message'] . (!empty($res['newly_issued']) ? ' (Notifikasi iPhone & Lonceng terkirim ke tim operasional!)' : '');
        } else {
            $this->bc11FeedbackType = 'warning';
            $this->bc11Feedback = $res['message'] . ' — Auto-check tiap 30 menit aktif.';
        }
    }

    public function pickCeisaNomorAju(string $nomorAju): void
    {
        $this->ceisaNomorAjuInput = $nomorAju;
        $this->showCeisaPicker = false;
        $this->syncCeisaStatus();
    }

    public function unlinkCeisaNomorAju(): void
    {
        abort_unless($this->canManage(), 403);
        $oldAju = (string) ($this->shipment->ceisa_nomor_aju ?? '');
        if ($oldAju === '') {
            return;
        }

        $this->shipment->update([
            'ceisa_nomor_aju' => null,
            'ceisa_doc_type' => null,
            'ceisa_nomor_daftar' => null,
            'ceisa_status' => null,
            'ceisa_last_synced_at' => null,
            'ceisa_payload' => null,
        ]);
        $this->shipment->refresh();
        $this->ceisaNomorAjuInput = '';
        $this->showCeisaDetailModal = false;

        try {
            ActivityLog::record('Shipment', 'CEISA_UNLINK', $this->shipment->awb_number ?: ('#' . $this->shipment->id), "Lepas tautan Nomor Aju {$oldAju}");
        } catch (\Throwable) {
        }

        session()->flash('message', "Tautan Nomor Aju {$oldAju} dilepas. Nomor Aju kini tersedia kembali untuk shipment lain.");
    }

    public function syncCeisaStatus(): void
    {
        abort_unless($this->canManage(), 403);
        $result = app(\App\Services\CeisaBridgeService::class)->pullByNomorAju(
            $this->shipment,
            $this->ceisaNomorAjuInput,
            true
        );

        if ($result['ok']) {
            $this->shipment->refresh();
            $this->ceisaNomorAjuInput = (string) ($this->shipment->ceisa_nomor_aju ?? '');

        // Pre-fill input Cek BC 1.1 (khusus impor)
        $detectedBl = $this->shipment->bc11_bl_no
            ?: ($this->shipment->bl_number
                ?: \App\Services\PanvayaTrackingService::detectBlFromShipment($this->shipment));
        $this->bc11BlInput = (string) ($detectedBl ?? '');
        $this->bc11BlDateInput = $this->shipment->bc11_bl_date
            ? $this->shipment->bc11_bl_date->toDateString()
            : '';
        $this->bc11OfficeInput = (string) ($this->shipment->bc11_office_code ?: '020100');
        $this->bc11ConsigneeInput = (string) ($this->shipment->consignee_name ?: ($this->shipment->customer?->company_name ?? ''));
            $this->trackingContainerInput = \App\Services\PanvayaTrackingService::detectContainerFromShipment($this->shipment);
            $this->trackingScacInput = \App\Services\PanvayaTrackingService::detectScacFromShipment($this->shipment);
            session()->flash('message', '✅ ' . $result['message']);
            if (!empty($result['warning'])) {
                session()->flash('warning', $result['warning']);
            }
        } else {
            session()->flash('warning', '⛔ ' . $result['message']);
        }
    }

    public function isTrackingPrivileged(): bool
    {
        $user = Auth::user();
        if (!$user) {
            return false;
        }
        return $user->hasRole(['super_admin', 'admin', 'director']);
    }

    public function unlockTrackingContainer(): void
    {
        abort_unless($this->isTrackingPrivileged(), 403);
        $this->trackingUnlocked = true;
    }

    public function syncContainerTracking(): void
    {
        abort_unless($this->canManage(), 403);
        $svc = app(\App\Services\PanvayaTrackingService::class);
        $isAir = $this->trackingRefType === 'awb' || strtolower((string) ($this->shipment->shipment_type ?? '')) === 'air';

        $res = $isAir
            ? $svc->trackAirWaybill($this->shipment, $this->trackingContainerInput, $this->isTrackingPrivileged())
            : $svc->trackOceanContainer(
                $this->shipment,
                $this->trackingContainerInput,
                $this->trackingScacInput,
                $this->isTrackingPrivileged(),
                $this->trackingRefType
            );

        if ($res['ok']) {
            $this->shipment->refresh();
            $this->trackingContainerInput = (string) ($this->shipment->tracking_container_no ?? $this->trackingContainerInput);
            $this->trackingScacInput = (string) ($this->shipment->tracking_carrier_scac ?? $this->trackingScacInput);
            $this->trackingUnlocked = false;
            session()->flash('message', ($isAir ? '✈️ ' : '🚢 ') . $res['message']);
        } else {
            session()->flash('warning', '⛔ ' . $res['message']);
        }
    }

    public function getPanvayaMonthlyUsageProperty(): int
    {
        return \App\Services\PanvayaTrackingService::monthlyUsageCount();
    }

    public function getPanvayaCarriersProperty(): array
    {
        return \App\Services\PanvayaTrackingService::carrierOptions();
    }

    // ===== Checklist Dokumen =====
    public function getChecklistProperty()
    {
        return \App\Models\DocumentRequirement::where('shipment_id', $this->shipment->id)
            ->orderByDesc('is_mandatory')->orderBy('doc_type')->get();
    }

    public function getReadinessProperty()
    {
        try {
            return app(\App\Services\DocumentChecklistService::class)->readinessScore($this->shipment);
        } catch (\Throwable $e) {
            return ['total' => 0, 'fulfilled' => 0, 'pending' => 0, 'percent' => 100];
        }
    }

    public function getDocTypeOptionsProperty()
    {
        return \App\Models\DocumentType::active()->shipmentLevel()
            ->forService($this->shipment->service_type ?? 'import')
            ->orderBy('category')->orderBy('sort_order')
            ->pluck('doc_type')->unique()->values();
    }

    /** Opsi dokumen kategori lartas (untuk pemetaan referensi INSW). */
    public function getLartasDocOptionsProperty()
    {
        return \App\Models\DocumentType::active()
            ->where('category', 'lartas')
            ->forService($this->shipment->service_type ?? 'import')
            ->orderBy('sort_order')
            ->pluck('doc_type')->unique()->values();
    }

    public function openDocReqModal()
    {
        abort_unless($this->canManage(), 403);
        $this->reset(['req_doc_type', 'req_note', 'req_due']);
        $this->showDocReqModal = true;
    }

    public function mintaDokumen()
    {
        abort_unless($this->canManage(), 403);
        $this->validate([
            'req_doc_type' => 'required|string',
            'req_note' => 'nullable|string|max:500',
            'req_due' => 'nullable|date',
        ]);

        app(\App\Services\DocumentChecklistService::class)->requestFromCustomer(
            $this->shipment,
            $this->req_doc_type,
            $this->req_note ?: null,
            $this->req_due ?: null,
            Auth::id()
        );
        ActivityLog::record('Shipment', 'MINTA DOKUMEN', $this->shipment->awb_number, "Minta '{$this->req_doc_type}' ke customer");
        $this->showDocReqModal = false;
        session()->flash('message', "Permintaan dokumen '{$this->req_doc_type}' dikirim ke customer.");
    }

    public function tetapkanWajib($reqId)
    {
        abort_unless($this->canManage(), 403);
        $req = \App\Models\DocumentRequirement::where('shipment_id', $this->shipment->id)->find($reqId);
        if ($req) {
            app(\App\Services\DocumentChecklistService::class)->confirmMandatory($req, Auth::id());
            session()->flash('message', "'{$req->doc_type}' ditetapkan sebagai wajib.");
        }
    }

    public function waiveRequirement($reqId)
    {
        abort_unless($this->canManage(), 403);
        $req = \App\Models\DocumentRequirement::where('shipment_id', $this->shipment->id)->find($reqId);
        if ($req && $req->status !== 'fulfilled') {
            $req->update(['status' => 'waived', 'is_mandatory' => false]);
        }
    }

    public function hapusRequirement($reqId)
    {
        abort_unless($this->canManage(), 403);
        \App\Models\DocumentRequirement::where('shipment_id', $this->shipment->id)
            ->where('id', $reqId)->where('status', '!=', 'fulfilled')->delete();
    }

    /** Tandai "Sudah Ada" secara manual (verifikasi staf). */
    public function tandaiLengkap($reqId)
    {
        abort_unless($this->canManage(), 403);
        $req = \App\Models\DocumentRequirement::where('shipment_id', $this->shipment->id)->find($reqId);
        if ($req) {
            app(\App\Services\DocumentChecklistService::class)->markFulfilledManual($req, Auth::id());
            session()->flash('message', "'{$req->doc_type}' ditandai sudah ada (verifikasi manual).");
        }
    }

    /** Batalkan status lengkap → kembali belum. */
    public function batalkanLengkap($reqId)
    {
        abort_unless($this->canManage(), 403);
        $req = \App\Models\DocumentRequirement::where('shipment_id', $this->shipment->id)->find($reqId);
        if ($req && $req->status === 'fulfilled') {
            app(\App\Services\DocumentChecklistService::class)->revertFulfillment($req);
        }
    }

    /** Cocokkan ulang seluruh dokumen shipment ke checklist. */
    public function cocokkanUlang()
    {
        abort_unless($this->canManage(), 403);
        $this->shipment->load('documents');
        $n = app(\App\Services\DocumentChecklistService::class)->rescanShipment($this->shipment);
        session()->flash('message', "Cocokkan ulang selesai — {$n} dokumen tercocokkan ke checklist.");
    }

    // ===== AI Lartas (F4) =====
    public function getLartasConfiguredProperty(): bool
    {
        return app(\App\Services\LartasAiService::class)->isConfigured();
    }

    /** Hasil analisa tersimpan (bila ada). */
    public function getLartasProperty()
    {
        try {
            return \App\Models\LartasAnalysis::where('shipment_id', $this->shipment->id)->first();
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Jalankan analisa AI lartas (staf yang memicu; hasil disimpan). */
    public function analisaLartas()
    {
        abort_unless($this->canManage(), 403);
        try {
            $analysis = app(\App\Services\LartasAiService::class)->analyze($this->shipment, Auth::id());
            $this->showLartasPanel = true;
            ActivityLog::record('Shipment', 'ANALISA LARTAS (AI)', $this->shipment->awb_number, "HS {$this->shipment->hs_code}");
            $n = count($analysis->recommendations ?? []);
            session()->flash('message', "Analisa lartas AI selesai — {$n} rekomendasi. Ingat: rekomendasi awal, keputusan tetap di tim.");
        } catch (\Throwable $e) {
            session()->flash('lartas_error', $e->getMessage());
        }
    }

    /** Rekomendasi AI → minta ke customer (jadi WAJIB + notifikasi kuat). */
    public function mintaLartasKeCustomer($docType)
    {
        abort_unless($this->canManage(), 403);
        $note = 'Perkiraan izin/lartas dari analisa AI — mohon konfirmasi & lengkapi bila berlaku.';
        app(\App\Services\DocumentChecklistService::class)->requestFromCustomer(
            $this->shipment,
            $docType,
            $note,
            null,
            Auth::id()
        );
        ActivityLog::record('Shipment', 'MINTA DOKUMEN', $this->shipment->awb_number, "Minta '{$docType}' (rekomendasi AI) ke customer");
        session()->flash('message', "Permintaan '{$docType}' dikirim ke customer.");
    }

    /** Rekomendasi AI → tambah ke checklist (belum tentu wajib; keputusan staf). */
    public function tambahLartasKeChecklist($docType)
    {
        abort_unless($this->canManage(), 403);
        app(\App\Services\DocumentChecklistService::class)->addRequirement(
            $this->shipment,
            $docType,
            ['source' => 'ai-lartas', 'responsibility' => 'customer']
        );
        session()->flash('message', "'{$docType}' ditambahkan ke checklist.");
    }

    // ===== Referensi Lartas INSW (grounding #2, sumber otoritatif) =====
    protected function tradeFlow(): string
    {
        $s = strtolower($this->shipment->service_type ?: 'import');
        return in_array($s, ['import', 'export'], true) ? $s : 'import';
    }

    /** Referensi INSW tersimpan untuk HS shipment ini (otoritatif). */
    public function getLartasReferenceProperty()
    {
        try {
            return \App\Models\LartasReference::lookup($this->shipment->hs_code, $this->tradeFlow());
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** #1 M2B Memory: shipment lain ber-HS sama & dokumen lartas yang pernah dipakai. */
    public function getLartasMemoryProperty()
    {
        try {
            $hs = trim((string) $this->shipment->hs_code);
            if ($hs === '')
                return null;

            $ids = \App\Models\Shipment::where('hs_code', $hs)
                ->where('id', '!=', $this->shipment->id)
                ->pluck('id');
            if ($ids->isEmpty())
                return null;

            // Kategori lartas dari katalog untuk memfilter dokumen yang relevan.
            $lartasNames = \App\Models\DocumentType::where('category', 'lartas')->pluck('doc_type');
            $docs = \App\Models\DocumentRequirement::whereIn('shipment_id', $ids)
                ->where('status', 'fulfilled')
                ->whereIn('doc_type', $lartasNames)
                ->pluck('doc_type')->unique()->values();

            return ['count' => $ids->count(), 'docs' => $docs];
        } catch (\Throwable $e) {
            return null;
        }
    }

    public function openRekamInsw()
    {
        abort_unless($this->canManage(), 403);
        $ref = $this->lartasReference;
        $this->ref_is_free = $ref->is_free ?? false;
        $this->ref_izin_names = $ref->izin_names ?? '';
        $this->ref_izin_code = $ref->izin_code ?? '';
        $this->ref_komoditi_group = $ref->komoditi_group ?? '';
        $this->ref_regulation = $ref->regulation ?? '';
        $this->ref_description = $ref->description ?? '';
        $this->ref_keterangan = $ref->keterangan ?? '';
        $this->ref_doc_types = $ref->doc_types ?? [];
        $this->showRekamInsw = true;
    }

    public function simpanRekamInsw()
    {
        abort_unless($this->canManage(), 403);
        $hs = trim((string) $this->shipment->hs_code);
        if ($hs === '') {
            session()->flash('lartas_error', 'HS code belum diisi pada shipment ini.');
            $this->showRekamInsw = false;
            return;
        }

        $this->validate([
            'ref_izin_names' => 'nullable|string|max:255',
            'ref_izin_code' => 'nullable|string|max:60',
            'ref_regulation' => 'nullable|string|max:255',
            'ref_doc_types' => 'array',
        ]);

        \App\Models\LartasReference::updateOrCreate(
            ['hs_code' => $hs, 'trade_flow' => $this->tradeFlow()],
            [
                'is_free' => (bool) $this->ref_is_free,
                'izin_names' => $this->ref_izin_names ?: null,
                'izin_code' => $this->ref_izin_code ?: null,
                'komoditi_group' => $this->ref_komoditi_group ?: null,
                'regulation' => $this->ref_regulation ?: null,
                'description' => $this->ref_description ?: null,
                'keterangan' => $this->ref_keterangan ?: null,
                'doc_types' => array_values(array_filter($this->ref_doc_types)),
                'source' => 'INSW/INTR',
                'checked_by' => Auth::id(),
                'checked_at' => now(),
            ]
        );
        ActivityLog::record('Shipment', 'REKAM LARTAS INSW', $this->shipment->awb_number, "HS {$hs}");
        $this->showRekamInsw = false;
        session()->flash('message', "Referensi INSW untuk HS {$hs} tersimpan. Ini kini jadi acuan otoritatif.");
    }

    /** 1-klik: tandai HS ini BEBAS lartas untuk arah shipment (kasus paling umum). */
    public function tandaiBebasLartas()
    {
        abort_unless($this->canManage(), 403);
        $hs = trim((string) $this->shipment->hs_code);
        if ($hs === '') {
            session()->flash('lartas_error', 'HS code belum diisi pada shipment ini.');
            return;
        }
        $flow = $this->tradeFlow();
        \App\Models\LartasReference::updateOrCreate(
            ['hs_code' => $hs, 'trade_flow' => $flow],
            [
                'is_free' => true,
                'izin_names' => null,
                'izin_code' => null,
                'doc_types' => [],
                'description' => 'Ditandai bebas lartas oleh staf (verifikasi INSW).',
                'source' => 'INSW/INTR',
                'checked_by' => Auth::id(),
                'checked_at' => now(),
            ]
        );
        ActivityLog::record('Shipment', 'REKAM LARTAS INSW', $this->shipment->awb_number, "HS {$hs} ({$flow}) = bebas lartas");
        session()->flash('message', "HS {$hs} ({$flow}) ditandai BEBAS lartas — jadi acuan otoritatif.");
    }

    /** Referensi INSW → minta dokumen ter-mapping ke customer sekaligus. */
    public function mintaSemuaDariReferensi()
    {
        abort_unless($this->canManage(), 403);
        $ref = $this->lartasReference;
        if (!$ref || empty($ref->doc_types))
            return;
        $svc = app(\App\Services\DocumentChecklistService::class);
        foreach ($ref->doc_types as $dt) {
            $svc->requestFromCustomer($this->shipment, $dt, 'Wajib per data INSW (' . ($ref->izin_names ?: $ref->izin_code) . ')', null, Auth::id());
        }
        ActivityLog::record('Shipment', 'MINTA DOKUMEN', $this->shipment->awb_number, 'Minta dokumen lartas per referensi INSW');
        session()->flash('message', 'Dokumen sesuai referensi INSW diminta ke customer.');
    }

    public function edit()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengubah pengiriman.');
        $this->form = $this->shipment->only([
            'customer_id',
            'awb_number',
            'origin',
            'destination',
            'service_type',
            'shipment_type',
            'container_mode',
            'container_info',
            'pieces',
            'package_type',
            'weight',
            'volume',
            'hs_code',
            'status',
            'lane_status',
            'estimated_arrival',
            'notes'
        ]);

        if ($this->form['estimated_arrival']) {
            $this->form['estimated_arrival'] = date('Y-m-d', strtotime($this->form['estimated_arrival']));
        }

        // Set checkbox berdasarkan status saat ini
        $this->mark_as_completed = ($this->form['status'] === 'completed');

        $this->isEditing = true;
        $this->isModalOpen = true;
    }

    public function save()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk menyimpan perubahan pengiriman.');
        // Batas atas sengaja dipasang JAUH di atas kebutuhan nyata (data
        // terberat sejauh ini 525.360 kg untuk 20x40ft) — tugasnya bukan
        // menebak kiriman sebesar apa yang wajar, tapi menangkap salah ketik
        // sebelum sampai ke database. Tanpa ini, staf mendapat layar error SQL
        // mentah dan pekerjaannya hilang.
        $this->validate([
            'form.origin' => 'required',
            'form.destination' => 'required',
            'form.lane_status' => 'nullable|string',
            'form.notes' => 'nullable|string',
            'form.weight' => 'nullable|numeric|min:0|max:10000000',
            'form.volume' => 'nullable|numeric|min:0|max:100000',
            'form.pieces' => 'nullable|integer|min:0|max:1000000',
        ], [
            'form.weight.max' => 'Berat terlalu besar (maksimal 10.000.000 kg). Pastikan satuannya KILOGRAM dan pemisah desimal memakai titik — contoh: 15051.2 untuk 15.051,2 kg.',
            'form.weight.numeric' => 'Berat harus berupa angka, tanpa titik pemisah ribuan.',
            'form.volume.max' => 'Volume terlalu besar (maksimal 100.000 CBM). Periksa kembali angkanya.',
            'form.pieces.max' => 'Jumlah koli terlalu besar. Periksa kembali angkanya.',
        ]);

        // --- LOGIKA OTOMATIS STATUS ---
        if ($this->mark_as_completed) {
            $this->form['status'] = 'completed';
        } else {
            if (!empty($this->form['lane_status']) || $this->shipment->documents->count() > 0) {
                $this->form['status'] = 'in_progress';
            } else {
                $this->form['status'] = 'pending';
            }
        }

        $oldStatus = $this->shipment->status;
        // ETA wajib melalui flow Revisi ETA agar alasan, sumber, dan publikasi customer tercatat.
        unset($this->form['estimated_arrival']);
        $this->shipment->update($this->form);

        if ($oldStatus !== $this->form['status']) {
            $effectiveStatusLabel = $this->shipment->fresh()->getEffectiveStatusLabel();
            ActivityLog::record('Shipment', 'UPDATE STATUS', $this->shipment->awb_number, "Status otomatis berubah ke '{$effectiveStatusLabel}'");

            // --- PANGGIL NOTIFIKASI JIKA STATUS SHIPMENT BERUBAH ---
            $this->sendUpdateNotification($effectiveStatusLabel, "STATUS SHIPMENT BERUBAH");

        } else {
            ActivityLog::record('Shipment', 'UPDATE INFO', $this->shipment->awb_number, "Mengubah detail shipment.");
        }

        $this->closeModal();
        session()->flash('message', 'Data shipment berhasil diperbarui.');
    }

    public function closeModal()
    {
        $this->isModalOpen = false;
        $this->form = [];
    }

    // --- UPLOAD HANDLER ---
    public function uploadPublic()
    {
        $this->processUpload(false);
    }
    public function openInternalModal()
    {
        $this->reset(['file_upload', 'doc_type', 'custom_note', 'custom_description']);
        $this->doc_type = 'Foto Dokumentasi';
        $this->showInternalModal = true;
    }
    public function closeInternalModal()
    {
        $this->showInternalModal = false;
    }
    public function uploadInternal()
    {
        $this->processUpload(true);
        $this->closeInternalModal();
    }

    protected function processUpload($isInternal)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengunggah dokumen.');
        $this->validate([
            'file_upload' => 'required|file|mimes:pdf,jpg,jpeg,png,xls,xlsx,doc,docx,webp|max:20480',
            'doc_type' => 'required|string',
            'custom_description' => 'required_if:doc_type,Dokumen Pendukung Lainnya|string|max:255',
        ], [
            'file_upload.required' => 'Pilih file dokumen terlebih dahulu atau tunggu hingga proses unggah selesai.',
            'file_upload.file' => 'File yang diunggah tidak valid.',
            'file_upload.mimes' => 'Format file harus berupa PDF, JPG, PNG, XLS, XLSX, DOC, DOCX, atau WEBP.',
            'file_upload.max' => 'Ukuran file maksimal 20MB.',
            'doc_type.required' => 'Pilih jenis dokumen terlebih dahulu.',
            'custom_description.required_if' => 'Wajib mengisi nama dokumen pendukung jika memilih jenis Dokumen Pendukung Lainnya.',
        ]);

        $ext = $this->file_upload->getClientOriginalExtension();
        $cleanRef = preg_replace('/[^A-Za-z0-9_\-]/', '_', $this->shipment->awb_number);
        $cleanDoc = preg_replace('/[^A-Za-z0-9_\-]/', '_', $this->doc_type);
        $prefix = $isInternal ? 'INTERNAL' : strtoupper($cleanDoc);
        $filename = $prefix . '_' . $cleanRef . '_' . time() . '.' . $ext;

        $path = $this->file_upload->storeAs('documents/' . ($isInternal ? 'internal' : 'public'), $filename, 'public');

        $document = Document::create([
            'shipment_id' => $this->shipment->id,
            'document_type' => $isInternal ? 'internal_evidence' : 'admin_upload',
            'filename' => $filename,
            'file_path' => $path,
            'description' => ($this->doc_type === 'Dokumen Pendukung Lainnya' ? $this->custom_description : $this->doc_type) . ($this->custom_note ? ' - ' . $this->custom_note : ''),
            'is_internal' => $isInternal,
            'is_public' => !$isInternal,
            'uploaded_by' => Auth::id(),
            'file_size' => $this->file_upload->getSize(),
            'mime_type' => $this->file_upload->getMimeType(),
            'uploaded_at' => now(),
        ]);

        // Auto-fulfill checklist dokumen (ADITIF; dibungkus try/catch agar tak
        // pernah mengganggu flow upload lama). Role admin krn ini sisi admin.
        try {
            app(\App\Services\DocumentChecklistService::class)->autoFulfillOnUpload($document, 'admin');
        } catch (\Throwable $e) {
            \Log::warning('autoFulfillOnUpload gagal utk document #' . $document->id . ': ' . $e->getMessage());
        }

        // --- AUTO STATUS dari dokumen (pakai mapping RESMI getDocumentTriggers,
        //     tidak lagi hardcode; hanya MAJU, tak pernah mundur/melompat) ---
        $triggers = Shipment::getDocumentTriggers($this->shipment->service_type);
        if (
            isset($triggers[$this->doc_type])
            && !in_array($this->shipment->status, ['completed', 'cancel', 'cancelled'], true)
        ) {

            $target = $triggers[$this->doc_type];
            $updates = [];

            // Hanya set status bila milestone dokumen ini >= status sekarang
            // (mis. Billing Pungutan → billing_issued, BUKAN customs_released).
            if ($this->shipment->statusOrder($target) >= $this->shipment->statusOrder()) {
                $updates['status'] = $target;
            }

            // Deteksi jalur:
            // Import: SPJM = merah, Billing Pungutan / SPPB = hijau
            // Export: PPB = merah, NPE / Billing Bea Keluar = hijau
            if (strtolower($this->shipment->service_type) === 'import') {
                if ($this->doc_type === 'Billing Pungutan' || $this->doc_type === 'SPPB') {
                    if ($this->shipment->lane_status !== 'red') {
                        $updates['lane_status'] = 'green';
                    }
                } elseif ($this->doc_type === 'SPJM') {
                    $updates['lane_status'] = 'red';
                }
            } elseif (strtolower($this->shipment->service_type) === 'export') {
                if ($this->doc_type === 'NPE' || $this->doc_type === 'Billing Bea Keluar') {
                    if ($this->shipment->lane_status !== 'red') {
                        $updates['lane_status'] = 'green';
                    }
                } elseif ($this->doc_type === 'PPB') {
                    $updates['lane_status'] = 'red';
                }
            }

            if (!empty($updates)) {
                $this->shipment->update($updates);
                ActivityLog::record(
                    'Shipment',
                    'AUTO STATUS',
                    $this->shipment->awb_number,
                    "Auto dari upload {$this->doc_type} → " . ($updates['status'] ?? $this->shipment->status)
                );
            }
        }

        if ($this->shipment->status == 'pending') {
            $this->shipment->update(['status' => 'in_progress']);
        }

        // --- TRIGGER NOTIFIKASI EMAIL UNTUK DOKUMEN PUBLIK ---
        // Cooldown 30 menit: hanya kirim 1 email per shipment per sesi upload
        if (!$isInternal) {
            $cacheKey = 'doc_notif_' . $this->shipment->id;
            if (!Cache::has($cacheKey)) {
                Cache::put($cacheKey, true, now()->addMinutes(30));
                $this->sendUpdateNotification($this->doc_type, "DOKUMEN BARU DIUNGGAH");
            }
        }

        $this->reset(['file_upload', 'doc_type', 'custom_note', 'custom_description']);
        $this->shipment->refresh();
        session()->flash('message', $isInternal ? 'Bukti internal disimpan.' : 'Dokumen publik diunggah & Status diperbarui.');
    }

    // --- FUNGSI KIRIM NOTIFIKASI (BARU) ---
    public function sendUpdateNotification($newStatus, $statusType)
    {
        // Mencoba mendapatkan email customer
        $customerEmail = $this->shipment->customer->user->email ?? $this->shipment->customer->email ?? null;

        if ($customerEmail && $this->shipment->customer) {

            // Data dinamis untuk template email
            $data = [
                'shipment' => $this->shipment, // Pass seluruh objek shipment
                'customerName' => $this->shipment->customer->company_name ?? 'Pelanggan Yth.',
                'awb' => $this->shipment->awb_number,
                'origin' => $this->shipment->origin,
                'destination' => $this->shipment->destination,
                'serviceType' => $this->shipment->service_type,
                'shipmentType' => $this->shipment->shipment_type,
                'newStatus' => $newStatus, // Status atau Nama Dokumen
                'statusType' => $statusType, // Label di atas status box
                'updateTime' => Carbon::now()->format('d M Y, H:i'),
                'trackingLink' => route('customer.shipment.show', $this->shipment->id), // Asumsi route customer ada
            ];

            try {
                // Menggunakan template baru yang sudah disesuaikan
                Mail::send('emails.shipment-document-update', $data, function ($message) use ($customerEmail, $data) {
                    $message->to($customerEmail)
                        ->subject("Pembaruan Status Pengiriman: {$data['newStatus']} - {$data['awb']}");

                    // Log ke sent_emails
                    \App\Models\SentEmail::create([
                        'mailbox' => 'no_reply',
                        'to_email' => $customerEmail,
                        'subject' => "Pembaruan Status Pengiriman: {$data['newStatus']} - {$data['awb']}",
                        'body' => "Status dokumen diupdate ke {$data['newStatus']}",
                        'user_id' => auth()->id(),
                        'user_name' => auth()->user()->name,
                    ]);
                });
            } catch (\Exception $e) {
                // Log error jika email gagal, tapi jangan hentikan proses
                // \Log::error("Gagal kirim notif tracking ke $customerEmail: " . $e->getMessage());
            }
        }
    }

    public function deleteDocument($id)
    {
        abort_unless($this->canDeleteDoc(), 403, 'Anda tidak memiliki izin untuk menghapus dokumen.');
        $doc = $this->shipment->documents()->whereKey($id)->firstOrFail();
        if (Storage::disk('public')->exists($doc->file_path)) {
            Storage::disk('public')->delete($doc->file_path);
        }
        $doc->delete();
        $this->shipment->refresh();
        session()->flash('message', 'Dokumen dihapus.');
    }

    public function openRenameModal($id)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengubah dokumen.');
        $doc = $this->shipment->documents()->whereKey($id)->firstOrFail();
        $this->editingDocId = $doc->id;
        $this->editingDocDescription = $doc->description ?? '';

        $pathInfo = pathinfo($doc->filename);
        $this->editingDocFilename = $pathInfo['filename'] ?? '';
        $this->editingDocExtension = isset($pathInfo['extension']) && !empty($pathInfo['extension']) ? '.' . $pathInfo['extension'] : '';

        $this->showRenameModal = true;
    }

    public function closeRenameModal()
    {
        $this->showRenameModal = false;
        $this->editingDocId = null;
        $this->editingDocDescription = '';
        $this->editingDocFilename = '';
        $this->editingDocExtension = '';
    }

    public function selectDocPreset($preset)
    {
        if (empty($preset))
            return;

        $this->editingDocDescription = $preset;

        // Auto format filename suggestion if current filename is default/email attachment
        $currentLower = strtolower($this->editingDocFilename);
        if (empty($this->editingDocFilename) || str_contains($currentLower, 'email_attachment') || str_contains($currentLower, 'attachment') || str_contains($currentLower, 'internal')) {
            $cleanRef = str_replace(['/', '\\', ' '], '-', $this->shipment->awb_number ?? '');
            $slug = strtoupper(str_replace(' ', '_', preg_replace('/[^A-Za-z0-9 ]/', '', $preset)));
            $this->editingDocFilename = $slug . '_' . $cleanRef;
        }
    }

    public function updateDocumentName()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengubah nama dokumen.');
        $this->validate([
            'editingDocDescription' => 'required|string|max:255',
            'editingDocFilename' => 'required|string|max:255',
        ]);

        if (!$this->editingDocId) {
            return;
        }

        $doc = $this->shipment->documents()->whereKey($this->editingDocId)->firstOrFail();
        $oldDesc = $doc->description;
        $ext = ltrim($this->editingDocExtension, '.');
        $rawFilename = trim($this->editingDocFilename);

        if (!empty($ext)) {
            $cleanFilenameBase = preg_replace('/\.' . preg_quote($ext, '/') . '$/i', '', $rawFilename);
            $newFilename = $cleanFilenameBase . $this->editingDocExtension;
        } else {
            $newFilename = $rawFilename;
        }

        $doc->update([
            'description' => trim($this->editingDocDescription),
            'filename' => $newFilename,
        ]);

        ActivityLog::record(
            'Shipment',
            'RENAME DOCUMENT',
            $this->shipment->awb_number,
            "Mengubah nama dokumen ID {$doc->id} dari '{$oldDesc}' menjadi '{$this->editingDocDescription}' (file: {$newFilename})"
        );

        if ($this->previewDoc && $this->previewDoc->id == $doc->id) {
            $this->previewDoc = $doc->fresh();
        }

        $this->closeRenameModal();
        $this->shipment->refresh();
        session()->flash('message', 'Nama dokumen berhasil diperbarui.');
    }


    public function viewDocument($docId)
    {
        $this->previewDoc = $this->shipment->documents()
            ->whereKey($docId)
            ->where('is_internal', false)
            ->firstOrFail();
        $this->allPublicDocs = $this->shipment->documents()->where('is_internal', false)->get();
        $this->currentDocIndex = $this->allPublicDocs->search(function ($doc) use ($docId) {
            return $doc->id == $docId;
        });
        $this->showDocPreview = true;
    }

    public function viewInternalDoc($docId)
    {
        $this->previewDoc = $this->shipment->documents()
            ->whereKey($docId)
            ->firstOrFail();
        $this->allPublicDocs = collect();
        $this->currentDocIndex = 0;
        $this->showDocPreview = true;
    }

    /**
     * Preview dokumen dari shipment terkait (induk / lanjutan) dalam satu dossier.
     */
    public function viewLinkedDocument($docId)
    {
        $dossierIds = $this->shipment->getDossierShipmentIds();
        $this->previewDoc = Document::whereKey($docId)
            ->whereIn('shipment_id', $dossierIds)
            ->firstOrFail();
        $this->allPublicDocs = collect([$this->previewDoc]);
        $this->currentDocIndex = 0;
        $this->showDocPreview = true;
    }

    // ===================================
    // LINKED SHIPMENT & CUSTOMS REGIME (DOSSIER)
    // ===================================

    public function getLinkedShipmentsProperty()
    {
        return $this->shipment->getLinkedShipments();
    }

    public function canViewFinancialSummary(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel()
            || $user->hasRole([
                'super_admin',
                'director',
                'admin',
                'manager',
                'supervisor',
                'finance',
                'staff_accounting',
                'accounting',
                'auditor',
                'konsultan_pajak',
            ])
        );
    }

    /**
     * Ringkasan keuangan gabungan 1 dossier (induk + semua lanjutan) untuk audit keuangan & pajak.
     */
    public function getDossierFinancialSummaryProperty(): array
    {
        $ids = $this->shipment->getDossierShipmentIds();

        try {
            $invoices = \App\Models\Invoice::whereIn('shipment_id', $ids)
                ->whereNotIn('status', ['cancelled', 'void'])
                ->get(['id', 'grand_total', 'status', 'type']);

            $totalInvoiced = (float) $invoices->sum('grand_total');
            $totalPaid = (float) $invoices->where('status', 'paid')->sum('grand_total');

            $totalJobCost = 0.0;
            $jobCostCount = 0;
            if (class_exists(\App\Models\JobCost::class) && Schema::hasTable('job_costs')) {
                $jobCosts = \App\Models\JobCost::whereIn('shipment_id', $ids)->get(['id', 'amount']);
                $jobCostCount = $jobCosts->count();
                $totalJobCost = (float) $jobCosts->sum('amount');
            }

            return [
                'shipment_count' => count($ids),
                'invoice_count' => $invoices->count(),
                'total_invoiced' => $totalInvoiced,
                'total_paid' => $totalPaid,
                'total_unpaid' => max(0, $totalInvoiced - $totalPaid),
                'job_cost_count' => $jobCostCount,
                'total_job_cost' => $totalJobCost,
                'net_margin' => $totalInvoiced - $totalJobCost,
            ];
        } catch (\Throwable $e) {
            return [
                'shipment_count' => count($ids),
                'invoice_count' => 0,
                'total_invoiced' => 0.0,
                'total_paid' => 0.0,
                'total_unpaid' => 0.0,
                'job_cost_count' => 0,
                'total_job_cost' => 0.0,
                'net_margin' => 0.0,
            ];
        }
    }

    public function getFollowUpOptionsProperty(): array
    {
        return Shipment::getFollowUpRegimesForService($this->shipment->service_type);
    }

    public function openRegimeModal(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin mengubah rezim kepabeanan.');
        $this->resetValidation();
        $this->regimeType = $this->shipment->customs_regime ?: Shipment::REGIME_REGULAR;
        $this->regimeDeadline = $this->shipment->customs_deadline_at?->format('Y-m-d') ?? '';
        $this->regimeReference = $this->shipment->customs_reference_number ?? '';
        $this->regimeNotes = $this->shipment->customs_regime_notes ?? '';
        $this->showRegimeModal = true;
    }

    public function saveRegime(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin mengubah rezim kepabeanan.');
        $allowedRegimes = array_keys(Shipment::getCustomsRegimes());

        $this->validate([
            'regimeType' => 'required|in:' . implode(',', $allowedRegimes),
            'regimeDeadline' => 'nullable|date',
            'regimeReference' => 'nullable|string|max:120',
            'regimeNotes' => 'nullable|string|max:1000',
        ]);

        $this->shipment->update([
            'customs_regime' => $this->regimeType,
            'customs_deadline_at' => $this->regimeDeadline ?: null,
            'customs_reference_number' => $this->regimeReference ? trim($this->regimeReference) : null,
            'customs_regime_notes' => $this->regimeNotes ? trim($this->regimeNotes) : null,
        ]);

        ActivityLog::record(
            'Shipment',
            'UPDATE REZIM KEPABEANAN',
            $this->shipment->awb_number,
            'Rezim: ' . $this->shipment->getCustomsRegimeLabel()
            . ($this->regimeDeadline ? ' | Tenggat: ' . $this->regimeDeadline : '')
            . ($this->regimeReference ? ' | Ref: ' . $this->regimeReference : '')
        );

        $this->showRegimeModal = false;
        $this->shipment->refresh();
        session()->flash('message', 'Rezim kepabeanan & tenggat berhasil diperbarui.');
    }

    public function openFollowUpModal(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin membuat shipment lanjutan.');
        $this->resetValidation();

        $service = strtolower((string) $this->shipment->service_type);
        $currentRegime = $this->shipment->customs_regime ?: Shipment::REGIME_REGULAR;

        if ($service === 'export') {
            $this->followUpRegime = $currentRegime === Shipment::REGIME_TEMPORARY_EXPORT
                ? Shipment::REGIME_RE_IMPORT_TEMP
                : Shipment::REGIME_RE_IMPORT_RETURN;
            $newPrefix = 'RIM';
            $this->markParentReExport = false;
        } else {
            $this->followUpRegime = $currentRegime === Shipment::REGIME_TEMPORARY_IMPORT
                ? Shipment::REGIME_RE_EXPORT_TEMP
                : Shipment::REGIME_RE_EXPORT_REJECTION;
            $newPrefix = 'REX';
            $this->markParentReExport = ($this->followUpRegime === Shipment::REGIME_RE_EXPORT_REJECTION);
        }

        // Generate saran nomor referensi unik dengan prefix arah baru (REX- / RIM-)
        // agar tidak salah dibaca sebagai IMP saat barang sebenarnya keluar (Re-Ekspor).
        $seq = $this->shipment->childShipments()->count() + 1;
        $baseAwb = trim((string) $this->shipment->awb_number);
        $strippedAwb = preg_replace('/^(IMP|EXP|DOM|REX|RIM)-/i', '', $baseAwb);
        $candidate = $newPrefix . '-' . $strippedAwb . ($seq > 1 ? '-' . $seq : '');
        while (Shipment::where('awb_number', $candidate)->exists()) {
            $seq++;
            $candidate = $newPrefix . '-' . $strippedAwb . '-' . $seq;
        }

        $this->followUpAwb = $candidate;
        $this->followUpOrigin = (string) ($this->shipment->destination ?? '');
        $this->followUpDestination = (string) ($this->shipment->origin ?? '');
        $this->followUpReference = '';
        $this->followUpDeadline = '';
        $this->followUpPieces = $this->shipment->pieces;
        $this->followUpWeight = $this->shipment->weight;
        $this->followUpVolume = $this->shipment->volume;
        $this->followUpNotes = 'Tindak lanjut dari shipment asal #' . $this->shipment->awb_number;
        $this->showFollowUpModal = true;
    }

    public function createFollowUpShipment(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin membuat shipment lanjutan.');

        $options = $this->followUpOptions;
        $allowedFollowUps = array_keys($options);

        $this->validate([
            'followUpRegime' => 'required|in:' . implode(',', $allowedFollowUps),
            'followUpAwb' => 'required|string|max:100|unique:shipments,awb_number',
            'followUpOrigin' => 'required|string|max:255',
            'followUpDestination' => 'required|string|max:255',
            'followUpReference' => 'nullable|string|max:120',
            'followUpDeadline' => 'nullable|date',
            'followUpPieces' => 'nullable|integer|min:0|max:1000000',
            'followUpWeight' => 'nullable|numeric|min:0|max:10000000',
            'followUpVolume' => 'nullable|numeric|min:0|max:100000',
            'followUpNotes' => 'nullable|string|max:2000',
        ], [
            'followUpAwb.unique' => 'Nomor AWB / Referensi ini sudah digunakan shipment lain.',
        ]);

        $targetService = $options[$this->followUpRegime]['target_service'] ?? 'export';
        $rootId = $this->shipment->parent_shipment_id ?: $this->shipment->id;

        $child = DB::transaction(function () use ($targetService, $rootId) {
            $payload = [
                'customer_id' => $this->shipment->customer_id,
                'parent_shipment_id' => $rootId,
                'awb_number' => trim($this->followUpAwb),
                'shipment_type' => $this->shipment->shipment_type ?: 'sea',
                'service_type' => $targetService,
                'customs_regime' => $this->followUpRegime,
                'status' => Shipment::STATUS_PENDING,
                'origin' => trim($this->followUpOrigin),
                'destination' => trim($this->followUpDestination),
                'shipper_name' => $this->shipment->consignee_name,
                'consignee_name' => $this->shipment->shipper_name,
                'weight' => $this->followUpWeight !== '' ? $this->followUpWeight : null,
                'volume' => $this->followUpVolume !== '' ? $this->followUpVolume : null,
                'pieces' => $this->followUpPieces !== '' ? $this->followUpPieces : null,
                'commodity' => $this->shipment->commodity,
                'hs_code' => $this->shipment->hs_code,
                'customs_deadline_at' => $this->followUpDeadline ?: null,
                'customs_reference_number' => $this->followUpReference ? trim($this->followUpReference) : null,
                'customs_regime_notes' => $this->followUpNotes ? trim($this->followUpNotes) : null,
                'notes' => $this->followUpNotes ? trim($this->followUpNotes) : null,
            ];

            foreach (['container_mode', 'container_info', 'package_type'] as $optionalCol) {
                if (Schema::hasColumn('shipments', $optionalCol)) {
                    $payload[$optionalCol] = $this->shipment->{$optionalCol};
                }
            }

            $newShipment = Shipment::create($payload);

            if ($this->markParentReExport && strtolower((string) $this->shipment->service_type) === 'import') {
                $this->shipment->update([
                    'status' => Shipment::STATUS_RE_EXPORT,
                ]);
            }

            return $newShipment;
        });

        try {
            app(\App\Services\DocumentChecklistService::class)->buildForShipment($child);
        } catch (\Throwable $e) {
            \Log::warning('buildForShipment (follow-up) gagal: ' . $e->getMessage());
        }

        ActivityLog::record(
            'Shipment',
            'BUAT SHIPMENT LANJUTAN',
            $child->awb_number,
            'Membuat ' . $child->getCustomsRegimeLabel() . ' tertaut ke shipment asal #' . $this->shipment->awb_number
        );

        $this->createdFollowUpId = $child->id;
        $this->createdFollowUpAwb = $child->awb_number;
        $this->showFollowUpModal = false;
        $this->shipment->load(['parentShipment.documents', 'childShipments.documents']);
        $this->shipment->refresh();

        session()->flash('message', 'Shipment lanjutan #' . $child->awb_number . ' (' . $child->getCustomsRegimeShortLabel() . ') berhasil dibuat dan tertaut ke berkas ini.');
    }

    public function nextDocument()
    {
        if ($this->currentDocIndex < $this->allPublicDocs->count() - 1) {
            $this->currentDocIndex++;
            $this->previewDoc = $this->allPublicDocs[$this->currentDocIndex];
        }
    }

    public function previousDocument()
    {
        if ($this->currentDocIndex > 0) {
            $this->currentDocIndex--;
            $this->previewDoc = $this->allPublicDocs[$this->currentDocIndex];
        }
    }

    public function render()
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke detail pengiriman.');
        return view('livewire.admin.shipment-detail')->layout('layouts.admin');
    }

    // ===================================
    // FIELD DOCUMENTATION METHODS
    // ===================================

    public $showPhotoUpload = false;

    public function togglePhotoUpload()
    {
        $this->showPhotoUpload = !$this->showPhotoUpload;
    }

    public function getFieldPhotosProperty()
    {
        return $this->shipment->fieldPhotos()
            ->latest()
            ->with('user')
            ->get();
    }
}
