<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\CeisaBridgeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CeisaBridgeWebhookController extends Controller
{
    public function handle(Request $request, CeisaBridgeService $bridge): JsonResponse
    {
        $rawBody = $request->getContent();
        $sig = $request->header('X-M2B-Bridge-Signature');
        $sec = $request->header('X-M2B-Bridge-Secret');

        if (!$bridge->verifyIncomingRequest($rawBody, $sig, $sec)) {
            return response()->json(['status' => 'forbidden'], 403);
        }

        $payload = $request->json()->all();
        if (empty($payload['nomor_aju'])) {
            return response()->json(['status' => 'ignored', 'reason' => 'missing_nomor_aju'], 200);
        }

        $shipment = $bridge->applyIncomingPush($payload);

        return response()->json([
            'status'      => 'ok',
            'matched'     => (bool) $shipment,
            'shipment_id' => $shipment?->id,
        ]);
    }
}
