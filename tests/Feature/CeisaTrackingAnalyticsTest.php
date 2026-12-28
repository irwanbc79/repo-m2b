<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Shipment;
use App\Services\CeisaTrackingAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CeisaTrackingAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_service_computes_demurrage_radar_ceisa_ratios_and_carrier_scorecard(): void
    {
        $cust = Customer::create(['company_name' => 'PT Jaya Elektrikal Pratama', 'customer_code' => 'JEP-99']);

        Shipment::create([
            'customer_id'             => $cust->id,
            'awb_number'              => 'IMP-261218-226',
            'shipment_type'           => 'sea',
            'service_type'            => 'import',
            'status'                  => 'in_progress',
            'lane_status'             => 'red',
            'origin'                  => 'Shekou',
            'destination'             => 'Belawan',
            'estimated_arrival'       => now()->subDays(6),
            'ceisa_nomor_aju'         => '000020MOT83720261218000053',
            'ceisa_doc_type'          => 'BC20',
            'ceisa_status'            => 'SPJM',
            'tracking_container_no'   => 'TEXU0023788',
            'tracking_carrier_scac'   => 'OOLU',
            'tracking_carrier_name'   => 'OOCL',
            'tracking_equipment'      => '20FL',
            'tracking_vessel_name'    => 'INTEGRA',
            'tracking_eta_at'         => now()->subDays(5),
            'tracking_discharged_at'  => now()->subDays(5),
            'tracking_payload'        => [
                'mode'            => 'ocean',
                'pol'             => ['name' => 'Shekou Pt'],
                'pod'             => ['name' => 'Belawan, Sumatra'],
                'pol_departed_at' => now()->subDays(24)->toIso8601String(),
                'pod_arrival_at'  => now()->subDays(5)->toIso8601String(),
                'events'          => [
                    ['code' => 'DEPA', 'location_name' => 'PSA Singapore', 'time' => now()->subDays(8)->toIso8601String()],
                    ['code' => 'ARRI', 'location_name' => 'PSA Singapore', 'time' => now()->subDays(16)->toIso8601String()],
                ],
            ],
        ]);

        $res = app(CeisaTrackingAnalyticsService::class)->build(now()->startOfMonth(), now()->endOfDay(), false);

        $this->assertSame(1, $res['ceisaSummary']['ceisa_total']);
        $this->assertSame(1, $res['ceisaSummary']['red_count']);
        $this->assertSame(100.0, $res['ceisaSummary']['red_ratio']);
        $this->assertCount(1, $res['demurrageRadar']);
        $this->assertSame('warning', $res['demurrageRadar'][0]['severity']);
        $this->assertCount(1, $res['carrierScorecard']);
        $this->assertSame('OOCL', $res['carrierScorecard'][0]['carrier_name']);
        $this->assertSame(19.0, $res['carrierScorecard'][0]['avg_transit_days']);
        $this->assertSame(8.0, $res['carrierScorecard'][0]['avg_ts_hold_days']);

        $aiSummary = app(CeisaTrackingAnalyticsService::class)->buildMoraAiSummary();
        $this->assertStringContainsString('RADAR DEMURRAGE AKTIF', $aiSummary);
        $this->assertStringContainsString('TEXU0023788', $aiSummary);
    }
}
