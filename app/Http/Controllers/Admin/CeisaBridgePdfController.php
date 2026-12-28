<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shipment;
use App\Services\CeisaBridgeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CeisaBridgePdfController extends Controller
{
    public function download(Request $request, Shipment $shipment, string $kind, CeisaBridgeService $bridge): Response|RedirectResponse
    {
        $nomorAju = trim((string) $shipment->ceisa_nomor_aju);
        if ($nomorAju === '') {
            return back()->with('error', 'Shipment ini belum terhubung ke Nomor Aju CEISA 4.0.');
        }

        $params = match ($kind) {
            'respon'  => ['path' => trim((string) $request->query('path', ''))],
            'billing' => ['kode' => trim((string) $request->query('kode', ''))],
            default   => [],
        };

        $res = $bridge->downloadPdf($nomorAju, $kind, $params);
        if (!$res['ok']) {
            return back()->with('error', $res['message'] ?? 'PDF resmi CEISA tidak tersedia.');
        }

        return response($res['body'], 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . ($res['filename'] ?? 'CEISA.pdf') . '"',
            'X-Frame-Options'     => 'SAMEORIGIN',
        ]);
    }
}
