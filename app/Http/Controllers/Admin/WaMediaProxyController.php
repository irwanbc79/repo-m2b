<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\WaMessage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\IOFactory;
use ZipArchive;

/**
 * Proxy same-origin untuk preview & download dokumen/media WhatsApp di modal Mora Leads
 * (mengatasi X-Frame-Options: DENY dari chat.api.co.id, menyimpan salinan lokal,
 * serta merender preview native untuk Excel .xlsx/.xls/.csv dan Word .docx secara privat di server M2B).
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

            try {
                Storage::disk('public')->put($cachePath, $body);
                if (!$waMessage->media_mime && $mime) {
                    $waMessage->update(['media_mime' => $mime]);
                }
            } catch (\Throwable) {
            }
        }

        $filename = "WA-Dokumen-{$waMessage->id}.{$ext}";
        $downloadUrl = route('admin.mora-leads.media', ['waMessage' => $waMessage->id, 'download' => 1]);

        // 3. Mode Preview (inline di iframe): render native HTML untuk Excel, Word, atau file non-PDF/non-gambar
        if (!$isDownload) {
            if (in_array($ext, ['xlsx', 'xls', 'ods', 'csv'], true)) {
                return $this->renderSpreadsheetPreview($body, $ext, $filename, $downloadUrl);
            }
            if ($ext === 'docx') {
                return $this->renderDocxPreview($body, $filename, $downloadUrl);
            }
            if (!in_array($ext, ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif', 'txt'], true)) {
                return $this->renderFallbackCard($filename, $ext, strlen($body), $downloadUrl);
            }
        }

        $resolvedMime = $this->mimeForExtension($ext, $mime);
        $disposition = $isDownload ? 'attachment' : 'inline';

        return response($body, 200, [
            'Content-Type'        => $resolvedMime,
            'Content-Disposition' => "{$disposition}; filename=\"{$filename}\"",
            'X-Frame-Options'     => 'SAMEORIGIN',
            'Cache-Control'       => 'private, max-age=86400',
        ]);
    }

    protected function mimeForExtension(string $ext, ?string $fallback): string
    {
        return match ($ext) {
            'pdf'  => 'application/pdf',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls'  => 'application/vnd.ms-excel',
            'csv'  => 'text/csv; charset=utf-8',
            'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'doc'  => 'application/msword',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'ppt'  => 'application/vnd.ms-powerpoint',
            'jpg', 'jpeg' => 'image/jpeg',
            'png'  => 'image/png',
            'webp' => 'image/webp',
            'gif'  => 'image/gif',
            'txt'  => 'text/plain; charset=utf-8',
            'zip'  => 'application/zip',
            default => ($fallback && $fallback !== 'application/octet-stream') ? $fallback : 'application/octet-stream',
        };
    }

    protected function renderSpreadsheetPreview(string $binary, string $ext, string $filename, string $downloadUrl): Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'm2b_xls_') . '.' . $ext;
        file_put_contents($tmp, $binary);

        try {
            $spreadsheet = IOFactory::load($tmp);
            $sheetTabs = '';
            $sheetPanels = '';

            foreach ($spreadsheet->getAllSheets() as $idx => $sheet) {
                $title = e($sheet->getTitle());
                $activeTab = $idx === 0 ? ' active' : '';
                $activePanel = $idx === 0 ? '' : ' style="display:none"';
                $sheetTabs .= "<button type=\"button\" class=\"tab{$activeTab}\" onclick=\"showSheet({$idx}, this)\">{$title}</button>";

                $rows = $sheet->toArray(null, true, true, false);
                $maxRows = min(count($rows), 300);
                $table = '<table><tbody>';
                $nonEmptyCount = 0;

                for ($r = 0; $r < $maxRows; $r++) {
                    $row = $rows[$r] ?? [];
                    // Cek apakah baris benar-benar kosong
                    $hasVal = false;
                    $maxCol = min(count($row), 30);
                    for ($c = 0; $c < $maxCol; $c++) {
                        if (trim((string) ($row[$c] ?? '')) !== '') {
                            $hasVal = true;
                            break;
                        }
                    }
                    if (!$hasVal) {
                        continue;
                    }
                    $nonEmptyCount++;
                    $tag = $nonEmptyCount === 1 ? 'th' : 'td';
                    $table .= '<tr><td class="rn">' . ($r + 1) . '</td>';
                    for ($c = 0; $c < $maxCol; $c++) {
                        $val = e((string) ($row[$c] ?? ''));
                        $table .= "<{$tag}>{$val}</{$tag}>";
                    }
                    $table .= '</tr>';
                }

                if ($nonEmptyCount === 0) {
                    $table .= '<tr><td class="empty">Sheet kosong</td></tr>';
                }
                $table .= '</tbody></table>';
                $extraNote = count($rows) > 300 ? '<div class="note">Menampilkan 300 baris pertama dari ' . count($rows) . ' baris. Klik Unduh File untuk membuka seluruh data di Excel.</div>' : '';

                $sheetPanels .= "<div class=\"panel\" id=\"sheet-{$idx}\"{$activePanel}>{$table}{$extraNote}</div>";
            }

            $html = $this->wrapHtmlPreview(
                "📊 {$filename}",
                $downloadUrl,
                "<div class=\"tabs\">{$sheetTabs}</div><div class=\"wrap\">{$sheetPanels}</div>"
            );

            return response($html, 200, [
                'Content-Type'    => 'text/html; charset=utf-8',
                'X-Frame-Options' => 'SAMEORIGIN',
            ]);
        } catch (\Throwable $e) {
            Log::warning('WaMediaProxyController spreadsheet preview failed: ' . $e->getMessage());
            return $this->renderFallbackCard($filename, $ext, strlen($binary), $downloadUrl);
        } finally {
            @unlink($tmp);
        }
    }

    protected function renderDocxPreview(string $binary, string $filename, string $downloadUrl): Response
    {
        $tmp = tempnam(sys_get_temp_dir(), 'm2b_doc_') . '.docx';
        file_put_contents($tmp, $binary);

        try {
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) {
                return $this->renderFallbackCard($filename, 'docx', strlen($binary), $downloadUrl);
            }
            $xmlStr = $zip->getFromName('word/document.xml');
            $zip->close();

            if (!$xmlStr) {
                return $this->renderFallbackCard($filename, 'docx', strlen($binary), $downloadUrl);
            }

            $dom = new \DOMDocument();
            @$dom->loadXML($xmlStr);
            $xpath = new \DOMXPath($dom);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

            $bodyNode = $xpath->query('//w:body')->item(0);
            $out = '';

            if ($bodyNode) {
                foreach ($bodyNode->childNodes as $child) {
                    if ($child->localName === 'p') {
                        $txt = trim($child->textContent);
                        if ($txt !== '') {
                            $out .= '<p>' . e($txt) . '</p>';
                        }
                    } elseif ($child->localName === 'tbl') {
                        $out .= '<table><tbody>';
                        foreach ($xpath->query('.//w:tr', $child) as $rIdx => $tr) {
                            $out .= '<tr>';
                            $tag = $rIdx === 0 ? 'th' : 'td';
                            foreach ($xpath->query('./w:tc', $tr) as $tc) {
                                $out .= "<{$tag}>" . e(trim($tc->textContent)) . "</{$tag}>";
                            }
                            $out .= '</tr>';
                        }
                        $out .= '</tbody></table>';
                    }
                }
            }

            if ($out === '') {
                $out = '<p class="empty">Tidak ada teks yang dapat ditampilkan. Silakan unduh file untuk membuka di Microsoft Word.</p>';
            }

            $html = $this->wrapHtmlPreview("📝 {$filename}", $downloadUrl, "<div class=\"doc-page\">{$out}</div>");

            return response($html, 200, [
                'Content-Type'    => 'text/html; charset=utf-8',
                'X-Frame-Options' => 'SAMEORIGIN',
            ]);
        } catch (\Throwable $e) {
            Log::warning('WaMediaProxyController docx preview failed: ' . $e->getMessage());
            return $this->renderFallbackCard($filename, 'docx', strlen($binary), $downloadUrl);
        } finally {
            @unlink($tmp);
        }
    }

    protected function renderFallbackCard(string $filename, string $ext, int $bytes, string $downloadUrl): Response
    {
        $kb = number_format(max(1, $bytes / 1024), 1, ',', '.');
        $extUp = strtoupper($ext);
        $content = <<<HTML
        <div class="fallback">
            <div class="ico">📎</div>
            <h2>{$filename}</h2>
            <p>Format <b>.{$extUp}</b> ({$kb} KB) tidak dapat ditampilkan langsung di browser. Klik tombol di bawah untuk mengunduh &amp; membuka di aplikasi Office.</p>
            <a class="dl-big" href="{$downloadUrl}">⬇️ Unduh File (.{$extUp})</a>
        </div>
        HTML;

        return response($this->wrapHtmlPreview("📎 {$filename}", $downloadUrl, $content), 200, [
            'Content-Type'    => 'text/html; charset=utf-8',
            'X-Frame-Options' => 'SAMEORIGIN',
        ]);
    }

    protected function wrapHtmlPreview(string $title, string $downloadUrl, string $innerHtml): string
    {
        $safeTitle = e($title);
        $safeDl = e($downloadUrl);

        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>{$safeTitle}</title>
<style>
  * { box-sizing: border-box; }
  body { margin: 0; font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f1f5f9; color: #0f172a; }
  .bar { position: sticky; top: 0; z-index: 20; background: #0f172a; color: #fff; padding: 10px 16px; display: flex; align-items: center; justify-content: space-between; gap: 12px; font-size: 13px; }
  .bar-title { font-weight: 800; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .bar-dl { background: #10b981; color: #fff; text-decoration: none; font-weight: 700; padding: 6px 12px; border-radius: 8px; font-size: 12px; white-space: nowrap; }
  .bar-dl:hover { background: #059669; }
  .tabs { display: flex; flex-wrap: wrap; gap: 6px; padding: 10px 16px; background: #e2e8f0; border-bottom: 1px solid #cbd5e1; }
  .tab { border: 1px solid #cbd5e1; background: #fff; color: #334155; font-size: 12px; font-weight: 700; padding: 6px 12px; border-radius: 8px; cursor: pointer; }
  .tab.active { background: #1e3a8a; color: #fff; border-color: #1e3a8a; }
  .wrap { padding: 14px; overflow: auto; }
  table { border-collapse: collapse; background: #fff; font-size: 12px; min-width: 100%; box-shadow: 0 1px 3px rgba(0,0,0,0.06); }
  th, td { border: 1px solid #cbd5e1; padding: 6px 10px; text-align: left; vertical-align: top; white-space: pre-wrap; }
  th { background: #f8fafc; font-weight: 800; color: #0f172a; position: sticky; top: 0; }
  td.rn { background: #f1f5f9; color: #64748b; font-weight: 700; text-align: center; width: 38px; font-size: 11px; }
  .note { margin-top: 10px; padding: 10px 14px; background: #fef3c7; border: 1px solid #fde68a; border-radius: 8px; font-size: 12px; color: #92400e; font-weight: 600; }
  .doc-page { max-width: 820px; margin: 20px auto; background: #fff; padding: 28px 36px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.06); line-height: 1.65; font-size: 13.5px; }
  .doc-page p { margin: 0 0 10px; }
  .doc-page table { margin: 14px 0; }
  .empty { padding: 24px; text-align: center; color: #64748b; }
  .fallback { max-width: 440px; margin: 60px auto; background: #fff; padding: 32px; border-radius: 16px; text-align: center; box-shadow: 0 4px 16px rgba(0,0,0,0.08); }
  .fallback .ico { font-size: 44px; margin-bottom: 10px; }
  .fallback h2 { margin: 0 0 8px; font-size: 16px; }
  .fallback p { margin: 0 0 18px; font-size: 13px; color: #475569; line-height: 1.5; }
  .dl-big { display: inline-block; background: #0f172a; color: #fff; text-decoration: none; padding: 10px 18px; border-radius: 10px; font-weight: 700; font-size: 13px; }
</style>
</head>
<body>
  <div class="bar">
    <div class="bar-title">{$safeTitle}</div>
    <a class="bar-dl" href="{$safeDl}">⬇️ Unduh File Asli</a>
  </div>
  {$innerHtml}
<script>
function showSheet(idx, btn) {
  document.querySelectorAll('.panel').forEach(p => p.style.display = 'none');
  document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
  var el = document.getElementById('sheet-' + idx);
  if (el) el.style.display = 'block';
  if (btn) btn.classList.add('active');
}
</script>
</body>
</html>
HTML;
    }
}
