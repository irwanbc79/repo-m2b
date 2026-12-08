<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Webklex\IMAP\Facades\Client;

class EmailAttachmentController extends Controller
{
    /**
     * Download or preview attachment by mailbox & id.
     * Checks local (private) storage first, then public (legacy).
     */
    public function download(string $mailbox, string $id, Request $request)
    {
        // Get attachment from database
        $attachment = DB::table('email_attachments')->where('id', $id)->first();
        
        if (!$attachment) {
            abort(404, 'Attachment not found in database');
        }

        // Verify attachment matches the requested mailbox via emails table
        $email = DB::table('emails')->where('id', $attachment->email_id)->first();
        if (!$email || $email->mailbox !== $mailbox) {
            abort(404, 'Mailbox mismatch or email not found');
        }
        
        // Locate file: check local (private) storage first, then public (legacy) storage
        $disk = null;
        $relativePath = $attachment->file_path;

        // Khusus video atau file berstatus [IMAP_STREAM]: langsung alirkan dari mail server
        if ($relativePath === '[IMAP_STREAM]') {
            return $this->streamFromImap($email, $attachment, $request);
        }

        if ($relativePath && Storage::disk('local')->exists($relativePath)) {
            $disk = 'local';
        } elseif ($relativePath && Storage::disk('public')->exists($relativePath)) {
            $disk = 'public';
        } else {
            // Also check if stored with 'public/' prefix in path column
            $strippedPath = preg_replace('#^public/#', '', $relativePath ?? '');
            if ($strippedPath && Storage::disk('public')->exists($strippedPath)) {
                $disk = 'public';
                $relativePath = $strippedPath;
            } elseif ($strippedPath && Storage::disk('local')->exists($strippedPath)) {
                $disk = 'local';
                $relativePath = $strippedPath;
            } else {
                // File tidak ditemukan di disk: coba fallback stream langsung dari IMAP
                return $this->streamFromImap($email, $attachment, $request);
            }
        }
        
        $fullPath = Storage::disk($disk)->path($relativePath);
        $detectedMime = @mime_content_type($fullPath) ?: ($attachment->mime_type ?? 'application/octet-stream');
        $filename = $attachment->filename ?: basename($attachment->file_path);
        $cleanFilename = str_replace(['"', "\r", "\n"], '', $filename);
        
        // Check if inline preview requested
        $mode = $request->query('mode', 'attachment');
        
        $allowedInlineMimes = [
            'application/pdf',
            'image/jpeg',
            'image/png',
            'image/webp',
            'image/gif',
        ];

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline';",
        ];

        if ($mode === 'inline' && in_array(strtolower($detectedMime), $allowedInlineMimes, true)) {
            return response()->file($fullPath, array_merge($headers, [
                'Content-Type' => $detectedMime,
                'Content-Disposition' => 'inline; filename="' . $cleanFilename . '"',
            ]));
        }
        
        // Default: download
        return response()->download($fullPath, $cleanFilename, array_merge($headers, [
            'Content-Type' => $detectedMime,
        ]));
    }

    /**
     * Stream attachment langsung dari mail server IMAP tanpa menyimpan file ke disk server.
     * Menghemat storage hosting & inode untuk file besar seperti video operasional / unboxing kargo.
     */
    protected function streamFromImap($email, $attachment, ?Request $request = null)
    {
        @set_time_limit(300);

        try {
            $client = Client::account($email->mailbox);
            if (!$client->isConnected()) {
                $client->connect();
            }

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
                abort(502, 'Folder kotak masuk tidak ditemukan di mail server.');
            }

            $message = null;
            try {
                $result = $targetFolder->messages()->getMessageByUid($email->uid);
                if ($result && is_object($result)) {
                    $message = method_exists($result, 'first') ? $result->first() : $result;
                }
            } catch (\Throwable $e) {
                // Fallback pencarian by UID
            }

            if (!$message) {
                try {
                    $col = $targetFolder->messages()->whereUid($email->uid)->get();
                    $message = $col->first();
                } catch (\Throwable $e2) {
                    // Ignore
                }
            }

            if (!$message) {
                abort(404, 'Email tidak ditemukan di mail server (mungkin sudah dihapus dari kotak masuk).');
            }

            $targetAtt = null;
            foreach ($message->getAttachments() as $att) {
                if ($att->getName() === $attachment->filename) {
                    $targetAtt = $att;
                    break;
                }
            }

            if (!$targetAtt) {
                abort(404, 'File lampiran tidak ditemukan di dalam email pada mail server.');
            }

            $content = $targetAtt->getContent();
            $actualSize = strlen($content);
            $cleanFilename = str_replace(['"', "\r", "\n"], '', $attachment->filename);
            $mime = $targetAtt->getMimeType() ?: ($attachment->mime_type ?? 'application/octet-stream');

            // Sinkronisasi ukuran file riil yang sudah ter-decode (bukan ukuran base64 transfer)
            if ((int) $attachment->size !== $actualSize) {
                try {
                    DB::table('email_attachments')
                        ->where('id', $attachment->id)
                        ->update(['size' => $actualSize]);
                } catch (\Throwable $e) {
                    // Ignore
                }
            }

            $mode = $request ? $request->query('mode', 'attachment') : 'attachment';
            $dispositionType = ($mode === 'inline') ? 'inline' : 'attachment';

            return response($content, 200, [
                'Content-Type' => $mime,
                'Content-Length' => $actualSize,
                'Content-Disposition' => $dispositionType . '; filename="' . $cleanFilename . '"',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'no-cache, private',
            ]);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::error("Gagal stream lampiran dari IMAP [{$email->mailbox} - UID {$email->uid}]: " . $e->getMessage());
            abort(502, 'Gagal mengunduh lampiran dari mail server: ' . $e->getMessage());
        }
    }

    /**
     * Ekstrak body email secara menyeluruh dari objek pesan IMAP:
     * HTML body -> Text body -> inline/pkcs7 attachment -> raw MIME + S/MIME unwrap.
     * Menangani email bank (BCA inline/multipart, Mandiri S/MIME pkcs7-mime) serta charset non-UTF8.
     */
    public static function extractMessageBody($message): string
    {
        $candidate = '';

        try {
            $html = (string) ($message->getHTMLBody() ?: '');
            if (trim($html) !== '') {
                $cleaned = self::cleanEmailBody($html);
                if ($cleaned !== '') {
                    return self::ensureUtf8($cleaned);
                }
            }

            $text = (string) ($message->getTextBody() ?: '');
            if (trim($text) !== '') {
                $cleaned = self::cleanEmailBody($text);
                if ($cleaned !== '') {
                    return self::ensureUtf8($cleaned);
                }
            }
        } catch (\Throwable $e) {
            // lanjut ke fallback
        }

        // Fallback 1: Part inline/attachment (mis. KlikBCA text/html inline atau Mandiri smime.p7m)
        try {
            foreach ($message->getAttachments() as $att) {
                $mime = strtolower((string) $att->getMimeType());
                $name = strtolower((string) $att->getName());

                if (str_contains($name, 'smime.p7s')) {
                    continue;
                }

                if (str_contains($mime, 'pkcs7-mime') || str_ends_with($name, '.p7m')) {
                    $unwrapped = self::unwrapPkcs7((string) $att->getContent());
                    if ($unwrapped !== null) {
                        $cleaned = self::cleanEmailBody($unwrapped);
                        if ($cleaned !== '') {
                            return self::ensureUtf8($cleaned);
                        }
                    }
                    continue;
                }

                if (str_contains($mime, 'text/html') || str_ends_with($name, '.html') || str_ends_with($name, '.htm')) {
                    $cleaned = self::cleanEmailBody((string) $att->getContent());
                    if ($cleaned !== '') {
                        return self::ensureUtf8($cleaned);
                    }
                }

                if ($candidate === '' && (str_contains($mime, 'text/plain') || str_ends_with($name, '.txt'))) {
                    $cleaned = self::cleanEmailBody((string) $att->getContent());
                    if ($cleaned !== '') {
                        $candidate = $cleaned;
                    }
                }
            }
        } catch (\Throwable $e) {
            // ignore
        }

        if ($candidate !== '') {
            return self::ensureUtf8($candidate);
        }

        // Fallback 2: Raw body + S/MIME PKCS7 unwrap (untuk application/pkcs7-mime penuh)
        if (method_exists($message, 'getRawBody')) {
            try {
                $rawBody = (string) $message->getRawBody();
                $rawHeader = method_exists($message, 'getHeader') ? (string) ($message->getHeader()?->raw ?? '') : '';

                if (trim($rawBody) !== '') {
                    $fullMime = $rawHeader !== '' ? (rtrim($rawHeader) . "\r\n\r\n" . $rawBody) : $rawBody;
                    foreach ([$fullMime, $rawBody] as $input) {
                        $unwrapped = self::unwrapPkcs7($input);
                        if ($unwrapped !== null) {
                            $cleaned = self::cleanEmailBody($unwrapped);
                            if ($cleaned !== '') {
                                return self::ensureUtf8($cleaned);
                            }
                        }
                    }

                    $cleaned = self::cleanEmailBody($rawBody);
                    if ($cleaned !== '') {
                        return self::ensureUtf8($cleaned);
                    }
                }
            } catch (\Throwable $e) {
                // ignore
            }
        }

        return '';
    }

    /**
     * Buka amplop S/MIME (application/pkcs7-mime / smime.p7m / DER SignedData)
     * menggunakan OpenSSL tanpa memutus jika sertifikat pengirim self-signed.
     */
    public static function unwrapPkcs7(string $payload): ?string
    {
        if (!function_exists('openssl_pkcs7_verify') || trim($payload) === '') {
            return null;
        }

        $candidates = [];
        if (preg_match('/Content-Type:\s*application\/(?:x-)?pkcs7-mime/i', $payload)) {
            $candidates[] = $payload;
        } else {
            // Bungkus payload base64 atau DER biner ke format S/MIME agar bisa dibaca openssl_pkcs7_verify
            $isBase64 = (bool) preg_match('/^[A-Za-z0-9+\/\r\n=]+$/', trim($payload));
            $b64 = $isBase64 ? trim($payload) : chunk_split(base64_encode($payload));
            $candidates[] = "MIME-Version: 1.0\r\n"
                . "Content-Type: application/pkcs7-mime; smime-type=signed-data; name=\"smime.p7m\"\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . $b64;
        }

        foreach ($candidates as $smime) {
            $inFile = tempnam(sys_get_temp_dir(), 'p7m_in_');
            $outFile = tempnam(sys_get_temp_dir(), 'p7m_out_');
            if (!$inFile || !$outFile) {
                continue;
            }

            try {
                file_put_contents($inFile, $smime);
                $flags = PKCS7_NOVERIFY | PKCS7_NOSIGS;
                @openssl_pkcs7_verify($inFile, $flags, null, [], null, $outFile);
                $content = @file_get_contents($outFile);
                if (is_string($content) && trim($content) !== '') {
                    return $content;
                }
            } finally {
                @unlink($inFile);
                @unlink($outFile);
            }
        }

        return null;
    }

    /**
     * Konversi string ke UTF-8 secara aman tanpa merusak karakter Windows-1252 / ISO-8859-1.
     */
    public static function ensureUtf8(string $text): string
    {
        if ($text === '') {
            return '';
        }

        if (mb_check_encoding($text, 'UTF-8')) {
            return $text;
        }

        $detected = @mb_detect_encoding($text, ['UTF-8', 'Windows-1252', 'ISO-8859-1', 'ASCII'], true);
        if ($detected && $detected !== 'UTF-8') {
            $converted = @mb_convert_encoding($text, 'UTF-8', $detected);
            if ($converted !== false) {
                return $converted;
            }
        }

        return mb_convert_encoding($text, 'UTF-8', 'UTF-8');
    }

    /**
     * Bersihkan header teknis MIME/RFC 822 (Delivered-To, DKIM, Message-ID, dll),
     * buang residu biner S/MIME (misal dari Bank Mandiri), dan decode payload
     * quoted-printable/base64 bila ada.
     */
    public static function cleanEmailBody(?string $rawBody): string
    {
        if ($rawBody === null) {
            return '';
        }

        $body = trim($rawBody);
        if ($body === '' || $body === '(Email Kosong)') {
            return '';
        }

        // Loop hanya jika AWAL string (\A) berupa blok header RFC 822 — jangan pernah
        // memotong baris "From:" / "To:" yang berada di tengah isi email (mis. email BCA).
        while (preg_match('/\A(?:Delivered-To|DKIM-Signature|Received|Return-Path|From|To|Subject|Message-ID|MIME-Version|Content-Type|Content-Transfer-Encoding|X-Mailer|X-Priority):/i', $body)) {
            $parts = preg_split("/\r?\n\r?\n/", $body, 2);
            if (count($parts) < 2) {
                break;
            }

            $headerPart = $parts[0];
            $candidateBody = $parts[1];

            // Cek encoding pada header
            if (preg_match('/Content-Transfer-Encoding:\s*quoted-printable/i', $headerPart)) {
                $candidateBody = quoted_printable_decode($candidateBody);
            } elseif (preg_match('/Content-Transfer-Encoding:\s*base64/i', $headerPart)) {
                $decoded = base64_decode($candidateBody, true);
                if ($decoded !== false && strlen($decoded) > 0) {
                    $candidateBody = $decoded;
                }
            }

            $body = trim($candidateBody);
        }

        // Jika masih ada boundary multipart MIME yang belum terpecah, ambil isi part-nya (utamakan text/html)
        if (preg_match('/^--([a-zA-Z0-9\'\(\)\+_\,\-\.\/\:\=\?]{4,70})\s*$/m', $body, $bMatches)) {
            $boundary = preg_quote($bMatches[1], '/');
            $sections = @preg_split('/--' . $boundary . '(--)?/', $body);
            if (is_array($sections)) {
                $plainFallback = null;
                foreach ($sections as $sec) {
                    $sec = trim($sec);
                    if (empty($sec)) continue;
                    if (preg_match('/Content-Type:\s*text\/(html|plain)/i', $sec, $typeMatch)) {
                        $subParts = preg_split("/\r?\n\r?\n/", $sec, 2);
                        if (isset($subParts[1])) {
                            $partBody = $subParts[1];
                            if (preg_match('/Content-Transfer-Encoding:\s*quoted-printable/i', $subParts[0])) {
                                $partBody = quoted_printable_decode($partBody);
                            } elseif (preg_match('/Content-Transfer-Encoding:\s*base64/i', $subParts[0])) {
                                $decoded = base64_decode(preg_replace('/\s+/', '', $partBody), true);
                                if ($decoded !== false) $partBody = $decoded;
                            }
                            if (strtolower($typeMatch[1]) === 'html') {
                                $body = trim($partBody);
                                $plainFallback = null;
                                break;
                            }
                            if ($plainFallback === null) {
                                $plainFallback = trim($partBody);
                            }
                        }
                    }
                }
                if ($plainFallback !== null) {
                    $body = $plainFallback;
                }
            }
        }

        // Deteksi apakah teks mengandung sampah biner/PKCS7 (baik '?' maupun Latin-1 hasil konversi UTF-8 seperti 'éb½êÞu...')
        // Abaikan karakter whitespace/preheader filler UTF-8 yang sah (NBSP, ZWNJ, ZWJ, CGJ, soft hyphen) agar email HTML modern tidak salah terpotong.
        $isGarbled = static function (string $text): bool {
            $cleaned = preg_replace('/[\x{00A0}\x{00AD}\x{034F}\x{200B}-\x{200F}\x{2028}-\x{202F}\x{FEFF}]/u', '', $text) ?? $text;
            $len = mb_strlen($cleaned, 'UTF-8');
            if ($len === 0) {
                return false;
            }
            if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\xEF\xBF\xBD]/', $cleaned)) {
                return true;
            }
            $qCount = substr_count($cleaned, '?');
            if ($qCount >= 5 && ($qCount / $len) >= 0.05) {
                return true;
            }
            // Hitung karakter non-ASCII (mis. é, ½, ê, Þ, ¶, §, ˆ dari PKCS7 ASN.1 yang terkonversi Windows-1252)
            $nonAsciiCount = preg_match_all('/[^\x09\x0A\x0D\x20-\x7E]/u', $cleaned);
            return $nonAsciiCount >= 10 && ($nonAsciiCount / $len) >= 0.08;
        };

        // Jika ada header MIME/HTML/salam yang tertanam di dalam amplop PKCS7, lompat langsung ke sana
        if (preg_match('/(?:<!DOCTYPE\s+html|<html\b|<head\b|<body\b|<table\b|<div\b|<p\b)/i', $body, $htmlMatch, PREG_OFFSET_CAPTURE)) {
            $offset = (int) $htmlMatch[0][1];
            if ($offset > 0 && $isGarbled(substr($body, 0, $offset))) {
                $body = trim(substr($body, $offset));
            }
        } elseif (preg_match('/(MIME-Version:|Content-Type:\s*(?:text|multipart)\/|Dear\s+Valued\s+Customer|Kepada\s+Yth|Yth\.|Beneficiary\s+Information|Date\s*\/\s*Time)/i', $body, $textMatch, PREG_OFFSET_CAPTURE)) {
            $offset = (int) $textMatch[0][1];
            if ($offset > 0 && $isGarbled(substr($body, 0, $offset))) {
                $body = trim(substr($body, $offset));
                // Jika barusan melompat ke MIME-Version / Content-Type, jalankan ulang pembersih header & multipart
                if (preg_match('/\A(?:MIME-Version|Content-Type):/i', $body)) {
                    return self::cleanEmailBody($body);
                }
            }
        }

        // Buang trailer sertifikat/signature PKCS7 di akhir teks:
        // Untuk HTML yang memiliki </html>, cukup buang residu garbled SETELAH </html> (jangan memotong di tengah tag HTML).
        // Untuk plain text, potong mulai baris dengan dominan karakter biner/non-ASCII.
        $isHtmlDoc = (bool) preg_match('/<(?:!DOCTYPE\s+html|html|head|body|table|div)\b/i', $body);
        if ($isHtmlDoc) {
            if (preg_match('/<\/html>/i', $body, $endHtmlMatch, PREG_OFFSET_CAPTURE)) {
                $endPos = (int) $endHtmlMatch[0][1] + strlen($endHtmlMatch[0][0]);
                $afterHtml = trim(substr($body, $endPos));
                if ($afterHtml !== '' && $isGarbled($afterHtml)) {
                    $body = substr($body, 0, $endPos);
                }
            }
        } else {
            $lines = preg_split("/\r?\n/", $body);
            if (is_array($lines) && count($lines) >= 2) {
                $cleanLines = [];
                $hitTrailer = false;
                foreach ($lines as $idx => $line) {
                    if ($idx > 0 && !$hitTrailer && strlen(trim($line)) > 30 && $isGarbled($line)) {
                        $hitTrailer = true;
                        break;
                    }
                    $cleanLines[] = $line;
                }
                if ($hitTrailer && count($cleanLines) >= 2) {
                    $body = implode("\n", $cleanLines);
                }
            }
        }

        // Bersihkan karakter kontrol non-cetak yang tersisa
        $body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $body) ?? $body;

        // Jika seluruh isi hanya berupa residu biner (terlalu banyak '?' atau non-ASCII garbled), anggap kosong agar di-refetch dari IMAP
        if (!$isHtmlDoc && strlen($body) > 40 && $isGarbled($body) && !preg_match('/(Dear\s+Valued\s+Customer|Kepada\s+Yth|Beneficiary|Sender\s+Name)/i', $body)) {
            return '';
        }

        return trim($body);
    }

    /**
     * Sanitize untrusted email HTML against Stored XSS before rendering in iframe.
     */
    public static function sanitizeEmailHtml(string $html): string
    {
        // Strip dangerous executable/embedded elements
        $html = preg_replace('#<(script|object|embed|applet|iframe|frame|frameset|meta|base)\b[^>]*>.*?</\1>#is', '', $html) ?? $html;
        $html = preg_replace('#<(script|object|embed|applet|iframe|frame|frameset|meta|base)\b[^>]*/?>#is', '', $html) ?? $html;

        // Strip inline event handlers (onload=, onerror=, onclick=, etc.)
        $html = preg_replace('/\s+on[a-z]+\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;

        // Neutralize javascript: / vbscript: / data:text/html URIs in href/src/action
        $html = preg_replace('/\b(href|src|action|formaction|xlink:href)\s*=\s*(["\']?)\s*(?:javascript|vbscript|data\s*:\s*text\/html)\s*:[^"\'>\s]*/i', '$1=$2#', $html) ?? $html;

        return $html;
    }

    /**
     * Show email body (HTML) for iframe.
     * Bypasses Livewire JSON payload limit/WAF rules.
     */
    public function showBody(string $id)
    {
        $email = DB::table('emails')->where('id', $id)->first();

        // PENTING: jangan abort(404) di sini.
        // Endpoint ini dipanggil dari dalam <iframe> pada halaman inbox,
        // sehingga abort(404) akan menampilkan halaman error 404 (skater)
        // di dalam konten inbox. Selalu balas 200 dengan pesan yang ramah.
        if (!$email) {
            $html = '<div style="font-family:system-ui,-apple-system,sans-serif;color:#6b7280;'
                . 'padding:2.5rem;text-align:center">'
                . '<p style="font-size:14px;font-weight:600;color:#374151;margin:0 0 .35rem">'
                . 'Konten email tidak tersedia</p>'
                . '<p style="font-size:12px;margin:0">Email mungkin belum tersinkron. '
                . 'Klik <b>Sync Now</b> lalu buka kembali email ini.</p></div>';
        } else {
            $cleanedBody = self::cleanEmailBody((string) $email->body);

            // Jika di database masih tersimpan "(Email Kosong)" (mis. email BCA lama),
            // coba ambil ulang langsung dari server IMAP dan simpan hasilnya.
            if ($cleanedBody === '') {
                try {
                    $client = Client::account($email->mailbox);
                    if (!$client->isConnected()) {
                        $client->connect();
                    }
                    $targetFolder = null;
                    foreach ($client->getFolders() as $folder) {
                        $name = strtolower($folder->name);
                        if ($name === 'inbox' || str_contains($name, 'fokus') || str_contains($name, 'focused')) {
                            $targetFolder = $folder;
                            break;
                        }
                    }
                    if ($targetFolder) {
                        $msg = null;
                        try {
                            $res = $targetFolder->messages()->getMessageByUid($email->uid);
                            $msg = ($res && is_object($res) && method_exists($res, 'first')) ? $res->first() : $res;
                        } catch (\Throwable $e) {
                            $msg = null;
                        }
                        if (!$msg) {
                            try {
                                $msg = $targetFolder->messages()->whereUid($email->uid)->get()->first();
                            } catch (\Throwable $e2) {
                                $msg = null;
                            }
                        }
                        if ($msg) {
                            $refetched = self::extractMessageBody($msg);
                            if ($refetched !== '') {
                                $cleanedBody = $refetched;
                                DB::table('emails')->where('id', $email->id)->update(['body' => $cleanedBody]);
                            }
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("Auto-refetch body IMAP gagal [{$email->mailbox} - UID {$email->uid}]: " . $e->getMessage());
                }
            }

            if ($cleanedBody === '') {
                $html = '<p style="font-family:system-ui,sans-serif;color:#9ca3af;padding:1.5rem">'
                    . '(Konten email kosong)</p>';
            } else {
                // Cek apakah isi email berupa HTML atau plain text
                $hasHtmlTags = preg_match("/<[a-z][\s\S]*>/i", $cleanedBody);
                
                if (!$hasHtmlTags) {
                    // Plain text: bungkus dengan styling bersih, modern, dan nyaman di mata
                    $html = '<!DOCTYPE html>
                    <html>
                    <head>
                        <meta charset="utf-8">
                        <meta name="viewport" content="width=device-width, initial-scale=1">
                        <style>
                            body {
                                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                                font-size: 14px;
                                line-height: 1.7;
                                color: #1e293b;
                                background-color: #ffffff;
                                padding: 24px;
                                margin: 0;
                                word-break: break-word;
                            }
                            .plain-email-content {
                                white-space: pre-wrap;
                                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
                                font-size: 13.5px;
                                line-height: 1.75;
                                color: #1e293b;
                                letter-spacing: 0.01em;
                            }
                        </style>
                    </head>
                    <body>
                        <div class="plain-email-content">' . e($cleanedBody) . '</div>
                    </body>
                    </html>';
                } else {
                    $sanitizedBody = self::sanitizeEmailHtml($cleanedBody);

                    // HTML: Inject CSS global untuk menormalkan tampilan
                    $styleBlock = '<style>
                        body {
                            font-family: system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
                            font-size: 14px;
                            line-height: 1.6;
                            color: #374151;
                            padding: 1.5rem;
                            margin: 0;
                            word-break: break-word;
                        }
                        img {
                            max-width: 100% !important;
                            height: auto !important;
                        }
                        table {
                            max-width: 100% !important;
                            width: 100% !important;
                            border-collapse: collapse !important;
                        }
                    </style>';
                    
                    if (str_contains(strtolower($sanitizedBody), '</head>')) {
                        $html = str_ireplace('</head>', $styleBlock . '</head>', $sanitizedBody);
                    } else {
                        $html = $styleBlock . $sanitizedBody;
                    }
                }
            }
        }

        // Header anti-cache & CSP anti-XSS: cegah eksekusi script di dalam iframe email
        return response($html)
            ->header('Content-Type', 'text/html; charset=UTF-8')
            ->header('X-Frame-Options', 'SAMEORIGIN')
            ->header('X-Content-Type-Options', 'nosniff')
            ->header('Content-Security-Policy', "default-src 'none'; script-src 'none'; object-src 'none'; base-uri 'none'; form-action 'none'; img-src * data: blob: cid:; style-src 'unsafe-inline' https:; font-src * data:; frame-ancestors 'self';")
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache')
            ->header('X-LiteSpeed-Cache-Control', 'no-cache');
    }
}
