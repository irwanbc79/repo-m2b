<?php

namespace App\Livewire\Customer;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use App\Models\Quotation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;

class QuotationList extends Component
{
    use WithPagination, WithFileUploads;

    public $filterStatus = '';

    // Upload state
    public $uploadQuotationId = null;
    public $signedDocument = null;

    public function updatingFilterStatus() { $this->resetPage(); }

    public function approve(int $id)
    {
        abort_unless(Auth::user()?->canEditCustomerPortal(), 403, 'Akun View-Only tidak diizinkan menyetujui penawaran.');
        $quotation = $this->findOwnQuotation($id);
        if (!$quotation || $quotation->approval_status !== 'pending') return;

        $quotation->update([
            'approval_status' => 'approved',
            'status'          => 'accepted',
            'approved_at'     => now(),
            'approved_by'     => Auth::user()->name,
            'approval_ip'     => request()->ip(),
        ]);

        try {
            $company = $quotation->manual_company ?? ($quotation->customer?->company_name ?? Auth::user()->name);
            $title = '✅ Quotation Disetujui!';
            $body = "{$quotation->quotation_number} • {$company} · Rp " . number_format((float) $quotation->grand_total, 0, ',', '.');
            app(\App\Services\WebPushService::class)->sendToInternalStaff([
                'title'       => $title,
                'body'        => $body,
                'url'         => '/admin/quotations',
                'tag'         => 'm2b-qt-approved-' . $quotation->id,
                'badge_count' => 1,
            ]);
            app(\App\Services\TelegramAlertService::class)->sendInternalAlert($title, $body, '/admin/quotations');
        } catch (\Throwable) {
        }

        session()->flash('success', 'Penawaran ' . $quotation->quotation_number . ' berhasil disetujui. Silakan upload dokumen yang sudah ditandatangani.');
    }

    public function reject(int $id)
    {
        abort_unless(Auth::user()?->canEditCustomerPortal(), 403, 'Akun View-Only tidak diizinkan menolak penawaran.');
        $quotation = $this->findOwnQuotation($id);
        if (!$quotation || $quotation->approval_status !== 'pending') return;

        $quotation->update([
            'approval_status' => 'rejected',
            'status'          => 'rejected',
            'approved_at'     => now(),
            'approved_by'     => Auth::user()->name,
            'approval_ip'     => request()->ip(),
        ]);

        session()->flash('info', 'Penawaran ' . $quotation->quotation_number . ' telah ditolak.');
    }

    public function openUpload(int $id)
    {
        abort_unless(Auth::user()?->canEditCustomerPortal(), 403, 'Akun View-Only tidak diizinkan mengunggah dokumen penawaran.');
        $quotation = $this->findOwnQuotation($id);
        if (!$quotation || $quotation->approval_status !== 'approved') return;

        $this->uploadQuotationId = $id;
        $this->signedDocument = null;
    }

    public function cancelUpload()
    {
        $this->uploadQuotationId = null;
        $this->signedDocument = null;
    }

    public function uploadSignedDocument()
    {
        abort_unless(Auth::user()?->canEditCustomerPortal(), 403, 'Akun View-Only tidak diizinkan mengunggah dokumen penawaran.');

        $this->validate([
            'signedDocument' => 'required|file|mimes:pdf|max:5120', // 5 MB max
        ], [
            'signedDocument.required' => 'Pilih file PDF terlebih dahulu.',
            'signedDocument.mimes'    => 'File harus berformat PDF.',
            'signedDocument.max'      => 'Ukuran file maksimal 5 MB.',
        ]);

        $quotation = $this->findOwnQuotation((int) $this->uploadQuotationId);
        if (!$quotation || $quotation->approval_status !== 'approved') {
            $this->cancelUpload();
            return;
        }

        // Delete old file if exists
        if ($quotation->signed_document_path) {
            Storage::disk('public')->delete($quotation->signed_document_path);
        }

        $path = $this->signedDocument->storeAs(
            'signed-quotations',
            'QT-' . $quotation->id . '-' . now()->format('YmdHis') . '.pdf',
            'public'
        );

        $quotation->update([
            'signed_document_path' => $path,
            'signed_document_at'   => now(),
        ]);

        try {
            $company = $quotation->manual_company ?? ($quotation->customer?->company_name ?? Auth::user()->name);
            $title = '📎 Dokumen TTD Diupload!';
            $body = "{$quotation->quotation_number} • {$company}";
            app(\App\Services\WebPushService::class)->sendToInternalStaff([
                'title'       => $title,
                'body'        => $body,
                'url'         => '/admin/quotations',
                'tag'         => 'm2b-qt-signed-' . $quotation->id,
                'badge_count' => 1,
            ]);
            app(\App\Services\TelegramAlertService::class)->sendInternalAlert($title, $body, '/admin/quotations');
        } catch (\Throwable) {
        }

        $this->cancelUpload();
        session()->flash('success', 'Dokumen berhasil diupload. Tim M2B akan segera memverifikasi.');
    }

    private function findOwnQuotation(int $id): ?Quotation
    {
        $customerId = Auth::user()?->getCustomerId();
        if (!$customerId) return null;

        return Quotation::where('id', $id)
            ->where('customer_id', $customerId)
            ->first();
    }

    public function render()
    {
        $customerId = Auth::user()?->getCustomerId();

        $quotations = Quotation::where('customer_id', $customerId ?? 0)
            ->when($this->filterStatus, function ($q) {
                if ($this->filterStatus === 'expired') {
                    $q->where('valid_until', '<', now())->where('status', '!=', 'accepted');
                } else {
                    $q->where('status', $this->filterStatus);
                }
            })
            ->with('items')
            ->orderByDesc('created_at')
            ->paginate(10);

        return view('livewire.customer.quotation-list', compact('quotations'))
            ->layout('layouts.customer', ['header' => 'Penawaran Saya']);
    }
}
