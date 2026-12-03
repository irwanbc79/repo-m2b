<?php

namespace Tests\Feature;

use App\Livewire\Admin\Dashboard;
use App\Livewire\Admin\Reports;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Shipment;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardAndReportsAuditTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'roles' => ['admin'],
            'is_active' => true,
        ]);

        $this->customer = Customer::create([
            'company_name' => 'PT. AUDIT M2B',
            'customer_code' => 'CUST-AUD-01',
        ]);
    }

    private function makeShipment(array $attrs = []): Shipment
    {
        $createdAt = $attrs['created_at'] ?? null;
        unset($attrs['created_at']);

        $shipment = Shipment::create(array_merge([
            'awb_number' => 'IMP-' . fake()->unique()->numerify('######'),
            'customer_id' => $this->customer->id,
            'service_type' => 'import',
            'shipment_type' => 'sea',
            'status' => 'in_progress',
            'origin' => 'Shanghai',
            'destination' => 'Belawan',
        ], $attrs));

        if ($createdAt) {
            $shipment->forceFill(['created_at' => $createdAt])->save();
        }

        return $shipment->fresh();
    }

    public function test_dashboard_excludes_proforma_and_counts_partial_outstanding_accurately(): void
    {
        // Commercial invoice partial: grand_total 10jt, paid 4jt => outstanding 6jt
        Invoice::create([
            'invoice_number' => 'INV-COM-001',
            'type' => 'commercial',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->subDays(5)->toDateString(),
            'grand_total' => 10_000_000,
            'total_paid' => 4_000_000,
            'status' => 'partial',
        ]);

        // Proforma invoice: must NOT be counted in revenue or AR
        Invoice::create([
            'invoice_number' => 'PRF-001',
            'type' => 'proforma',
            'customer_id' => $this->customer->id,
            'invoice_date' => now()->toDateString(),
            'due_date' => now()->subDays(5)->toDateString(),
            'grand_total' => 25_000_000,
            'total_paid' => 0,
            'status' => 'unpaid',
        ]);

        $component = Livewire::actingAs($this->admin)->test(Dashboard::class);
        $mainStats = $component->viewData('mainStats');
        $financialStats = $component->viewData('financialStats');

        $this->assertEquals(10_000_000, $mainStats['current_revenue']);
        $this->assertSame(1, $financialStats['unpaid_invoices']);
        $this->assertEquals(6_000_000, $financialStats['unpaid_amount']);
        $this->assertSame(1, $financialStats['overdue_invoices']);
        $this->assertEquals(6_000_000, $financialStats['overdue_amount']);
    }

    public function test_dashboard_includes_customs_statuses_in_active_pipeline_and_hides_financials_for_ops_staff(): void
    {
        $this->makeShipment(['status' => 'billing_issued', 'lane_status' => 'green']);
        $this->makeShipment([
            'status' => 'customs_released',
            'lane_status' => 'red',
            'customs_regime' => Shipment::REGIME_TEMPORARY_IMPORT,
            'customs_deadline_at' => now()->addDays(7)->toDateString(),
        ]);

        $opsUser = User::factory()->create([
            'role' => 'staff_operations',
            'roles' => ['staff_operations'],
            'is_active' => true,
        ]);

        $component = Livewire::actingAs($opsUser)->test(Dashboard::class);
        $mainStats = $component->viewData('mainStats');
        $pipeline = $component->viewData('pipeline');
        $actionItems = collect($component->viewData('actionItems'));

        $this->assertSame(2, $mainStats['active_shipments']);
        $this->assertSame(2, $pipeline['total']);
        $this->assertFalse($component->viewData('canViewFinancials'));
        $this->assertNotNull($actionItems->firstWhere('title', 'Tenggat Impor/Ekspor Sementara ≤14 hari'));
        $this->assertNotNull($actionItems->firstWhere('title', 'Petugas BC belum dilengkapi'));
    }

    public function test_reports_includes_end_date_transactions_excludes_cancelled_and_exports_tab_csv(): void
    {
        $todayAfternoon = Carbon::today()->setTime(15, 30, 0);

        $this->makeShipment([
            'awb_number' => 'IMP-TODAY-01',
            'status' => 'in_progress',
            'created_at' => $todayAfternoon,
        ]);

        $this->makeShipment([
            'awb_number' => 'IMP-CANCEL-02',
            'status' => 'cancel',
            'created_at' => $todayAfternoon,
        ]);

        $component = Livewire::actingAs($this->admin)
            ->test(Reports::class)
            ->set('startDate', today()->format('Y-m-d'))
            ->set('endDate', today()->format('Y-m-d'));

        // Executive tab must include today's afternoon shipment and exclude cancelled
        $kpi = $component->viewData('kpi');
        $this->assertSame(1, $kpi['shipments']);

        // Preset buttons work
        $component->call('applyPeriodPreset', 'this_year')
            ->assertSet('periodPreset', 'this_year')
            ->assertSet('startDate', now()->startOfYear()->format('Y-m-d'));

        // Operations CSV export uses operations filename
        $expectedDateRange = now()->startOfYear()->format('Ymd') . '_' . now()->format('Ymd');
        $component->call('setTab', 'operations')
            ->call('exportCSV')
            ->assertFileDownloaded("Laporan_Operasional_{$expectedDateRange}.csv");
    }
}
