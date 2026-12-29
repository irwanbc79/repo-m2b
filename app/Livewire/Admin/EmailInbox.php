<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Models\Shipment;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Quotation;
use App\Models\Invoice;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Artisan;
use Webklex\IMAP\Facades\Client;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;

class EmailInbox extends Component
{
    use WithPagination, WithFileUploads;

    public $activeAccount = 'sales';
    public $mailboxes = ['sales', 'import', 'export', 'finance', 'gmail', 'pajak', 'shipping'];
    public $mailboxEmails = [
        'sales' => 'sales@m2b.co.id',
        'import' => 'import@m2b.co.id',
        'export' => 'export@m2b.co.id',
        'finance' => 'finance@m2b.co.id',
        'gmail' => 'logisolmed@gmail.com',
        'pajak' => 'moramultiberkahpt@gmail.com',
        'shipping' => 'shipping@m2b.co.id',
    ];
    public $emails = [];
    // Jumlah email belum dibaca per mailbox. Dihitung sekali (1 query grouped)
    // di loadEmails(), menggantikan pemanggilan getUnreadCount() per-mailbox di blade.
    public $unreadCounts = [];
    public $selectedEmail = null;
    public $showConvertModal = false;

    // --- Filter & Live Search ---
    public $search = '';
    public $filter = 'all'; // 'all', 'unread', 'attachments'
    public $lastSyncedAt = null;
    public $autoDetectedContext = null;

    public $customer_id;
    public $service_type = 'import';
    public $shipment_type = 'sea';
    public $selectedAttachments = [];

    // Mode: 'new' = buat shipment baru, 'existing' = masukkan ke shipment existing
    public $convertMode = 'new';
    public $existingShipmentId = null;
    public $existingShipmentSearch = '';

    // --- Hapus email (single & bulk) ---
    public $selectMode = false;
    public $selectedEmailIds = [];

    protected ?array $verifiedCustomerEmailsCache = null;

    public function mount()
    {
        $this->activeAccount = request()->query('mailbox', 'sales');
        if (!in_array($this->activeAccount, $this->mailboxes)) {
            $this->activeAccount = 'sales';
        }
        $this->loadEmails();

        // Handle direct selection dari URL jika ada
        $emailId = request()->query('email');
        if ($emailId) {
            $this->selectEmail((int)$emailId);
        }
    }

    public function updatedSearch()
    {
        $this->loadEmails();
    }

    public function updatedFilter()
    {
        $this->loadEmails();
    }

    public function clearSearch()
    {
        $this->search = '';
        $this->loadEmails();
    }

    public function setFilter($filter)
    {
        $this->filter = in_array($filter, ['all', 'unread', 'replied', 'attachments']) ? $filter : 'all';
        $this->loadEmails();
    }

    public function loadEmails()
    {
        $query = DB::table('emails')
            ->where('mailbox', $this->activeAccount);

        if (!empty(trim($this->search))) {
            $q = trim($this->search);
            $query->where(function ($sub) use ($q) {
                $sub->where('subject', 'like', "%{$q}%")
                    ->orWhere('from_email', 'like', "%{$q}%")
                    ->orWhere('from_name', 'like', "%{$q}%");
            });
        }

        if ($this->filter === 'unread') {
            $query->where('is_read', false);
        } elseif ($this->filter === 'replied') {
            $query->whereNotNull('replied_at');
        } elseif ($this->filter === 'attachments') {
            $query->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('email_attachments')
                    ->whereColumn('email_attachments.email_id', 'emails.id');
            });
        }

        $emails = $query->orderByDesc('email_date')
            ->limit(100)
            ->get();

        $ids = $emails->pluck('id');
        $attachmentCounts = $ids->isEmpty()
            ? collect()
            : DB::table('email_attachments')
                ->whereIn('email_id', $ids)
                ->selectRaw('email_id, COUNT(*) as c')
                ->groupBy('email_id')
                ->pluck('c', 'email_id');

        $repliedByIds = $emails->pluck('replied_by')->filter()->unique();
        $repliedByNames = $repliedByIds->isEmpty()
            ? collect()
            : DB::table('users')->whereIn('id', $repliedByIds)->pluck('name', 'id');

        $this->emails = $emails->map(fn ($email) => [
            'db_id' => $email->id,
            'uid' => $email->uid,
            'subject' => $email->subject ?: '(No Subject)',
            'from' => $email->from_email,
            'name' => $email->from_name ?: $email->from_email,
            'date' => $email->email_date ? Carbon::parse($email->email_date)->format('d M H:i') : '',
            'is_read' => (bool) $email->is_read,
            'is_replied' => !empty($email->replied_at),
            'replied_at' => $email->replied_at ? Carbon::parse($email->replied_at)->format('d M H:i') : null,
            'replied_by_name' => $email->replied_by ? ($repliedByNames[$email->replied_by] ?? null) : null,
            'attachments' => (int) ($attachmentCounts[$email->id] ?? 0),
            'sender_badge' => $this->getSenderBadgeType($email->from_email),
        ])->toArray();

        $this->loadUnreadCounts();
    }

    /**
     * Hitung jumlah unread untuk SEMUA mailbox dalam satu query (anti N+1).
     */
    protected function loadUnreadCounts()
    {
        $this->unreadCounts = DB::table('emails')
            ->where('is_read', false)
            ->whereIn('mailbox', $this->mailboxes)
            ->selectRaw('mailbox, COUNT(*) as c')
            ->groupBy('mailbox')
            ->pluck('c', 'mailbox')
            ->toArray();
    }

    /**
     * Pilih email menggunakan wire:click (TANPA RELOAD)
     */
    public function selectEmail($dbId)
    {
        $email = DB::table('emails')->where('id', $dbId)->first();
        if (!$email) return;

        if (!$email->is_read) {
            DB::table('emails')->where('id', $dbId)->update(['is_read' => true]);
            if (isset($this->unreadCounts[$email->mailbox]) && $this->unreadCounts[$email->mailbox] > 0) {
                $this->unreadCounts[$email->mailbox]--;
            }
            foreach ($this->emails as &$row) {
                if ((int) ($row['db_id'] ?? 0) === (int) $dbId) {
                    $row['is_read'] = true;
                    break;
                }
            }
            unset($row);
        }

        $attachments = DB::table('email_attachments')
            ->where('email_id', $email->id)
            ->get()
            ->map(fn($a) => (array) $a)
            ->toArray();

        $repliedByName = !empty($email->replied_by)
            ? DB::table('users')->where('id', $email->replied_by)->value('name')
            : null;

        $this->selectedEmail = [
            'db_id' => $email->id,
            'subject' => $email->subject ?: '(No Subject)',
            'from' => $email->from_email,
            'name' => $email->from_name ?: $email->from_email,
            'date' => Carbon::parse($email->email_date)->format('d M Y H:i'),
            // 'body' => $email->body ?: '(Konten kosong)', // REMOVED FOR IFRAME OPTIMIZATION
            'attachments' => $attachments,
            'sender_badge' => $this->getSenderBadgeType($email->from_email),
            'is_replied' => !empty($email->replied_at),
            'replied_at' => $email->replied_at ? Carbon::parse($email->replied_at)->format('d M Y H:i') : null,
            'replied_by_name' => $repliedByName,
        ];
        
        // Auto-select all attachments by default KECUALI file video (hemat storage pabean)
        $this->selectedAttachments = [];
        $videoExtensions = ['mp4', 'mov', 'avi', 'mkv', 'wmv', '3gp', 'webm', 'flv', 'm4v', 'mpeg', 'mpg'];
        foreach ($attachments as $idx => $att) {
            $attFilename = $att['filename'] ?? '';
            $rawExt = strtolower(pathinfo($attFilename, PATHINFO_EXTENSION) ?: '');
            $mimeType = strtolower($att['mime_type'] ?? '');
            $isVideo = in_array($rawExt, $videoExtensions, true) || str_starts_with($mimeType, 'video/');
            if (!$isVideo) {
                $this->selectedAttachments[] = $idx;
            }
        }

        // Cek apakah ada attachment yang filenya sudah hilang dari disk
        $this->checkMissingAttachments();
    }

    public $hasMissingAttachments = false;

    protected function checkMissingAttachments()
    {
        if (!$this->selectedEmail) return;
        foreach ($this->selectedEmail['attachments'] as $att) {
            $path = $att['file_path'] ?? null;
            // File video sengaja berstatus [IMAP_STREAM] (on-demand streaming), jangan anggap missing
            if ($path === '[IMAP_STREAM]') {
                continue;
            }
            if ($path && !Storage::disk('public')->exists($path) && !Storage::disk('local')->exists($path)) {
                $this->hasMissingAttachments = true;
                return;
            }
        }
        $this->hasMissingAttachments = false;
    }

    // --- HAPUS EMAIL ---

    public function toggleSelectMode()
    {
        $this->selectMode = !$this->selectMode;
        $this->selectedEmailIds = [];
    }

    public function toggleSelectAll()
    {
        $allIds = array_column($this->emails, 'db_id');
        $this->selectedEmailIds = count($this->selectedEmailIds) >= count($allIds) ? [] : $allIds;
    }

    /** Klik baris saat select mode aktif → toggle centang baris itu. */
    public function toggleOneSelection($dbId)
    {
        if (in_array($dbId, $this->selectedEmailIds)) {
            $this->selectedEmailIds = array_values(array_diff($this->selectedEmailIds, [$dbId]));
        } else {
            $this->selectedEmailIds[] = $dbId;
        }
    }

    /** Hapus satu email (dari tombol trash per-baris atau dari panel detail). */
    public function deleteEmail($dbId)
    {
        $this->bulkDeleteEmailIds([$dbId]);
    }

    /** Hapus semua email yang dicentang di mode select. */
    public function bulkDeleteSelected()
    {
        if (empty($this->selectedEmailIds)) return;
        $this->bulkDeleteEmailIds($this->selectedEmailIds);
        $this->selectedEmailIds = [];
        $this->selectMode = false;
    }

    /**
     * Hapus email dari server IMAP (biar tidak balik lagi pas sync berikutnya) +
     * file attachment fisik + baris lokal (cascade ke email_attachments).
     * Kalau hapus di server IMAP gagal (koneksi/kredensial), tetap hapus lokal
     * tapi kasih flash warning yang jelas — bukan diam-diam.
     */
    protected function bulkDeleteEmailIds(array $dbIds)
    {
        $rows = DB::table('emails')->whereIn('id', $dbIds)->get(['id', 'mailbox', 'uid']);
        if ($rows->isEmpty()) return;

        $failedMailboxes = [];

        foreach ($rows->groupBy('mailbox') as $mailbox => $group) {
            try {
                $client = Client::account($mailbox);
                if (!$client->isConnected()) {
                    $client->connect();
                }

                $folder = $this->findInboxFolder($client);
                if ($folder) {
                    $uids = $group->pluck('uid')->map(fn ($u) => (int) $u)->all();
                    $messages = $folder->query()->whereUidIn($uids)->get();
                    foreach ($messages as $message) {
                        $message->delete();
                    }
                }
            } catch (\Throwable $e) {
                \Log::warning("Gagal hapus email dari server IMAP [{$mailbox}]: " . $e->getMessage());
                $failedMailboxes[] = $mailbox;
            }
        }

        // Hapus file attachment fisik (best-effort, jangan sampai gagal hapus file
        // membatalkan penghapusan email-nya)
        $attachments = DB::table('email_attachments')->whereIn('email_id', $rows->pluck('id'))->get(['file_path']);
        foreach ($attachments as $att) {
            try {
                if ($att->file_path) {
                    if (Storage::disk('local')->exists($att->file_path)) {
                        Storage::disk('local')->delete($att->file_path);
                    }
                    if (Storage::disk('public')->exists($att->file_path)) {
                        Storage::disk('public')->delete($att->file_path);
                    }
                }
            } catch (\Throwable $e) {
                // skip, tidak kritis
            }
        }

        DB::table('emails')->whereIn('id', $rows->pluck('id'))->delete();

        if ($this->selectedEmail && in_array($this->selectedEmail['db_id'], $dbIds)) {
            $this->selectedEmail = null;
        }

        $this->loadEmails();

        $count = $rows->count();
        if (!empty($failedMailboxes)) {
            $mailboxList = implode(', ', array_unique($failedMailboxes));
            session()->flash('warning', "{$count} email dihapus dari portal, tapi gagal dihapus dari server ({$mailboxList}) — kemungkinan akan muncul lagi saat sync berikutnya.");
        } else {
            session()->flash('message', $count > 1 ? "{$count} email berhasil dihapus." : 'Email berhasil dihapus.');
        }
    }

    /** Cari folder INBOX (atau Focused/Fokus utk Outlook) — sama seperti logic di SyncEmailInbox. */
    protected function findInboxFolder($client)
    {
        foreach ($client->getFolders() as $folder) {
            $name = strtolower($folder->name);
            if ($name === 'inbox' || str_contains($name, 'fokus') || str_contains($name, 'focused')) {
                return $folder;
            }
        }
        return null;
    }

    public function redownloadAttachments()
    {
        if (!$this->selectedEmail) return;

        $email = DB::table('emails')->where('id', $this->selectedEmail['db_id'])->first();
        if (!$email) return;

        try {
            $client = Client::account($email->mailbox);
            if (!$client->isConnected()) $client->connect();

            $folders = $client->getFolders();
            $targetFolder = null;
            foreach ($folders as $folder) {
                $name = strtolower($folder->name);
                if ($name === 'inbox' || str_contains($name, 'fokus') || str_contains($name, 'focused')) {
                    $targetFolder = $folder;
                    break;
                }
            }
            if (!$targetFolder) {
                session()->flash('error', 'Folder INBOX tidak ditemukan di server email.');
                return;
            }

            // Cari message by UID — coba beberapa cara karena API berbeda per versi
            $message = null;
            try {
                $result = $targetFolder->messages()->getMessageByUid($email->uid);
                // getMessageByUid bisa return single Message atau MessageCollection
                if ($result && is_object($result)) {
                    $message = method_exists($result, 'first') ? $result->first() : $result;
                }
            } catch (\Throwable $e) {
                // Fallback: cari lewat query UID manual
            }

            if (!$message) {
                // Fallback: fetch dengan filter UID
                try {
                    $col = $targetFolder->messages()
                        ->whereUid($email->uid)
                        ->get();
                    $message = $col->first();
                } catch (\Throwable $e2) {
                    // ignore
                }
            }

            if (!$message) {
                session()->flash('error', 'Email tidak ditemukan di server IMAP (mungkin sudah dihapus dari kotak masuk).');
                return;
            }
            $mailbox  = $email->mailbox;
            $uid      = $email->uid;
            $restored = 0;

            $dangerousExtensions = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'exe', 'sh', 'bat', 'cmd', 'cgi', 'pl', 'py', 'svg', 'html', 'htm', 'shtml', 'htaccess'];
            $videoExtensions = ['mp4', 'mov', 'avi', 'mkv', 'wmv', '3gp', 'webm', 'flv', 'm4v', 'mpeg', 'mpg'];

            foreach ($message->getAttachments() as $att) {
                $filename = $att->getName();
                $rawExt   = strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: 'bin');
                $ext      = in_array($rawExt, $dangerousExtensions, true) ? 'bin' : $rawExt;
                $mimeType = $att->getMimeType();
                $isVideo  = in_array($rawExt, $videoExtensions, true) || str_starts_with(strtolower($mimeType ?? ''), 'video/');

                if ($isVideo) {
                    $record = DB::table('email_attachments')
                        ->where('email_id', $email->id)
                        ->where('filename', $filename)
                        ->first();

                    if ($record) {
                        DB::table('email_attachments')->where('id', $record->id)->update(['file_path' => '[IMAP_STREAM]']);
                    } else {
                        DB::table('email_attachments')->insert([
                            'email_id'   => $email->id,
                            'filename'   => $filename,
                            'file_path'  => '[IMAP_STREAM]',
                            'mime_type'  => $mimeType,
                            'size'       => $att->getSize(),
                            'created_at' => now(),
                        ]);
                    }
                    $restored++;
                    continue;
                }

                $slug     = Str::slug(pathinfo($filename, PATHINFO_FILENAME)) ?: 'attachment';
                $newPath  = "email_attachments/{$mailbox}/{$uid}/{$slug}_" . Str::random(16) . ".{$ext}";

                Storage::disk('local')->put($newPath, $att->getContent());

                // Update path di tabel email_attachments (cari by filename yang mirip)
                $record = DB::table('email_attachments')
                    ->where('email_id', $email->id)
                    ->where('filename', $filename)
                    ->first();

                if ($record) {
                    DB::table('email_attachments')->where('id', $record->id)->update(['file_path' => $newPath]);
                } else {
                    DB::table('email_attachments')->insert([
                        'email_id'  => $email->id,
                        'filename'  => $filename,
                        'file_path' => $newPath,
                        'mime_type' => $mimeType,
                        'size'      => $att->getSize(),
                        'created_at' => now(),
                    ]);
                }
                $restored++;
            }

            // Reload attachments setelah restore
            $this->selectEmail($email->id);
            session()->flash('message', "{$restored} file berhasil diunduh ulang dari server email.");

        } catch (\Throwable $e) {
            session()->flash('error', 'Gagal download ulang: ' . $e->getMessage());
        }
    }

    public function syncNow()
    {
        try {
            @set_time_limit(120);
            Artisan::call('email:sync', [
                'mailbox' => $this->activeAccount,
                '--force' => true,
                '--days' => 2
            ]);
            $this->lastSyncedAt = Carbon::now()->format('H:i');
            $this->loadEmails();
            session()->flash('message', 'Sinkronisasi mailbox ' . strtoupper($this->activeAccount) . ' selesai.');
        } catch (\Throwable $e) {
            \Log::error('Sync error via button: ' . $e->getMessage(), [
                'exception' => $e
            ]);
            session()->flash('error', 'Sync gagal: ' . $e->getMessage());
        }
    }

    public function switchAccount($account)
    {
        $this->activeAccount = $account;
        $this->selectedEmail = null;
        $this->loadEmails();
    }

    public function getUnreadCount($account)
    {
        // Baca dari cache yang sudah dihitung di loadUnreadCounts() (tanpa query baru).
        return (int) ($this->unreadCounts[$account] ?? 0);
    }

    public function selectAllAttachments()
    {
        if ($this->selectedEmail && isset($this->selectedEmail['attachments'])) {
            $this->selectedAttachments = array_keys($this->selectedEmail['attachments']);
        }
    }

    public function deselectAllAttachments()
    {
        $this->selectedAttachments = [];
    }

    public function getExistingShipmentsProperty()
    {
        if (strlen($this->existingShipmentSearch) < 2) return collect();
        $q = $this->existingShipmentSearch;
        return Shipment::with('customer')
            ->where(function($query) use ($q) {
                $query->where('awb_number', 'like', "%{$q}%")
                      ->orWhereHas('customer', fn($c) => $c->where('company_name', 'like', "%{$q}%"));
            })
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->orderByDesc('created_at')
            ->limit(10)
            ->get();
    }

    /**
     * Preload seluruh email customer terverifikasi dalam 1x query agar badge pengirim
     * di daftar 100 email tidak memicu 100x query EXISTS (anti N+1).
     */
    protected function getVerifiedCustomerEmailSet(): array
    {
        if ($this->verifiedCustomerEmailsCache !== null) {
            return $this->verifiedCustomerEmailsCache;
        }

        $primaryEmails = DB::table('customers')
            ->join('users', 'customers.user_id', '=', 'users.id')
            ->whereNotNull('users.email')
            ->pluck('users.email');

        $pivotEmails = DB::table('customer_user')
            ->join('users', 'customer_user.user_id', '=', 'users.id')
            ->whereNotNull('users.email')
            ->pluck('users.email');

        $set = [];
        foreach ($primaryEmails->merge($pivotEmails) as $mail) {
            $norm = strtolower(trim((string) $mail));
            if ($norm !== '') {
                $set[$norm] = true;
            }
        }

        return $this->verifiedCustomerEmailsCache = $set;
    }

    public function getSenderBadgeType(?string $fromEmail): array
    {
        if (empty($fromEmail)) {
            return ['type' => 'unknown', 'label' => '', 'bg' => '', 'dot' => ''];
        }

        $email = strtolower(trim($fromEmail));

        // 1. Internal M2B Team
        if (str_ends_with($email, '@m2b.co.id')) {
            return [
                'type' => 'internal',
                'label' => 'M2B Team',
                'bg' => 'bg-blue-50 text-blue-700 border-blue-200',
                'dot' => 'bg-blue-500'
            ];
        }

        // 2. Verified Customer in DB (O(1) lookup)
        if (isset($this->getVerifiedCustomerEmailSet()[$email])) {
            return [
                'type' => 'customer',
                'label' => 'Verified Customer',
                'bg' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                'dot' => 'bg-emerald-500'
            ];
        }

        // 3. Public Webmail
        $genericDomains = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'ymail.com', 'icloud.com'];
        $domain = str_contains($email, '@') ? explode('@', $email)[1] : '';
        if (in_array($domain, $genericDomains)) {
            return [
                'type' => 'public',
                'label' => 'Public Mail',
                'bg' => 'bg-slate-100 text-slate-600 border-slate-200',
                'dot' => 'bg-slate-400'
            ];
        }

        // 4. External Corporate Domain
        return [
            'type' => 'external',
            'label' => 'Corporate Partner',
            'bg' => 'bg-indigo-50 text-indigo-700 border-indigo-200',
            'dot' => 'bg-indigo-500'
        ];
    }

    public function getActiveMailboxStatsProperty(): array
    {
        $total = DB::table('emails')->where('mailbox', $this->activeAccount)->count();
        $unread = (int) ($this->unreadCounts[$this->activeAccount] ?? 0);
        $withAttachments = DB::table('emails')
            ->where('mailbox', $this->activeAccount)
            ->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('email_attachments')
                    ->whereColumn('email_attachments.email_id', 'emails.id');
            })->count();

        return [
            'total' => $total,
            'unread' => $unread,
            'attachments' => $withAttachments,
            'email_address' => $this->mailboxEmails[$this->activeAccount] ?? '-',
        ];
    }

    public function openConvertModal()
    {
        if (!$this->selectedEmail) return;

        $this->convertMode = 'new';
        $this->existingShipmentId = null;
        $this->existingShipmentSearch = '';
        $this->autoDetectedContext = null;

        $senderEmail = strtolower(trim($this->selectedEmail['from'] ?? ''));
        $senderName = trim($this->selectedEmail['name'] ?? '');
        $matchedCustomer = null;

        // 1. Match Customer by user, users pivot, or corporate domain
        if (!empty($senderEmail)) {
            $matchedCustomer = Customer::whereHas('user', function ($q) use ($senderEmail) {
                $q->where('email', $senderEmail);
            })->orWhereHas('users', function ($q) use ($senderEmail) {
                $q->where('email', $senderEmail);
            })->first();

            // Match by corporate domain if not generic
            if (!$matchedCustomer && str_contains($senderEmail, '@')) {
                $domain = explode('@', $senderEmail)[1] ?? '';
                $genericDomains = ['gmail.com', 'yahoo.com', 'hotmail.com', 'outlook.com', 'ymail.com', 'icloud.com'];
                if ($domain && !in_array($domain, $genericDomains)) {
                    $matchedCustomer = Customer::whereHas('user', function ($q) use ($domain) {
                        $q->where('email', 'like', "%@{$domain}");
                    })->orWhereHas('users', function ($q) use ($domain) {
                        $q->where('email', 'like', "%@{$domain}");
                    })->first();
                }
            }
        }

        // Fallback: match by company name in sender name
        if (!$matchedCustomer && !empty($senderName) && mb_strlen($senderName) >= 3) {
            $cleanedSenderName = preg_replace('/^(PT|CV|UD|INC|LTD|CORP)[\.\s]+/i', '', $senderName);
            $matchedCustomer = Customer::where('company_name', 'like', "%{$cleanedSenderName}%")
                ->first();
        }

        $this->customer_id = $matchedCustomer?->id ?? null;

        // 2. Intelligent Service & Transport Type Heuristic
        $subjectText = strtoupper($this->selectedEmail['subject'] ?? '');

        // Detect Service: Export vs Import vs Domestic
        if (str_contains($subjectText, 'EXPORT') || str_contains($subjectText, 'EKSPOR')) {
            $this->service_type = 'export';
        } elseif (str_contains($subjectText, 'IMPORT') || str_contains($subjectText, 'IMPOR')) {
            $this->service_type = 'import';
        } elseif (str_contains($subjectText, 'DOMESTIC') || str_contains($subjectText, 'DOMESTIK')) {
            $this->service_type = 'domestic';
        } else {
            $this->service_type = in_array($this->activeAccount, ['import', 'export']) ? $this->activeAccount : 'import';
        }

        // Detect Transport: Air Freight vs Sea Freight
        if (str_contains($subjectText, 'AIR') || str_contains($subjectText, 'AIRFREIGHT') || str_contains($subjectText, 'UDARA')) {
            $this->shipment_type = 'air';
        } else {
            $this->shipment_type = 'sea';
        }

        if ($matchedCustomer) {
            $this->autoDetectedContext = [
                'customer_name' => $matchedCustomer->company_name,
                'service' => strtoupper($this->service_type),
                'transport' => $this->shipment_type === 'air' ? 'AIR FREIGHT' : 'SEA FREIGHT',
            ];
        }

        $this->showConvertModal = true;
    }

    public function convertToShipment()
    {
        if ($this->convertMode === 'existing') {
            $this->validate(['existingShipmentId' => 'required']);
            $shipment = Shipment::findOrFail($this->existingShipmentId);
        } else {
            $this->validate([
                'customer_id'   => 'required',
                'service_type'  => 'required',
                'shipment_type' => 'required',
            ]);
        }

        $skippedFiles = [];

        DB::transaction(function () use (&$shipment, &$skippedFiles) {
            if ($this->convertMode === 'new') {
                $prefix   = strtoupper(substr($this->service_type, 0, 3));
                $awb      = $prefix . '-' . date('ymd') . '-' . rand(100, 999);
                $shipment = Shipment::create([
                    'customer_id'   => $this->customer_id,
                    'awb_number'    => $awb,
                    'origin'        => 'Email Conversion',
                    'destination'   => 'Indonesia',
                    'service_type'  => $this->service_type,
                    'shipment_type' => $this->shipment_type,
                    'status'        => 'pending',
                    'notes'         => "Converted from email: " . $this->selectedEmail['subject'],
                ]);
            }

            $uploader = Auth::id() ?? 1;
            $extMap   = [
                'pdf'  => 'application/pdf',
                'jpg'  => 'image/jpeg', 'jpeg' => 'image/jpeg',
                'png'  => 'image/png',  'gif'  => 'image/gif', 'webp' => 'image/webp',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'xls'  => 'application/vnd.ms-excel',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'doc'  => 'application/msword',
            ];

            foreach ($this->selectedEmail['attachments'] as $idx => $att) {
                if (!in_array($idx, $this->selectedAttachments)) continue;

                $attArr     = is_array($att) ? $att : (array) $att;
                $sourcePath = $attArr['file_path'] ?? null;
                $filename   = $attArr['filename'] ?? 'attachment';
                $fileSize   = $attArr['size'] ?? null;
                $ext        = strtolower(pathinfo($filename, PATHINFO_EXTENSION)) ?: 'bin';
                $mimeType   = $attArr['mime_type'] ?? $extMap[$ext] ?? 'application/octet-stream';

                $safeName = pathinfo($filename, PATHINFO_FILENAME);
                $destPath = 'documents/public/' . $safeName . '_' . uniqid() . '.' . $ext;

                if ($sourcePath === '[IMAP_STREAM]') {
                    $skippedFiles[] = $filename . ' (Video diunduh langsung via email, tidak disalin ke berkas shipment)';
                    continue;
                }

                if ($sourcePath && Storage::disk('public')->exists($sourcePath)) {
                    Storage::disk('public')->copy($sourcePath, $destPath);
                } elseif ($sourcePath && Storage::disk('local')->exists($sourcePath)) {
                    Storage::disk('public')->put($destPath, Storage::disk('local')->get($sourcePath));
                } else {
                    // File sudah terhapus dari temporary storage — skip, jangan buat dokumen rusak
                    $skippedFiles[] = $filename;
                    continue;
                }

                Document::create([
                    'shipment_id' => $shipment->id,
                    'description' => 'Email Attachment: ' . $filename,
                    'file_path'   => $destPath,
                    'filename'    => $filename,
                    'is_internal' => false,
                    'is_public'   => true,
                    'uploaded_by' => $uploader,
                    'file_size'   => $fileSize,
                    'mime_type'   => $mimeType,
                    'uploaded_at' => now(),
                ]);
            }
        });

        if (!empty($skippedFiles)) {
            $skippedList = implode(', ', $skippedFiles);
            session()->flash('warning', count($skippedFiles) . ' file tidak dapat disalin karena sudah terhapus dari temporary storage (>30 hari): ' . $skippedList);
        }

        $msg = $this->convertMode === 'existing'
            ? 'Dokumen berhasil ditambahkan ke Shipment #' . ($shipment->awb_number ?? '')
            : 'Email berhasil dikonversi ke Shipment baru';
        session()->flash('message', $msg);
        return redirect()->route('admin.shipments.show', $shipment->id);
    }

    public $showReplyModal = false;
    public ?string $sendError = null;
    public $emailMode = 'reply'; // 'reply' or 'forward'
    public $replyTo = "";
    public $replyCc = "";
    public $replySubject = "";
    public $replyBody = "";
    public $selectedTemplate = "";
    public $templateLang = "ID";
    public $forwardAttachments = []; // indices of attachments of original email to forward

    // --- Attachment baru: upload file bebas + pilih Quotation/Invoice dari sistem ---
    public $newAttachments = []; // TemporaryUploadedFile[]

    public $attachQuotationSearch = '';
    public $attachQuotationResults = [];
    public $attachQuotationId = null;
    public $attachQuotationLabel = null;

    public $attachInvoiceSearch = '';
    public $attachInvoiceResults = [];
    public $attachInvoiceId = null;
    public $attachInvoiceLabel = null;

    public function getTemplatesProperty()
    {
        $templates = config("email_templates.templates", []);
        $filtered = [];
        
        foreach ($templates as $key => $template) {
            if (($template["lang"] ?? "") === $this->templateLang) {
                $category = $template["category"] ?? "Umum";
                if (!isset($filtered[$category])) {
                    $filtered[$category] = [];
                }
                $filtered[$category][$key] = $template;
            }
        }
        
        return $filtered;
    }

    public function applyTemplate()
    {
        if (empty($this->selectedTemplate)) return;
        
        $template = config("email_templates.templates.{$this->selectedTemplate}");
        if (!$template) return;
        
        // Replace placeholders
        $body = $template["body"];
        $body = str_replace("{staff_name}", auth()->user()->name ?? 'Staff M2B', $body);
        $subjectForTemplate = $this->selectedEmail["subject"] ?? $this->replySubject;
        $body = str_replace("{original_subject}", $subjectForTemplate, $body);
        
        $this->replyBody = $body;
        $this->dispatch('email-editor-set-content', html: nl2br(e($body)));

        // Jika mode compose dan subjek masih kosong, otomatis berikan subjek dari nama template
        if ($this->emailMode === 'compose' && empty(trim($this->replySubject))) {
            $rawName = (string) ($template['name'] ?? '');
            $cleanedName = preg_replace('/^[^\p{L}\p{N}]+/u', '', $rawName);
            $this->replySubject = trim($cleanedName !== '' ? $cleanedName : $rawName);
        }

        $this->selectedTemplate = "";
    }

    public function switchTemplateLang()
    {
        $this->templateLang = $this->templateLang === "ID" ? "EN" : "ID";
    }

    /**
     * Tentukan default CC staf saat membuka modal Compose/Reply/Forward.
     * Jangan auto-fill alamat login @m2b.co.id yang tidak terdaftar sebagai
     * mailbox aktif (mis. nadila@m2b.co.id, admin@m2b.co.id) karena server
     * SMTP Kerjamail akan menolak dengan "550 5.1.2 Mailbox does not exist".
     */
    protected function defaultReplyCc(): string
    {
        $userEmail = strtolower(trim((string) (auth()->user()->email ?? '')));
        if ($userEmail === '') {
            return '';
        }

        if (str_ends_with($userEmail, '@m2b.co.id')) {
            $configuredM2b = [];
            foreach (config('imap.accounts', []) as $acc) {
                $u = strtolower(trim((string) ($acc['username'] ?? '')));
                if ($u !== '' && str_ends_with($u, '@m2b.co.id')) {
                    $configuredM2b[] = $u;
                }
            }
            $mailFrom = strtolower(trim((string) config('mail.from.address', '')));
            if ($mailFrom !== '' && str_ends_with($mailFrom, '@m2b.co.id')) {
                $configuredM2b[] = $mailFrom;
            }

            if (!empty($configuredM2b) && !in_array($userEmail, $configuredM2b, true)) {
                return '';
            }
        }

        return $userEmail;
    }

    public function openComposeModal()
    {
        $this->resetErrorBag();
        $this->sendError = null;
        $this->emailMode = 'compose';
        $this->replyTo = '';
        $this->replyCc = $this->defaultReplyCc();
        $this->replySubject = '';
        $this->replyBody = '';
        $this->dispatch('email-editor-set-content', html: '');
        $this->forwardAttachments = [];
        $this->resetNewAttachments();
        $this->showReplyModal = true;
    }

    public function toggleReplyCcPreset($email)
    {
        if (empty($email)) return;
        
        $current = array_filter(array_map('trim', preg_split('/[,;\s]+/', $this->replyCc ?? '')));
        $lowerTarget = strtolower($email);
        $found = false;
        $updated = [];
        
        foreach ($current as $item) {
            if (strtolower($item) === $lowerTarget) {
                $found = true; // toggle off
            } else {
                $updated[] = $item;
            }
        }
        
        if (!$found) {
            $updated[] = $email;
        }
        
        $this->replyCc = implode(', ', $updated);
    }

    public function openReplyModal()
    {
        if (!$this->selectedEmail) return;

        $this->resetErrorBag();
        $this->sendError = null;
        $this->emailMode = 'reply';
        $this->replyTo = $this->selectedEmail['from'];
        $this->replyCc = $this->defaultReplyCc();
        $this->replySubject = 'Re: ' . $this->selectedEmail['subject'];
        $this->replyBody = '';
        $this->dispatch('email-editor-set-content', html: '');
        $this->forwardAttachments = [];
        $this->resetNewAttachments();
        $this->showReplyModal = true;
    }

    public function openForwardModal()
    {
        if (!$this->selectedEmail) return;

        $this->resetErrorBag();
        $this->sendError = null;
        $this->emailMode = 'forward';
        $this->replyTo = '';
        $this->replyCc = $this->defaultReplyCc();
        $this->replySubject = 'Fwd: ' . $this->selectedEmail['subject'];
        $this->replyBody = '';
        $this->dispatch('email-editor-set-content', html: '');

        // Auto-select all attachments for forwarding
        $this->forwardAttachments = [];
        if (isset($this->selectedEmail['attachments'])) {
            $this->forwardAttachments = array_map('strval', array_keys($this->selectedEmail['attachments']));
        }
        $this->resetNewAttachments();

        $this->showReplyModal = true;
    }

    protected function resetNewAttachments()
    {
        $this->reset([
            'newAttachments',
            'attachQuotationSearch', 'attachQuotationResults', 'attachQuotationId', 'attachQuotationLabel',
            'attachInvoiceSearch', 'attachInvoiceResults', 'attachInvoiceId', 'attachInvoiceLabel',
        ]);
    }

    public function updatedAttachQuotationSearch()
    {
        $q = trim($this->attachQuotationSearch);
        if (mb_strlen($q) < 2) {
            $this->attachQuotationResults = [];
            return;
        }

        $this->attachQuotationResults = Quotation::with('customer')
            ->where('quotation_number', 'like', "%{$q}%")
            ->orWhere('manual_company', 'like', "%{$q}%")
            ->orWhereHas('customer', fn ($c) => $c->where('company_name', 'like', "%{$q}%"))
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'label' => $row->quotation_number . ' — ' . ($row->customer->company_name ?? $row->manual_company ?? '-'),
            ])
            ->all();
    }

    public function selectQuotationToAttach($id)
    {
        $q = Quotation::find($id);
        if (!$q) return;
        $this->attachQuotationId = $q->id;
        $this->attachQuotationLabel = $q->quotation_number . ' — ' . ($q->customer->company_name ?? $q->manual_company ?? '-');
        $this->attachQuotationSearch = '';
        $this->attachQuotationResults = [];
    }

    public function removeQuotationAttachment()
    {
        $this->attachQuotationId = null;
        $this->attachQuotationLabel = null;
    }

    public function updatedAttachInvoiceSearch()
    {
        $q = trim($this->attachInvoiceSearch);
        if (mb_strlen($q) < 2) {
            $this->attachInvoiceResults = [];
            return;
        }

        $this->attachInvoiceResults = Invoice::with('customer')
            ->where('invoice_number', 'like', "%{$q}%")
            ->orWhereHas('customer', fn ($c) => $c->where('company_name', 'like', "%{$q}%"))
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'id' => $row->id,
                'label' => $row->invoice_number . ' — ' . ($row->customer->company_name ?? '-'),
            ])
            ->all();
    }

    public function selectInvoiceToAttach($id)
    {
        $inv = Invoice::find($id);
        if (!$inv) return;
        $this->attachInvoiceId = $inv->id;
        $this->attachInvoiceLabel = $inv->invoice_number . ' — ' . ($inv->customer->company_name ?? '-');
        $this->attachInvoiceSearch = '';
        $this->attachInvoiceResults = [];
    }

    public function removeInvoiceAttachment()
    {
        $this->attachInvoiceId = null;
        $this->attachInvoiceLabel = null;
    }

    public function removeNewAttachment($index)
    {
        unset($this->newAttachments[$index]);
        $this->newAttachments = array_values($this->newAttachments);
    }

    public function sendReply(?string $editorHtml = null)
    {
        $this->sendError = null;
        $this->replyTo = trim((string) $this->replyTo);
        $this->replySubject = trim((string) $this->replySubject);

        if ($editorHtml !== null && trim($editorHtml) !== '') {
            $this->replyBody = $editorHtml;
        }

        $plainTextLength = mb_strlen(trim(html_entity_decode(strip_tags((string) $this->replyBody), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
        if ($plainTextLength < 3) {
            $this->addError('replyBody', 'Isi pesan email tidak boleh kosong (minimal 3 karakter teks).');
            return;
        }

        $rules = [
            'replyTo' => 'required|email',
            'replySubject' => 'required|string',
            'replyBody' => 'required|string',
            'newAttachments.*' => 'file|max:10240|mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,csv,txt,zip',
        ];

        $this->validate($rules, [
            'replyTo.required' => 'Email penerima (To) wajib diisi.',
            'replyTo.email' => 'Format email penerima tidak valid.',
            'replySubject.required' => 'Subjek email tidak boleh kosong.',
            'replyBody.required' => 'Isi pesan email tidak boleh kosong.',
            'newAttachments.*.max' => 'Ukuran file lampiran maksimal 10MB per file.',
            'newAttachments.*.mimes' => 'Format lampiran harus PDF, gambar, Office, CSV, TXT, atau ZIP.',
        ]);

        // Parse and validate CC
        $ccEmails = [];
        if (!empty($this->replyCc)) {
            $rawCcs = preg_split('/[,;\s]+/', $this->replyCc);
            foreach ($rawCcs as $rawCc) {
                $trimmed = trim($rawCc);
                if (!empty($trimmed)) {
                    if (filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
                        $ccEmails[] = strtolower($trimmed);
                    } else {
                        $this->addError('replyCc', "Format email CC '{$trimmed}' tidak valid.");
                        return;
                    }
                }
            }
        }
        $ccEmails = array_values(array_unique($ccEmails));

        // Mapping mailbox ke email address
        $fromEmail = $this->mailboxEmails[$this->activeAccount] ?? config('mail.from.address');
        $fromName = 'M2B - ' . ucfirst($this->activeAccount);

        // Construct HTML body with original email content if replying/forwarding
        $originalEmail = ($this->emailMode !== 'compose' && !empty($this->selectedEmail['db_id']))
            ? DB::table('emails')->where('id', $this->selectedEmail['db_id'])->first()
            : null;

        $sanitizedRichBody = $this->prepareSafeEmailHtml((string) $this->replyBody);
        $htmlBody = '<div style="font-family: -apple-system, BlinkMacSystemFont, \'Segoe UI\', Roboto, Arial, sans-serif; font-size: 14px; line-height: 1.6; color: #1e293b;">' . $sanitizedRichBody . '</div>';

        if ($originalEmail) {
            $headerLabel = $this->emailMode === 'forward' ? 'Forwarded Message' : 'Original Message';
            $htmlBody .= '<br><br>';
            $htmlBody .= '<div style="border-left: 2px solid #cbd5e1; padding-left: 1rem; margin-top: 1.5rem; color: #475569; font-family: system-ui, -apple-system, sans-serif;">';
            $htmlBody .= '<p style="margin: 0 0 0.5rem 0; font-size: 0.875rem;"><strong>----- ' . $headerLabel . ' -----</strong></p>';
            $htmlBody .= '<p style="margin: 0; font-size: 0.875rem;"><strong>From:</strong> ' . e($originalEmail->from_name) . ' &lt;' . e($originalEmail->from_email) . '&gt;</p>';
            $htmlBody .= '<p style="margin: 0; font-size: 0.875rem;"><strong>Date:</strong> ' . Carbon::parse($originalEmail->email_date)->format('d M Y H:i') . '</p>';
            $htmlBody .= '<p style="margin: 0; font-size: 0.875rem;"><strong>Subject:</strong> ' . e($originalEmail->subject) . '</p>';
            $htmlBody .= '<p style="margin: 0; font-size: 0.875rem;"><strong>To:</strong> ' . e($fromEmail) . '</p>';
            $htmlBody .= '<br>';
            $htmlBody .= $originalEmail->body;
            $htmlBody .= '</div>';
        }

        $sentWithCustom = false;
        $dynamicSmtpError = null;

        $imapConfig = config("imap.accounts.{$this->activeAccount}");
        $mailboxSmtp = $imapConfig['smtp'] ?? null;

        if ($imapConfig && !empty($imapConfig['username']) && !empty($imapConfig['password']) && $mailboxSmtp && !empty($mailboxSmtp['host'])) {
            try {
                \Log::info("Mencoba mengirim email via SMTP Dinamis ({$mailboxSmtp['host']}): {$fromEmail}");

                config([
                    'mail.mailers.dynamic_smtp' => [
                        'transport' => 'smtp',
                        'host' => $mailboxSmtp['host'],
                        'port' => $mailboxSmtp['port'] ?? 587,
                        'encryption' => $mailboxSmtp['encryption'] ?? 'tls',
                        'username' => $imapConfig['username'],
                        'password' => $imapConfig['password'],
                        'timeout' => 15,
                    ]
                ]);

                $sendDynamic = function () use ($htmlBody, $fromEmail, $fromName, $ccEmails) {
                    \Mail::purge('dynamic_smtp');

                    \Mail::mailer('dynamic_smtp')->html($htmlBody, function($message) use ($fromEmail, $fromName, $ccEmails) {
                        $message->to($this->replyTo)
                            ->subject($this->replySubject)
                            ->from($fromEmail, $fromName);

                        if (!empty($ccEmails)) {
                            $message->cc($ccEmails);
                        }

                        $this->attachAllFiles($message);
                    });
                };

                try {
                    $sendDynamic();
                } catch (\Throwable $firstAttemptError) {
                    $errMsg = $firstAttemptError->getMessage();
                    $isConnectTimeout = stripos($errMsg, 'Connection could not be established') !== false
                        || stripos($errMsg, 'Connection timed out') !== false
                        || stripos($errMsg, 'Unable to connect') !== false;

                    if (!$isConnectTimeout) {
                        throw $firstAttemptError;
                    }

                    // Koneksi TCP belum terbentuk (aman dari kirim ganda): jeda singkat lalu ulangi 1x
                    // agar DNS round-robin dapat mencoba node SMTP lain yang sehat.
                    \Log::warning("SMTP Dinamis connect timeout untuk {$this->activeAccount}, auto-retry 1x: {$errMsg}");
                    usleep(500000);
                    $sendDynamic();
                }

                $sentWithCustom = true;
                \Log::info("Email berhasil dikirim via SMTP Dinamis: {$fromEmail}");
            } catch (\Throwable $e) {
                $dynamicSmtpError = $e;
                \Log::warning("Gagal mengirim menggunakan SMTP Dinamis untuk {$this->activeAccount}: " . $e->getMessage());
            }
        }

        try {
            if (!$sentWithCustom) {
                $defaultMailer = config('mail.default');
                $defaultHost = config("mail.mailers.{$defaultMailer}.host");
                $defaultPort = (int) config("mail.mailers.{$defaultMailer}.port");
                $dynamicHost = $mailboxSmtp['host'] ?? null;
                $dynamicPort = (int) ($mailboxSmtp['port'] ?? 587);

                if ($dynamicSmtpError && $defaultHost && $dynamicHost && strcasecmp($defaultHost, $dynamicHost) === 0 && $defaultPort === $dynamicPort) {
                    throw $dynamicSmtpError;
                }

                \Log::info("Mengirim email menggunakan fallback default mailer (no-reply)");
                
                \Mail::html($htmlBody, function($message) use ($fromEmail, $fromName, $ccEmails) {
                    $message->to($this->replyTo)
                        ->subject($this->replySubject)
                        ->from(config("mail.from.address"), $fromName)
                        ->replyTo($fromEmail, $fromName);
                    
                    if (!empty($ccEmails)) {
                        $message->cc($ccEmails);
                    }
                    
                    $this->attachAllFiles($message);
                });
            }

            $ccString = !empty($ccEmails) ? implode(', ', $ccEmails) : null;

            // Simpan ke database sent_emails
            \App\Models\SentEmail::create([
                'mailbox' => $this->activeAccount,
                'source' => \App\Models\SentEmail::SOURCE_PORTAL,
                'from_email' => $fromEmail,
                'to_email' => $this->replyTo,
                'cc_email' => $ccString,
                'subject' => $this->replySubject,
                'body' => $sanitizedRichBody,
                'user_id' => auth()->id(),
                'user_name' => auth()->user()->name,
                'sent_at' => now(),
            ]);

            // Catat ke ActivityLog
            $logAction = $this->emailMode === 'compose' ? 'COMPOSE_EMAIL' : ($this->emailMode === 'forward' ? 'FORWARD_EMAIL' : 'REPLY_EMAIL');
            $logDesc = ($this->emailMode === 'compose' ? 'Kirim email baru' : ($this->emailMode === 'forward' ? 'Forward email' : 'Balas email')) . " dari {$fromEmail} ke {$this->replyTo} Subjek: {$this->replySubject}" . ($ccString ? " (CC: {$ccString})" : "");
            \App\Models\ActivityLog::record('Email', $logAction, $fromEmail, $logDesc);

            // Cap waktu balasan pada email aslinya jika reply & perbarui state UI langsung
            if ($this->emailMode === 'reply' && !empty($this->selectedEmail['db_id'])) {
                try {
                    $repliedNow = now();
                    $repliedByName = auth()->user()->name ?? null;
                    $repliedEmailId = (int) $this->selectedEmail['db_id'];

                    \App\Models\Email::where('id', $repliedEmailId)
                        ->whereNull('replied_at')
                        ->update([
                            'replied_at' => $repliedNow,
                            'replied_by' => auth()->id(),
                        ]);

                    if (empty($this->selectedEmail['is_replied'])) {
                        $this->selectedEmail['is_replied'] = true;
                        $this->selectedEmail['replied_at'] = $repliedNow->format('d M Y H:i');
                        $this->selectedEmail['replied_by_name'] = $repliedByName;
                    }

                    foreach ($this->emails as &$row) {
                        if ((int) ($row['db_id'] ?? 0) === $repliedEmailId && empty($row['is_replied'])) {
                            $row['is_replied'] = true;
                            $row['replied_at'] = $repliedNow->format('d M H:i');
                            $row['replied_by_name'] = $repliedByName;
                            break;
                        }
                    }
                    unset($row);
                } catch (\Throwable $e) {
                    \Log::warning('[email-inbox] gagal mencatat waktu balas: ' . $e->getMessage());
                }
            }

            $msgType = $this->emailMode === 'compose' ? 'Email baru' : ($this->emailMode === 'forward' ? 'Forward' : 'Reply');
            $ccFeedback = !empty($ccEmails) ? ' dan tembusan (CC) ke ' . implode(', ', $ccEmails) : '';
            session()->flash('message', "✅ {$msgType} berhasil dikirim ke {$this->replyTo}{$ccFeedback} (tercatat di tab Terkirim).");

            $this->showReplyModal = false;
            $this->sendError = null;
            $this->reset(['replyTo', 'replyCc', 'replySubject', 'replyBody', 'forwardAttachments', 'emailMode']);
        $this->dispatch('email-editor-set-content', html: '');
            $this->resetNewAttachments();
            
        } catch (\Throwable $e) {
            \Log::error('Failed to send email', [
                'error' => $e->getMessage(),
                'to' => $this->replyTo,
                'cc' => $this->replyCc,
                'mailbox' => $this->activeAccount
            ]);
            $rawError = $e->getMessage();
            if (stripos($rawError, '550') !== false && stripos($rawError, 'does not exist') !== false) {
                $ccInfo = !empty(trim((string) $this->replyCc)) ? " atau CC: {$this->replyCc}" : '';
                $friendly = "Alamat email tujuan ({$this->replyTo}{$ccInfo}) ditolak server karena tidak ditemukan / tidak aktif (550 Mailbox does not exist). Periksa kembali alamat To dan CC.";
            } elseif (stripos($rawError, 'timed out') !== false || stripos($rawError, 'timeout') !== false) {
                $friendly = "Koneksi ke server email (SMTP) mengalami timeout. Kemungkinan server email sedang gangguan atau lambat. Silakan coba beberapa saat lagi atau hubungi admin. Detail: {$rawError}";
            } else {
                $friendly = 'Gagal mengirim email: ' . $rawError;
            }
            $this->sendError = $friendly;
            session()->flash('error', $friendly);
        }
    }

    protected function attachAllFiles($message)
    {
        // 1. Attach files if in forward mode and original attachments are selected
        if ($this->emailMode === 'forward' && !empty($this->forwardAttachments) && isset($this->selectedEmail['attachments'])) {
            foreach ($this->selectedEmail['attachments'] as $idx => $att) {
                if (in_array((string)$idx, $this->forwardAttachments)) {
                    $path = $att['file_path'] ?? null;
                    $filename = $att['filename'] ?? 'attachment';
                    $mime = $att['mime_type'] ?? 'application/octet-stream';

                    if ($path && Storage::disk('public')->exists($path)) {
                        $message->attach(Storage::disk('public')->path($path), [
                            'as' => $filename,
                            'mime' => $mime,
                        ]);
                    } elseif ($path && Storage::disk('local')->exists($path)) {
                        $message->attach(Storage::disk('local')->path($path), [
                            'as' => $filename,
                            'mime' => $mime,
                        ]);
                    }
                }
            }
        }

        // 2. File baru yang di-upload admin dari komputernya
        foreach ($this->newAttachments as $file) {
            if (!$file) continue;
            $message->attach($file->getRealPath(), [
                'as' => $file->getClientOriginalName(),
                'mime' => $file->getMimeType(),
            ]);
        }

        // 3. Quotation PDF yang dipilih dari sistem (generate langsung, tanpa download-upload manual)
        if ($this->attachQuotationId) {
            try {
                $quotation = Quotation::with('customer', 'items')->find($this->attachQuotationId);
                if ($quotation) {
                    $f = new \NumberFormatter('id', \NumberFormatter::SPELLOUT);
                    $terbilangText = ucwords($f->format($quotation->grand_total)) . ' Rupiah';
                    $pdf = Pdf::loadView('admin.quotation-print', compact('quotation', 'terbilangText'))->setPaper('a4', 'portrait');
                    $message->attachData($pdf->output(), 'Quotation_' . str_replace(['.', '/'], '-', $quotation->quotation_number) . '.pdf', [
                        'mime' => 'application/pdf',
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::warning('Gagal generate PDF Quotation utk lampiran email: ' . $e->getMessage());
                session()->flash('warning', 'Email terkirim, tapi PDF Quotation gagal dilampirkan: ' . $e->getMessage());
            }
        }

        // 4. Invoice PDF yang dipilih dari sistem
        if ($this->attachInvoiceId) {
            try {
                $invoice = Invoice::find($this->attachInvoiceId);
                if ($invoice) {
                    $pdf = Pdf::loadView('admin.invoice-pdf', ['invoice' => $invoice, 'isPdf' => true])->setPaper('A4');
                    $message->attachData($pdf->output(), 'Invoice_' . str_replace(['.', '/'], '-', $invoice->invoice_number) . '.pdf', [
                        'mime' => 'application/pdf',
                    ]);
                }
            } catch (\Throwable $e) {
                \Log::warning('Gagal generate PDF Invoice utk lampiran email: ' . $e->getMessage());
                session()->flash('warning', 'Email terkirim, tapi PDF Invoice gagal dilampirkan: ' . $e->getMessage());
            }
        }
    }

    /**
     * Sanitasi HTML dari Rich Email Editor agar aman dari XSS dan tetap mempertahankan
     * format MS Word / Excel / AI (tabel, bold, list, warna, link) saat diterima Gmail/Outlook.
     */
    protected function prepareSafeEmailHtml(string $raw): string
    {
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        // Jika teks polos tanpa tag HTML, tetap konversi newline seperti biasa
        if (!preg_match('/<[a-z][\s\S]*>/i', $trimmed)) {
            return nl2br(e($trimmed));
        }

        // Hapus tag berbahaya & komentar kondisional MS Office
        $clean = preg_replace('/<!--[\s\S]*?-->/', '', $trimmed);
        $clean = preg_replace('/<(script|style|iframe|object|embed|form|input|button|textarea|meta|link)\b[^>]*>[\s\S]*?<\/\1>/i', '', (string) $clean);
        $clean = preg_replace('/<(script|style|iframe|object|embed|form|input|button|textarea|meta|link)\b[^>]*\/?>/i', '', (string) $clean);

        // Hanya izinkan tag pemformatan email yang aman
        $allowed = '<p><br><b><strong><i><em><u><s><strike><del><ul><ol><li><h1><h2><h3><h4><table><thead><tbody><tfoot><tr><th><td><a><blockquote><hr><span><div><pre><code>';
        $clean = strip_tags((string) $clean, $allowed);

        // Hapus event handler on*="..." dan tautan javascript:
        $clean = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $clean);
        $clean = preg_replace('/(href|src)\s*=\s*(["\'])\s*javascript:[^"\']*\2/i', '$1="#"', (string) $clean);

        // Pastikan tabel tanpa atribut style tetap punya border rapi di Gmail/Outlook
        $clean = preg_replace('/<table(?![^>]*style=)([^>]*)>/i', '<table style="border-collapse:collapse;width:100%;margin:10px 0;font-size:13px;"$1>', (string) $clean);
        $clean = preg_replace('/<th(?![^>]*style=)([^>]*)>/i', '<th style="border:1px solid #cbd5e1;padding:6px 10px;background-color:#f1f5f9;font-weight:700;text-align:left;"$1>', (string) $clean);
        $clean = preg_replace('/<td(?![^>]*style=)([^>]*)>/i', '<td style="border:1px solid #cbd5e1;padding:6px 10px;text-align:left;vertical-align:top;"$1>', (string) $clean);

        return trim((string) $clean);
    }

    public function closeReplyModal()
    {
        $this->showReplyModal = false;
        $this->sendError = null;
        $this->reset(['replyTo', 'replyCc', 'replySubject', 'replyBody', 'forwardAttachments', 'emailMode']);
        $this->dispatch('email-editor-set-content', html: '');
        $this->resetNewAttachments();
    }


    public function render()
    {
        return view('livewire.admin.email-inbox', [
            'customers' => Customer::orderBy('company_name')->get()
        ])->layout('layouts.admin');
    }
}