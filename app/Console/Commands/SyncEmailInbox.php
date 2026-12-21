<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\EmailAttachmentController;
use App\Models\SentEmail;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webklex\IMAP\Facades\Client;

class SyncEmailInbox extends Command
{
    protected $signature = 'email:sync {mailbox?} {--force} {--backfill} {--days=7} {--skip-sent}';
    protected $description = 'Sync IMAP email inbox & sent folder — fetches recent incoming and outgoing emails';

    protected array $mailboxes = ['sales', 'import', 'export', 'finance', 'gmail', 'pajak', 'shipping'];

    public function handle()
    {
        $targetMailbox = $this->argument('mailbox');
        $isForce = $this->option('force');

        $mailboxes = $targetMailbox ? [$targetMailbox] : $this->mailboxes;

        foreach ($mailboxes as $mailbox) {
            $this->info("------------------------------------------");
            $this->info("🔄 Memproses Akun: " . strtoupper($mailbox));
            $this->syncMailbox($mailbox, $isForce);
        }

        return Command::SUCCESS;
    }

    protected function syncMailbox(string $mailbox, bool $isForce = false)
    {
        try {
            $client = Client::account($mailbox);
            if (!$client->isConnected()) { $client->connect(); }

            // Outlook Fix: Cari folder INBOX atau folder lain yang mungkin menampung email masuk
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
                $this->error("   ❌ Folder masuk tidak ditemukan.");
                return;
            }

            $this->info("   📂 Scan Folder: {$targetFolder->name}");

            // Tentukan jumlah hari untuk fetch
            $days = (int) $this->option('days');
            $isBackfill = $this->option('backfill');

            if ($isBackfill) {
                // Mode backfill: ambil email 30 hari terakhir, limit 500
                $sinceDate = Carbon::now()->subDays(30);
                $limit = 500;
                $this->info("   ⏪ MODE BACKFILL: Mengambil email 30 hari terakhir (max {$limit})");
            } else {
                // Mode normal: ambil email N hari terakhir (default 7), limit 200
                $sinceDate = Carbon::now()->subDays($days);
                $limit = 200;
            }

            // Gunakan query SINCE untuk mengambil email berdasarkan tanggal
            // Ini jauh lebih andal daripada limit(20) yang bisa "kehabisan slot"
            try {
                $messages = $targetFolder->messages()
                    ->since($sinceDate)
                    ->limit($limit)
                    ->setFetchOrder('desc')
                    ->get();
            } catch (\Throwable $e) {
                // Fallback: jika SINCE tidak didukung server, gunakan all() dengan limit lebih besar
                Log::warning("IMAP SINCE query gagal untuk {$mailbox}, fallback ke all(): " . $e->getMessage());
                $this->warn("   ⚠️ Filter tanggal tidak didukung server, menggunakan fallback...");
                $messages = $targetFolder->messages()
                    ->all()
                    ->limit($limit)
                    ->setFetchOrder('desc')
                    ->get();
            }

            $this->info("   🔍 Memeriksa " . $messages->count() . " email (sejak " . $sinceDate->format('d M Y') . ")...");

            $syncedCount = 0;
            $skippedCount = 0;

            foreach ($messages as $message) {
                $uid = (int) $message->getUid();
                $msgId = (string)$message->getMessageId();

                // Cek ganda di database (UID & Message-ID)
                $exists = DB::table('emails')
                    ->where('mailbox', $mailbox)
                    ->where(function($q) use ($uid, $msgId) {
                        $q->where('uid', $uid)->orWhere('message_id', $msgId);
                    })->exists();

                if ($exists) {
                    $skippedCount++;
                    continue;
                }

                DB::beginTransaction();
                try {
                    $from = $message->getFrom()[0]->mail ?? 'unknown@m2b.co.id';
                    $fromName = $message->getFrom()[0]->personal ?? $from;
                    $subject = (string) $message->getSubject();
                    $dateObj = $message->getDate();
                    $date = $dateObj instanceof Carbon ? $dateObj : Carbon::parse($dateObj->first());
                    
                    // Body: ekstrak lengkap (HTML -> Text -> Inline Part -> Raw MIME) + bersihkan S/MIME & charset
                    $cleanedBody = \App\Http\Controllers\Admin\EmailAttachmentController::extractMessageBody($message);
                    $body = $cleanedBody !== '' ? $cleanedBody : "(Email Kosong)";

                    $subject = \App\Http\Controllers\Admin\EmailAttachmentController::ensureUtf8($subject);
                    $fromName = \App\Http\Controllers\Admin\EmailAttachmentController::ensureUtf8($fromName);

                    $emailId = DB::table('emails')->insertGetId([
                        'mailbox'    => $mailbox,
                        'uid'        => $uid,
                        'message_id' => $msgId,
                        'subject'    => $subject,
                        'from_email' => $from,
                        'from_name'  => $fromName,
                        'body'       => $body,
                        'is_read'    => $message->getFlags()->has('seen'),
                        'email_date' => $date,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $dangerousExtensions = ['php', 'phtml', 'php3', 'php4', 'php5', 'php7', 'php8', 'phar', 'exe', 'sh', 'bat', 'cmd', 'cgi', 'pl', 'py', 'svg', 'html', 'htm', 'shtml', 'htaccess'];
                    $videoExtensions = ['mp4', 'mov', 'avi', 'mkv', 'wmv', '3gp', 'webm', 'flv', 'm4v', 'mpeg', 'mpg'];

                    foreach ($message->getAttachments() as $att) {
                        $filename = $att->getName();
                        $rawExt = strtolower(pathinfo($filename, PATHINFO_EXTENSION) ?: 'bin');
                        $ext = in_array($rawExt, $dangerousExtensions, true) ? 'bin' : $rawExt;
                        $mimeType = $att->getMimeType();
                        $isVideo = in_array($rawExt, $videoExtensions, true) || str_starts_with(strtolower($mimeType ?? ''), 'video/');

                        // Hemat storage server: file video tidak disimpan ke disk server.
                        // Staf M2B dapat mengunduh langsung on-demand via IMAP streaming.
                        if ($isVideo) {
                            DB::table('email_attachments')->insert([
                                'email_id'   => $emailId,
                                'filename'   => $filename,
                                'file_path'  => '[IMAP_STREAM]',
                                'mime_type'  => $mimeType,
                                'size'       => $att->getSize(),
                                'created_at' => now(),
                            ]);
                            continue;
                        }

                        $path = "email_attachments/{$mailbox}/{$uid}";
                        $slug = Str::slug(pathinfo($filename, PATHINFO_FILENAME)) ?: 'attachment';
                        $fullPath = "{$path}/{$slug}_" . Str::random(16) . ".{$ext}";
                        Storage::disk('local')->put($fullPath, $att->getContent());

                        DB::table('email_attachments')->insert([
                            'email_id' => $emailId,
                            'filename' => $filename,
                            'file_path'=> $fullPath,
                            'mime_type'=> $mimeType,
                            'size' => $att->getSize(),
                            'created_at'=> now(),
                        ]);
                    }

                    DB::commit();
                    $syncedCount++;
                    $this->line("   ✅ SYNCED: [{$date->format('d M')}] {$subject}");

                } catch (\Throwable $e) {
                    DB::rollBack();
                    Log::error("Error syncing UID {$uid} [{$mailbox}]: " . $e->getMessage());
                    $this->warn("   ⚠️ Gagal sync UID {$uid}: " . Str::limit($e->getMessage(), 80));
                }
            }

            $this->info("   📊 Hasil INBOX: {$syncedCount} email baru, {$skippedCount} sudah ada.");

            // Sinkronisasi folder Sent (email keluar via Webmail/Browser/Gmail/HP)
            if (!$this->option('skip-sent')) {
                $this->syncSentFolder($client, $mailbox, $sinceDate, $limit);
            }

        } catch (\Throwable $e) {
            $this->error("   ❌ Koneksi Error [{$mailbox}]: " . $e->getMessage());
            Log::error("IMAP sync failed for {$mailbox}: " . $e->getMessage(), [
                'file' => $e->getFile() . ':' . $e->getLine(),
            ]);
        }
    }

    /**
     * Sinkronisasi semua folder Sent/Terkirim dari server IMAP (Hostinger, Kerjamail, Gmail, Outlook)
     * agar semua email keluar via browser Chrome / webmail / HP ikut tercatat di Portal M2B.
     */
    protected function syncSentFolder($client, string $mailbox, Carbon $sinceDate, int $limit): void
    {
        try {
            $sentFolders = $this->findSentFolders($client);

            if (empty($sentFolders)) {
                $this->warn("   ⚠️ Folder Sent tidak ditemukan untuk {$mailbox}.");
                return;
            }

            foreach ($sentFolders as $sentFolder) {
                $folderLabel = $sentFolder->full_name ?? $sentFolder->name;
                $this->info("   📤 Scan Folder Sent: {$folderLabel}");

                try {
                    $messages = $sentFolder->messages()
                        ->since($sinceDate)
                        ->limit($limit)
                        ->setFetchOrder('desc')
                        ->get();
                } catch (\Throwable $e) {
                    Log::warning("IMAP Sent SINCE query gagal untuk {$mailbox} ({$folderLabel}), fallback ke all(): " . $e->getMessage());
                    $messages = $sentFolder->messages()
                        ->all()
                        ->limit($limit)
                        ->setFetchOrder('desc')
                        ->get();
                }

                $synced = 0;
                $skipped = 0;

                foreach ($messages as $message) {
                    try {
                        $uid = (int) $message->getUid();
                        $msgId = trim((string) $message->getMessageId());

                        $fromList = $message->getFrom();
                        $fromEmail = $fromList[0]->mail ?? (config("imap.accounts.{$mailbox}.username") ?: "unknown@m2b.co.id");
                        $fromName = $fromList[0]->personal ?? null;

                        $toAddresses = $this->extractEmailAddresses($message->getTo());
                        $ccAddresses = $this->extractEmailAddresses($message->getCc());

                        $dateObj = $message->getDate();
                        $sentAt = $dateObj instanceof Carbon ? $dateObj : Carbon::parse($dateObj->first());

                        $inReplyTo = '';
                        try {
                            $inReplyTo = trim((string) $message->getInReplyTo());
                        } catch (\Throwable $e) {
                            $inReplyTo = '';
                        }

                        $cleanedBody = EmailAttachmentController::extractMessageBody($message);

                        $saved = $this->ingestSentMessage($mailbox, [
                            'imap_uid'    => $uid,
                            'message_id'  => $msgId !== '' ? $msgId : null,
                            'from_email'  => $fromEmail,
                            'from_name'   => $fromName,
                            'to_email'    => implode(', ', $toAddresses) ?: '(Tanpa Penerima)',
                            'cc_email'    => !empty($ccAddresses) ? implode(', ', $ccAddresses) : null,
                            'subject'     => EmailAttachmentController::ensureUtf8((string) $message->getSubject()) ?: '(No Subject)',
                            'body'        => $cleanedBody !== '' ? $cleanedBody : '(Email Kosong)',
                            'sent_at'     => $sentAt,
                            'in_reply_to' => $inReplyTo !== '' ? $inReplyTo : null,
                        ]);

                        if ($saved) {
                            $synced++;
                        } else {
                            $skipped++;
                        }
                    } catch (\Throwable $e) {
                        Log::error("Error syncing Sent UID [{$mailbox} / {$folderLabel}]: " . $e->getMessage());
                    }
                }

                $this->info("   📊 Hasil SENT ({$folderLabel}): {$synced} email keluar baru, {$skipped} sudah ada/terhubung.");
            }
        } catch (\Throwable $e) {
            Log::warning("IMAP Sent folder sync failed for {$mailbox}: " . $e->getMessage());
            $this->warn("   ⚠️ Gagal sync folder Sent [{$mailbox}]: " . Str::limit($e->getMessage(), 80));
        }
    }

    /**
     * Cari semua folder Sent pada akun IMAP (Hostinger/Kerjamail bisa punya Sent & Sent Items sekaligus,
     * dan Gmail berbahasa Indonesia memakai [Gmail]/Surat Terkirim).
     */
    protected function findSentFolders($client): array
    {
        $folders = $client->getFolders(true);
        $flat = [];

        $flatten = function ($list) use (&$flatten, &$flat) {
            foreach ($list as $folder) {
                $flat[] = $folder;
                if (!empty($folder->children) && count($folder->children) > 0) {
                    $flatten($folder->children);
                }
            }
        };
        $flatten($folders);

        $exactNames = [
            'sent',
            'sent items',
            'sent mail',
            'sent messages',
            'inbox.sent',
            '[gmail]/sent mail',
            '[gmail]/surat terkirim',
            'surat terkirim',
            'terkirim',
            'pesan terkirim',
        ];

        $matched = [];
        $seen = [];

        foreach ($flat as $folder) {
            $name = strtolower(trim((string) ($folder->name ?? '')));
            $fullName = strtolower(trim((string) ($folder->full_name ?? $name)));

            if (isset($seen[$fullName])) {
                continue;
            }

            $isMatch = in_array($name, $exactNames, true)
                || in_array($fullName, $exactNames, true)
                || str_ends_with($fullName, '/sent')
                || str_ends_with($fullName, '.sent')
                || str_ends_with($fullName, '/sent mail')
                || str_ends_with($fullName, '/sent items')
                || str_ends_with($fullName, '/sent messages')
                || str_ends_with($fullName, '/surat terkirim')
                || str_ends_with($fullName, '/pesan terkirim');

            if ($isMatch) {
                $seen[$fullName] = true;
                $matched[] = $folder;
            }
        }

        return $matched;
    }

    /**
     * Simpan satu email keluar dari IMAP Sent folder ke tabel sent_emails dengan
     * deduplikasi terhadap UID/Message-ID maupun record yang sebelumnya dikirim via Portal.
     *
     * Mengembalikan SentEmail baru jika berhasil di-insert, atau null jika duplikat/terhubung.
     */
    public function ingestSentMessage(string $mailbox, array $payload): ?SentEmail
    {
        $uid = isset($payload['imap_uid']) ? (int) $payload['imap_uid'] : null;
        $msgId = !empty($payload['message_id']) ? trim((string) $payload['message_id']) : null;
        $sentAt = $payload['sent_at'] instanceof Carbon
            ? $payload['sent_at']
            : Carbon::parse($payload['sent_at'] ?? now());
        $subject = trim((string) ($payload['subject'] ?? '(No Subject)'));
        $toEmail = trim((string) ($payload['to_email'] ?? ''));

        // 1. Cek duplikat pasti via (mailbox, imap_uid) atau (mailbox, message_id)
        $existing = SentEmail::where('mailbox', $mailbox)
            ->where(function ($q) use ($uid, $msgId) {
                if ($uid) {
                    $q->where('imap_uid', $uid);
                }
                if ($msgId) {
                    $uid ? $q->orWhere('message_id', $msgId) : $q->where('message_id', $msgId);
                }
            })
            ->first();

        if ($existing) {
            // Self-heal: jika sync lama sempat menyimpan '(Tanpa Penerima)', lengkapi sekarang
            if ($existing->to_email === '(Tanpa Penerima)' && $toEmail !== '' && $toEmail !== '(Tanpa Penerima)') {
                $existing->update([
                    'to_email' => Str::limit($toEmail, 255, ''),
                    'cc_email' => !empty($payload['cc_email'])
                        ? Str::limit((string) $payload['cc_email'], 255, '')
                        : $existing->cc_email,
                ]);
            }

            return null;
        }

        // 2. Cek apakah email ini sebenarnya dikirim lewat Portal M2B (dalam rentang ±15 menit)
        $primaryRecipient = strtolower(trim(explode(',', $toEmail)[0] ?? ''));
        if ($primaryRecipient !== '') {
            $portalMatch = SentEmail::where('mailbox', $mailbox)
                ->where('source', SentEmail::SOURCE_PORTAL)
                ->whereNull('imap_uid')
                ->where('subject', $subject)
                ->whereRaw('LOWER(to_email) LIKE ?', ['%' . $primaryRecipient . '%'])
                ->whereBetween('created_at', [
                    $sentAt->copy()->subMinutes(15),
                    $sentAt->copy()->addMinutes(15),
                ])
                ->first();

            if ($portalMatch) {
                $portalMatch->update([
                    'imap_uid'   => $uid,
                    'message_id' => $msgId ?? $portalMatch->message_id,
                    'from_email' => $portalMatch->from_email ?: ($payload['from_email'] ?? null),
                    'sent_at'    => $portalMatch->sent_at ?? $sentAt,
                ]);
                return null;
            }
        }

        // 3. Simpan sebagai email keluar dari luar portal (Webmail / Browser / Gmail / HP)
        $fromName = !empty($payload['from_name'])
            ? EmailAttachmentController::ensureUtf8((string) $payload['from_name'])
            : null;
        $displaySender = $fromName && $fromName !== ($payload['from_email'] ?? '')
            ? "{$fromName} (Webmail/Browser)"
            : 'Webmail / Browser';

        $sentEmail = SentEmail::create([
            'mailbox'    => $mailbox,
            'source'     => SentEmail::SOURCE_EXTERNAL,
            'imap_uid'   => $uid,
            'message_id' => $msgId,
            'from_email' => $payload['from_email'] ?? null,
            'to_email'   => Str::limit($toEmail ?: '(Tanpa Penerima)', 255, ''),
            'cc_email'   => !empty($payload['cc_email']) ? Str::limit((string) $payload['cc_email'], 255, '') : null,
            'subject'    => Str::limit($subject, 255, ''),
            'body'       => (string) ($payload['body'] ?? '(Email Kosong)'),
            'user_id'    => null,
            'user_name'  => Str::limit($displaySender, 255, ''),
            'sent_at'    => $sentAt,
        ]);

        // 4. Tandai email masuk terkait di Inbox sebagai sudah dibalas (jika balasan dari Webmail)
        $this->markRepliedInboxEmail($mailbox, $payload['in_reply_to'] ?? null, $subject, $primaryRecipient, $sentAt);

        return $sentEmail;
    }

    /**
     * Ekstrak daftar alamat email dari Webklex\PHPIMAP\Attribute (getTo/getCc) maupun array biasa.
     */
    protected function extractEmailAddresses($attribute): array
    {
        if (empty($attribute)) {
            return [];
        }

        $items = is_object($attribute) && method_exists($attribute, 'toArray')
            ? $attribute->toArray()
            : (is_array($attribute) ? $attribute : [$attribute]);

        $addresses = [];
        foreach ($items as $addr) {
            if (is_object($addr) && !empty($addr->mail)) {
                $addresses[] = trim((string) $addr->mail);
            } elseif (is_array($addr) && !empty($addr['mail'])) {
                $addresses[] = trim((string) $addr['mail']);
            } elseif (is_string($addr) && preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $addr, $m)) {
                $addresses[] = $m[0];
            }
        }

        return array_values(array_unique(array_filter($addresses)));
    }

    /**
     * Jika email keluar via Webmail adalah balasan (memiliki In-Reply-To atau subjek "Re: ..."),
     * tandai email masuk yang sesuai di tabel `emails` sebagai sudah dibalas.
     */
    protected function markRepliedInboxEmail(
        string $mailbox,
        ?string $inReplyTo,
        string $subject,
        string $primaryRecipient,
        Carbon $sentAt
    ): void {
        if (!empty($inReplyTo)) {
            $updated = DB::table('emails')
                ->where('mailbox', $mailbox)
                ->where('message_id', $inReplyTo)
                ->whereNull('replied_at')
                ->update(['replied_at' => $sentAt]);

            if ($updated > 0) {
                return;
            }
        }

        if ($primaryRecipient !== '' && preg_match('/^(re|fwd|fw)\s*:/i', $subject)) {
            $cleanSubject = trim((string) preg_replace('/^((re|fwd|fw)\s*:\s*)+/i', '', $subject));
            if ($cleanSubject !== '') {
                DB::table('emails')
                    ->where('mailbox', $mailbox)
                    ->whereRaw('LOWER(from_email) = ?', [$primaryRecipient])
                    ->where('subject', $cleanSubject)
                    ->whereNull('replied_at')
                    ->orderByDesc('email_date')
                    ->limit(1)
                    ->update(['replied_at' => $sentAt]);
            }
        }
    }
}