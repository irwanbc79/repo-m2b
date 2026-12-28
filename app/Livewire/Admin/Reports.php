<?php

namespace App\Livewire\Admin;

use Livewire\Component;
use App\Models\Shipment;
use App\Models\Customer;
use App\Models\Vendor;
use App\Models\Invoice;
use App\Models\JobCost;
use App\Models\CashTransaction;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class Reports extends Component
{
    public $startDate;
    public $endDate;
    public $periodPreset = 'this_month';
    public $activeTab = 'executive';
    
    // Filters
    public $status = '';
    public $customerId = '';
    public $serviceType = '';
    public $shipmentType = '';

    // Filters khusus Tab Petugas Bea Cukai
    public $officerYear = '';
    public $officerSearch = '';
    public $officerRole = ''; // '' | 'pfpd' | 'ppde' | 'goods'
    public $officerService = ''; // '' | 'import' | 'export'
    public $officerLane = ''; // '' | 'green' | 'red'
    public $selectedOfficer = '';

    // Filters & drill-down khusus Tab Barang & Kemasan
    public $cargoSearch = '';
    public $cargoService = ''; // '' | 'import' | 'export' | 'domestic'
    public $cargoShipmentType = ''; // '' | 'sea' | 'air' | 'land'
    public $cargoContainerMode = ''; // '' | 'FCL' | 'LCL'
    public $cargoLane = ''; // '' | 'green' | 'red'
    public $selectedCargoType = ''; // '' | 'commodity' | 'package'
    public $selectedCargoKey = '';

    public function canAccess(): bool
    {
        $user = auth()->user();
        if (!$user) {
            return false;
        }
        if ($user->hasRole(['konsultan_pajak'])) {
            return false;
        }

        return $user->isAdminLevel()
            || $user->hasRole([
                'super_admin',
                'director',
                'admin',
                'manager',
                'supervisor',
                'finance',
                'staff_accounting',
                'accounting',
                'auditor',
                'staff_sales',
                'staff_operations',
            ])
            || $user->hasPermission('report.view_basic')
            || $user->hasPermission('report.view_financial')
            || $user->hasPermission('accounting.view');
    }

    public function mount()
    {
        abort_unless($this->canAccess(), 403, 'Anda tidak memiliki akses ke modul laporan.');
        $this->startDate = now()->startOfMonth()->format('Y-m-d');
        $this->endDate = now()->format('Y-m-d');
        $this->officerYear = (string) now()->year;
    }

    public function setTab($tab)
    {
        $this->activeTab = $tab;
    }

    public function updatedStartDate(): void
    {
        $this->periodPreset = 'custom';
    }

    public function updatedEndDate(): void
    {
        $this->periodPreset = 'custom';
    }

    public function applyPeriodPreset(string $preset): void
    {
        $now = now();
        $this->periodPreset = $preset;

        match ($preset) {
            'this_month' => [
                $this->startDate = $now->copy()->startOfMonth()->format('Y-m-d'),
                $this->endDate = $now->format('Y-m-d'),
            ],
            'last_month' => [
                $this->startDate = $now->copy()->subMonthNoOverflow()->startOfMonth()->format('Y-m-d'),
                $this->endDate = $now->copy()->subMonthNoOverflow()->endOfMonth()->format('Y-m-d'),
            ],
            'this_quarter' => [
                $this->startDate = $now->copy()->startOfQuarter()->format('Y-m-d'),
                $this->endDate = $now->format('Y-m-d'),
            ],
            'this_year' => [
                $this->startDate = $now->copy()->startOfYear()->format('Y-m-d'),
                $this->endDate = $now->format('Y-m-d'),
            ],
            'last_year' => [
                $this->startDate = $now->copy()->subYear()->startOfYear()->format('Y-m-d'),
                $this->endDate = $now->copy()->subYear()->endOfYear()->format('Y-m-d'),
            ],
            default => null,
        };
    }

    /**
     * Rentang timestamp inklusif (00:00:00 s/d 23:59:59) agar transaksi di hari terakhir tidak terpotong.
     */
    private function dateBounds(): array
    {
        return [
            Carbon::parse($this->startDate)->startOfDay(),
            Carbon::parse($this->endDate)->endOfDay(),
        ];
    }

    /** Ekspresi 'YYYY-MM' lintas MySQL & SQLite (pengganti DATE_FORMAT). */
    private function yearMonthExpr(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }

    public function selectOfficer(string $officerName): void
    {
        $this->selectedOfficer = $this->selectedOfficer === $officerName ? '' : $officerName;
    }

    public function resetOfficerFilters(): void
    {
        $this->officerYear = (string) now()->year;
        $this->officerSearch = '';
        $this->officerRole = '';
        $this->officerService = '';
        $this->officerLane = '';
        $this->selectedOfficer = '';
    }

    // ========== EXPORT FUNCTIONS ==========
    public function exportPDF()
    {
        if ($this->activeTab === 'cargo') {
            return $this->exportCargoPDF();
        }
        if ($this->activeTab === 'ceisa_tracking') {
            $data = $this->getCeisaTrackingData();
            $data['startDate'] = $this->startDate;
            $data['endDate'] = $this->endDate;
            $data['generatedAt'] = now()->timezone('Asia/Jakarta')->format('d/m/Y H:i');

            $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('exports.report-ceisa-tracking-pdf', $data);
            $pdf->setPaper('a4', 'landscape');
            $filename = 'Laporan_CEISA_Tracking_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.pdf';
            return response()->streamDownload(fn() => print($pdf->output()), $filename);
        }

        $data = $this->getExecutiveData();
        $data['startDate'] = $this->startDate;
        $data['endDate'] = $this->endDate;
        $data['generatedAt'] = now()->format('d/m/Y H:i');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('exports.report-executive-pdf', $data);
        $pdf->setPaper('a4', 'landscape');
        
        $filename = 'Laporan_Executive_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.pdf';
        return response()->streamDownload(fn() => print($pdf->output()), $filename);
    }

    public function exportCSV()
    {
        return match ($this->activeTab) {
            'officers'       => $this->exportOfficersCSV(),
            'ceisa_tracking' => $this->exportCeisaTrackingCSV(),
            'financial'      => $this->exportFinancialCSV(),
            'operations'     => $this->exportOperationsCSV(),
            'customers'      => $this->exportCustomersCSV(),
            'vendors'        => $this->exportVendorsCSV(),
            'services'       => $this->exportServicesCSV(),
            'cargo'          => $this->exportCargoCSV(),
            default          => $this->exportExecutiveCSV(),
        };
    }

    public function exportCustomerVipReport(int $customerId)
    {
        [$start, $end] = $this->dateBounds();
        $customer = Customer::findOrFail($customerId);
        $shipments = Shipment::where('customer_id', $customer->id)
            ->whereBetween('created_at', [$start, $end])
            ->orderByDesc('created_at')
            ->get();

        $safeName = preg_replace('/[^A-Za-z0-9_\-]/', '_', (string) $customer->company_name);
        $filename = 'Laporan_Performa_' . $safeName . '_' . $start->format('Ymd') . '_' . $end->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($customer, $shipments, $start, $end) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['LAPORAN PERFORMA PENGIRIMAN — PT. MORA MULTI BERKAH (M2B)']);
            fputcsv($handle, ['Customer', $customer->company_name]);
            fputcsv($handle, ['Periode', $start->format('d M Y') . ' s/d ' . $end->format('d M Y')]);
            fputcsv($handle, []);
            fputcsv($handle, ['No. Shipment', 'Layanan', 'Moda', 'Rute', 'Kontainer / MAWB', 'Pelayaran / Maskapai', 'Kapal / Flight', 'Tiba Aktual / ETA', 'Status Pengiriman']);
            foreach ($shipments as $s) {
                fputcsv($handle, [
                    $s->awb_number,
                    strtoupper((string) ($s->service_type ?? '-')),
                    strtoupper((string) ($s->shipment_type ?? '-')),
                    trim(($s->origin ?? '-') . ' -> ' . ($s->destination ?? '-')),
                    $s->tracking_container_no ?: '-',
                    $s->tracking_carrier_name ?: '-',
                    trim(($s->tracking_vessel_name ?? '') . ($s->tracking_voyage_no ? ' / ' . $s->tracking_voyage_no : '')) ?: '-',
                    ($s->tracking_eta_at ?: $s->estimated_arrival)?->format('d M Y') ?? '-',
                    strtoupper(str_replace('_', ' ', (string) ($s->status ?? '-'))),
                ]);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function getCeisaTrackingData(): array
    {
        [$start, $end] = $this->dateBounds();
        $user = auth()->user();
        $includeFinancial = $user && (
            $user->hasRole(['super_admin', 'admin', 'director', 'finance', 'staff_accounting', 'manager'])
            || $user->hasPermission('report.view_financial')
        );

        return app(\App\Services\CeisaTrackingAnalyticsService::class)->build($start, $end, $includeFinancial);
    }

    private function exportCeisaTrackingCSV()
    {
        $data = $this->getCeisaTrackingData();
        $filename = 'Laporan_CEISA_Tracking_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($handle, ['Laporan Analitik CEISA 4.0 & Live Tracking — Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);

            fputcsv($handle, ['RADAR DEMURRAGE AKTIF']);
            fputcsv($handle, ['Shipment', 'Customer', 'Kontainer', 'Pelayaran', 'Pelabuhan', 'Tgl Bongkar', 'Hari ke-', 'Level', 'Status CEISA']);
            foreach ($data['demurrageRadar'] as $r) {
                fputcsv($handle, [$r['awb_number'], $r['customer_name'], $r['container_no'], $r['carrier_name'], $r['pod_name'], $r['discharged_at'], $r['days_elapsed'], strtoupper($r['severity']), $r['ceisa_status']]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['RAPOR PELAYARAN / MASKAPAI']);
            fputcsv($handle, ['Pelayaran/Maskapai', 'Moda', 'Shipment', 'Avg Transit (hr)', 'Avg T/S Hold (hr)', 'On-Time (%)', 'Avg Delay (hr)']);
            foreach ($data['carrierScorecard'] as $c) {
                fputcsv($handle, [$c['carrier_name'], $c['mode'], $c['shipment_count'], $c['avg_transit_days'] ?? '-', $c['avg_ts_hold_days'] ?? '-', $c['on_time_rate'] ?? '-', $c['avg_delay_days'] ?? '-']);
            }
            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function selectCargoDrilldown(string $type, string $key): void
    {
        if ($this->selectedCargoType === $type && $this->selectedCargoKey === $key) {
            $this->selectedCargoType = '';
            $this->selectedCargoKey = '';
            return;
        }
        $this->selectedCargoType = $type;
        $this->selectedCargoKey = $key;
    }

    public function clearCargoDrilldown(): void
    {
        $this->selectedCargoType = '';
        $this->selectedCargoKey = '';
    }

    public function resetCargoFilters(): void
    {
        $this->cargoSearch = '';
        $this->cargoService = '';
        $this->cargoShipmentType = '';
        $this->cargoContainerMode = '';
        $this->cargoLane = '';
        $this->selectedCargoType = '';
        $this->selectedCargoKey = '';
    }

    private function exportExecutiveCSV()
    {
        $data = $this->getExecutiveData();
        $filename = 'Laporan_Trend_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function() use ($data) {
            $handle = fopen('php://output', 'w');
            // BOM for Excel UTF-8 compatibility
            fprintf($handle, chr(0xEF).chr(0xBB).chr(0xBF));
            
            // Header
            fputcsv($handle, ['Laporan Executive Summary - Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);
            
            // KPI Summary
            fputcsv($handle, ['KPI', 'Nilai']);
            $kpi = $data['kpi'];
            fputcsv($handle, ['Revenue (Dibayar)', $kpi['revenue']]);
            fputcsv($handle, ['Gross Profit', $kpi['gross_profit']]);
            fputcsv($handle, ['Margin (%)', $kpi['margin']]);
            fputcsv($handle, ['Total Shipment', $kpi['shipments']]);
            fputcsv($handle, ['Piutang (AR)', $kpi['ar_outstanding']]);
            fputcsv($handle, ['Hutang (AP)', $kpi['ap_outstanding']]);
            fputcsv($handle, ['Net Cash Flow', $kpi['net_cash']]);
            fputcsv($handle, []);

            // Monthly Trend
            fputcsv($handle, ['Bulan', 'Revenue', 'Cost', 'Profit', 'Shipment']);
            foreach ($data['monthlyTrend'] as $trend) {
                fputcsv($handle, [$trend['month'], $trend['revenue'], $trend['cost'], $trend['profit'], $trend['shipments']]);
            }
            fputcsv($handle, []);

            // Cash Flow Forecast
            fputcsv($handle, ['Proyeksi Cash Flow']);
            fputcsv($handle, ['Periode', 'Cash In', 'Cash Out', 'Net']);
            foreach ($data['cashFlowForecast'] as $f) {
                fputcsv($handle, [$f['label'], $f['cash_in'], $f['cash_out'], $f['net']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    public function render()
    {
        $data = match($this->activeTab) {
            'executive' => $this->getExecutiveData(),
            'financial' => $this->getFinancialData(),
            'operations' => $this->getOperationsData(),
            'customers' => $this->getCustomerData(),
            'vendors' => $this->getVendorData(),
            'services' => $this->getServiceData(),
            'cargo' => $this->getCargoData(),
            'officers' => $this->getOfficersData(),
            'ceisa_tracking' => $this->getCeisaTrackingData(),
            default => $this->getExecutiveData(),
        };

        // Only load customer list when needed (operations tab filter)
        $extra = ['activeTab' => $this->activeTab];
        if ($this->activeTab === 'operations') {
            $extra['customers'] = Customer::orderBy('company_name')->get();
        } else {
            $extra['customers'] = collect();
        }

        return view('livewire.admin.reports', array_merge($data, $extra))->layout('layouts.admin');
    }

    // ========== EXECUTIVE SUMMARY ==========
    private function getExecutiveData()
    {
        $startDate = $this->startDate;
        $endDate = $this->endDate;
        [$startDt, $endDt] = $this->dateBounds();
        
        // Previous period for comparison
        $daysDiff = Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1;
        $prevStart = Carbon::parse($startDate)->subDays($daysDiff)->format('Y-m-d');
        $prevEnd = Carbon::parse($startDate)->subDay()->format('Y-m-d');
        $prevStartDt = Carbon::parse($prevStart)->startOfDay();
        $prevEndDt = Carbon::parse($prevEnd)->endOfDay();

        // Current Period Stats
        $currentRevenue = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->commercial()
            ->whereIn('status', ['paid', 'partial'])
            ->sum('total_paid');

        $currentInvoiced = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->commercial()
            ->where('status', '!=', 'cancelled')
            ->sum('grand_total');

        $currentCost = JobCost::whereHas('shipment', function($q) use ($startDt, $endDt) {
            $q->whereNotIn('status', ['cancel', 'cancelled'])
              ->whereBetween('created_at', [$startDt, $endDt]);
        })->sum('amount');

        $currentShipments = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])->count();
        $completedShipments = Shipment::whereBetween('created_at', [$startDt, $endDt])
            ->where('status', 'completed')->count();

        // Previous Period Stats
        $prevRevenue = Invoice::whereBetween('invoice_date', [$prevStart, $prevEnd])
            ->commercial()
            ->whereIn('status', ['paid', 'partial'])
            ->sum('total_paid');

        $prevShipments = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$prevStartDt, $prevEndDt])->count();

        // AR & AP - cumulative outstanding (all periods)
        $totalAR = Invoice::where('type', 'commercial')
            ->whereIn('status', ['unpaid', 'partial'])
            ->selectRaw('SUM(grand_total - total_paid) as outstanding')
            ->value('outstanding') ?? 0;

        // FIX: AP juga memperhitungkan VendorBill yang belum lunas
        $totalAPFromJobCosts = JobCost::where('status', 'unpaid')->sum('amount');
        $totalAPFromVendorBills = \App\Models\VendorBill::whereIn('status', ['unpaid', 'partial'])
            ->selectRaw('SUM(amount_idr - paid_amount) as outstanding')
            ->value('outstanding') ?? 0;
        
        // Gunakan yang lebih besar, atau gabungkan jika keduanya ada data
        // Prioritas: VendorBill lebih akurat karena support partial payment
        $totalAP = $totalAPFromVendorBills > 0 ? $totalAPFromVendorBills : $totalAPFromJobCosts;

        // AP yang jatuh tempo dalam periode
        $apPeriod = JobCost::where('status', 'unpaid')
            ->whereHas('shipment', function($q) use ($startDt, $endDt) {
                $q->whereNotIn('status', ['cancel', 'cancelled'])
                  ->whereBetween('created_at', [$startDt, $endDt]);
            })->sum('amount');

        // Cash Position
        $cashIn = CashTransaction::whereBetween('transaction_date', [$startDate, $endDate])
            ->where('type', 'in')->sum('amount');
        $cashOut = CashTransaction::whereBetween('transaction_date', [$startDate, $endDate])
            ->where('type', 'out')->sum('amount');

        // Overdue Invoices
        $overdueInvoices = Invoice::where('type', 'commercial')
            ->whereIn('status', ['unpaid', 'partial'])
            ->where('due_date', '<', now())
            ->count();

        $overdueAmount = Invoice::where('type', 'commercial')
            ->whereIn('status', ['unpaid', 'partial'])
            ->where('due_date', '<', now())
            ->selectRaw('SUM(grand_total - total_paid) as total')
            ->value('total') ?? 0;

        // Customer & Vendor Count
        $activeCustomers = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->distinct('customer_id')->count('customer_id');
        $activeVendors = JobCost::whereHas('shipment', function($q) use ($startDt, $endDt) {
            $q->whereNotIn('status', ['cancel', 'cancelled'])
              ->whereBetween('created_at', [$startDt, $endDt]);
        })->distinct('vendor_id')->count('vendor_id');

        // Monthly Trend (6 bulan) - OPTIMIZED: 3 queries instead of 18 (lintas MySQL & SQLite)
        $sixMonthsAgo = now()->subMonths(5)->startOfMonth();
        $invMonthExpr = $this->yearMonthExpr('invoice_date');
        $shpMonthExpr = $this->yearMonthExpr('shipments.created_at');
        $plainShpMonthExpr = $this->yearMonthExpr('created_at');
        
        $revenueByMonth = Invoice::where('invoice_date', '>=', $sixMonthsAgo)
            ->commercial()
            ->where('status', '!=', 'cancelled')
            ->selectRaw("{$invMonthExpr} as month_key, SUM(grand_total) as total")
            ->groupByRaw($invMonthExpr)
            ->pluck('total', 'month_key');

        $costByMonth = JobCost::join('shipments', 'job_costs.shipment_id', '=', 'shipments.id')
            ->where('shipments.created_at', '>=', $sixMonthsAgo)
            ->whereNotIn('shipments.status', ['cancel', 'cancelled'])
            ->selectRaw("{$shpMonthExpr} as month_key, SUM(job_costs.amount) as total")
            ->groupByRaw($shpMonthExpr)
            ->pluck('total', 'month_key');

        $shipmentsByMonth = Shipment::where('created_at', '>=', $sixMonthsAgo)
            ->whereNotIn('status', ['cancel', 'cancelled'])
            ->selectRaw("{$plainShpMonthExpr} as month_key, COUNT(*) as total")
            ->groupByRaw($plainShpMonthExpr)
            ->pluck('total', 'month_key');

        $monthlyTrend = collect();
        for ($i = 5; $i >= 0; $i--) {
            $monthDate = now()->subMonths($i)->startOfMonth();
            $key = $monthDate->format('Y-m');
            $revenue = $revenueByMonth[$key] ?? 0;
            $cost = $costByMonth[$key] ?? 0;
            $monthlyTrend->push([
                'month' => $monthDate->format('M Y'),
                'revenue' => $revenue,
                'cost' => $cost,
                'profit' => $revenue - $cost,
                'shipments' => $shipmentsByMonth[$key] ?? 0,
            ]);
        }

        return [
            'kpi' => [
                'revenue' => $currentRevenue,
                'revenue_change' => $prevRevenue > 0 ? round((($currentRevenue - $prevRevenue) / $prevRevenue) * 100, 1) : 0,
                'invoiced' => $currentInvoiced,
                'cost' => $currentCost,
                'gross_profit' => $currentInvoiced - $currentCost,
                'margin' => $currentInvoiced > 0 ? round((($currentInvoiced - $currentCost) / $currentInvoiced) * 100, 1) : 0,
                'shipments' => $currentShipments,
                'shipments_change' => $prevShipments > 0 ? round((($currentShipments - $prevShipments) / $prevShipments) * 100, 1) : 0,
                'completed' => $completedShipments,
                'completion_rate' => $currentShipments > 0 ? round(($completedShipments / $currentShipments) * 100, 1) : 0,
                'ar_outstanding' => $totalAR,
                'ap_outstanding' => $totalAP,
                'ap_period' => $apPeriod,
                'cash_in' => $cashIn,
                'cash_out' => $cashOut,
                'net_cash' => $cashIn - $cashOut,
                'overdue_count' => $overdueInvoices,
                'overdue_amount' => $overdueAmount,
                'active_customers' => $activeCustomers,
                'active_vendors' => $activeVendors,
            ],
            'monthlyTrend' => $monthlyTrend,
            'apAging' => $this->getAPAging(),
            'cashFlowForecast' => $this->getCashFlowForecast(),
        ];
    }

    // ========== AP AGING ==========
    private function getAPAging()
    {
        $apAging = [
            'current' => \App\Models\VendorBill::whereIn('status', ['unpaid', 'partial'])
                ->where('due_date', '>=', now())
                ->selectRaw('SUM(amount_idr - paid_amount) as total, COUNT(*) as count')
                ->first(),
            'overdue_30' => \App\Models\VendorBill::whereIn('status', ['unpaid', 'partial'])
                ->whereBetween('due_date', [now()->subDays(30), now()->subDay()])
                ->selectRaw('SUM(amount_idr - paid_amount) as total, COUNT(*) as count')
                ->first(),
            'overdue_60' => \App\Models\VendorBill::whereIn('status', ['unpaid', 'partial'])
                ->whereBetween('due_date', [now()->subDays(60), now()->subDays(31)])
                ->selectRaw('SUM(amount_idr - paid_amount) as total, COUNT(*) as count')
                ->first(),
            'overdue_90' => \App\Models\VendorBill::whereIn('status', ['unpaid', 'partial'])
                ->where('due_date', '<', now()->subDays(60))
                ->selectRaw('SUM(amount_idr - paid_amount) as total, COUNT(*) as count')
                ->first(),
        ];

        // Fallback: if no VendorBill data, use JobCost with created_at as proxy
        $hasVendorBillData = collect($apAging)->sum(fn($a) => $a->count ?? 0) > 0;
        if (!$hasVendorBillData) {
            $apAging = [
                'current' => JobCost::where('status', 'unpaid')
                    ->where('created_at', '>=', now()->subDays(30))
                    ->selectRaw('SUM(amount) as total, COUNT(*) as count')
                    ->first(),
                'overdue_30' => JobCost::where('status', 'unpaid')
                    ->whereBetween('created_at', [now()->subDays(60), now()->subDays(31)])
                    ->selectRaw('SUM(amount) as total, COUNT(*) as count')
                    ->first(),
                'overdue_60' => JobCost::where('status', 'unpaid')
                    ->whereBetween('created_at', [now()->subDays(90), now()->subDays(61)])
                    ->selectRaw('SUM(amount) as total, COUNT(*) as count')
                    ->first(),
                'overdue_90' => JobCost::where('status', 'unpaid')
                    ->where('created_at', '<', now()->subDays(90))
                    ->selectRaw('SUM(amount) as total, COUNT(*) as count')
                    ->first(),
            ];
        }

        return $apAging;
    }

    // ========== CASH FLOW FORECAST ==========
    private function getCashFlowForecast()
    {
        $forecast = [];
        $periods = [
            ['label' => '7 Hari', 'days' => 7],
            ['label' => '30 Hari', 'days' => 30],
            ['label' => '60 Hari', 'days' => 60],
            ['label' => '90 Hari', 'days' => 90],
        ];

        foreach ($periods as $period) {
            $endDate = now()->addDays($period['days']);

            // Expected Cash In: Invoices with due dates in this period
            $expectedIn = Invoice::where('type', 'commercial')
                ->whereIn('status', ['unpaid', 'partial'])
                ->whereBetween('due_date', [now(), $endDate])
                ->selectRaw('SUM(grand_total - total_paid) as total, COUNT(*) as count')
                ->first();

            // Expected Cash Out: VendorBills with due dates in this period
            $expectedOutBills = \App\Models\VendorBill::whereIn('status', ['unpaid', 'partial'])
                ->whereBetween('due_date', [now(), $endDate])
                ->selectRaw('SUM(amount_idr - paid_amount) as total, COUNT(*) as count')
                ->first();

            // Fallback to JobCost unpaid if no VendorBill data
            $expectedOutJobs = JobCost::where('status', 'unpaid')
                ->selectRaw('SUM(amount) as total, COUNT(*) as count')
                ->first();

            $cashIn = $expectedIn->total ?? 0;
            $cashOut = ($expectedOutBills->total ?? 0) > 0 
                ? ($expectedOutBills->total ?? 0) 
                : ($expectedOutJobs->total ?? 0);

            $forecast[] = [
                'label' => $period['label'],
                'days' => $period['days'],
                'cash_in' => $cashIn,
                'cash_in_count' => $expectedIn->count ?? 0,
                'cash_out' => $cashOut,
                'cash_out_count' => ($expectedOutBills->count ?? 0) > 0 
                    ? ($expectedOutBills->count ?? 0) 
                    : ($expectedOutJobs->count ?? 0),
                'net' => $cashIn - $cashOut,
            ];
        }

        return $forecast;
    }

    // ========== FINANCIAL REPORT ==========
    private function getFinancialData()
    {
        $startDate = $this->startDate;
        $endDate = $this->endDate;

        // Revenue by Customer
        $revenueByCustomer = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->commercial()
            ->select('customer_id', DB::raw('SUM(grand_total) as total'), DB::raw('COUNT(*) as invoice_count'))
            ->groupBy('customer_id')
            ->with('customer')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        // AR Aging
        $arAging = [
            'current' => Invoice::where('type', 'commercial')
                ->whereIn('status', ['unpaid', 'partial'])
                ->where('due_date', '>=', now())
                ->selectRaw('SUM(grand_total - total_paid) as total, COUNT(*) as count')
                ->first(),
            'overdue_30' => Invoice::where('type', 'commercial')
                ->whereIn('status', ['unpaid', 'partial'])
                ->whereBetween('due_date', [now()->subDays(30), now()->subDay()])
                ->selectRaw('SUM(grand_total - total_paid) as total, COUNT(*) as count')
                ->first(),
            'overdue_60' => Invoice::where('type', 'commercial')
                ->whereIn('status', ['unpaid', 'partial'])
                ->whereBetween('due_date', [now()->subDays(60), now()->subDays(31)])
                ->selectRaw('SUM(grand_total - total_paid) as total, COUNT(*) as count')
                ->first(),
            'overdue_90' => Invoice::where('type', 'commercial')
                ->whereIn('status', ['unpaid', 'partial'])
                ->where('due_date', '<', now()->subDays(60))
                ->selectRaw('SUM(grand_total - total_paid) as total, COUNT(*) as count')
                ->first(),
        ];

        // AP by Vendor - show all unpaid with aging info
        $apByVendor = JobCost::where('status', 'unpaid')
            ->select('vendor_id', DB::raw('SUM(amount) as total'), DB::raw('COUNT(*) as count'),
                DB::raw('MIN(created_at) as oldest_date'))
            ->groupBy('vendor_id')
            ->with('vendor')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        // Also check VendorBill AP for reconciliation
        $apFromVendorBills = \App\Models\VendorBill::whereIn('status', ['unpaid', 'partial'])
            ->select('vendor_id', 
                DB::raw('SUM(amount_idr - paid_amount) as total'), 
                DB::raw('COUNT(*) as count'),
                DB::raw('MIN(due_date) as earliest_due'))
            ->groupBy('vendor_id')
            ->with('vendor')
            ->orderByDesc('total')
            ->limit(10)
            ->get();

        // Invoice Status Summary
        $invoiceStatus = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->commercial()
            ->select('status', DB::raw('COUNT(*) as count'), DB::raw('SUM(grand_total) as total'))
            ->groupBy('status')
            ->get()
            ->keyBy('status');

        return [
            'revenueByCustomer' => $revenueByCustomer,
            'arAging' => $arAging,
            'apByVendor' => $apByVendor,
            'apFromVendorBills' => $apFromVendorBills,
            'invoiceStatus' => $invoiceStatus,
        ];
    }

    // ========== OPERATIONS REPORT ==========
    private function getOperationsData()
    {
        [$startDt, $endDt] = $this->dateBounds();

        $query = Shipment::with(['customer', 'childShipments:id,parent_shipment_id,customs_regime'])
            ->whereBetween('created_at', [$startDt, $endDt]);

        if (!empty($this->status)) {
            if ($this->status === 'completed_re_export') {
                $query->where('status', Shipment::STATUS_COMPLETED)
                      ->where(function ($sub) {
                          $sub->whereIn('customs_regime', [Shipment::REGIME_RE_EXPORT_REJECTION, Shipment::REGIME_RE_EXPORT_TEMP])
                              ->orWhereHas('childShipments', fn ($c) => $c->whereIn('customs_regime', [Shipment::REGIME_RE_EXPORT_REJECTION, Shipment::REGIME_RE_EXPORT_TEMP]));
                      });
            } else {
                $query->where('status', $this->status);
            }
        }
        if (!empty($this->customerId)) {
            $query->where('customer_id', $this->customerId);
        }
        if (!empty($this->serviceType)) {
            $query->where('service_type', $this->serviceType);
        }
        if (!empty($this->shipmentType)) {
            $query->where('shipment_type', $this->shipmentType);
        }

        $shipments = $query->latest()->get();

        // By Status
        $byStatus = Shipment::whereBetween('created_at', [$startDt, $endDt])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status');

        // By Service Type
        $byService = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->select('service_type', DB::raw('COUNT(*) as count'))
            ->groupBy('service_type')
            ->pluck('count', 'service_type');

        // By Shipment Type
        $byShipmentType = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->select('shipment_type', DB::raw('COUNT(*) as count'))
            ->groupBy('shipment_type')
            ->pluck('count', 'shipment_type');

        // Top Routes
        $topRoutes = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->select('origin', 'destination', DB::raw('COUNT(*) as count'))
            ->groupBy('origin', 'destination')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // Summary
        $summary = [
            'total_count' => $shipments->count(),
            'completed_count' => $shipments->where('status', 'completed')->count(),
            'active_count' => $shipments->whereIn('status', ['pending', 'document_collection', 'in_progress', 'billing_issued', 'customs_released', 'on_board', 'in_transit', 're_export'])->count(),
            'cancelled_count' => $shipments->whereIn('status', ['cancel', 'cancelled'])->count(),
        ];

        return [
            'shipments' => $shipments,
            'byStatus' => $byStatus,
            'byService' => $byService,
            'byShipmentType' => $byShipmentType,
            'topRoutes' => $topRoutes,
            'summary' => $summary,
        ];
    }

    // ========== CUSTOMER ANALYTICS ==========
    private function getCustomerData()
    {
        $startDate = $this->startDate;
        $endDate = $this->endDate;
        [$startDt, $endDt] = $this->dateBounds();

        // Customer Performance
        $customerPerformance = Customer::withCount(['shipments' => function($q) use ($startDt, $endDt) {
            $q->whereNotIn('status', ['cancel', 'cancelled'])
              ->whereBetween('created_at', [$startDt, $endDt]);
        }])
        ->with(['invoices' => function($q) use ($startDate, $endDate) {
            $q->whereBetween('invoice_date', [$startDate, $endDate])
              ->where('status', '!=', 'cancelled')
              ->commercial();
        }])
        ->get()
        ->map(function($customer) {
            $revenue = $customer->invoices->sum('grand_total');
            $paid = $customer->invoices->sum('total_paid');
            $outstanding = $revenue - $paid;
            
            return [
                'id' => $customer->id,
                'code' => $customer->customer_code,
                'name' => $customer->company_name,
                'shipments' => $customer->shipments_count,
                'revenue' => $revenue,
                'paid' => $paid,
                'outstanding' => $outstanding,
                'payment_terms' => $customer->payment_terms,
            ];
        })
        ->filter(fn($c) => $c['shipments'] > 0 || $c['revenue'] > 0)
        ->sortByDesc('revenue')
        ->values();

        // New vs Returning
        $allCustomerIds = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->pluck('customer_id')->unique();
        
        $existingCustomerIds = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->where('created_at', '<', $startDt)
            ->pluck('customer_id')->unique();
        
        $newCustomers = $allCustomerIds->diff($existingCustomerIds)->count();
        $returningCustomers = $allCustomerIds->intersect($existingCustomerIds)->count();

        return [
            'customerPerformance' => $customerPerformance,
            'newCustomers' => $newCustomers,
            'returningCustomers' => $returningCustomers,
            'totalCustomers' => Customer::count(),
        ];
    }

    // ========== VENDOR ANALYTICS ==========
    private function getVendorData()
    {
        [$startDt, $endDt] = $this->dateBounds();

        // Vendor Performance - OPTIMIZED: eager load vendor to avoid N+1
        $vendorPerformanceRaw = JobCost::whereBetween('job_costs.created_at', [$startDt, $endDt])
            ->whereNotNull('vendor_id')
            ->select('vendor_id', 
                DB::raw('COUNT(*) as job_count'),
                DB::raw('SUM(amount) as total_cost'),
                DB::raw('SUM(CASE WHEN status = "paid" THEN amount ELSE 0 END) as paid'),
                DB::raw('SUM(CASE WHEN status != "paid" THEN amount ELSE 0 END) as unpaid')
            )
            ->groupBy('vendor_id')
            ->orderByDesc('total_cost')
            ->get();

        // Pre-fetch all vendors in one query
        $vendorIds = $vendorPerformanceRaw->pluck('vendor_id')->filter()->unique();
        $vendorsMap = Vendor::whereIn('id', $vendorIds)->get()->keyBy('id');

        $vendorPerformance = $vendorPerformanceRaw->map(function($item) use ($vendorsMap) {
                $vendor = $vendorsMap[$item->vendor_id] ?? null;
                return [
                    'id' => $item->vendor_id,
                    'code' => $vendor->code ?? '-',
                    'name' => $vendor->name ?? 'Unknown',
                    'category' => $vendor->category ?? '-',
                    'job_count' => $item->job_count,
                    'total_cost' => $item->total_cost,
                    'paid' => $item->paid,
                    'unpaid' => $item->unpaid,
                ];
            });

        // By Category
        $byCategory = Vendor::select('category', DB::raw('COUNT(*) as count'))
            ->groupBy('category')
            ->pluck('count', 'category');

        return [
            'vendorPerformance' => $vendorPerformance,
            'byCategory' => $byCategory,
            'totalVendors' => Vendor::count(),
        ];
    }

    // ========== SERVICE/PRODUCT ANALYTICS ==========
    private function getServiceData()
    {
        [$startDt, $endDt] = $this->dateBounds();

        // Service Type Performance - OPTIMIZED: single query with joins
        $shipmentIds = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])->pluck('id');
        
        $revenueByService = Invoice::whereIn('shipment_id', $shipmentIds)
            ->where('invoices.status', '!=', 'cancelled')
            ->commercial()
            ->join('shipments', 'invoices.shipment_id', '=', 'shipments.id')
            ->selectRaw('shipments.service_type, SUM(invoices.grand_total) as total')
            ->groupBy('shipments.service_type')
            ->pluck('total', 'service_type');

        $costByService = JobCost::whereIn('shipment_id', $shipmentIds)
            ->join('shipments', 'job_costs.shipment_id', '=', 'shipments.id')
            ->selectRaw('shipments.service_type, SUM(job_costs.amount) as total')
            ->groupBy('shipments.service_type')
            ->pluck('total', 'service_type');

        $servicePerformance = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->select('service_type')
            ->selectRaw('COUNT(*) as shipment_count')
            ->groupBy('service_type')
            ->get()
            ->map(function($item) use ($revenueByService, $costByService) {
                $revenue = $revenueByService[$item->service_type] ?? 0;
                $cost = $costByService[$item->service_type] ?? 0;
                return [
                    'service_type' => $item->service_type,
                    'shipment_count' => $item->shipment_count,
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'profit' => $revenue - $cost,
                    'margin' => $revenue > 0 ? round((($revenue - $cost) / $revenue) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('revenue')
            ->values();

        // Shipment Type Performance - OPTIMIZED: single query with joins
        $revenueByShipType = Invoice::whereIn('shipment_id', $shipmentIds)
            ->where('invoices.status', '!=', 'cancelled')
            ->commercial()
            ->join('shipments', 'invoices.shipment_id', '=', 'shipments.id')
            ->selectRaw('shipments.shipment_type, SUM(invoices.grand_total) as total')
            ->groupBy('shipments.shipment_type')
            ->pluck('total', 'shipment_type');

        $costByShipType = JobCost::whereIn('shipment_id', $shipmentIds)
            ->join('shipments', 'job_costs.shipment_id', '=', 'shipments.id')
            ->selectRaw('shipments.shipment_type, SUM(job_costs.amount) as total')
            ->groupBy('shipments.shipment_type')
            ->pluck('total', 'shipment_type');

        $shipmentTypePerformance = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->select('shipment_type')
            ->selectRaw('COUNT(*) as shipment_count')
            ->groupBy('shipment_type')
            ->get()
            ->map(function($item) use ($revenueByShipType, $costByShipType) {
                $revenue = $revenueByShipType[$item->shipment_type] ?? 0;
                $cost = $costByShipType[$item->shipment_type] ?? 0;
                return [
                    'shipment_type' => $item->shipment_type,
                    'shipment_count' => $item->shipment_count,
                    'revenue' => $revenue,
                    'cost' => $cost,
                    'profit' => $revenue - $cost,
                    'margin' => $revenue > 0 ? round((($revenue - $cost) / $revenue) * 100, 1) : 0,
                ];
            })
            ->sortByDesc('revenue')
            ->values();

        // Container Mode Analysis
        $containerAnalysis = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->select('container_mode', DB::raw('COUNT(*) as count'))
            ->groupBy('container_mode')
            ->pluck('count', 'container_mode');

        // Top Commodities - OPTIMIZED: pre-fetch HS codes and shipments
        $topHsCodes = Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->whereNotNull('hs_code')
            ->where('hs_code', '!=', '')
            ->select('hs_code', DB::raw('COUNT(*) as count'))
            ->groupBy('hs_code')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        $hsCodes = $topHsCodes->pluck('hs_code')->toArray();
        $hsInfoMap = \App\Models\HsCode::whereIn('hs_code', $hsCodes)->get()->keyBy('hs_code');
        $hsShipments = \App\Models\Shipment::whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt])
            ->whereIn('hs_code', $hsCodes)
            ->with('customer')
            ->get()
            ->groupBy('hs_code');

        $topCommodities = $topHsCodes->map(function($item) use ($hsInfoMap, $hsShipments) {
                $hsInfo = $hsInfoMap[$item->hs_code] ?? null;
                $shipments = $hsShipments[$item->hs_code] ?? collect();
                
                return (object)[
                    'hs_code' => $item->hs_code,
                    'description' => $hsInfo->description_id ?? $item->hs_code,
                    'description_en' => $hsInfo->description_en ?? '',
                    'count' => $item->count,
                    'customers' => $shipments->pluck('customer.company_name')->filter()->unique()->take(3)->values(),
                    'origins' => $shipments->pluck('origin')->filter()->unique()->take(3)->values(),
                    'total_pieces' => $shipments->sum('pieces'),
                    'commodities' => $shipments->pluck('commodity')->filter()->unique()->take(2)->values(),
                ];
            });

        return [
            'servicePerformance' => $servicePerformance,
            'shipmentTypePerformance' => $shipmentTypePerformance,
            'containerAnalysis' => $containerAnalysis,
            'topCommodities' => $topCommodities,
        ];
    }

    // ========== PETUGAS BEA CUKAI ANALYTICS ==========
    private function getOfficersData(): array
    {
        // Daftar tahun yang tersedia dari seluruh shipment
        $availableYears = Shipment::query()
            ->select('created_at')
            ->get()
            ->map(fn ($s) => $s->created_at?->year)
            ->filter()
            ->unique()
            ->push((int) now()->year)
            ->unique()
            ->sortDesc()
            ->values();

        // Tentukan rentang tanggal aktif untuk Tab Petugas
        $dateFrom = null;
        $dateTo = null;
        $periodLabel = 'Semua Tahun';

        if ($this->officerYear === 'period') {
            $dateFrom = $this->startDate;
            $dateTo = $this->endDate;
            $periodLabel = Carbon::parse($this->startDate)->format('d M Y') . ' s/d ' . Carbon::parse($this->endDate)->format('d M Y');
        } elseif ($this->officerYear !== '' && $this->officerYear !== 'all' && is_numeric($this->officerYear)) {
            $yr = (int) $this->officerYear;
            $dateFrom = "{$yr}-01-01";
            $dateTo = "{$yr}-12-31";
            $periodLabel = "Tahun {$yr}";
        }

        $baseQuery = Shipment::with('customer:id,company_name,customer_code')
            ->whereIn('service_type', ['import', 'export'])
            ->whereNotIn('status', ['cancel', 'cancelled'])
            ->select([
                'id',
                'awb_number',
                'customer_id',
                'service_type',
                'lane_status',
                'status',
                'commodity',
                'customs_doc_officer',
                'customs_goods_officer',
                'created_at',
            ]);

        if ($dateFrom) {
            $baseQuery->whereDate('created_at', '>=', $dateFrom);
        }
        if ($dateTo) {
            $baseQuery->whereDate('created_at', '<=', $dateTo);
        }
        if (!empty($this->officerService)) {
            $baseQuery->where('service_type', $this->officerService);
        }
        if (!empty($this->officerLane)) {
            $baseQuery->where('lane_status', $this->officerLane);
        }

        $shipments = $baseQuery->orderByDesc('created_at')->get();

        $totalEligibleShipments = $shipments->count();
        $assignedShipmentIds = [];
        $officersMap = [];
        $monthNames = [
            1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
            7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
        ];

        $monthlyOverall = [];
        foreach ($monthNames as $mNum => $mLabel) {
            $monthlyOverall[$mNum] = [
                'month_num' => $mNum,
                'label' => $mLabel,
                'pfpd' => 0,
                'ppde' => 0,
                'goods' => 0,
                'total' => 0,
            ];
        }

        $registerEntry = function (string $rawName, string $roleKey, Shipment $shipment) use (&$officersMap, &$assignedShipmentIds, &$monthlyOverall, $monthNames) {
            $cleanName = trim($rawName);
            if ($cleanName === '') {
                return;
            }

            $key = mb_strtolower($cleanName);
            $assignedShipmentIds[$shipment->id] = true;
            $service = strtolower((string) $shipment->service_type);
            $lane = strtolower((string) $shipment->lane_status);
            $monthNum = $shipment->created_at ? (int) $shipment->created_at->month : 0;

            if (!isset($officersMap[$key])) {
                $officersMap[$key] = [
                    'name' => $cleanName,
                    'shipment_ids' => [],
                    'pfpd_count' => 0,
                    'ppde_count' => 0,
                    'goods_count' => 0,
                    'import_count' => 0,
                    'export_count' => 0,
                    'green_count' => 0,
                    'red_count' => 0,
                    'last_handled_at' => $shipment->created_at,
                    'last_awb' => $shipment->awb_number,
                    'monthly' => array_fill_keys(array_keys($monthNames), 0),
                    'shipments' => [],
                ];
            }

            $entry = &$officersMap[$key];

            // Jika nama yang tersimpan sebelumnya all-lowercase tapi ada entri dengan huruf kapital, pakai yang rapi
            if (mb_strtolower($entry['name']) === $entry['name'] && mb_strtolower($cleanName) !== $cleanName) {
                $entry['name'] = $cleanName;
            }

            if ($roleKey === 'pfpd') {
                $entry['pfpd_count']++;
                if ($monthNum >= 1 && $monthNum <= 12) {
                    $monthlyOverall[$monthNum]['pfpd']++;
                }
            } elseif ($roleKey === 'ppde') {
                $entry['ppde_count']++;
                if ($monthNum >= 1 && $monthNum <= 12) {
                    $monthlyOverall[$monthNum]['ppde']++;
                }
            } elseif ($roleKey === 'goods') {
                $entry['goods_count']++;
                if ($monthNum >= 1 && $monthNum <= 12) {
                    $monthlyOverall[$monthNum]['goods']++;
                }
            }

            // Hitung per shipment unik untuk total dokumen M2B, impor/ekspor, jalur, dan tren bulanan petugas
            if (!isset($entry['shipment_ids'][$shipment->id])) {
                $entry['shipment_ids'][$shipment->id] = true;
                if ($service === 'import') {
                    $entry['import_count']++;
                } elseif ($service === 'export') {
                    $entry['export_count']++;
                }
                if ($lane === 'green') {
                    $entry['green_count']++;
                } elseif ($lane === 'red') {
                    $entry['red_count']++;
                }
                if ($monthNum >= 1 && $monthNum <= 12) {
                    $entry['monthly'][$monthNum]++;
                    $monthlyOverall[$monthNum]['total']++;
                }
            }

            // Simpan catatan detail untuk drill-down
            if (!isset($entry['shipments'][$shipment->id])) {
                $entry['shipments'][$shipment->id] = [
                    'id' => $shipment->id,
                    'awb_number' => $shipment->awb_number,
                    'created_at' => $shipment->created_at,
                    'customer_name' => $shipment->customer->company_name ?? '-',
                    'service_type' => $service,
                    'lane_status' => $lane,
                    'status' => $shipment->status,
                    'commodity' => $shipment->commodity ?: '-',
                    'roles' => [$roleKey],
                ];
            } else {
                if (!in_array($roleKey, $entry['shipments'][$shipment->id]['roles'], true)) {
                    $entry['shipments'][$shipment->id]['roles'][] = $roleKey;
                }
            }

            if ($shipment->created_at && (!$entry['last_handled_at'] || $shipment->created_at->gt($entry['last_handled_at']))) {
                $entry['last_handled_at'] = $shipment->created_at;
                $entry['last_awb'] = $shipment->awb_number;
            }
        };

        foreach ($shipments as $shipment) {
            $service = strtolower((string) $shipment->service_type);
            $docName = trim((string) ($shipment->customs_doc_officer ?? ''));
            $goodsName = trim((string) ($shipment->customs_goods_officer ?? ''));

            if ($docName !== '') {
                $docRole = $service === 'export' ? 'ppde' : 'pfpd';
                if ($this->officerRole === '' || $this->officerRole === $docRole) {
                    $registerEntry($docName, $docRole, $shipment);
                }
            }

            if ($goodsName !== '') {
                if ($this->officerRole === '' || $this->officerRole === 'goods') {
                    $registerEntry($goodsName, 'goods', $shipment);
                }
            }
        }

        $totalAssignedShipments = count($assignedShipmentIds);

        // Konversi ke collection + filter pencarian nama petugas
        $searchNeedle = mb_strtolower(trim((string) $this->officerSearch));
        $officerStats = collect($officersMap)
            ->map(function (array $entry) use ($totalAssignedShipments) {
                $totalDocs = count($entry['shipment_ids']);
                $roles = [];
                if ($entry['pfpd_count'] > 0) $roles[] = 'PFPD';
                if ($entry['ppde_count'] > 0) $roles[] = 'PPDE';
                if ($entry['goods_count'] > 0) $roles[] = 'Pemeriksa Barang';

                return [
                    'name' => $entry['name'],
                    'roles' => $roles,
                    'total_shipments' => $totalDocs,
                    'share_pct' => $totalAssignedShipments > 0 ? round(($totalDocs / $totalAssignedShipments) * 100, 1) : 0,
                    'pfpd_count' => $entry['pfpd_count'],
                    'ppde_count' => $entry['ppde_count'],
                    'goods_count' => $entry['goods_count'],
                    'import_count' => $entry['import_count'],
                    'export_count' => $entry['export_count'],
                    'green_count' => $entry['green_count'],
                    'red_count' => $entry['red_count'],
                    'last_handled_at' => $entry['last_handled_at'],
                    'last_awb' => $entry['last_awb'],
                    'monthly' => $entry['monthly'],
                    'shipments' => array_values($entry['shipments']),
                ];
            })
            ->when($searchNeedle !== '', fn ($col) => $col->filter(fn ($row) => str_contains(mb_strtolower($row['name']), $searchNeedle)))
            ->sortByDesc('total_shipments')
            ->values();

        // Detail petugas yang sedang dipilih untuk drill-down
        $selectedOfficerDetail = null;
        if ($this->selectedOfficer !== '') {
            $selectedKey = mb_strtolower(trim($this->selectedOfficer));
            $selectedOfficerDetail = $officerStats->first(fn ($row) => mb_strtolower($row['name']) === $selectedKey);
        }

        $pfpdTotal = (int) $officerStats->sum('pfpd_count');
        $ppdeTotal = (int) $officerStats->sum('ppde_count');
        $docTotal = $pfpdTotal + $ppdeTotal;
        $goodsTotal = (int) $officerStats->sum('goods_count');

        // Pisahkan ranking Pemeriksa Dokumen (PFPD/PPDE) vs Pemeriksa Barang (Jalur Merah)
        $docOfficerRanking = $officerStats
            ->filter(fn ($row) => ($row['pfpd_count'] + $row['ppde_count']) > 0)
            ->map(function ($row) use ($docTotal) {
                $count = $row['pfpd_count'] + $row['ppde_count'];
                $row['doc_count'] = $count;
                $row['doc_share_pct'] = $docTotal > 0 ? round(($count / $docTotal) * 100, 1) : 0;
                return $row;
            })
            ->sortByDesc('doc_count')
            ->values();

        $goodsOfficerRanking = $officerStats
            ->filter(fn ($row) => $row['goods_count'] > 0)
            ->map(function ($row) use ($goodsTotal) {
                $row['goods_share_pct'] = $goodsTotal > 0 ? round(($row['goods_count'] / $goodsTotal) * 100, 1) : 0;
                return $row;
            })
            ->sortByDesc('goods_count')
            ->values();

        $topOfficer = $officerStats->first();
        $topDocOfficer = $docOfficerRanking->first();
        $topGoodsOfficer = $goodsOfficerRanking->first();

        $officerSummary = [
            'period_label' => $periodLabel,
            'date_from' => $dateFrom,
            'date_to' => $dateTo,
            'total_officers' => $officerStats->count(),
            'unique_doc_officers' => $docOfficerRanking->count(),
            'unique_goods_officers' => $goodsOfficerRanking->count(),
            'total_eligible_shipments' => $totalEligibleShipments,
            'total_assigned_shipments' => $totalAssignedShipments,
            'coverage_pct' => $totalEligibleShipments > 0 ? round(($totalAssignedShipments / $totalEligibleShipments) * 100, 1) : 0,
            'pfpd_total' => $pfpdTotal,
            'ppde_total' => $ppdeTotal,
            'goods_total' => $goodsTotal,
            'top_officer_name' => $topOfficer['name'] ?? '-',
            'top_officer_count' => $topOfficer['total_shipments'] ?? 0,
            'top_doc_officer_name' => $topDocOfficer['name'] ?? '-',
            'top_doc_officer_count' => $topDocOfficer['doc_count'] ?? 0,
            'top_goods_officer_name' => $topGoodsOfficer['name'] ?? '-',
            'top_goods_officer_count' => $topGoodsOfficer['goods_count'] ?? 0,
        ];

        return [
            'officerStats' => $officerStats,
            'docOfficerRanking' => $docOfficerRanking,
            'goodsOfficerRanking' => $goodsOfficerRanking,
            'officerSummary' => $officerSummary,
            'officerMonthlyTrend' => array_values($monthlyOverall),
            'officerAvailableYears' => $availableYears,
            'selectedOfficerDetail' => $selectedOfficerDetail,
            'officerMonthNames' => $monthNames,
        ];
    }

    private function exportOfficersCSV()
    {
        $data = $this->getOfficersData();
        $summary = $data['officerSummary'];
        $slug = preg_replace('/[^A-Za-z0-9_-]+/', '_', $summary['period_label']);
        $filename = 'Laporan_Petugas_BC_' . $slug . '.csv';

        return response()->streamDownload(function () use ($data, $summary) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['Laporan Statistik Petugas Bea Cukai - Portal M2B']);
            fputcsv($handle, ['Periode', $summary['period_label']]);
            fputcsv($handle, ['Total Petugas Unik', $summary['total_officers']]);
            fputcsv($handle, ['Total Dokumen M2B Tercatat', $summary['total_assigned_shipments'] . ' dari ' . $summary['total_eligible_shipments'] . ' (' . $summary['coverage_pct'] . '%)']);
            fputcsv($handle, []);

            fputcsv($handle, [
                'Peringkat',
                'Nama Petugas',
                'Peran',
                'Total Dokumen M2B',
                'Porsi (%)',
                'PFPD (Impor)',
                'PPDE (Ekspor)',
                'Pemeriksa Barang',
                'Jalur Hijau',
                'Jalur Merah',
                'Terakhir Menangani',
                'AWB Terakhir',
            ]);

            foreach ($data['officerStats'] as $idx => $row) {
                fputcsv($handle, [
                    $idx + 1,
                    $row['name'],
                    implode(' / ', $row['roles']),
                    $row['total_shipments'],
                    $row['share_pct'] . '%',
                    $row['pfpd_count'],
                    $row['ppde_count'],
                    $row['goods_count'],
                    $row['green_count'],
                    $row['red_count'],
                    $row['last_handled_at'] ? $row['last_handled_at']->format('d/m/Y') : '-',
                    $row['last_awb'] ?? '-',
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportFinancialCSV()
    {
        $data = $this->getFinancialData();
        $filename = 'Laporan_Keuangan_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['Laporan Keuangan - Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);

            fputcsv($handle, ['Top Revenue by Customer']);
            fputcsv($handle, ['Customer', 'Jumlah Invoice', 'Total Revenue']);
            foreach ($data['revenueByCustomer'] as $item) {
                fputcsv($handle, [$item->customer->company_name ?? 'N/A', $item->invoice_count, $item->total]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['Aging Piutang (AR)']);
            fputcsv($handle, ['Kategori', 'Jumlah Invoice', 'Total Outstanding']);
            foreach (['current' => 'Belum Jatuh Tempo', 'overdue_30' => '1-30 Hari Overdue', 'overdue_60' => '31-60 Hari Overdue', 'overdue_90' => '>60 Hari Overdue'] as $key => $label) {
                $row = $data['arAging'][$key] ?? null;
                fputcsv($handle, [$label, $row->count ?? 0, $row->total ?? 0]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportOperationsCSV()
    {
        $data = $this->getOperationsData();
        $filename = 'Laporan_Operasional_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['Laporan Operasional - Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);
            fputcsv($handle, ['Tanggal', 'No. Shipment', 'Customer', 'Origin', 'Destination', 'Service', 'Mode', 'Jalur', 'Status']);
            foreach ($data['shipments'] as $s) {
                fputcsv($handle, [
                    $s->created_at ? $s->created_at->format('d/m/Y') : '-',
                    $s->awb_number,
                    $s->customer->company_name ?? '-',
                    $s->origin,
                    $s->destination,
                    strtoupper((string) $s->service_type),
                    strtoupper((string) $s->shipment_type),
                    strtoupper((string) ($s->lane_status ?: '-')),
                    strtoupper(str_replace('_', ' ', (string) $s->status)),
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportCustomersCSV()
    {
        $data = $this->getCustomerData();
        $filename = 'Laporan_Customer_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['Laporan Performa Customer - Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);
            fputcsv($handle, ['Kode', 'Nama Perusahaan', 'Jumlah Shipment', 'Total Revenue', 'Terbayar', 'Outstanding']);
            foreach ($data['customerPerformance'] as $c) {
                fputcsv($handle, [$c['code'], $c['name'], $c['shipments'], $c['revenue'], $c['paid'], $c['outstanding']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportVendorsCSV()
    {
        $data = $this->getVendorData();
        $filename = 'Laporan_Vendor_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['Laporan Performa Vendor - Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);
            fputcsv($handle, ['Kode', 'Nama Vendor', 'Kategori', 'Jumlah Job', 'Total Biaya', 'Dibayar', 'Belum Dibayar']);
            foreach ($data['vendorPerformance'] as $v) {
                fputcsv($handle, [$v['code'], $v['name'], $v['category'], $v['job_count'], $v['total_cost'], $v['paid'], $v['unpaid']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportServicesCSV()
    {
        $data = $this->getServiceData();
        $filename = 'Laporan_Layanan_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['Laporan Analisa Layanan - Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);
            fputcsv($handle, ['Service Type', 'Jumlah Shipment', 'Revenue', 'Cost', 'Profit', 'Margin (%)']);
            foreach ($data['servicePerformance'] as $s) {
                fputcsv($handle, [strtoupper((string) $s['service_type']), $s['shipment_count'], $s['revenue'], $s['cost'], $s['profit'], $s['margin']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    // ========== BARANG & KEMASAN (CARGO & PACKAGING) ==========

    /**
     * Normalisasi variasi ejaan jenis kemasan agar laporan tidak terpecah
     * (mis. ctn/CTN/Carton/Cartons -> Carton, plt/Pallet -> Pallet).
     */
    public static function normalizePackageType(?string $raw): string
    {
        $clean = trim((string) $raw);
        if ($clean === '') {
            return 'Belum Diisi';
        }

        $lower = strtolower(preg_replace('/\s+/', ' ', $clean));

        return match (true) {
            in_array($lower, ['ctn', 'ctns', 'carton', 'cartons', 'karton', 'dus', 'kardus'], true) => 'Carton',
            in_array($lower, ['plt', 'plts', 'pallet', 'pallets', 'palet'], true) => 'Pallet',
            in_array($lower, ['pkg', 'pkgs', 'package', 'packages', 'pack', 'packs', 'koli', 'colli', 'colly'], true) => 'Package / Koli',
            in_array($lower, ['bag', 'bags', 'karung', 'sack', 'sacks', 'jumbo bag', 'jumbobag'], true) => 'Bag / Karung',
            in_array($lower, ['drum', 'drums', 'dr', 'barrel'], true) => 'Drum',
            in_array($lower, ['box', 'boxes', 'bx', 'kotak'], true) => 'Box',
            in_array($lower, ['crate', 'crates', 'wooden crate', 'peti', 'peti kayu'], true) => 'Crate / Peti',
            in_array($lower, ['roll', 'rolls', 'gulungan'], true) => 'Roll',
            in_array($lower, ['bale', 'bales', 'bal'], true) => 'Bale',
            in_array($lower, ['bundle', 'bundles', 'bdl', 'ikat'], true) => 'Bundle',
            in_array($lower, ['pcs', 'piece', 'pieces', 'unit', 'units'], true) => 'Unit / Pcs',
            in_array($lower, ['ibc', 'ibc tank', 'tote', 'tank'], true) => 'IBC / Tank',
            in_array($lower, ['loose', 'curah', 'bulk'], true) => 'Loose / Bulk',
            default => ucwords($lower),
        };
    }

    private function getCargoData(): array
    {
        [$startDt, $endDt] = $this->dateBounds();

        $query = Shipment::with('customer')
            ->whereNotIn('status', ['cancel', 'cancelled'])
            ->whereBetween('created_at', [$startDt, $endDt]);

        if (!empty($this->cargoService)) {
            $query->where('service_type', $this->cargoService);
        }
        if (!empty($this->cargoShipmentType)) {
            $query->where('shipment_type', $this->cargoShipmentType);
        }
        if (!empty($this->cargoContainerMode) && \Illuminate\Support\Facades\Schema::hasColumn('shipments', 'container_mode')) {
            $query->where('container_mode', $this->cargoContainerMode);
        }
        if (!empty($this->cargoLane)) {
            $query->where('lane_status', $this->cargoLane);
        }
        if (!empty(trim((string) $this->cargoSearch))) {
            $term = '%' . trim((string) $this->cargoSearch) . '%';
            $hasContainerInfo = \Illuminate\Support\Facades\Schema::hasColumn('shipments', 'container_info');
            $query->where(function ($q) use ($term, $hasContainerInfo) {
                $q->where('commodity', 'like', $term)
                    ->orWhere('hs_code', 'like', $term)
                    ->orWhere('package_type', 'like', $term)
                    ->orWhere('awb_number', 'like', $term)
                    ->orWhere('bl_number', 'like', $term)
                    ->when($hasContainerInfo, fn ($qq) => $qq->orWhere('container_info', 'like', $term))
                    ->orWhereHas('customer', fn ($c) => $c->where('company_name', 'like', $term));
            });
        }

        $shipments = $query->orderByDesc('created_at')->get();
        $shipmentIds = $shipments->pluck('id');

        $revenueByShipment = $shipmentIds->isEmpty()
            ? collect()
            : Invoice::whereIn('shipment_id', $shipmentIds)
                ->where('status', '!=', 'cancelled')
                ->commercial()
                ->selectRaw('shipment_id, SUM(grand_total) as total')
                ->groupBy('shipment_id')
                ->pluck('total', 'shipment_id');

        $costByShipment = $shipmentIds->isEmpty()
            ? collect()
            : JobCost::whereIn('shipment_id', $shipmentIds)
                ->selectRaw('shipment_id, SUM(amount) as total')
                ->groupBy('shipment_id')
                ->pluck('total', 'shipment_id');

        $totalShipments = $shipments->count();
        $totalPieces = (int) $shipments->sum('pieces');
        $totalWeight = (float) $shipments->sum('weight');
        $totalVolume = (float) $shipments->sum('volume');
        $redCount = $shipments->where('lane_status', 'red')->count();
        $greenCount = $shipments->where('lane_status', 'green')->count();
        $totalRevenue = (float) $revenueByShipment->sum();
        $totalCost = (float) $costByShipment->sum();

        // Data Quality / Kelengkapan
        $dataQuality = [
            'missing_commodity' => $shipments->filter(fn ($s) => trim((string) $s->commodity) === '')->count(),
            'missing_hs_code' => $shipments->filter(fn ($s) => trim((string) $s->hs_code) === '')->count(),
            'missing_package_type' => $shipments->filter(fn ($s) => trim((string) $s->package_type) === '')->count(),
            'missing_weight' => $shipments->filter(fn ($s) => (float) $s->weight <= 0)->count(),
            'missing_volume' => $shipments->filter(fn ($s) => (float) $s->volume <= 0)->count(),
        ];

        // 1. Breakdown Komoditas & HS Code
        $commodityGroups = [];
        $hsChapterGroups = [];
        $packageGroups = [];
        $containerModeGroups = [];
        $containerSizeCounts = [];

        foreach ($shipments as $s) {
            $rev = (float) ($revenueByShipment[$s->id] ?? 0);
            $cost = (float) ($costByShipment[$s->id] ?? 0);
            $pieces = (int) ($s->pieces ?? 0);
            $weight = (float) ($s->weight ?? 0);
            $volume = (float) ($s->volume ?? 0);
            $isRed = $s->lane_status === 'red';
            $isGreen = $s->lane_status === 'green';

            // Komoditas
            $rawCommodity = trim((string) $s->commodity);
            $commodityLabel = $rawCommodity !== '' ? $rawCommodity : '(Komoditas Belum Diisi)';
            $commodityKey = strtolower($commodityLabel);
            $hsClean = trim((string) $s->hs_code);

            if (!isset($commodityGroups[$commodityKey])) {
                $commodityGroups[$commodityKey] = [
                    'key' => $commodityKey,
                    'commodity' => $commodityLabel,
                    'hs_codes' => [],
                    'shipment_count' => 0,
                    'pieces' => 0,
                    'weight' => 0.0,
                    'volume' => 0.0,
                    'red_count' => 0,
                    'green_count' => 0,
                    'revenue' => 0.0,
                    'cost' => 0.0,
                ];
            }
            $commodityGroups[$commodityKey]['shipment_count']++;
            $commodityGroups[$commodityKey]['pieces'] += $pieces;
            $commodityGroups[$commodityKey]['weight'] += $weight;
            $commodityGroups[$commodityKey]['volume'] += $volume;
            $commodityGroups[$commodityKey]['red_count'] += $isRed ? 1 : 0;
            $commodityGroups[$commodityKey]['green_count'] += $isGreen ? 1 : 0;
            $commodityGroups[$commodityKey]['revenue'] += $rev;
            $commodityGroups[$commodityKey]['cost'] += $cost;
            if ($hsClean !== '' && !in_array($hsClean, $commodityGroups[$commodityKey]['hs_codes'], true)) {
                $commodityGroups[$commodityKey]['hs_codes'][] = $hsClean;
            }

            // Bab HS (2 Digit)
            $hsDigits = preg_replace('/\D+/', '', $hsClean);
            $chapter = strlen($hsDigits) >= 2 ? 'Bab ' . substr($hsDigits, 0, 2) : 'Tanpa HS Code';
            if (!isset($hsChapterGroups[$chapter])) {
                $hsChapterGroups[$chapter] = [
                    'chapter' => $chapter,
                    'shipment_count' => 0,
                    'weight' => 0.0,
                    'volume' => 0.0,
                    'red_count' => 0,
                    'revenue' => 0.0,
                ];
            }
            $hsChapterGroups[$chapter]['shipment_count']++;
            $hsChapterGroups[$chapter]['weight'] += $weight;
            $hsChapterGroups[$chapter]['volume'] += $volume;
            $hsChapterGroups[$chapter]['red_count'] += $isRed ? 1 : 0;
            $hsChapterGroups[$chapter]['revenue'] += $rev;

            // Jenis Kemasan (dinormalisasi)
            $pkgLabel = self::normalizePackageType($s->package_type);
            if (!isset($packageGroups[$pkgLabel])) {
                $packageGroups[$pkgLabel] = [
                    'key' => $pkgLabel,
                    'package_type' => $pkgLabel,
                    'shipment_count' => 0,
                    'pieces' => 0,
                    'weight' => 0.0,
                    'volume' => 0.0,
                    'revenue' => 0.0,
                    'cost' => 0.0,
                ];
            }
            $packageGroups[$pkgLabel]['shipment_count']++;
            $packageGroups[$pkgLabel]['pieces'] += $pieces;
            $packageGroups[$pkgLabel]['weight'] += $weight;
            $packageGroups[$pkgLabel]['volume'] += $volume;
            $packageGroups[$pkgLabel]['revenue'] += $rev;
            $packageGroups[$pkgLabel]['cost'] += $cost;

            // Moda / Container Mode
            $modeLabel = strtoupper(trim((string) $s->container_mode));
            if ($modeLabel === '') {
                $modeLabel = strtoupper(trim((string) $s->shipment_type)) ?: 'LAINNYA';
            }
            if (!isset($containerModeGroups[$modeLabel])) {
                $containerModeGroups[$modeLabel] = [
                    'mode' => $modeLabel,
                    'shipment_count' => 0,
                    'pieces' => 0,
                    'weight' => 0.0,
                    'volume' => 0.0,
                    'revenue' => 0.0,
                ];
            }
            $containerModeGroups[$modeLabel]['shipment_count']++;
            $containerModeGroups[$modeLabel]['pieces'] += $pieces;
            $containerModeGroups[$modeLabel]['weight'] += $weight;
            $containerModeGroups[$modeLabel]['volume'] += $volume;
            $containerModeGroups[$modeLabel]['revenue'] += $rev;

            // Ukuran Kontainer dari container_info / do_containers
            $containerText = strtoupper(trim((string) $s->container_info));
            if ($containerText !== '') {
                if (preg_match_all('/(\d+)\s*[xX×]\s*(20|40|45)\s*(FT|HC|HQ|RF|OT|FR)?/i', $containerText, $matches, PREG_SET_ORDER)) {
                    foreach ($matches as $m) {
                        $qty = max(1, (int) $m[1]);
                        $size = $m[2] . (empty($m[3]) ? 'ft' : strtoupper($m[3]));
                        $containerSizeCounts[$size] = ($containerSizeCounts[$size] ?? 0) + $qty;
                    }
                } elseif (preg_match('/(20|40|45)\s*(FT|HC|HQ|RF)/i', $containerText, $m)) {
                    $size = $m[1] . strtoupper($m[2]);
                    $containerSizeCounts[$size] = ($containerSizeCounts[$size] ?? 0) + 1;
                }
            }
        }

        $commodityBreakdown = collect($commodityGroups)
            ->map(function ($row) {
                $profit = $row['revenue'] - $row['cost'];
                $checkedLane = $row['red_count'] + $row['green_count'];
                return array_merge($row, [
                    'hs_display' => !empty($row['hs_codes']) ? implode(', ', array_slice($row['hs_codes'], 0, 3)) : '—',
                    'profit' => $profit,
                    'margin' => $row['revenue'] > 0 ? round(($profit / $row['revenue']) * 100, 1) : 0,
                    'red_rate' => $checkedLane > 0 ? round(($row['red_count'] / $checkedLane) * 100, 1) : 0,
                ]);
            })
            ->sortByDesc('shipment_count')
            ->values();

        $hsChapterBreakdown = collect($hsChapterGroups)
            ->map(function ($row) {
                return array_merge($row, [
                    'red_rate' => $row['shipment_count'] > 0 ? round(($row['red_count'] / $row['shipment_count']) * 100, 1) : 0,
                ]);
            })
            ->sortByDesc('shipment_count')
            ->values();

        $packageBreakdown = collect($packageGroups)
            ->map(function ($row) use ($totalShipments) {
                return array_merge($row, [
                    'share_pct' => $totalShipments > 0 ? round(($row['shipment_count'] / $totalShipments) * 100, 1) : 0,
                    'avg_weight_per_piece' => $row['pieces'] > 0 ? round($row['weight'] / $row['pieces'], 2) : 0,
                    'profit' => $row['revenue'] - $row['cost'],
                ]);
            })
            ->sortByDesc('shipment_count')
            ->values();

        $containerModeBreakdown = collect($containerModeGroups)
            ->map(function ($row) use ($totalShipments) {
                return array_merge($row, [
                    'share_pct' => $totalShipments > 0 ? round(($row['shipment_count'] / $totalShipments) * 100, 1) : 0,
                ]);
            })
            ->sortByDesc('shipment_count')
            ->values();

        arsort($containerSizeCounts);

        // Drill-down detail shipments jika user klik salah satu komoditas / jenis kemasan
        $cargoDrilldown = null;
        if ($this->selectedCargoType !== '' && $this->selectedCargoKey !== '') {
            $filtered = $shipments->filter(function ($s) {
                if ($this->selectedCargoType === 'commodity') {
                    $label = trim((string) $s->commodity) !== '' ? trim((string) $s->commodity) : '(Komoditas Belum Diisi)';
                    return strtolower($label) === $this->selectedCargoKey;
                }
                if ($this->selectedCargoType === 'package') {
                    return self::normalizePackageType($s->package_type) === $this->selectedCargoKey;
                }
                return false;
            });

            $cargoDrilldown = [
                'type' => $this->selectedCargoType,
                'label' => $this->selectedCargoType === 'commodity'
                    ? ($commodityGroups[$this->selectedCargoKey]['commodity'] ?? $this->selectedCargoKey)
                    : $this->selectedCargoKey,
                'shipments' => $filtered->map(function ($s) use ($revenueByShipment, $costByShipment) {
                    $rev = (float) ($revenueByShipment[$s->id] ?? 0);
                    $cost = (float) ($costByShipment[$s->id] ?? 0);
                    return [
                        'id' => $s->id,
                        'ref' => $s->awb_number ?: ($s->bl_number ?: '#' . $s->id),
                        'customer' => $s->customer->company_name ?? '—',
                        'service_type' => strtoupper((string) $s->service_type),
                        'route' => trim(($s->origin ?: '?') . ' → ' . ($s->destination ?: '?')),
                        'commodity' => $s->commodity ?: '—',
                        'hs_code' => $s->hs_code ?: '—',
                        'package_type' => self::normalizePackageType($s->package_type),
                        'pieces' => (int) ($s->pieces ?? 0),
                        'weight' => (float) ($s->weight ?? 0),
                        'volume' => (float) ($s->volume ?? 0),
                        'lane_status' => $s->lane_status,
                        'revenue' => $rev,
                        'profit' => $rev - $cost,
                        'date' => $s->created_at ? $s->created_at->format('d M Y') : '—',
                    ];
                })->values(),
            ];
        }

        $uniqueCommodities = $shipments->pluck('commodity')->map(fn ($v) => strtolower(trim((string) $v)))->filter()->unique()->count();
        $uniqueHsCodes = $shipments->pluck('hs_code')->map(fn ($v) => trim((string) $v))->filter()->unique()->count();
        $checkedLaneTotal = $redCount + $greenCount;

        return [
            'cargoSummary' => [
                'total_shipments' => $totalShipments,
                'total_pieces' => $totalPieces,
                'avg_pieces' => $totalShipments > 0 ? round($totalPieces / $totalShipments, 1) : 0,
                'total_weight_kg' => round($totalWeight, 2),
                'total_weight_ton' => round($totalWeight / 1000, 2),
                'total_volume_cbm' => round($totalVolume, 2),
                'cargo_density' => $totalVolume > 0 ? round($totalWeight / $totalVolume, 1) : 0,
                'unique_commodities' => $uniqueCommodities,
                'unique_hs_codes' => $uniqueHsCodes,
                'red_count' => $redCount,
                'green_count' => $greenCount,
                'red_rate' => $checkedLaneTotal > 0 ? round(($redCount / $checkedLaneTotal) * 100, 1) : 0,
                'total_revenue' => $totalRevenue,
                'total_profit' => $totalRevenue - $totalCost,
            ],
            'cargoDataQuality' => $dataQuality,
            'commodityBreakdown' => $commodityBreakdown,
            'hsChapterBreakdown' => $hsChapterBreakdown,
            'packageBreakdown' => $packageBreakdown,
            'containerModeBreakdown' => $containerModeBreakdown,
            'containerSizeCounts' => $containerSizeCounts,
            'cargoDrilldown' => $cargoDrilldown,
        ];
    }

    private function exportCargoCSV()
    {
        $data = $this->getCargoData();
        $filename = 'Laporan_Barang_Kemasan_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.csv';

        return response()->streamDownload(function () use ($data) {
            $handle = fopen('php://output', 'w');
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($handle, ['Laporan Barang & Kemasan - Portal M2B']);
            fputcsv($handle, ['Periode', $this->startDate . ' s/d ' . $this->endDate]);
            fputcsv($handle, []);

            $s = $data['cargoSummary'];
            fputcsv($handle, ['RINGKASAN']);
            fputcsv($handle, ['Total Shipment', $s['total_shipments']]);
            fputcsv($handle, ['Total Koli / Pieces', $s['total_pieces']]);
            fputcsv($handle, ['Total Berat (Kg)', $s['total_weight_kg']]);
            fputcsv($handle, ['Total Volume (CBM)', $s['total_volume_cbm']]);
            fputcsv($handle, ['Komoditas Unik', $s['unique_commodities']]);
            fputcsv($handle, ['HS Code Unik', $s['unique_hs_codes']]);
            fputcsv($handle, ['Jalur Merah / Hijau', $s['red_count'] . ' / ' . $s['green_count'] . ' (' . $s['red_rate'] . '% Merah)']);
            fputcsv($handle, []);

            fputcsv($handle, ['ANALISA KOMODITAS & HS CODE']);
            fputcsv($handle, ['Komoditas', 'HS Code', 'Shipment', 'Koli', 'Berat (Kg)', 'Volume (CBM)', 'Jalur Merah', 'Jalur Hijau', '% Merah', 'Revenue', 'Cost', 'Profit', 'Margin (%)']);
            foreach ($data['commodityBreakdown'] as $c) {
                fputcsv($handle, [
                    $c['commodity'],
                    $c['hs_display'],
                    $c['shipment_count'],
                    $c['pieces'],
                    round($c['weight'], 2),
                    round($c['volume'], 2),
                    $c['red_count'],
                    $c['green_count'],
                    $c['red_rate'],
                    $c['revenue'],
                    $c['cost'],
                    $c['profit'],
                    $c['margin'],
                ]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['ANALISA JENIS KEMASAN']);
            fputcsv($handle, ['Jenis Kemasan', 'Shipment', 'Porsi (%)', 'Total Koli', 'Total Berat (Kg)', 'Total Volume (CBM)', 'Rata-rata Kg/Koli', 'Revenue', 'Profit']);
            foreach ($data['packageBreakdown'] as $p) {
                fputcsv($handle, [
                    $p['package_type'],
                    $p['shipment_count'],
                    $p['share_pct'],
                    $p['pieces'],
                    round($p['weight'], 2),
                    round($p['volume'], 2),
                    $p['avg_weight_per_piece'],
                    $p['revenue'],
                    $p['profit'],
                ]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    private function exportCargoPDF()
    {
        $data = $this->getCargoData();
        $data['startDate'] = $this->startDate;
        $data['endDate'] = $this->endDate;
        $data['generatedAt'] = now()->format('d/m/Y H:i');

        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('exports.report-cargo-pdf', $data);
        $pdf->setPaper('a4', 'landscape');

        $filename = 'Laporan_Barang_Kemasan_' . Carbon::parse($this->startDate)->format('Ymd') . '_' . Carbon::parse($this->endDate)->format('Ymd') . '.pdf';
        return response()->streamDownload(fn () => print($pdf->output()), $filename);
    }
}
