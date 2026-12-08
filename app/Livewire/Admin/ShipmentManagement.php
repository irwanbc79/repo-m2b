<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\Shipment;
use App\Models\ShipmentEtaRevision;
use App\Models\Customer;
use App\Models\Document;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;
use App\Mail\ShipmentStatusUpdated;
use Illuminate\Support\Facades\Mail;
use App\Models\ActivityLog;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ShipmentManagement extends Component
{
    use WithPagination, WithFileUploads;

    // Search & Filter
    public $search = '';
    public $filterStatus = '';
    public $filterCustomer = '';
    public $filterServiceType = '';
    public $filterShipmentType = '';
    public $filterLaneStatus = '';
    public $filterCustomsRegime = '';
    public $filterOfficer = ''; // '' | '__assigned__' | '__unassigned__' | '<nama petugas>'
    public $filterOfficerRole = ''; // '' | 'pfpd' | 'ppde' | 'goods'
    public $filterCustomerData = ''; // '' | 'attention' = shipment milik customer yg datanya perlu dilengkapi
    public $datePreset = '';
    public $filterDateFrom = '';
    public $filterDateTo = '';
    public $sortField = 'created_at';
    public $sortDirection = 'desc';
    public $perPage = 25;

    public function updatedDatePreset($value)
    {
        $this->applyDatePreset($value);
        $this->resetPage();
    }

    public function updatedFilterDateFrom()
    {
        if ($this->datePreset !== 'custom') {
            $this->datePreset = 'custom';
        }
        $this->resetPage();
    }

    public function updatedFilterDateTo()
    {
        if ($this->datePreset !== 'custom') {
            $this->datePreset = 'custom';
        }
        $this->resetPage();
    }

    public function applyDatePreset($preset)
    {
        $now = now();
        switch ($preset) {
            case 'today':
                $this->filterDateFrom = $now->toDateString();
                $this->filterDateTo = $now->toDateString();
                break;
            case 'this_month':
                $this->filterDateFrom = $now->copy()->startOfMonth()->toDateString();
                $this->filterDateTo = $now->copy()->endOfMonth()->toDateString();
                break;
            case 'last_month':
                $this->filterDateFrom = $now->copy()->subMonth()->startOfMonth()->toDateString();
                $this->filterDateTo = $now->copy()->subMonth()->endOfMonth()->toDateString();
                break;
            case 'this_year':
                $this->filterDateFrom = $now->copy()->startOfYear()->toDateString();
                $this->filterDateTo = $now->copy()->endOfYear()->toDateString();
                break;
            case 'last_year':
                $this->filterDateFrom = $now->copy()->subYear()->startOfYear()->toDateString();
                $this->filterDateTo = $now->copy()->subYear()->endOfYear()->toDateString();
                break;
            case 'custom':
                break;
            default:
                $this->datePreset = '';
                $this->filterDateFrom = '';
                $this->filterDateTo = '';
                break;
        }
    }

    public function resetDateFilter()
    {
        $this->datePreset = '';
        $this->filterDateFrom = '';
        $this->filterDateTo = '';
        $this->resetPage();
    }

    // Modal States
    public $isModalOpen = false;
    public $isEditing = false;
    public $editingId = null;
    public $showQuickView = false;
    public $quickViewShipment = null;
    public $showDeleteConfirm = false;
    public $deleteId = null;

    // ETA Revision Modal
    public $showEtaRevisionModal = false;
    public $etaRevisionShipment = null;
    public $etaRevisedDate = '';
    public $etaReasonCode = '';
    public $etaReasonNotes = '';
    public $etaSourceParty = '';
    public $etaInformationReceivedAt = '';
    public $etaCustomerVisible = false;
    public $etaCustomerMessage = '';
    public $etaEvidenceCustomerVisible = false;
    public $etaEvidence;

    // Publication-only editor: data historis revisi tetap immutable.
    public $showEtaPublicationModal = false;
    public $etaPublicationRevision = null;
    public $publicationCustomerVisible = false;
    public $publicationCustomerMessage = '';
    public $publicationEvidenceVisible = false;

    // Bulk Actions
    public $selectedShipments = [];
    public $selectAll = false;
    public $bulkStatus = '';

    // Form Data
    public $form = [
        'customer_id' => '',
        'awb_number' => '',
        'origin' => '',
        'destination' => '',
        'service_type' => 'import',
        'shipment_type' => 'sea',
        'container_mode' => 'FCL',
        'container_info' => '',
        'pieces' => 0,
        'package_type' => 'Colli',
        'weight' => 0,
        'volume' => 0,
        'commodity' => '',
        'hs_code' => '',
        'status' => 'pending',
        'lane_status' => '',
        'estimated_arrival' => '',
        'notes' => ''
    ];
    
    public $mark_as_completed = false;

    public $uploadingShipmentId = null;
    public $internal_photo;
    public $internal_note;

    // Modal Cetak Surat Jalan
    public $showPrintDoModal = false;
    public $printDoShipmentId = null;
    public $printDoShipment = null;
    public $printDoContainerCount = 1;
    public $printDoContainers = [];
    public $printDoAlamatBongkar = '';
    public $printDoNamaPenerima = '';

    // Modal Quick-Edit Petugas BC (Internal M2B: Pemeriksa Dokumen & Pemeriksa Barang)
    public $showOfficerModal = false;
    public $officerShipmentId = null;
    public $officerShipmentRef = '';
    public $officerLane = '';
    public $officerService = '';
    public $customsDocOfficer = '';
    public $customsGoodsOfficer = '';

    protected $queryString = ['search', 'filterStatus', 'filterCustomer', 'filterServiceType', 'filterLaneStatus', 'filterCustomsRegime', 'filterOfficer', 'filterOfficerRole', 'filterCustomerData', 'datePreset', 'filterDateFrom', 'filterDateTo', 'sortField', 'sortDirection'];

    public function canAccess(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel() ||
            $user->hasRole(['super_admin', 'director', 'admin', 'manager', 'supervisor', 'staff_operations', 'staff_sales', 'staff_ppjk', 'staff_documentation', 'staff', 'shipment']) ||
            $user->hasPermission('shipment.view')
        );
    }

    public function canManage(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->isAdminLevel() ||
            $user->hasRole(['super_admin', 'director', 'admin', 'manager', 'supervisor', 'staff_operations', 'staff_ppjk', 'staff_documentation', 'shipment']) ||
            $user->hasPermission('shipment.create') ||
            $user->hasPermission('shipment.edit')
        );
    }

    public function canDelete(): bool
    {
        $user = Auth::user();
        return $user && (
            $user->hasRole(['super_admin', 'director', 'admin']) ||
            in_array($user->role, ['admin', 'superadmin', 'super_admin', 'director'], true)
        );
    }

    public function mount(): void
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke manajemen pengiriman.');

        $etaRevisionId = request()->integer('eta_revision');

        if ($etaRevisionId > 0) {
            $this->openEtaRevisionModal($etaRevisionId);
        }
    }

    public function updatingSearch() { $this->resetPage(); }
    public function updatingFilterStatus() { $this->resetPage(); }
    public function updatingFilterCustomer() { $this->resetPage(); }
    public function updatingFilterServiceType() { $this->resetPage(); }
    public function updatingFilterLaneStatus() { $this->resetPage(); }
    public function updatingFilterCustomsRegime() { $this->resetPage(); }
    public function updatingFilterOfficer() { $this->resetPage(); }
    public function updatingFilterOfficerRole() { $this->resetPage(); }
    public function updatingFilterCustomerData() { $this->resetPage(); }
    public function updatingFilterShipmentType() { $this->resetPage(); }

    /**
     * Buang semua penyaring sekaligus.
     *
     * Dipakai tombol "Bersihkan" di bilah penyaring. Pencarian ikut dibuang
     * karena dari sisi pengguna keduanya sama-sama "kenapa datanya tinggal
     * sedikit" — memisahkannya justru bikin orang mengira masih ada saringan
     * tersembunyi.
     */
    public function resetFilters()
    {
        $this->reset([
            'search',
            'filterStatus',
            'filterShipmentType',
            'filterServiceType',
            'filterLaneStatus',
            'filterCustomsRegime',
            'filterOfficer',
            'filterOfficerRole',
            'filterCustomerData',
            'datePreset',
            'filterDateFrom',
            'filterDateTo',
        ]);

        $this->resetPage();
    }

    public function updatedSelectAll($value)
    {
        if ($value) {
            $this->selectedShipments = $this->getShipmentsQuery()->pluck('id')->map(fn($id) => (string) $id)->toArray();
        } else {
            $this->selectedShipments = [];
        }
    }

    public function sortBy($field)
    {
        if ($this->sortField === $field) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortField = $field;
            $this->sortDirection = 'asc';
        }
    }

    public function getStats()
    {
        $now = Carbon::now();
        $startOfMonth = $now->copy()->startOfMonth();
        $activeQuery = Shipment::whereNotIn('status', ['cancel', 'cancelled']);
        $baseQuery = Shipment::query();

        if ($this->filterDateFrom) {
            $activeQuery->whereDate('created_at', '>=', $this->filterDateFrom);
            $baseQuery->whereDate('created_at', '>=', $this->filterDateFrom);
        }
        if ($this->filterDateTo) {
            $activeQuery->whereDate('created_at', '<=', $this->filterDateTo);
            $baseQuery->whereDate('created_at', '<=', $this->filterDateTo);
        }

        return [
            'total' => (clone $activeQuery)->count(),
            'pending' => (clone $baseQuery)->where('status', 'pending')->count(),
            'in_progress' => (clone $baseQuery)->whereIn('status', ['in_progress', 'document_collection', 'billing_issued', 'customs_released'])->count(),
            'in_transit' => (clone $baseQuery)->whereIn('status', ['in_transit', 'on_board'])->count(),
            'completed' => (clone $baseQuery)->where('status', 'completed')->count(),
            'this_month' => Shipment::whereNotIn('status', ['cancel', 'cancelled'])->where('created_at', '>=', $startOfMonth)->count(),
            'total_weight' => (clone $activeQuery)->sum('weight'),
            'total_volume' => (clone $activeQuery)->sum('volume'),
            'total_pieces' => (clone $activeQuery)->sum('pieces'),
        ];
    }

    public function getCustomersList()
    {
        return Customer::orderBy('company_name')->get(['id', 'company_name', 'customer_code']);
    }

    private function getShipmentsQuery()
    {
        $searchTerm = '%' . $this->search . '%';
        
        return Shipment::with([
            'customer',
            'documents',
            'parentShipment:id,awb_number,service_type,customs_regime',
            'childShipments:id,parent_shipment_id,awb_number,service_type,customs_regime',
            'etaRevisions' => fn ($query) => $query->with(['creator', 'sourceDocument']),
        ])
            
            ->when($this->search, function($q) use ($searchTerm) {
                $q->where(function($query) use ($searchTerm) {
                    $query->where('awb_number', 'like', $searchTerm)
                          ->orWhere('origin', 'like', $searchTerm)
                          ->orWhere('destination', 'like', $searchTerm)
                          ->orWhere('commodity', 'like', $searchTerm)
                          ->orWhere('customs_reference_number', 'like', $searchTerm)
                          ->orWhere('customs_doc_officer', 'like', $searchTerm)
                          ->orWhere('customs_goods_officer', 'like', $searchTerm)
                          ->orWhereHas('customer', function($c) use ($searchTerm) {
                              $c->where('company_name', 'like', $searchTerm)
                                ->orWhere('customer_code', 'like', $searchTerm);
                          });
                });
            })
            ->when($this->filterStatus, function($q) {
                if ($this->filterStatus === 'completed_re_export') {
                    $q->where('status', Shipment::STATUS_COMPLETED)
                      ->where(function ($sub) {
                          $sub->whereIn('customs_regime', [Shipment::REGIME_RE_EXPORT_REJECTION, Shipment::REGIME_RE_EXPORT_TEMP])
                              ->orWhereHas('childShipments', fn ($c) => $c->whereIn('customs_regime', [Shipment::REGIME_RE_EXPORT_REJECTION, Shipment::REGIME_RE_EXPORT_TEMP]));
                      });
                } elseif ($this->filterStatus === 'in_progress_all') {
                    $q->whereIn('status', ['in_progress', 'document_collection', 'billing_issued', 'customs_released']);
                } else {
                    $q->where('status', $this->filterStatus);
                }
            })
            ->when($this->filterCustomer, function($q) {
                $q->where('customer_id', $this->filterCustomer);
            })
            ->when($this->filterServiceType, function($q) {
                $q->where('service_type', $this->filterServiceType);
            })
            ->when($this->filterShipmentType, function($q) {
                $q->where('shipment_type', $this->filterShipmentType);
            })
            ->when($this->filterLaneStatus, function($q) {
                $q->where('lane_status', $this->filterLaneStatus);
            })
            ->when($this->filterCustomsRegime, function($q) {
                match ($this->filterCustomsRegime) {
                    'linked' => $q->where(function ($sub) {
                        $sub->whereNotNull('parent_shipment_id')
                            ->orWhereHas('childShipments')
                            ->orWhere(function ($r) {
                                $r->whereNotNull('customs_regime')
                                  ->where('customs_regime', '!=', Shipment::REGIME_REGULAR);
                            });
                    }),
                    're_export' => $q->where(function ($sub) {
                        $sub->whereIn('customs_regime', [Shipment::REGIME_RE_EXPORT_REJECTION, Shipment::REGIME_RE_EXPORT_TEMP])
                            ->orWhere('status', Shipment::STATUS_RE_EXPORT);
                    }),
                    're_import' => $q->whereIn('customs_regime', [Shipment::REGIME_RE_IMPORT_RETURN, Shipment::REGIME_RE_IMPORT_TEMP]),
                    'temporary' => $q->whereIn('customs_regime', [Shipment::REGIME_TEMPORARY_IMPORT, Shipment::REGIME_TEMPORARY_EXPORT]),
                    default => $q->where('customs_regime', $this->filterCustomsRegime),
                };
            })
            ->when($this->filterOfficer !== '' || $this->filterOfficerRole !== '', function($q) {
                $officer = trim((string) $this->filterOfficer);
                $role = (string) $this->filterOfficerRole;

                if ($officer === '__unassigned__') {
                    $q->whereIn('service_type', ['import', 'export'])
                      ->whereIn('lane_status', ['green', 'red'])
                      ->where(function ($sub) use ($role) {
                          if ($role === 'pfpd') {
                              $sub->where('service_type', 'import')
                                  ->where(fn ($d) => $d->whereNull('customs_doc_officer')->orWhere('customs_doc_officer', ''));
                          } elseif ($role === 'ppde') {
                              $sub->where('service_type', 'export')
                                  ->where(fn ($d) => $d->whereNull('customs_doc_officer')->orWhere('customs_doc_officer', ''));
                          } elseif ($role === 'goods') {
                              $sub->where('lane_status', 'red')
                                  ->where(fn ($g) => $g->whereNull('customs_goods_officer')->orWhere('customs_goods_officer', ''));
                          } else {
                              $sub->whereNull('customs_doc_officer')
                                  ->orWhere('customs_doc_officer', '')
                                  ->orWhere(function ($red) {
                                      $red->where('lane_status', 'red')
                                          ->where(fn ($g) => $g->whereNull('customs_goods_officer')->orWhere('customs_goods_officer', ''));
                                  });
                          }
                      });
                    return;
                }

                if ($officer === '__assigned__') {
                    $q->where(function ($sub) use ($role) {
                        if ($role === 'pfpd') {
                            $sub->where('service_type', 'import')
                                ->whereNotNull('customs_doc_officer')->where('customs_doc_officer', '!=', '');
                        } elseif ($role === 'ppde') {
                            $sub->where('service_type', 'export')
                                ->whereNotNull('customs_doc_officer')->where('customs_doc_officer', '!=', '');
                        } elseif ($role === 'goods') {
                            $sub->whereNotNull('customs_goods_officer')->where('customs_goods_officer', '!=', '');
                        } else {
                            $sub->where(fn ($d) => $d->whereNotNull('customs_doc_officer')->where('customs_doc_officer', '!=', ''))
                                ->orWhere(fn ($g) => $g->whereNotNull('customs_goods_officer')->where('customs_goods_officer', '!=', ''));
                        }
                    });
                    return;
                }

                if ($officer !== '') {
                    $q->where(function ($sub) use ($officer, $role) {
                        if ($role === 'pfpd') {
                            $sub->where('service_type', 'import')->where('customs_doc_officer', $officer);
                        } elseif ($role === 'ppde') {
                            $sub->where('service_type', 'export')->where('customs_doc_officer', $officer);
                        } elseif ($role === 'goods') {
                            $sub->where('customs_goods_officer', $officer);
                        } else {
                            $sub->where('customs_doc_officer', $officer)
                                ->orWhere('customs_goods_officer', $officer);
                        }
                    });
                    return;
                }

                // Only role is selected without a specific officer name
                if ($role === 'pfpd') {
                    $q->where('service_type', 'import')
                      ->whereNotNull('customs_doc_officer')->where('customs_doc_officer', '!=', '');
                } elseif ($role === 'ppde') {
                    $q->where('service_type', 'export')
                      ->whereNotNull('customs_doc_officer')->where('customs_doc_officer', '!=', '');
                } elseif ($role === 'goods') {
                    $q->whereNotNull('customs_goods_officer')->where('customs_goods_officer', '!=', '');
                }
            })
            ->when($this->filterCustomerData === 'attention', function($q) {
                $q->whereHas('customer', function($c) {
                    $c->needsAttention();
                });
            })
            ->when($this->filterDateFrom, function($q) {
                $q->whereDate('created_at', '>=', $this->filterDateFrom);
            })
            ->when($this->filterDateTo, function($q) {
                $q->whereDate('created_at', '<=', $this->filterDateTo);
            })
            ->orderByRaw("CASE WHEN status IN ('completed', 'cancel', 'cancelled') THEN 1 ELSE 0 END")
            ->orderBy(
                in_array($this->sortField, ['created_at', 'awb_number', 'estimated_arrival', 'status', 'service_type'], true) ? $this->sortField : 'created_at',
                strtolower((string) $this->sortDirection) === 'asc' ? 'asc' : 'desc'
            );
    }

    
    // Cancel Shipment Properties
    public $showCancelModal = false;
    public $shipmentToCancel = null;
    public $cancellationReason = '';
    public $showCancelReasonModal = false;
    public $cancelReasonShipment = null;

    /**
     * Open cancel modal
     */
    public function openCancelModal($shipmentId)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk membatalkan pengiriman.');
        $shipment = \App\Models\Shipment::find($shipmentId);
        
        if (!$shipment) {
            session()->flash('error', 'Shipment tidak ditemukan.');
            return;
        }
        
        if ($shipment->status === 'cancel') {
            session()->flash('error', 'Shipment sudah dibatalkan.');
            return;
        }
        
        $this->shipmentToCancel = $shipmentId;
        $this->cancellationReason = '';
        $this->showCancelModal = true;
    }

    /**
     * Close cancel modal
     */
    public function closeCancelModal()
    {
        $this->showCancelModal = false;
        $this->shipmentToCancel = null;
        $this->cancellationReason = '';
    }

    /**
     * Confirm and execute cancel
     */
    public function confirmCancel()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk membatalkan pengiriman.');
        if (!$this->shipmentToCancel) {
            $this->closeCancelModal();
            return;
        }

        $shipment = \App\Models\Shipment::find($this->shipmentToCancel);
        
        if (!$shipment) {
            session()->flash('error', 'Shipment tidak ditemukan.');
            $this->closeCancelModal();
            return;
        }

        if ($shipment->status === 'cancel') {
            session()->flash('error', 'Shipment sudah dibatalkan.');
            $this->closeCancelModal();
            return;
        }

        // Cancel the shipment
        $shipment->update([
            'status' => 'cancel',
            'cancelled_at' => now(),
            'cancelled_by' => auth()->id(),
            'cancellation_reason' => $this->cancellationReason,
        ]);

        session()->flash('success', "Shipment {$shipment->awb_number} berhasil dibatalkan.");
        
        $this->closeCancelModal();
    }

    public function render()
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke manajemen pengiriman.');

        $shipments = $this->getShipmentsQuery()->paginate($this->perPage);
        $customers = $this->getCustomersList();
        $stats = $this->getStats();

        return view('livewire.admin.shipment-management', [
            'shipments' => $shipments,
            'customers' => $customers,
            'stats' => $stats,
            'etaReasonOptions' => ShipmentEtaRevision::reasonOptions(),
        ])->layout('layouts.admin');
    }

    public function openEtaRevisionModal(int $shipmentId): void
    {
        abort_unless(Auth::user()->hasPermission('shipment.edit'), 403);

        $this->resetValidation();
        $this->resetEtaRevisionForm();
        $this->etaRevisionShipment = Shipment::with('etaRevisions.creator')->findOrFail($shipmentId);
        $this->etaInformationReceivedAt = now()->format('Y-m-d\TH:i');
        $this->showEtaRevisionModal = true;
    }

    public function closeEtaRevisionModal(): void
    {
        $this->showEtaRevisionModal = false;
        $this->etaRevisionShipment = null;
        $this->resetEtaRevisionForm();
        $this->resetValidation();
    }

    public function saveEtaRevision(): void
    {
        abort_unless(Auth::user()->hasPermission('shipment.edit'), 403);

        $this->validate([
            'etaRevisedDate' => 'required|date',
            'etaReasonCode' => 'required|in:' . implode(',', array_keys(ShipmentEtaRevision::reasonOptions())),
            'etaReasonNotes' => 'nullable|string|max:1000',
            'etaSourceParty' => 'nullable|string|max:150',
            'etaInformationReceivedAt' => 'required|date',
            'etaCustomerVisible' => 'boolean',
            'etaCustomerMessage' => 'nullable|required_if:etaCustomerVisible,true|string|max:1000',
            'etaEvidenceCustomerVisible' => 'boolean',
            'etaEvidence' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:5120',
        ]);

        $shipment = Shipment::findOrFail($this->etaRevisionShipment->id);
        $previousEta = $shipment->estimated_arrival?->copy()->startOfDay();
        $revisedEta = Carbon::parse($this->etaRevisedDate)->startOfDay();
        $changeDays = $previousEta
            ? (int) $previousEta->diffInDays($revisedEta, false)
            : 0;

        if ($previousEta && $previousEta->equalTo($revisedEta)) {
            $this->addError('etaRevisedDate', 'ETA terbaru harus berbeda dari ETA saat ini.');
            return;
        }

        $storedPath = null;

        try {
            if ($this->etaEvidence) {
                $storedPath = $this->etaEvidence->store("documents/eta_revisions/{$shipment->id}", 'public');
            }

            DB::transaction(function () use ($shipment, $previousEta, $revisedEta, $changeDays, $storedPath) {
                $document = null;

                if ($storedPath) {
                    $document = Document::create([
                        'shipment_id' => $shipment->id,
                        'document_type' => 'other',
                        'filename' => basename($storedPath),
                        'file_path' => $storedPath,
                        'description' => 'Bukti revisi ETA: ' . ShipmentEtaRevision::reasonOptions()[$this->etaReasonCode],
                        'is_internal' => !$this->etaEvidenceCustomerVisible,
                        'is_public' => $this->etaEvidenceCustomerVisible,
                        'uploaded_by' => Auth::id(),
                        'file_size' => $this->etaEvidence->getSize(),
                        'mime_type' => $this->etaEvidence->getMimeType(),
                        'uploaded_at' => now(),
                    ]);
                }

                ShipmentEtaRevision::create([
                    'shipment_id' => $shipment->id,
                    'previous_eta' => $previousEta,
                    'revised_eta' => $revisedEta,
                    'change_days' => $changeDays,
                    'reason_code' => $this->etaReasonCode,
                    'reason_notes' => $this->etaReasonNotes ?: null,
                    'source_party' => $this->etaSourceParty ?: null,
                    'information_received_at' => Carbon::parse($this->etaInformationReceivedAt),
                    'source_document_id' => $document?->id,
                    'customer_visible' => $this->etaCustomerVisible,
                    'customer_message' => $this->etaCustomerVisible ? $this->etaCustomerMessage : null,
                    'evidence_customer_visible' => $this->etaEvidenceCustomerVisible,
                    'published_at' => $this->etaCustomerVisible ? now() : null,
                    'created_by' => Auth::id(),
                ]);

                $shipment->update(['estimated_arrival' => $revisedEta]);
            });

            try {
                ActivityLog::record(
                    'Shipment',
                    'REVISI ETA',
                    $shipment->awb_number,
                    sprintf(
                        'ETA %s → %s (%+d hari): %s',
                        $previousEta?->format('d M Y') ?? 'belum diisi',
                        $revisedEta->format('d M Y'),
                        $changeDays,
                        ShipmentEtaRevision::reasonOptions()[$this->etaReasonCode]
                    ),
                    ['estimated_arrival' => $previousEta?->toDateString()],
                    ['estimated_arrival' => $revisedEta->toDateString()]
                );
            } catch (\Throwable $auditError) {
                report($auditError);
            }
        } catch (\Throwable $e) {
            if ($storedPath) {
                Storage::disk('public')->delete($storedPath);
            }

            if (app()->runningUnitTests()) {
                throw $e;
            }

            report($e);
            session()->flash('error', 'Revisi ETA gagal disimpan. Silakan coba kembali.');
            return;
        }

        $this->closeEtaRevisionModal();
        session()->flash('message', 'Revisi ETA berhasil disimpan beserta riwayatnya.');
    }

    private function resetEtaRevisionForm(): void
    {
        $this->reset([
            'etaRevisedDate',
            'etaReasonCode',
            'etaReasonNotes',
            'etaSourceParty',
            'etaInformationReceivedAt',
            'etaCustomerVisible',
            'etaCustomerMessage',
            'etaEvidenceCustomerVisible',
            'etaEvidence',
        ]);
    }

    public function openEtaPublicationModal(int $revisionId): void
    {
        abort_unless(Auth::user()->hasPermission('shipment.edit'), 403);

        $revision = ShipmentEtaRevision::with(['shipment.customer', 'sourceDocument'])
            ->findOrFail($revisionId);

        $this->resetValidation();
        $this->etaPublicationRevision = $revision;
        $this->publicationCustomerVisible = (bool) $revision->customer_visible;
        $this->publicationCustomerMessage = (string) ($revision->customer_message ?? '');
        $this->publicationEvidenceVisible = (bool) $revision->evidence_customer_visible;
        if ($this->publicationCustomerMessage === '') {
            $this->publicationCustomerMessage = $this->buildEtaCustomerMessage($revision);
        }
        $this->showEtaPublicationModal = true;
    }

    public function applyEtaPublicationTemplate(): void
    {
        abort_unless(Auth::user()->hasPermission('shipment.edit'), 403);

        $revision = ShipmentEtaRevision::with('shipment')->findOrFail($this->etaPublicationRevision->id);
        $this->publicationCustomerMessage = $this->buildEtaCustomerMessage($revision);
        $this->resetValidation('publicationCustomerMessage');
    }

    public function resetEtaPublicationMessage(): void
    {
        $this->publicationCustomerMessage = '';
        $this->resetValidation('publicationCustomerMessage');
    }

    private function buildEtaCustomerMessage(ShipmentEtaRevision $revision): string
    {
        $reasons = [
            'carrier_schedule' => 'terdapat perubahan jadwal operasional dari shipping line atau maskapai',
            'rollover' => 'terdapat penyesuaian jadwal pengangkutan atau vessel rollover',
            'port_congestion' => 'terjadi kepadatan operasional di pelabuhan atau bandara',
            'weather' => 'terdapat kondisi cuaca yang memengaruhi jadwal perjalanan',
            'customs' => 'proses penyelesaian kepabeanan masih berlangsung',
            'transshipment' => 'terdapat penyesuaian jadwal pada proses transshipment',
            'documents' => 'proses kelengkapan dan verifikasi dokumen masih berlangsung',
            'vendor' => 'terdapat penyesuaian jadwal operasional vendor atau trucking',
            'customer_request' => 'terdapat penyesuaian sesuai permintaan customer',
            'other' => 'terdapat penyesuaian jadwal operasional',
        ];

        $reference = $revision->shipment?->awb_number ?? 'shipment ini';
        $previousEta = $revision->previous_eta?->format('d M Y') ?? 'estimasi sebelumnya';
        $revisedEta = $revision->revised_eta->format('d M Y');
        $reason = $reasons[$revision->reason_code] ?? $reasons['other'];
        $source = $revision->source_party
            ? ' Informasi ini kami terima dari ' . $revision->source_party . '.'
            : '';

        return "Estimasi tiba shipment {$reference} diperbarui dari {$previousEta} menjadi {$revisedEta} karena {$reason}.{$source} Tim M2B terus memantau pengiriman dan akan menyampaikan pembaruan berikutnya apabila tersedia.";
    }

    public function closeEtaPublicationModal(): void
    {
        $this->showEtaPublicationModal = false;
        $this->etaPublicationRevision = null;
        $this->reset([
            'publicationCustomerVisible',
            'publicationCustomerMessage',
            'publicationEvidenceVisible',
        ]);
        $this->resetValidation();
    }

    public function saveEtaPublication(): void
    {
        abort_unless(Auth::user()->hasPermission('shipment.edit'), 403);

        $this->validate([
            'publicationCustomerVisible' => 'boolean',
            'publicationCustomerMessage' => 'nullable|required_if:publicationCustomerVisible,true|string|max:1000',
            'publicationEvidenceVisible' => 'boolean',
        ]);

        if ($this->publicationEvidenceVisible && !$this->publicationCustomerVisible) {
            $this->addError('publicationEvidenceVisible', 'Publikasikan revisi terlebih dahulu sebelum membagikan bukti.');
            return;
        }

        $revision = ShipmentEtaRevision::with(['shipment', 'sourceDocument'])
            ->findOrFail($this->etaPublicationRevision->id);
        $wasVisible = (bool) $revision->customer_visible;

        DB::transaction(function () use ($revision, $wasVisible) {
            $revision->update([
                'customer_visible' => $this->publicationCustomerVisible,
                'customer_message' => $this->publicationCustomerVisible ? $this->publicationCustomerMessage : null,
                'evidence_customer_visible' => $this->publicationEvidenceVisible,
                'published_at' => $this->publicationCustomerVisible
                    ? ($wasVisible && $revision->published_at ? $revision->published_at : now())
                    : null,
                'viewed_at' => $this->publicationCustomerVisible ? $revision->viewed_at : null,
            ]);

            if ($revision->sourceDocument) {
                $revision->sourceDocument->update([
                    'is_public' => $this->publicationEvidenceVisible,
                    'is_internal' => !$this->publicationEvidenceVisible,
                ]);
            }
        });

        try {
            ActivityLog::record(
                'Shipment',
                $this->publicationCustomerVisible ? 'PUBLIKASIKAN REVISI ETA' : 'TARIK PUBLIKASI REVISI ETA',
                $revision->shipment->awb_number,
                sprintf(
                    'Revisi ETA %s → %s; bukti customer: %s',
                    $revision->previous_eta?->format('d M Y') ?? 'belum diisi',
                    $revision->revised_eta->format('d M Y'),
                    $this->publicationEvidenceVisible ? 'ya' : 'tidak'
                )
            );
        } catch (\Throwable $auditError) {
            report($auditError);
        }

        $this->closeEtaPublicationModal();
        session()->flash('message', 'Pengaturan publikasi revisi ETA berhasil diperbarui.');
    }

    public function quickView($id)
    {
        $this->quickViewShipment = Shipment::with([
            'customer',
            'documents',
            'documentRequirements',
            'etaRevisions.creator',
            'etaRevisions.sourceDocument',
        ])
            ->find($id);
        $this->showQuickView = true;
    }

    public function closeQuickView()
    {
        $this->showQuickView = false;
        $this->quickViewShipment = null;
    }

    public function reviseEtaFromQuickView(int $shipmentId): void
    {
        $this->closeQuickView();
        $this->openEtaRevisionModal($shipmentId);
    }

    public function quickStatusUpdate($id, $status)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengubah status pengiriman.');
        $shipment = Shipment::find($id);
        if ($shipment) {
            $oldStatus = $shipment->status;
            $shipment->update(['status' => $status]);
            
            if ($oldStatus !== $status) {
                ActivityLog::record('Shipment', 'UPDATE STATUS', $shipment->awb_number, "Status: {$oldStatus} → {$status}");
                
                // Send email notification
                $shipment->load('customer.user');
                if ($shipment->customer && $shipment->customer->user) {
                    try {
                        Mail::to($shipment->customer->user->email)->send(new ShipmentStatusUpdated($shipment)); \App\Models\SentEmail::create(['mailbox' => 'no_reply', 'to_email' => $shipment->customer->user->email, 'subject' => 'Status Update: ' . $shipment->awb_number, 'body' => 'Status shipment diupdate ke ' . $shipment->status, 'user_id' => auth()->id(), 'user_name' => auth()->user()->name]);
                    } catch (\Exception $e) {}
                }
            }
            
            session()->flash('message', "Status shipment {$shipment->awb_number} berhasil diupdate!");
        }
    }

    public function bulkStatusUpdate()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengubah status pengiriman.');
        if (empty($this->selectedShipments) || empty($this->bulkStatus)) {
            session()->flash('error', 'Pilih shipment dan status terlebih dahulu.');
            return;
        }

        $updated = 0;
        foreach ($this->selectedShipments as $id) {
            $shipment = Shipment::find($id);
            if ($shipment && $shipment->status !== $this->bulkStatus) {
                $oldStatus = $shipment->status;
                $shipment->update(['status' => $this->bulkStatus]);
                ActivityLog::record('Shipment', 'BULK UPDATE', $shipment->awb_number, "Status: {$oldStatus} → {$this->bulkStatus}");
                $updated++;
            }
        }

        $this->selectedShipments = [];
        $this->selectAll = false;
        $this->bulkStatus = '';
        
        session()->flash('message', "{$updated} shipment berhasil diupdate statusnya.");
    }

    public function exportExcel()
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki izin untuk mengunduh data pengiriman.');
        $shipments = $this->getShipmentsQuery()->get();

        $csvContent = "AWB Number,Customer,Origin,Destination,Service,Customs Regime,Linked Parent AWB,Customs Ref (SPBL/SKEP),Customs Deadline,Pemeriksa Dokumen,Pemeriksa Barang,Type,Mode,Status,Weight (Kg),Volume (CBM),Pieces,ETA,Created\n";

        foreach ($shipments as $s) {
            $csvContent .= implode(',', [
                $s->awb_number,
                '"' . str_replace('"', '""', $s->customer->company_name ?? '-') . '"',
                '"' . str_replace('"', '""', $s->origin) . '"',
                '"' . str_replace('"', '""', $s->destination) . '"',
                $s->service_type,
                '"' . str_replace('"', '""', $s->getCustomsRegimeLabel()) . '"',
                $s->parentShipment?->awb_number ?? '-',
                '"' . str_replace('"', '""', $s->customs_reference_number ?? '-') . '"',
                $s->customs_deadline_at ? $s->customs_deadline_at->format('Y-m-d') : '-',
                '"' . str_replace('"', '""', $s->customs_doc_officer ?? '-') . '"',
                '"' . str_replace('"', '""', $s->customs_goods_officer ?? '-') . '"',
                $s->shipment_type,
                $s->container_mode ?? '-',
                $s->status,
                $s->weight ?? 0,
                $s->volume ?? 0,
                $s->pieces ?? 0,
                $s->estimated_arrival ? date('Y-m-d', strtotime($s->estimated_arrival)) : '-',
                $s->created_at?->format('Y-m-d') ?? '-']) . "\n";
        }

        $filename = 'shipments_' . date('Y-m-d_His') . '.csv';

        return response()->streamDownload(function () use ($csvContent) {
            echo "\xEF\xBB\xBF" . $csvContent;
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function create()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk membuat pengiriman.');
        $this->resetValidation();
        $this->resetForm();
        $this->isEditing = false;
        $this->isModalOpen = true;
    }

    public function edit($id)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengubah pengiriman.');
        $this->resetValidation();
        $this->editingId = $id;
        $shipment = Shipment::findOrFail($id);
        
        $this->form = $shipment->only([
            'customer_id', 'awb_number', 'origin', 'destination', 
            'service_type', 'shipment_type', 'container_mode', 'container_info',
            'pieces', 'package_type', 'weight', 'volume', 'commodity', 'hs_code', 'status', 'lane_status', 'estimated_arrival', 'notes'
        ]);
        
        if($this->form['estimated_arrival']) {
            $this->form['estimated_arrival'] = date('Y-m-d', strtotime($this->form['estimated_arrival']));
        }
        
        $this->mark_as_completed = ($this->form['status'] === 'completed');

        $this->isEditing = true;
        $this->isModalOpen = true;
    }

    public function save()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk menyimpan pengiriman.');
        $this->validate([
            'form.customer_id' => 'required',
            'form.origin' => 'required',
            'form.destination' => 'required',
            'form.service_type' => 'required',
            'form.weight' => 'required|numeric',
            'form.volume' => 'nullable|numeric|min:0',
            'form.pieces' => 'required|numeric',
            'form.package_type' => 'required',
            'form.estimated_arrival' => 'nullable|date',
            'form.lane_status' => 'nullable|string']);

        if (empty($this->form['estimated_arrival'])) $this->form['estimated_arrival'] = null;
        if (empty($this->form['lane_status'])) $this->form['lane_status'] = null;

        // Auto Generate AWB
        if (empty($this->form['awb_number'])) {
            $prefix = match($this->form['service_type']) {
                'import' => 'IMP', 'export' => 'EXP', 'domestic' => 'DOM', default => 'JOB'
            };
            $this->form['awb_number'] = $prefix . '-' . date('ymd') . '-' . rand(100,999);
        }

        // AUTO STATUS LOGIC
        if ($this->mark_as_completed) {
            $this->form['status'] = 'completed';
        } elseif (!empty($this->form['lane_status'])) {
            $this->form['status'] = 'in_progress';
        } else {
             if (!$this->isEditing) $this->form['status'] = 'pending';
        }

        if ($this->isEditing) {
            $shipment = Shipment::find($this->editingId);
            $oldStatus = $shipment->status;
            $this->form['volume'] = $this->form['volume'] !== '' ? $this->form['volume'] : null;
            $shipment->update($this->form);

            if ($oldStatus !== $this->form['status']) {
                ActivityLog::record('Shipment', 'UPDATE STATUS', $shipment->awb_number, "Status berubah ke '{$this->form['status']}'");
                $shipment->load('customer.user');
                if ($shipment->customer && $shipment->customer->user) {
                    try { Mail::to($shipment->customer->user->email)->send(new ShipmentStatusUpdated($shipment)); \App\Models\SentEmail::create(['mailbox' => 'no_reply', 'to_email' => $shipment->customer->user->email, 'subject' => 'Status Update: ' . $shipment->awb_number, 'body' => 'Status shipment diupdate ke ' . $shipment->status, 'user_id' => auth()->id(), 'user_name' => auth()->user()->name]); } catch (\Exception $e) {}
                }
            } else {
                ActivityLog::record('Shipment', 'UPDATE INFO', $shipment->awb_number, "Mengubah detail data shipment.");
            }
            $message = 'Shipment Updated Successfully.';
        } else {
            $this->form['volume'] = $this->form['volume'] !== '' ? $this->form['volume'] : null;
            $shipment = Shipment::create($this->form);
            ActivityLog::record('Shipment', 'CREATE', $shipment->awb_number, "Membuat shipment baru.");
            $message = 'Shipment Created Successfully.';
        }

        $this->closeModal();
        session()->flash('message', $message);
    }

    public function confirmDelete($id)
    {
        abort_unless($this->canDelete(), 403, 'Anda tidak memiliki izin untuk menghapus pengiriman.');
        $this->deleteId = $id;
        $this->showDeleteConfirm = true;
    }

    public function cancelDelete()
    {
        $this->showDeleteConfirm = false;
        $this->deleteId = null;
    }

    public function deleteShipment($id = null)
    {
        abort_unless($this->canDelete(), 403, 'Anda tidak memiliki izin untuk menghapus pengiriman.');
        $targetId = $id ?? $this->deleteId;
        
        $shipment = Shipment::find($targetId);
        if ($shipment) {
            foreach ($shipment->documents as $doc) {
                if (Storage::disk('public')->exists($doc->file_path)) {
                    Storage::disk('public')->delete($doc->file_path);
                }
                $doc->delete();
            }
            ActivityLog::record('Shipment', 'DELETE', $shipment->awb_number, "Hapus data.");
            $shipment->delete();
            session()->flash('message', 'Shipment deleted successfully.');
        }
        
        $this->cancelDelete();
    }
    
    public function uploadInternalEvidence()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mengunggah bukti internal.');
        $this->validate([
            'internal_photo' => 'required|image|max:10240',
            'internal_note' => 'required|string|max:255'
        ]);
        
        try {
            $filename = 'INTERNAL_' . time() . '_' . rand(100, 999) . '.webp';
            $path = 'documents/internal_evidence/' . $filename;
            $manager = new ImageManager(new Driver());
            $image = $manager->read($this->internal_photo->getRealPath());
            $image->scale(width: 1000);
            $encoded = $image->toWebp(70);
            Storage::disk('public')->put($path, (string)$encoded);
            
            Document::create([
                'shipment_id' => $this->uploadingShipmentId,
                'document_type' => 'internal_photo',
                'filename' => $filename,
                'file_path' => $path,
                'description' => $this->internal_note,
                'is_internal' => true,
                'uploaded_by' => Auth::id(),
                'file_size' => strlen((string)$encoded),
                'mime_type' => 'image/webp',
                'uploaded_at' => now()
            ]);
            
            $this->reset(['internal_photo', 'internal_note', 'uploadingShipmentId']);
            session()->flash('message', 'Foto Internal berhasil disimpan.');
        } catch (\Exception $e) {
            session()->flash('error', 'Gagal upload: ' . $e->getMessage());
        }
    }

    // === MODAL CETAK SURAT JALAN ===
    public function getKnownDocOfficersProperty()
    {
        return Shipment::query()
            ->whereNotNull('customs_doc_officer')
            ->where('customs_doc_officer', '!=', '')
            ->distinct()
            ->orderBy('customs_doc_officer')
            ->limit(50)
            ->pluck('customs_doc_officer');
    }

    public function getKnownGoodsOfficersProperty()
    {
        return Shipment::query()
            ->whereNotNull('customs_goods_officer')
            ->where('customs_goods_officer', '!=', '')
            ->distinct()
            ->orderBy('customs_goods_officer')
            ->limit(50)
            ->pluck('customs_goods_officer');
    }

    public function getAllKnownOfficersProperty()
    {
        return $this->knownDocOfficers
            ->merge($this->knownGoodsOfficers)
            ->map(fn ($name) => trim((string) $name))
            ->filter()
            ->unique()
            ->sort()
            ->values();
    }

    public function openOfficerModal(int $shipmentId): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin mengubah data petugas BC.');
        $shipment = Shipment::findOrFail($shipmentId);
        $lane = $shipment->lane_status ?: $shipment->computeLaneStatusFromDocuments();

        $this->resetValidation(['customsDocOfficer', 'customsGoodsOfficer']);
        $this->officerShipmentId = $shipment->id;
        $this->officerShipmentRef = (string) $shipment->awb_number;
        $this->officerLane = (string) ($lane ?? '');
        $this->officerService = strtolower((string) ($shipment->service_type ?? ''));
        $this->customsDocOfficer = (string) ($shipment->customs_doc_officer ?? '');
        $this->customsGoodsOfficer = (string) ($shipment->customs_goods_officer ?? '');
        $this->showOfficerModal = true;
    }

    public function closeOfficerModal(): void
    {
        $this->showOfficerModal = false;
        $this->officerShipmentId = null;
        $this->customsDocOfficer = '';
        $this->customsGoodsOfficer = '';
    }

    public function saveOfficers(): void
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin menyimpan data petugas BC.');

        $this->validate([
            'customsDocOfficer'   => 'nullable|string|max:120',
            'customsGoodsOfficer' => 'nullable|string|max:120',
        ]);

        $shipment = Shipment::findOrFail($this->officerShipmentId);
        $lane = $shipment->lane_status ?: $shipment->computeLaneStatusFromDocuments();

        $docOfficer = trim((string) $this->customsDocOfficer) ?: null;
        $goodsOfficer = ($lane === 'red') ? (trim((string) $this->customsGoodsOfficer) ?: null) : $shipment->customs_goods_officer;

        $shipment->update([
            'customs_doc_officer'   => $docOfficer,
            'customs_goods_officer' => $goodsOfficer,
        ]);

        ActivityLog::record(
            'Shipment',
            'UPDATE PETUGAS BC',
            $shipment->awb_number,
            'Pemeriksa Dokumen: ' . ($docOfficer ?: '-') . ($lane === 'red' ? ' | Pemeriksa Barang: ' . ($goodsOfficer ?: '-') : '')
        );

        $this->closeOfficerModal();
        session()->flash('message', 'Data Petugas BC berhasil disimpan untuk #' . $shipment->awb_number . '.');
    }

    public function openPrintDoModal($shipmentId)
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mencetak surat jalan.');
        $this->printDoShipmentId = $shipmentId;
        $this->printDoShipment = Shipment::with('customer')->find($shipmentId);
        $this->printDoContainerCount = 1;
        $this->printDoContainers = [
            ['no_container' => '', 'no_polisi' => '', 'nama_supir' => '', 'no_seal' => '']
        ];

        $shipment = $this->printDoShipment;

        // Jika ada data DO tersimpan sebelumnya, gunakan itu
        if (!empty($shipment->do_containers)) {
            $this->printDoContainers = $shipment->do_containers;
            $this->printDoContainerCount = count($shipment->do_containers);
        }

        if (!empty($shipment->do_alamat_bongkar)) {
            $this->printDoAlamatBongkar = $shipment->do_alamat_bongkar;
        } else {
            // Pre-fill dari data customer
            $customer = $shipment?->customer;
            if ($customer) {
                $parts = array_filter([
                    $customer->address,
                    $customer->city,
                    $customer->postal_code,
                    $customer->country ?? 'Indonesia',
                ]);
                $this->printDoAlamatBongkar = implode(', ', $parts);
            }
            if (empty($this->printDoAlamatBongkar)) {
                $this->printDoAlamatBongkar = $shipment?->destination ?? '';
            }
        }

        $this->printDoNamaPenerima = $shipment->do_nama_penerima ?? '';

        $this->showPrintDoModal = true;
    }

    public function updatedPrintDoContainerCount($value)
    {
        $count = max(1, min(100, (int)$value));
        $current = count($this->printDoContainers);
        
        if ($count > $current) {
            for ($i = $current; $i < $count; $i++) {
                $this->printDoContainers[] = ['no_container' => '', 'no_polisi' => '', 'nama_supir' => '', 'no_seal' => ''];
            }
        } elseif ($count < $current) {
            $this->printDoContainers = array_slice($this->printDoContainers, 0, $count);
        }
        
        $this->printDoContainerCount = $count;
    }

    public function closePrintDoModal()
    {
        $this->showPrintDoModal = false;
        $this->printDoShipmentId = null;
        $this->printDoShipment = null;
        $this->printDoContainers = [];
        $this->printDoContainerCount = 1;
        $this->printDoAlamatBongkar = '';
        $this->printDoNamaPenerima = '';
    }

    public function printDo()
    {
        abort_unless($this->canManage(), 403, 'Anda tidak memiliki izin untuk mencetak surat jalan.');
        // Simpan data DO ke shipment supaya bisa di-recall berikutnya
        Shipment::where('id', $this->printDoShipmentId)->update([
            'do_containers'    => $this->printDoContainers,
            'do_alamat_bongkar' => $this->printDoAlamatBongkar,
            'do_nama_penerima'  => $this->printDoNamaPenerima,
        ]);

        $containers = urlencode(json_encode($this->printDoContainers));
        $alamatBongkar = urlencode($this->printDoAlamatBongkar);
        $namaPenerima = urlencode($this->printDoNamaPenerima);
        $url = route('admin.shipments.print-do', ['id' => $this->printDoShipmentId])
            . '?containers=' . $containers
            . '&alamat_bongkar=' . $alamatBongkar
            . '&nama_penerima=' . $namaPenerima;
        $this->dispatch('openPrintWindow', url: $url);
    }

    public function closeModal()
    {
        $this->isModalOpen = false;
        $this->resetForm();
    }
    
    private function resetForm()
    {
        $this->reset('form', 'editingId', 'mark_as_completed');
        $this->form['service_type'] = 'import';
        $this->form['shipment_type'] = 'sea';
        $this->form['status'] = 'pending';
        $this->form['container_mode'] = 'LCL';
        $this->form['package_type'] = 'Colli';
        $this->form['lane_status'] = '';
    }
    public function viewCancelReason($id)
    {
        $this->cancelReasonShipment = Shipment::with("cancelledBy")->find($id);
        $this->showCancelReasonModal = true;
    }

    public function closeCancelReasonModal()
    {
        $this->showCancelReasonModal = false;
        $this->cancelReasonShipment = null;
    }
}
