<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WaMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/**
 * Proxy same-origin untuk preview & download dokumen/media WhatsApp di modal Mora Leads
 * (mengatasi X-Frame-Options: DENY dari chat.api.co.id & menyimpan salinan lokal).
 */
class WaMediaProxyController extends Controller
{
    public function show(Request $request, WaMessage $waMessage): Response
    {
        $rawUrl = trim((string) ($waMessage->media_url ?? ''));
        if ($rawUrl === '') {
            abort(404, 'Media tidak tersedia.');
        }

        $isDownload = $request->boolean('download', false);
        $ext = strtolower((string) pathinfo((string) parse_url($rawUrl, PHP_URL_PATH), PATHINFO_EXTENSION));
        $ext = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'pdf';
        $cachePath = "wa-media/msg-{$waMessage->id}.{$ext}";

        $body = null;
        $mime = $waMessage->media_mime ?: null;

        // 1. Jika media lokal (/storage/...) atau sudah di-cache di storage public
        if (str_starts_with($rawUrl, '/storage/')) {
            $rel = ltrim(substr($rawUrl, strlen('/storage/')), '/');
            if (Storage::disk('public')->exists($rel)) {
                $body = Storage::disk('public')->get($rel);
                $mime = $mime ?: Storage::disk('public')->mimeType($rel);
            }
        } elseif (Storage::disk('public')->exists($cachePath)) {
            $body = Storage::disk('public')->get($cachePath);
            $mime = $mime ?: Storage::disk('public')->mimeType($cachePath);
        }

        // 2. Ambil dari URL eksternal yang diizinkan (whitelist domain anti-SSRF)
        if ($body === null) {
            $host = strtolower((string) parse_url($rawUrl, PHP_URL_HOST));
            $allowedHosts = ['chat.api.co.id', 'api.co.id', 'use.api.co.id', 'portal.m2b.co.id'];
            if (!in_array($host, $allowedHosts, true)) {
                abort(403, 'Host media eksternal tidak diizinkan.');
            }

            $resp = Http::timeout(20)->get($rawUrl);
            if (!$resp->successful()) {
                abort(502, 'Gagal mengambil dokumen dari server WhatsApp.');
            }

            $body = $resp->body();
            $mime = $mime ?: trim(explode(';', (string) $resp->header('Content-Type'))[0]);

            // Simpan salinan lokal agar preview berikutnya instan & permanen
            try {
                Storage::disk('public')->put($cachePath, $body);
                if (!$waMessage->media_mime && $mime) {
                    $waMessage->update(['media_mime' => $mime]);
                }
            } catch (\Throwable) {
            }
        }

        $mime = $mime ?: ($ext === 'pdf' ? 'application/pdf' : 'application/octet-stream');
        $filename = "WA-Dokumen-{$waMessage->id}.{$ext}";
        $disposition = $isDownload ? 'attachment' : 'inline';

        return response($body, 200, [
            'Content-Type'           => $mime,
            'Content-Disposition'    => "{$disposition}; filename=\"{$filename}\"",
            'X-Frame-Options'        => 'SAMEORIGIN',
            'Cache-Control'          => 'private, max-age=86400',
        ]);
    }
}
