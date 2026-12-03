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
        if ($this->activeTab === 'officers') {
            return $this->exportOfficersCSV();
        }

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
            'officers' => $this->getOfficersData(),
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
        
        // Previous period for comparison
        $daysDiff = Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1;
        $prevStart = Carbon::parse($startDate)->subDays($daysDiff)->format('Y-m-d');
        $prevEnd = Carbon::parse($startDate)->subDay()->format('Y-m-d');

        // Current Period Stats
        $currentRevenue = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->commercial()
            ->whereIn('status', ['paid', 'partial'])
            ->sum('total_paid');

        $currentInvoiced = Invoice::whereBetween('invoice_date', [$startDate, $endDate])
            ->commercial()
            ->sum('grand_total');

        $currentCost = JobCost::whereHas('shipment', function($q) use ($startDate, $endDate) {
            $q->whereBetween('created_at', [$startDate, $endDate]);
        })->sum('amount');

        $currentShipments = Shipment::whereBetween('created_at', [$startDate, $endDate])->count();
        $completedShipments = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->where('status', 'completed')->count();

        // Previous Period Stats
        $prevRevenue = Invoice::whereBetween('invoice_date', [$prevStart, $prevEnd])
            ->commercial()
            ->whereIn('status', ['paid', 'partial'])
            ->sum('total_paid');

        $prevShipments = Shipment::whereBetween('created_at', [$prevStart, $prevEnd])->count();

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
            ->whereHas('shipment', function($q) use ($startDate, $endDate) {
                $q->whereBetween('created_at', [$startDate, $endDate]);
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
        $activeCustomers = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->distinct('customer_id')->count('customer_id');
        $activeVendors = JobCost::whereHas('shipment', function($q) use ($startDate, $endDate) {
            $q->whereBetween('created_at', [$startDate, $endDate]);
        })->distinct('vendor_id')->count('vendor_id');

        // Monthly Trend (6 bulan) - OPTIMIZED: 3 queries instead of 18
        $sixMonthsAgo = now()->subMonths(5)->startOfMonth();
        
        $revenueByMonth = Invoice::where('invoice_date', '>=', $sixMonthsAgo)
            ->commercial()
            ->selectRaw("DATE_FORMAT(invoice_date, '%Y-%m') as month_key, SUM(grand_total) as total")
            ->groupByRaw("DATE_FORMAT(invoice_date, '%Y-%m')")
            ->pluck('total', 'month_key');

        $costByMonth = JobCost::join('shipments', 'job_costs.shipment_id', '=', 'shipments.id')
            ->where('shipments.created_at', '>=', $sixMonthsAgo)
            ->selectRaw("DATE_FORMAT(shipments.created_at, '%Y-%m') as month_key, SUM(job_costs.amount) as total")
            ->groupByRaw("DATE_FORMAT(shipments.created_at, '%Y-%m')")
            ->pluck('total', 'month_key');

        $shipmentsByMonth = Shipment::where('created_at', '>=', $sixMonthsAgo)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as month_key, COUNT(*) as total")
            ->groupByRaw("DATE_FORMAT(created_at, '%Y-%m')")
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
        $startDate = $this->startDate;
        $endDate = $this->endDate;

        $query = Shipment::with('customer')
            ->whereBetween('created_at', [$startDate, $endDate]);

        if (!empty($this->status)) {
            $query->where('status', $this->status);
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
        $byStatus = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->select('status', DB::raw('COUNT(*) as count'))
            ->groupBy('status')
            ->pluck('count', 'status');

        // By Service Type
        $byService = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->select('service_type', DB::raw('COUNT(*) as count'))
            ->groupBy('service_type')
            ->pluck('count', 'service_type');

        // By Shipment Type
        $byShipmentType = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->select('shipment_type', DB::raw('COUNT(*) as count'))
            ->groupBy('shipment_type')
            ->pluck('count', 'shipment_type');

        // Top Routes
        $topRoutes = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->select('origin', 'destination', DB::raw('COUNT(*) as count'))
            ->groupBy('origin', 'destination')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        // Summary
        $summary = [
            'total_count' => $shipments->count(),
            'completed_count' => $shipments->where('status', 'completed')->count(),
            'active_count' => $shipments->whereIn('status', ['pending', 'in_progress', 'on_board', 'customs_released'])->count(),
            'cancelled_count' => $shipments->where('status', 'cancel')->count(),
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

        // Customer Performance
        $customerPerformance = Customer::withCount(['shipments' => function($q) use ($startDate, $endDate) {
            $q->whereBetween('created_at', [$startDate, $endDate]);
        }])
        ->with(['invoices' => function($q) use ($startDate, $endDate) {
            $q->whereBetween('invoice_date', [$startDate, $endDate])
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
        $allCustomerIds = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->pluck('customer_id')->unique();
        
        $existingCustomerIds = Shipment::where('created_at', '<', $startDate)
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
        $startDate = $this->startDate;
        $endDate = $this->endDate;

        // Vendor Performance - OPTIMIZED: eager load vendor to avoid N+1
        $vendorPerformanceRaw = JobCost::whereBetween('job_costs.created_at', [$startDate, $endDate])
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
        $startDate = $this->startDate;
        $endDate = $this->endDate;

        // Service Type Performance - OPTIMIZED: single query with joins
        $shipmentIds = Shipment::whereBetween('created_at', [$startDate, $endDate])->pluck('id');
        
        $revenueByService = Invoice::whereIn('shipment_id', $shipmentIds)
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

        $servicePerformance = Shipment::whereBetween('created_at', [$startDate, $endDate])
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

        $shipmentTypePerformance = Shipment::whereBetween('created_at', [$startDate, $endDate])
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
        $containerAnalysis = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->select('container_mode', DB::raw('COUNT(*) as count'))
            ->groupBy('container_mode')
            ->pluck('count', 'container_mode');

        // Top Commodities - OPTIMIZED: pre-fetch HS codes and shipments
        $topHsCodes = Shipment::whereBetween('created_at', [$startDate, $endDate])
            ->whereNotNull('hs_code')
            ->where('hs_code', '!=', '')
            ->select('hs_code', DB::raw('COUNT(*) as count'))
            ->groupBy('hs_code')
            ->orderByDesc('count')
            ->limit(10)
            ->get();

        $hsCodes = $topHsCodes->pluck('hs_code')->toArray();
        $hsInfoMap = \App\Models\HsCode::whereIn('hs_code', $hsCodes)->get()->keyBy('hs_code');
        $hsShipments = \App\Models\Shipment::whereBetween('created_at', [$startDate, $endDate])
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
}
