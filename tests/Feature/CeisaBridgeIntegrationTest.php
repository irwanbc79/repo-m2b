<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Shipment;
use App\Services\CeisaBridgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CeisaBridgeIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_portal_can_pull_ceisa_status_and_map_lane(): void
    {
        config([
            'services.ceisa_bridge.base_url' => 'https://ceisa.m2b.co.id',
            'services.ceisa_bridge.secret'   => 'test_bridge_secret_123',
        ]);

        $cust = Customer::create(['company_name' => 'PT Test Importir', 'customer_code' => 'TST-01']);
        $ship = Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'M2B-CEISA-001',
            'shipment_type' => 'import',
            'service_type'  => 'sea',
            'status'        => 'in_progress',
            'origin'        => 'Shanghai',
            'destination'   => 'Belawan',
        ]);

        Http::fake([
            'https://ceisa.m2b.co.id/api/bridge/documents/000020MOT83720261218000053*' => Http::response([
                'status' => 'ok',
                'data'   => [
                    'doc_type'     => 'BC20',
                    'nomor_aju'    => '000020MOT83720261218000053',
                    'nomor_daftar' => '039119',
                    'status'       => 'sppb',
                    'status_label' => 'SPPB',
                    'jalur'        => 'hijau',
                ],
            ], 200),
        ]);

        $res = app(CeisaBridgeService::class)->pullByNomorAju($ship, '000020MOT83720261218000053', true);
        $this->assertTrue($res['ok']);

        $ship->refresh();
        $this->assertSame('000020MOT83720261218000053', $ship->ceisa_nomor_aju);
        $this->assertSame('BC20', $ship->ceisa_doc_type);
        $this->assertSame('039119', $ship->ceisa_nomor_daftar);
        $this->assertSame('SPPB', $ship->ceisa_status);
        $this->assertSame('green', $ship->lane_status);
    }

    public function test_ceisa_webhook_push_verifies_hmac_and_updates_matching_shipment(): void
    {
        config(['services.ceisa_bridge.secret' => 'test_bridge_secret_123']);

        $cust = Customer::create(['company_name' => 'PT Test Importir 2', 'customer_code' => 'TST-02']);
        $ship = Shipment::create([
            'customer_id'     => $cust->id,
            'awb_number'      => 'M2B-CEISA-002',
            'shipment_type'   => 'import',
            'service_type'    => 'sea',
            'status'          => 'in_progress',
            'origin'          => 'Ningbo',
            'destination'     => 'Belawan',
            'ceisa_nomor_aju' => '000020MOT83720261218000099',
        ]);

        $body = json_encode([
            'doc_type'     => 'BC20',
            'nomor_aju'    => '000020MOT83720261218000099',
            'nomor_daftar' => '041200',
            'status'       => 'spjm',
            'status_label' => 'SPJM - Jalur Merah',
            'jalur'        => 'merah',
        ]);

        // Tanpa signature valid -> 403
        $this->call('POST', '/api/webhooks/ceisa-bridge', [], [], [], ['CONTENT_TYPE' => 'application/json'], $body)
            ->assertStatus(403);

        // Dengan HMAC-SHA256 valid -> 200 & update lane_status = red
        $sig = 'sha256=' . hash_hmac('sha256', $body, 'test_bridge_secret_123');
        $this->call('POST', '/api/webhooks/ceisa-bridge', [], [], [], [
            'CONTENT_TYPE'                 => 'application/json',
            'HTTP_X_M2B_BRIDGE_SIGNATURE'  => $sig,
        ], $body)->assertOk()->assertJson(['status' => 'ok', 'matched' => true, 'shipment_id' => $ship->id]);

        $ship->refresh();
        $this->assertSame('red', $ship->lane_status);
        $this->assertSame('041200', $ship->ceisa_nomor_daftar);
        $this->assertSame('SPJM - Jalur Merah', $ship->ceisa_status);
    }

    public function test_anti_duplicate_and_doc_type_guardrail_block_mismatched_aju(): void
    {
        $cust = Customer::create(['company_name' => 'PT Jaya Elektrikal', 'customer_code' => 'TST-03']);
        Shipment::create([
            'customer_id'     => $cust->id,
            'awb_number'      => 'IMP-261218-226',
            'shipment_type'   => 'sea',
            'service_type'    => 'import',
            'status'          => 'in_progress',
            'origin'          => 'China',
            'destination'     => 'Belawan',
            'ceisa_nomor_aju' => '000020MOT83720261218000053',
        ]);

        $other = Shipment::create([
            'customer_id'   => $cust->id,
            'awb_number'    => 'IMP-261104-148',
            'shipment_type' => 'sea',
            'service_type'  => 'import',
            'status'        => 'completed',
            'origin'        => 'China',
            'destination'   => 'Belawan',
        ]);

        $svc = app(CeisaBridgeService::class);

        // 1. Duplikat Aju ditolak
        $dup = $svc->pullByNomorAju($other, '000020MOT83720261218000053', false);
        $this->assertFalse($dup['ok']);
        $this->assertStringContainsString('IMP-261218-226', $dup['message']);

        // 2. BC30 (Ekspor) ditolak di Shipment Import
        $wrongType = $svc->pullByNomorAju($other, '000030MOT83720261204000012', false);
        $this->assertFalse($wrongType['ok']);
        $this->assertStringContainsString('BC30', $wrongType['message']);
    }

    public function test_rank_documents_hides_used_and_prioritizes_matching_date_and_notes(): void
    {
        $cust = Customer::create(['company_name' => 'PT Jaya Elektrikal Pratama', 'customer_code' => 'TST-04']);
        Shipment::create([
            'customer_id'     => $cust->id,
            'awb_number'      => 'IMP-USED-001',
            'shipment_type'   => 'sea',
            'service_type'    => 'import',
            'status'          => 'in_progress',
            'origin'          => 'China',
            'destination'     => 'Belawan',
            'ceisa_nomor_aju' => '000020MOT83720261218000053',
        ]);

        $target = Shipment::create([
            'customer_id'       => $cust->id,
            'awb_number'        => 'IMP-TARGET-148',
            'shipment_type'     => 'sea',
            'service_type'      => 'import',
            'status'            => 'in_progress',
            'origin'            => 'China',
            'destination'       => 'Belawan',
            'estimated_arrival' => '2026-11-28',
            'notes'             => 'PIB AJU 000048',
        ]);
        $target->load('customer', 'documents');

        $ranked = app(CeisaBridgeService::class)->rankDocumentsForShipment($target, [
            ['nomor_aju' => '000020MOT83720261218000053', 'doc_type' => 'BC20', 'nomor_daftar' => '039119'],
            ['nomor_aju' => '000020MOT83720260922000043', 'doc_type' => 'BC20', 'nomor_daftar' => '001986'],
            ['nomor_aju' => '000020MOT83720261114000048', 'doc_type' => 'BC20', 'nomor_daftar' => '035181'],
        ]);

        $this->assertSame(1, $ranked['hidden_used_count']);
        $this->assertCount(2, $ranked['docs']);
        $this->assertSame('000020MOT83720261114000048', $ranked['docs'][0]['nomor_aju']);
        $this->assertSame('14 Nov 2026', $ranked['docs'][0]['aju_date_label']);
        $this->assertGreaterThan($ranked['docs'][1]['match_score'], $ranked['docs'][0]['match_score']);
    }
}
