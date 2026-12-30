<?php

namespace App\Livewire\Admin;

use App\Models\MoraLeadNotification;
use App\Models\User;
use App\Models\WaDevice;
use App\Models\WaMessage;
use App\Services\WhatsAppCloudService;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

class MoraLeadManager extends Component
{
    use WithPagination;
    use WithFileUploads;

    public string $filter = 'all';
    public string $filterPic = ''; // '' | 'unassigned' | 'mine' | user_id
    public string $filterDevice = ''; // '' | wa_device_id
    public string $search = '';

    // View Switcher & Sales KPI / Bonus Evaluator (Khusus Direktur / Admin / Manager)
    public string $activeView = 'inbox'; // 'inbox' | 'kpi'
    public string $kpiMonth = '';        // 'YYYY-MM' atau 'all'
    public int $bonusPerQualified = 25000;
    public int $bonusPerWon = 150000;
    public float $bonusPercentDeal = 1.0;
    public int $bonusSlaFast = 100000;

    // Stats
    public int $totalNew;
    public int $totalHot;
    public int $totalUnread;
    public int $totalFollowUp;
    public float $potentialPipeline;

    // Active Lead Detail ID
    public $selectedLeadId = null;
    public int $chatMessageLimit = 40;

    // Lead Update Fields
    public string $leadName = '';
    public string $leadCompany = '';
    public string $leadStatus = 'new';
    public $leadAssignedTo = null;
    public string $leadFollowUpAt = '';
    public string $leadDealValue = '';
    public string $newNoteText = '';

    // WhatsApp Templates & Shared Inbox
    public string $selectedTemplateKey = '';
    public string $whatsappUrl = '';
    public string $waReplyText = '';
    public ?int $replyToMessageId = null;
    public ?array $replyToPreview = null;
    public ?int $forwardMessageId = null;
    public string $forwardSearch = '';
    public $waAttachment = null;
    public $waImportFile = null;
    public bool $waCloudConfigured = false;

    // Multi-Number WA Device Manager Modal (1 Kantor + 7 Marketing)
    public bool $showDevicesModal = false;
    public ?int $editingDeviceId = null;
    public string $deviceLabel = '';
    public string $devicePhone = '';
    public string $devicePhoneNumberId = '';
    public $deviceUserId = '';
    public bool $deviceIsPrimary = false;
    public bool $deviceIsActive = true;

    // Manual Lead Form Fields
    public bool $showCreateModal = false;
    public string $newLeadName = '';
    public string $newLeadCompany = '';
    public string $newLeadPhone = '';
    public string $newLeadEmail = '';
    public string $newLeadScore = 'cold';
    public string $newLeadService = 'other';
    public string $newLeadSummary = '';
    public string $newLeadDealValue = '';

    protected $queryString = ['filter', 'search', 'filterPic', 'filterDevice'];

    public function updatingFilterPic(): void { $this->resetPage(); }
    public function updatingFilterDevice(): void { $this->resetPage(); }

    public function canManageDevices(): bool
    {
        $user = auth()->user();
        return $user && (
            $user->isAdminLevel()
            || $user->hasRole(['super_admin', 'director', 'admin', 'manager'])
        );
    }

    public function openDevicesModal(): void
    {
        abort_unless($this->canManageDevices(), 403, 'Hanya Admin/Manager/Direktur yang dapat mengelola nomor WA.');
        $this->resetDeviceForm();
        $this->showDevicesModal = true;
    }

    public function resetDeviceForm(): void
    {
        $this->resetValidation();
        $this->editingDeviceId = null;
        $this->deviceLabel = '';
        $this->devicePhone = '';
        $this->devicePhoneNumberId = '';
        $this->deviceUserId = '';
        $this->deviceIsPrimary = false;
    }

    public function editDevice(int $id): void
    {
        abort_unless($this->canManageDevices(), 403);
        $device = WaDevice::findOrFail($id);
        $this->editingDeviceId = $device->id;
        $this->deviceLabel = $device->label;
        $this->devicePhone = $device->phone_number;
        $this->devicePhoneNumberId = $device->phone_number_id;
        $this->deviceUserId = $device->user_id ? (string) $device->user_id : '';
        $this->deviceIsPrimary = (bool) $device->is_primary;
    }

    public function saveDevice(): void
    {
        abort_unless($this->canManageDevices(), 403);
        $uniqueRule = 'unique:wa_devices,phone_number_id' . ($this->editingDeviceId ? ',' . $this->editingDeviceId : '');

        $this->validate([
            'deviceLabel'         => 'required|string|max:120',
            'devicePhone'         => 'required|string|max:30',
            'devicePhoneNumberId' => ['required', 'string', 'max:80', $uniqueRule],
            'deviceUserId'        => 'nullable|exists:users,id',
        ], [
            'devicePhoneNumberId.unique' => 'Phone Number ID Meta ini sudah terdaftar di perangkat lain.',
        ]);

        $waService = app(WhatsAppCloudService::class);
        $normalizedPhone = $waService->normalizePhone($this->devicePhone);

        if ($this->deviceIsPrimary) {
            WaDevice::where('is_primary', true)->update(['is_primary' => false]);
        }

        $payload = [
            'label'           => trim($this->deviceLabel),
            'phone_number'    => $normalizedPhone ?: trim($this->devicePhone),
            'phone_number_id' => trim($this->devicePhoneNumberId),
            'user_id'         => $this->deviceUserId ?: null,
            'is_primary'      => $this->deviceIsPrimary,
            'is_active'       => true,
        ];

        if ($this->editingDeviceId) {
            WaDevice::whereKey($this->editingDeviceId)->update($payload);
            session()->flash('message', 'Perangkat WA berhasil diperbarui.');
        } else {
            WaDevice::create($payload);
            session()->flash('message', 'Perangkat WA baru berhasil didaftarkan.');
        }

        $this->waCloudConfigured = $waService->isConfigured();
        $this->resetDeviceForm();
    }

    public function toggleDeviceActive(int $id): void
    {
        abort_unless($this->canManageDevices(), 403);
        $device = WaDevice::findOrFail($id);
        $device->update(['is_active' => !$device->is_active]);
        $this->waCloudConfigured = app(WhatsAppCloudService::class)->isConfigured();
    }

    public function deleteDevice(int $id): void
    {
        abort_unless($this->canManageDevices(), 403);
        WaDevice::whereKey($id)->delete();
        $this->waCloudConfigured = app(WhatsAppCloudService::class)->isConfigured();
        session()->flash('message', 'Perangkat WA dihapus dari daftar.');
    }

    protected function canAccessLeads(): bool
    {
        $user = auth()->user();
        return $user && $user->isAdmin();
    }

    public function mount(): void
    {
        abort_unless($this->canAccessLeads(), 403, 'Anda tidak memiliki akses ke modul leads.');
        $this->waCloudConfigured = app(WhatsAppCloudService::class)->isConfigured();
        $this->kpiMonth = now()->format('Y-m');
        $this->refreshStats();

        $requestedLeadId = (int) request()->query('lead', 0);
        if ($requestedLeadId > 0 && MoraLeadNotification::whereKey($requestedLeadId)->exists()) {
            $this->selectLead($requestedLeadId);
        }
    }

    public function refreshStats(): void
    {
        $this->totalNew = MoraLeadNotification::where('status', 'new')->count();
        $this->totalHot = MoraLeadNotification::where('score', 'hot')->count();
        $this->totalUnread = MoraLeadNotification::whereNull('read_at')->count();
        $this->totalFollowUp = MoraLeadNotification::whereNotNull('follow_up_at')
            ->whereNotIn('status', ['won', 'lost'])
            ->count();
        
        $this->potentialPipeline = MoraLeadNotification::whereNotIn('status', ['won', 'lost'])
            ->sum('deal_value') ?? 0;
    }

    public function loadOlderMessages(): void
    {
        $this->chatMessageLimit = min(240, $this->chatMessageLimit + 40);
    }

    public function setFilter(string $filter): void
    {
        $this->filter = $filter;
        $this->resetPage();
    }

    public function selectLead($id): void
    {
        $this->selectedLeadId = $id;
        $this->chatMessageLimit = 40;
        $lead = MoraLeadNotification::find($id);

        if ($lead) {
            if ($lead->isUnread()) {
                $lead->markRead();
                $this->refreshStats();
            }

            $this->leadName = (string) ($lead->name ?? '');
            $this->leadCompany = (string) ($lead->company ?? '');
            $this->leadStatus = $lead->status ?? 'new';
            $this->leadAssignedTo = $lead->assigned_to;
            $this->leadFollowUpAt = $lead->follow_up_at ? $lead->follow_up_at->format('Y-m-d\TH:i') : '';
            $this->leadDealValue = $lead->deal_value ? (float)$lead->deal_value : '';
            $this->newNoteText = '';
            $this->selectedTemplateKey = '';
            $this->waReplyText = '';
            $this->replyToMessageId = null;
            $this->replyToPreview = null;
            $this->whatsappUrl = $lead->waUrl();
        }
    }

    public function closeDetail(): void
    {
        $this->selectedLeadId = null;
    }

    public function updatedSelectedTemplateKey($value): void
    {
        $lead = MoraLeadNotification::find($this->selectedLeadId);
        if (!$lead || !$value) {
            $this->whatsappUrl = $lead ? $lead->waUrl() : '';
            return;
        }

        $templates = MoraLeadNotification::getWaTemplates($lead->name, $lead->serviceLabel() ?? '');
        $message = $templates[$value] ?? '';
        $this->waReplyText = $message;

        $phone = preg_replace('/[^0-9]/', '', $lead->phone);
        $phone = preg_replace('/^0/', '62', $phone);

        $this->whatsappUrl = "https://wa.me/{$phone}?text=" . urlencode($message);
    }

    /**
     * 1-Klik Ambil/Claim Lead oleh staf yang sedang login (anti-tabrakan antar staf).
     */
    public function claimLead(?int $id = null): void
    {
        $targetId = $id ?? $this->selectedLeadId;
        if (!$targetId) {
            return;
        }

        $lead = MoraLeadNotification::find($targetId);
        if (!$lead) {
            return;
        }

        $notes = $lead->sales_notes ?? [];
        $notes[] = [
            'date' => now()->toIso8601String(),
            'user' => auth()->user()?->name ?? 'Staf M2B',
            'text' => 'Lead diambil (Claim) untuk ditindaklanjuti.',
        ];

        $lead->update([
            'assigned_to' => auth()->id(),
            'read_at'     => $lead->read_at ?? now(),
            'sales_notes' => $notes,
        ]);

        $this->refreshStats();
        $this->selectLead($lead->id);
        session()->flash('message', 'Lead berhasil diambil atas nama ' . (auth()->user()?->name ?? 'Anda') . '.');
    }

    public function removeWaAttachment(): void
    {
        $this->waAttachment = null;
    }

    public function importWaChatHistory(): void
    {
        if (!$this->selectedLeadId) {
            return;
        }

        $this->validate([
            'waImportFile' => 'required|file|max:5120|mimes:txt',
        ], [
            'waImportFile.required' => 'Pilih file .txt hasil Export Chat WhatsApp terlebih dahulu.',
            'waImportFile.mimes'    => 'Format file harus .txt hasil Export Chat WhatsApp.',
            'waImportFile.max'      => 'Ukuran file maksimal 5MB.',
        ]);

        $lead = MoraLeadNotification::find($this->selectedLeadId);
        if (!$lead || !$lead->hasValidPhone()) {
            session()->flash('error', 'Lead ini tidak memiliki nomor WhatsApp yang valid.');
            return;
        }

        $content = file_get_contents($this->waImportFile->getRealPath());
        $count = app(WhatsAppCloudService::class)->importWhatsAppTxt($lead, (string) $content);
        $this->waImportFile = null;

        $this->selectLead($lead->id);
        if ($count > 0) {
            session()->flash('message', "Berhasil mengimpor {$count} pesan lama dari Export Chat WA HP.");
        } else {
            session()->flash('message', 'Tidak ada pesan baru yang diimpor (sudah pernah diimpor atau format tidak cocok).');
        }
    }

    /**
     * Kirim balasan WhatsApp (teks dan/atau lampiran gambar/dokumen) langsung dari Shared Inbox MORA Leads.
     */
    public function startReplyTo(int $messageId): void
    {
        $msg = WaMessage::find($messageId);
        if (!$msg || $msg->mora_lead_id !== $this->selectedLeadId) {
            return;
        }
        $this->replyToMessageId = $msg->id;
        $this->replyToPreview = [
            'sender'  => $msg->sender_name ?: ($msg->isInbound() ? ($msg->lead?->name ?: 'Customer') : 'Tim M2B'),
            'snippet' => \Illuminate\Support\Str::limit(trim((string) ($msg->body ?: ('[' . ucfirst((string) $msg->message_type) . ']'))), 110),
        ];
    }

    public function cancelReplyTo(): void
    {
        $this->replyToMessageId = null;
        $this->replyToPreview = null;
    }

    public function openForwardModal(int $messageId): void
    {
        $msg = WaMessage::find($messageId);
        if (!$msg) {
            return;
        }
        $this->forwardMessageId = $msg->id;
        $this->forwardSearch = '';
    }

    public function closeForwardModal(): void
    {
        $this->forwardMessageId = null;
        $this->forwardSearch = '';
    }

    public function getForwardTargetsProperty()
    {
        if (!$this->forwardMessageId) {
            return collect();
        }
        $q = MoraLeadNotification::query()
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->orderByDesc('last_wa_message_at');

        if (trim($this->forwardSearch) !== '') {
            $term = trim($this->forwardSearch);
            $q->where(function ($sub) use ($term) {
                $sub->where('name', 'like', "%{$term}%")
                    ->orWhere('phone', 'like', "%{$term}%")
                    ->orWhere('company', 'like', "%{$term}%");
            });
        }

        return $q->limit(20)->get(['id', 'name', 'phone', 'company']);
    }

    public function forwardToLead(int $targetLeadId): void
    {
        if (!$this->forwardMessageId) {
            return;
        }
        $source = WaMessage::with('lead')->find($this->forwardMessageId);
        $target = MoraLeadNotification::find($targetLeadId);
        if (!$source || !$target || !$target->hasValidPhone()) {
            session()->flash('error', 'Pesan atau kontak tujuan tidak valid.');
            return;
        }

        try {
            $msg = app(WhatsAppCloudService::class)->forwardMessage($source, $target, auth()->id());
            if ($msg->status === 'failed') {
                session()->flash('error', 'Gagal meneruskan pesan: ' . ($msg->error_message ?? 'Unknown error'));
            } else {
                session()->flash('message', '↪️ Pesan berhasil diteruskan ke ' . $target->name . '.');
            }
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal meneruskan pesan: ' . $e->getMessage());
        }

        $this->closeForwardModal();
        $this->refreshStats();
    }

    public function sendWaSticker(string $slug): void
    {
        if (!$this->selectedLeadId) {
            return;
        }
        $cleanSlug = preg_replace('/[^a-z0-9\-]/', '', strtolower(trim($slug)));
        $absPath = public_path("stickers/m2b/{$cleanSlug}.webp");
        if ($cleanSlug === '' || !file_exists($absPath)) {
            session()->flash('error', 'Stiker tidak ditemukan.');
            return;
        }

        $lead = MoraLeadNotification::find($this->selectedLeadId);
        if (!$lead || !$lead->hasValidPhone()) {
            session()->flash('error', 'Lead ini tidak memiliki nomor WhatsApp yang valid.');
            return;
        }

        $waService = app(WhatsAppCloudService::class);
        if (!$waService->isConfigured()) {
            session()->flash('error', 'WhatsApp Cloud API belum aktif.');
            return;
        }

        $publicUrl = asset("stickers/m2b/{$cleanSlug}.webp");
        $msg = $waService->sendMedia(
            $lead->phone,
            'sticker',
            $publicUrl,
            '',
            "{$cleanSlug}.webp",
            'image/webp',
            $lead,
            auth()->id()
        );

        if ($msg->status === 'failed') {
            session()->flash('error', 'Gagal mengirim stiker: ' . ($msg->error_message ?? 'Unknown error'));
        } else {
            session()->flash('message', '🎭 Stiker M2B terkirim ke ' . $lead->name . '.');
        }

        $this->refreshStats();
        $this->selectLead($lead->id);
    }

    public function getSavedStickersProperty(): array
    {
        try {
            $files = \Illuminate\Support\Facades\Storage::disk('public')->files('wa-stickers');
            $items = [];
            foreach ($files as $f) {
                if (!str_ends_with(strtolower($f), '.webp')) {
                    continue;
                }
                $name = basename($f);
                $items[] = [
                    'filename' => $name,
                    'url'      => asset('storage/' . $f),
                    'mtime'    => \Illuminate\Support\Facades\Storage::disk('public')->lastModified($f),
                ];
            }
            usort($items, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);
            return $items;
        } catch (\Throwable) {
            return [];
        }
    }

    public function saveStickerFromMessage(int $messageId): void
    {
        $msg = WaMessage::find($messageId);
        if (!$msg || empty($msg->media_url)) {
            session()->flash('error', 'Stiker tidak ditemukan.');
            return;
        }

        if ($this->persistStickerUrl((string) $msg->media_url)) {
            session()->flash('message', '⭐ Stiker disimpan ke koleksi! Cek di tab 🎭 Stiker M2B.');
        } else {
            session()->flash('error', 'Gagal menyimpan stiker dari server media.');
        }
    }

    public function importStickersFromHistory(): void
    {
        $msgs = WaMessage::where('message_type', 'sticker')
            ->whereNotNull('media_url')
            ->where('media_url', '!=', '')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'media_url']);

        $saved = 0;
        foreach ($msgs as $m) {
            if ($this->persistStickerUrl((string) $m->media_url)) {
                $saved++;
            }
        }

        session()->flash('message', $saved > 0
            ? "⭐ {$saved} stiker dari riwayat chat berhasil dimasukkan ke koleksi."
            : 'Belum ada stiker baru ditemukan di riwayat chat.');
    }

    public function sendSavedSticker(string $filename): void
    {
        if (!$this->selectedLeadId) {
            return;
        }
        $safeName = basename(trim($filename));
        if (!preg_match('/^[a-zA-Z0-9_\-\.]+\.webp$/', $safeName) || !\Illuminate\Support\Facades\Storage::disk('public')->exists('wa-stickers/' . $safeName)) {
            session()->flash('error', 'File stiker tersimpan tidak ditemukan.');
            return;
        }

        $lead = MoraLeadNotification::find($this->selectedLeadId);
        if (!$lead || !$lead->hasValidPhone()) {
            session()->flash('error', 'Lead ini tidak memiliki nomor WhatsApp yang valid.');
            return;
        }

        $waService = app(WhatsAppCloudService::class);
        if (!$waService->isConfigured()) {
            session()->flash('error', 'WhatsApp Cloud API belum aktif.');
            return;
        }

        $msg = $waService->sendMedia(
            $lead->phone,
            'sticker',
            asset('storage/wa-stickers/' . $safeName),
            '',
            $safeName,
            'image/webp',
            $lead,
            auth()->id()
        );

        if ($msg->status === 'failed') {
            session()->flash('error', 'Gagal mengirim stiker: ' . ($msg->error_message ?? 'Unknown error'));
        } else {
            session()->flash('message', '🎭 Stiker terkirim ke ' . $lead->name . '.');
        }

        $this->refreshStats();
        $this->selectLead($lead->id);
    }

    public function deleteSavedSticker(string $filename): void
    {
        $safeName = basename(trim($filename));
        if (preg_match('/^[a-zA-Z0-9_\-\.]+\.webp$/', $safeName)) {
            \Illuminate\Support\Facades\Storage::disk('public')->delete('wa-stickers/' . $safeName);
            session()->flash('message', 'Stiker dihapus dari koleksi.');
        }
    }

    protected function persistStickerUrl(string $rawUrl): bool
    {
        $rawUrl = trim($rawUrl);
        if ($rawUrl === '' || str_contains($rawUrl, '/stickers/m2b/')) {
            return false;
        }

        try {
            $body = null;
            if (str_starts_with($rawUrl, '/storage/')) {
                $rel = ltrim(substr($rawUrl, strlen('/storage/')), '/');
                if (\Illuminate\Support\Facades\Storage::disk('public')->exists($rel)) {
                    $body = \Illuminate\Support\Facades\Storage::disk('public')->get($rel);
                }
            } else {
                $host = strtolower((string) parse_url($rawUrl, PHP_URL_HOST));
                if (!in_array($host, ['chat.api.co.id', 'api.co.id', 'use.api.co.id', 'portal.m2b.co.id'], true)) {
                    return false;
                }
                $resp = \Illuminate\Support\Facades\Http::timeout(15)->get($rawUrl);
                if (!$resp->successful() || strlen($resp->body()) < 100) {
                    return false;
                }
                $body = $resp->body();
            }

            if (!$body) {
                return false;
            }

            $hash = substr(sha1($body), 0, 14);
            $targetPath = "wa-stickers/st-{$hash}.webp";
            if (!\Illuminate\Support\Facades\Storage::disk('public')->exists($targetPath)) {
                \Illuminate\Support\Facades\Storage::disk('public')->put($targetPath, $body);
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public function sendWaReply(): void
    {
        if (!$this->selectedLeadId) {
            return;
        }

        $this->validate([
            'waReplyText'  => $this->waAttachment ? 'nullable|string|max:2000' : 'required|string|max:2000',
            'waAttachment' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,zip,ogg,webm,mp3,m4a,wav,mp4',
        ], [
            'waReplyText.required' => 'Tulis pesan balasan atau pilih lampiran terlebih dahulu.',
            'waAttachment.max'     => 'Ukuran lampiran maksimal 10MB.',
            'waAttachment.mimes'   => 'Lampiran harus berupa gambar, audio voice note, PDF, Office, atau ZIP.',
        ]);

        $lead = MoraLeadNotification::find($this->selectedLeadId);
        if (!$lead || !$lead->hasValidPhone()) {
            session()->flash('error', 'Lead ini tidak memiliki nomor WhatsApp yang valid.');
            return;
        }

        $waService = app(WhatsAppCloudService::class);
        $text = trim($this->waReplyText);

        if ($waService->isConfigured()) {
            if ($this->waAttachment) {
                $mime = (string) $this->waAttachment->getMimeType();
                $origName = (string) $this->waAttachment->getClientOriginalName();
                $storedPath = $this->waAttachment->store('wa-attachments', 'public');
                $publicUrl = asset('storage/' . $storedPath);
                $mediaType = str_starts_with($mime, 'image/')
                    ? 'image'
                    : (str_starts_with($mime, 'audio/') || str_contains(strtolower($origName), 'voicenote') ? 'audio' : 'document');

                $msg = $waService->sendMedia(
                    $lead->phone,
                    $mediaType,
                    $publicUrl,
                    $text,
                    $origName,
                    $mime,
                    $lead,
                    auth()->id()
                );
            } else {
                $replyTarget = $this->replyToMessageId ? WaMessage::find($this->replyToMessageId) : null;
                $msg = $waService->sendText($lead->phone, $text, $lead, auth()->id(), null, $replyTarget);
            }

            if ($msg->status === 'failed') {
                session()->flash('error', 'Gagal mengirim via WhatsApp API: ' . ($msg->error_message ?? 'Unknown error'));
            } else {
                $this->waReplyText = '';
                $this->waAttachment = null;
                $this->selectedTemplateKey = '';
                $this->cancelReplyTo();
                session()->flash('message', 'Pesan terkirim via WhatsApp Resmi M2B.');
            }
        } else {
            // Mode transisi (sebelum Meta Cloud API aktif): tetap catat ke Shared Inbox & SLA, lalu buka wa.me
            $normalized = $waService->normalizePhone($lead->phone);
            WaMessage::create([
                'mora_lead_id' => $lead->id,
                'wa_phone'     => $normalized,
                'sender_name'  => auth()->user()?->name ?? 'Tim M2B',
                'direction'    => WaMessage::DIRECTION_OUTBOUND,
                'origin'       => WaMessage::ORIGIN_PORTAL_MANUAL,
                'message_type' => 'text',
                'body'         => $text,
                'status'       => 'sent',
                'sent_by'      => auth()->id(),
                'wa_timestamp' => now(),
            ]);

            $updates = ['last_wa_message_at' => now()];
            if (!$lead->first_responded_at) {
                $updates['first_responded_at'] = now();
            }
            if ($lead->status === 'new') {
                $updates['status'] = 'contacted';
            }
            if (!$lead->assigned_to) {
                $updates['assigned_to'] = auth()->id();
            }
            $lead->update($updates);

            $waLink = "https://wa.me/{$normalized}?text=" . urlencode($text);
            $this->waReplyText = '';
            $this->selectedTemplateKey = '';
            $this->dispatch('open-wa-url', url: $waLink);
            session()->flash('message', 'Pesan dicatat di log MORA Leads & siap dikirim via WhatsApp.');
        }

        $this->refreshStats();
        $this->selectLead($lead->id);
    }

    public function saveLeadUpdate(): void
    {
        if (!$this->selectedLeadId) return;

        $lead = MoraLeadNotification::find($this->selectedLeadId);
        if (!$lead) return;

        $data = [
            'name' => trim($this->leadName) !== '' ? trim($this->leadName) : $lead->name,
            'company' => trim($this->leadCompany) !== '' ? trim($this->leadCompany) : null,
            'status' => $this->leadStatus,
            'assigned_to' => $this->leadAssignedTo ?: null,
            'follow_up_at' => $this->leadFollowUpAt ?: null,
            'deal_value' => $this->leadDealValue ?: null,
        ];

        // Append note if entered
        if (trim($this->newNoteText) !== '') {
            $notes = $lead->sales_notes ?? [];
            $notes[] = [
                'date' => now()->toIso8601String(),
                'user' => auth()->user()?->name ?? 'Sales Rep',
                'text' => trim($this->newNoteText)
            ];
            $data['sales_notes'] = $notes;
            $this->newNoteText = '';
        }

        $lead->update($data);
        $this->refreshStats();

        // Refresh selected lead info
        $this->selectLead($this->selectedLeadId);

        session()->flash('message', 'Lead updated successfully.');
    }

    /**
     * Follow-up via email untuk lead tanpa nomor HP valid (mis. signup portal
     * via Google). Mengirim email onboarding minta rencana + nomor WhatsApp.
     */
    public function sendFollowupEmail(): void
    {
        if (! $this->selectedLeadId) return;

        $lead = MoraLeadNotification::find($this->selectedLeadId);
        if (! $lead) return;

        if (empty($lead->email) || ! filter_var($lead->email, FILTER_VALIDATE_EMAIL)) {
            session()->flash('error', 'Lead ini tidak punya email yang valid untuk follow-up.');
            return;
        }

        try {
            \Mail::to($lead->email)->send(new \App\Mail\LeadFollowupMail($lead));
        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal mengirim email: ' . $e->getMessage());
            return;
        }

        // Catat di jurnal interaksi sales + tandai dihubungi
        $notes = $lead->sales_notes ?? [];
        $notes[] = [
            'date' => now()->toIso8601String(),
            'user' => auth()->user()?->name ?? 'System',
            'text' => 'Email follow-up dikirim ke ' . $lead->email . ' (minta rencana + nomor WhatsApp).',
        ];
        $lead->update([
            'sales_notes' => $notes,
            'status' => $lead->status === 'new' ? 'contacted' : $lead->status,
            'read_at' => $lead->read_at ?? now(),
        ]);

        $this->selectLead($this->selectedLeadId);
        $this->refreshStats();
        session()->flash('message', 'Email follow-up berhasil dikirim ke ' . $lead->email . '.');
    }

    public function markRead(int $id): void
    {
        MoraLeadNotification::find($id)?->markRead();
        $this->refreshStats();
        if ($this->selectedLeadId === $id) {
            $this->selectLead($id);
        }
    }

    public function markAllRead(): void
    {
        MoraLeadNotification::whereNull('read_at')->update(['read_at' => now()]);
        $this->refreshStats();
        if ($this->selectedLeadId) {
            $this->selectLead($this->selectedLeadId);
        }
    }

    public function openCreateModal(): void
    {
        $this->resetManualFields();
        $this->showCreateModal = true;
    }

    public function closeCreateModal(): void
    {
        $this->showCreateModal = false;
    }

    private function resetManualFields(): void
    {
        $this->newLeadName = '';
        $this->newLeadCompany = '';
        $this->newLeadPhone = '';
        $this->newLeadEmail = '';
        $this->newLeadScore = 'cold';
        $this->newLeadService = 'other';
        $this->newLeadSummary = '';
        $this->newLeadDealValue = '';
    }

    public function createManualLead(): void
    {
        $this->validate([
            'newLeadName' => 'required|string|max:100',
            'newLeadPhone' => 'required|string|max:20',
            'newLeadEmail' => 'nullable|email|max:100',
            'newLeadCompany' => 'nullable|string|max:100',
            'newLeadService' => 'required|string|max:30',
            'newLeadScore' => 'required|string|in:hot,warm,cold',
            'newLeadDealValue' => 'nullable|numeric|min:0',
        ]);

        $lead = MoraLeadNotification::create([
            'name' => $this->newLeadName,
            'phone' => $this->newLeadPhone,
            'email' => $this->newLeadEmail ?: null,
            'company' => $this->newLeadCompany ?: null,
            'source' => 'manual',
            'score' => $this->newLeadScore,
            'service_interest' => $this->newLeadService,
            'summary' => $this->newLeadSummary ?: null,
            'deal_value' => $this->newLeadDealValue ?: null,
            'status' => 'new',
            'read_at' => now(), // Manual entries are read by default
            'assigned_to' => auth()->id(),
            'sales_notes' => [
                [
                    'date' => now()->toIso8601String(),
                    'user' => auth()->user()?->name ?? 'System',
                    'text' => 'Lead created manually.'
                ]
            ]
        ]);

        $this->showCreateModal = false;
        $this->refreshStats();
        $this->selectLead($lead->id);

        session()->flash('message', 'Manual lead created successfully.');
    }

    public function setActiveView(string $view): void
    {
        if ($view === 'kpi' && !$this->canViewKpi()) {
            return;
        }
        $this->activeView = in_array($view, ['inbox', 'kpi'], true) ? $view : 'inbox';
    }

    public function canViewKpi(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }
        $roles = is_array($user->roles ?? null) ? $user->roles : [];
        return in_array($user->role, ['admin', 'super_admin', 'director'], true)
            || !empty(array_intersect($roles, ['admin', 'super_admin', 'director']));
    }

    /**
     * Hitung KPI 3-Tahap (Awal 25% · Pertengahan 30% · Akhir 45%) & Estimasi Bonus per PIC.
     */
    public function computeSalesKpi(): array
    {
        $agents = User::query()
            ->whereNotIn('role', ['customer', 'auditor', 'konsultan_pajak'])
            ->orderBy('name')
            ->get(['id', 'name', 'role']);

        $leadQuery = MoraLeadNotification::query();
        $msgQuery = WaMessage::query()->where('direction', WaMessage::DIRECTION_OUTBOUND)->whereNotNull('sent_by');

        if ($this->kpiMonth !== '' && $this->kpiMonth !== 'all' && preg_match('/^\d{4}-\d{2}$/', $this->kpiMonth)) {
            $start = \Carbon\Carbon::createFromFormat('Y-m', $this->kpiMonth)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $leadQuery->whereBetween('created_at', [$start, $end]);
            $msgQuery->whereBetween('created_at', [$start, $end]);
        }

        $periodLeads = $leadQuery->get();
        $replyCountsByUser = $msgQuery->selectRaw('sent_by, COUNT(*) as c')
            ->groupBy('sent_by')
            ->pluck('c', 'sent_by');

        $rows = [];
        $inactiveAgents = [];
        $totalEstimatedBonus = 0;
        $totalWonValue = 0;
        $totalWonDeals = 0;

        foreach ($agents as $agent) {
            $myLeads = $periodLeads->where('assigned_to', $agent->id);
            $totalLeads = $myLeads->count();
            $waReplies = (int) ($replyCountsByUser[$agent->id] ?? 0);

            // Tahap 1: Awal (Speed & Activity)
            $responseMins = $myLeads
                ->filter(fn ($l) => $l->first_responded_at !== null)
                ->map(fn ($l) => max(0, $l->created_at->diffInMinutes($l->first_responded_at)));
            $avgResponseMin = $responseMins->isNotEmpty() ? (int) round($responseMins->avg()) : null;

            $slaBreach = $myLeads->filter(fn ($l) => $l->isSlaOverdue())->count();
            $respondedCount = $myLeads->filter(fn ($l) => $l->first_responded_at !== null || $l->status !== 'new')->count();

            $stage1Score = 0;
            if ($totalLeads > 0 || $waReplies > 0) {
                $activityPts = min(10, $totalLeads * 2 + min(4, $waReplies));
                $speedPts = match (true) {
                    $avgResponseMin === null => ($respondedCount > 0 ? 8 : 0),
                    $avgResponseMin <= 15    => 15,
                    $avgResponseMin <= 60    => 12,
                    $avgResponseMin <= 240   => 8,
                    default                  => 4,
                };
                $penalty = min(10, $slaBreach * 4);
                $stage1Score = max(0, min(25, $activityPts + $speedPts - $penalty));
            }

            // Tahap 2: Pertengahan (Qualified / Negosiasi / Follow-Up)
            $midStageCount = $myLeads->whereIn('status', ['qualified', 'negotiating', 'won'])->count();
            $activeFollowups = $myLeads->filter(fn ($l) => $l->follow_up_at !== null && !in_array($l->status, ['won', 'lost'], true))->count();
            $stage2Score = $totalLeads > 0
                ? min(30, (int) round(($midStageCount / max(1, $totalLeads)) * 24) + min(6, $activeFollowups * 2))
                : 0;

            // Tahap 3: Akhir (Won Deal & Revenue)
            $wonLeads = $myLeads->where('status', 'won');
            $wonCount = $wonLeads->count();
            $wonValue = (float) $wonLeads->sum('deal_value');
            $conversionRate = $totalLeads > 0 ? round(($wonCount / $totalLeads) * 100, 1) : 0.0;
            $stage3Score = $wonCount > 0
                ? min(45, (int) round(min(100, $conversionRate * 2) * 0.30) + min(15, $wonCount * 5))
                : 0;

            $kpiScore = $stage1Score + $stage2Score + $stage3Score;

            // Estimasi Bonus Fleksibel
            $qualBonus = $midStageCount * max(0, $this->bonusPerQualified);
            $wonFlatBonus = $wonCount * max(0, $this->bonusPerWon);
            $wonPctBonus = (int) round($wonValue * (max(0, $this->bonusPercentDeal) / 100));
            $slaFastBonus = ($totalLeads > 0 && $slaBreach === 0 && $avgResponseMin !== null && $avgResponseMin <= 30)
                ? max(0, $this->bonusSlaFast)
                : 0;
            $estimatedBonus = $qualBonus + $wonFlatBonus + $wonPctBonus + $slaFastBonus;

            $isInactive = ($totalLeads === 0 && $waReplies === 0);
            if ($isInactive) {
                $inactiveAgents[] = $agent->name;
            }

            $totalEstimatedBonus += $estimatedBonus;
            $totalWonValue += $wonValue;
            $totalWonDeals += $wonCount;

            $rows[] = [
                'user_id'         => $agent->id,
                'name'            => $agent->name,
                'role'            => $agent->role,
                'total_leads'     => $totalLeads,
                'wa_replies'      => $waReplies,
                'avg_response_min'=> $avgResponseMin,
                'sla_breach'      => $slaBreach,
                'mid_stage_count' => $midStageCount,
                'active_followups'=> $activeFollowups,
                'won_count'       => $wonCount,
                'conversion_rate' => $conversionRate,
                'won_value'       => $wonValue,
                'stage1_score'    => $stage1Score,
                'stage2_score'    => $stage2Score,
                'stage3_score'    => $stage3Score,
                'kpi_score'       => $kpiScore,
                'sla_fast_bonus'  => $slaFastBonus,
                'estimated_bonus' => $estimatedBonus,
                'is_inactive'     => $isInactive,
            ];
        }

        usort($rows, fn ($a, $b) => [$b['kpi_score'], $b['won_count'], $b['total_leads'], $b['wa_replies']]
            <=> [$a['kpi_score'], $a['won_count'], $a['total_leads'], $a['wa_replies']]);

        return [
            'rows'                  => $rows,
            'inactive_agents'       => $inactiveAgents,
            'total_period_leads'    => $periodLeads->count(),
            'unassigned_period'     => $periodLeads->whereNull('assigned_to')->count(),
            'total_won_deals'       => $totalWonDeals,
            'total_won_value'       => $totalWonValue,
            'total_estimated_bonus' => $totalEstimatedBonus,
        ];
    }

    public function exportKpiCsv()
    {
        if (!$this->canViewKpi()) {
            abort(403);
        }

        $kpi = $this->computeSalesKpi();
        $periodLabel = $this->kpiMonth ?: 'all';

        $headers = [
            'Content-type'        => 'text/csv',
            'Content-Disposition' => "attachment; filename=m2b_sales_kpi_bonus_{$periodLabel}.csv",
            'Pragma'              => 'no-cache',
            'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
            'Expires'             => '0',
        ];

        $callback = function () use ($kpi) {
            $file = fopen('php://output', 'w');
            fputcsv($file, [
                'Rank', 'Nama PIC / Agent', 'Leads Diambil', 'Balasan WA', 'Rata-rata Respon (Menit)',
                'SLA Breach (>24j)', 'Qualified/Negosiasi', 'Won Deal', 'Conversion Rate (%)',
                'Deal Value Won (IDR)', 'Skor Tahap 1 (/25)', 'Skor Tahap 2 (/30)', 'Skor Tahap 3 (/45)',
                'Total Skor KPI (/100)', 'Estimasi Bonus (IDR)', 'Status Aktivitas',
            ]);

            foreach ($kpi['rows'] as $i => $r) {
                fputcsv($file, [
                    $i + 1,
                    $r['name'],
                    $r['total_leads'],
                    $r['wa_replies'],
                    $r['avg_response_min'] ?? '-',
                    $r['sla_breach'],
                    $r['mid_stage_count'],
                    $r['won_count'],
                    $r['conversion_rate'],
                    $r['won_value'],
                    $r['stage1_score'],
                    $r['stage2_score'],
                    $r['stage3_score'],
                    $r['kpi_score'],
                    $r['estimated_bonus'],
                    $r['is_inactive'] ? 'Tidak Pernah Merespon' : 'Aktif',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function syncWaConversations(): void
    {
        $count = app(WhatsAppCloudService::class)->syncConversationsFromApiCoId(30);
        $this->refreshStats();
        session()->flash('message', "Sinkronisasi selesai: {$count} percakapan & nama kontak WA diperbarui.");
    }

    public function exportCsv()
    {
        $query = MoraLeadNotification::query()
            ->when($this->search, fn($q) => $q->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                  ->orWhere('company', 'like', "%{$this->search}%")
                  ->orWhere('phone', 'like', "%{$this->search}%");
            }))
            ->when($this->filter !== 'all', function ($q) {
                if (in_array($this->filter, ['unread'])) {
                    $q->whereNull('read_at');
                } elseif (in_array($this->filter, ['hot', 'warm', 'cold'])) {
                    $q->where('score', $this->filter);
                } else {
                    $q->where('status', $this->filter);
                }
            })
            ->latest();

        $leads = $query->get();
        
        $headers = [
            "Content-type"        => "text/csv",
            "Content-Disposition" => "attachment; filename=mora_leads_export_" . date('Ymd_His') . ".csv",
            "Pragma"              => "no-cache",
            "Cache-Control"       => "must-revalidate, post-check=0, pre-check=0",
            "Expires"             => "0"
        ];
        
        $callback = function() use ($leads) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['ID', 'Nama', 'Perusahaan', 'Telepon', 'Email', 'Score', 'Sumber', 'Layanan', 'Deal Value (IDR)', 'Status', 'Follow Up', 'Tanggal Masuk']);
            
            foreach ($leads as $lead) {
                fputcsv($file, [
                    $lead->id,
                    $lead->name,
                    $lead->company,
                    $lead->phone,
                    $lead->email,
                    strtoupper($lead->score),
                    $lead->source === 'mora_chat' ? 'MORA Chat' : ($lead->source === 'manual' ? 'Manual' : ($lead->source === 'cs_form_whatsapp' ? 'CS WhatsApp' : ($lead->source === 'cs_form_telegram' ? 'CS Telegram' : 'CS Form'))),
                    $lead->serviceLabel() ?? '-',
                    $lead->deal_value ? (float)$lead->deal_value : 0,
                    $lead->stageLabel(),
                    $lead->follow_up_at ? $lead->follow_up_at->format('Y-m-d H:i') : '-',
                    $lead->created_at->format('Y-m-d H:i')
                ]);
            }
            fclose($file);
        };
        
        return response()->stream($callback, 200, $headers);
    }

    public function render()
    {
        $query = MoraLeadNotification::query()
            ->with(['assignee:id,name', 'waDevice:id,label,phone_number'])
            ->when($this->search, fn($q) => $q->where(function ($q) {
                $q->where('name', 'like', "%{$this->search}%")
                  ->orWhere('company', 'like', "%{$this->search}%")
                  ->orWhere('phone', 'like', "%{$this->search}%");
            }))
            ->when($this->filter !== 'all', function ($q) {
                if ($this->filter === 'whatsapp') {
                    $q->where(function ($w) {
                        $w->where('source', 'whatsapp_direct')
                          ->orWhereNotNull('last_wa_message_at');
                    });
                } elseif ($this->filter === 'unread') {
                    $q->whereNull('read_at');
                } elseif ($this->filter === 'followup') {
                    $q->whereNotNull('follow_up_at')->whereNotIn('status', ['won', 'lost']);
                } elseif (in_array($this->filter, ['hot', 'warm', 'cold'])) {
                    $q->where('score', $this->filter);
                } else {
                    $q->where('status', $this->filter);
                }
            })
            ->when($this->filterPic !== '', function ($q) {
                if ($this->filterPic === 'unassigned') {
                    $q->whereNull('assigned_to');
                } elseif ($this->filterPic === 'mine') {
                    $q->where('assigned_to', auth()->id());
                } else {
                    $q->where('assigned_to', $this->filterPic);
                }
            })
            ->when($this->filterDevice !== '', function ($q) {
                $q->where('wa_device_id', $this->filterDevice);
            })
            ->orderByRaw('COALESCE(last_wa_message_at, created_at) DESC');

        $leads = $query->withCount('waMessages')->paginate(15);
        $salesReps = User::orderBy('name')->get(['id', 'name', 'role', 'roles']);
        $selectedLead = $this->selectedLeadId
            ? MoraLeadNotification::with(['assignee', 'waDevice'])->withCount('waMessages')->find($this->selectedLeadId)
            : null;

        $totalChatMessages = 0;
        if ($selectedLead) {
            $totalChatMessages = (int) ($selectedLead->wa_messages_count ?? 0);
            $visibleMessages = $selectedLead->waMessages()
                ->with('sender')
                ->reorder()
                ->orderByDesc('wa_timestamp')
                ->orderByDesc('id')
                ->limit($this->chatMessageLimit)
                ->get()
                ->reverse()
                ->values();
            $selectedLead->setRelation('waMessages', $visibleMessages);
        }

        $waDevices = Schema::hasTable('wa_devices')
            ? WaDevice::with('user:id,name')->orderByDesc('is_primary')->orderBy('label')->get()
            : collect();

        $unassignedCount = MoraLeadNotification::whereNull('assigned_to')
            ->whereNotIn('status', ['won', 'lost'])
            ->count();

        $overdueCount = MoraLeadNotification::where('status', 'new')
            ->whereNull('first_responded_at')
            ->where('created_at', '<', now()->subHours(24))
            ->count();

        $salesKpi = ($this->activeView === 'kpi' && $this->canViewKpi())
            ? $this->computeSalesKpi()
            : null;

        return view('livewire.admin.mora-lead-manager', [
            'leads'             => $leads,
            'salesReps'         => $salesReps,
            'selectedLead'      => $selectedLead,
            'totalChatMessages' => $totalChatMessages,
            'salesKpi'          => $salesKpi,
            'waDevices'         => $waDevices,
            'unassignedCount'   => $unassignedCount,
            'overdueCount'      => $overdueCount,
        ])->layout('layouts.admin', ['title' => 'MORA Leads — Sales CRM Dashboard']);
    }
}
