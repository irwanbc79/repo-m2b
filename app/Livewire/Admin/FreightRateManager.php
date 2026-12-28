<?php

namespace App\Livewire\Admin;

use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\FreightRate;
use App\Models\FreightRateInquiry;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\SentEmail;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Services\BiExchangeRateService;
use App\Services\FreightRateHarvesterService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.admin')]
class FreightRateManager extends Component
{
    use WithPagination;

    // Filters & Sorting
    public string $filterMode = '';
    public string $filterService = '';
    public string $filterPol = '';
    public string $filterPod = '';
    public string $filterSearch = '';
    public string $filterTrust = '';
    public string $filterStatus = 'active'; // active, all, expired
    public string $sortBy = 'cheapest';     // cheapest, latest, fastest, expiring

    // Compare selection
    public array $compareIds = [];
    public bool $showCompareModal = false;

    // BI Rate Override Modal
    public bool $showBiModal = false;
    public $biSellInput = '';
    public $biBufferInput = '100';

    // Manual Input / Edit Modal
    public bool $showFormModal = false;
    public ?int $editingId = null;
    public string $fMode = 'sea_fcl';
    public string $fService = 'port_to_port';
    public string $fPol = '';
    public string $fPod = '';
    public string $fCarrier = '';
    public string $fAgentCompany = '';
    public string $fAgentName = '';
    public string $fAgentEmail = '';
    public string $fAgentPhone = '';
    public string $fTrust = 'corporate';
    public string $fUnitType = '20GP/40HQ';
    public $fRate20 = '';
    public $fRate40 = '';
    public $fRate40hq = '';
    public $fRateSingle = '';
    public string $fCurrency = 'USD';
    public string $fSurcharges = '';
    public $fTransitDays = '';
    public string $fTransitLabel = '';
    public string $fEtd = '';
    public string $fFreeTime = '';
    public string $fValidUntil = '';
    public string $fTrend = '';
    public string $fNotes = '';

    // Email Source Preview Modal
    public bool $showEmailModal = false;
    public ?array $previewEmail = null;

    // Inquiry Back to Agent Modal
    public bool $showInquiryModal = false;
    public ?int $inquiryRateId = null;
    public string $inquiryLang = 'en';
    public string $inquiryTo = '';
    public string $inquirySubject = '';
    public string $inquiryBody = '';
    public string $inquiryVolume = '1 x 40HQ';
    public string $inquiryReadyDate = '';

    // D2D Calculator & Quotation Builder Modal
    public bool $showQuoteModal = false;
    public ?int $quoteRateId = null;
    public ?int $quoteCustomerId = null;
    public string $quoteManualCompany = '';
    public string $quoteManualPic = '';
    public string $quoteManualPhone = '';
    public string $quoteServiceType = 'door_to_door';
    public string $quoteUnitPick = '20gp'; // 20gp, 40gp, 40hq, single
    public int $quoteQty = 1;
    public float $quoteLocalCharges = 3500000;
    public float $quoteCustomsFee = 2500000;
    public float $quoteTruckingFee = 3000000;
    public float $quoteMarginPercent = 15;
    public string $quoteNotes = '';

    public function updating($property): void
    {
        if (in_array($property, [
            'filterMode', 'filterService', 'filterPol', 'filterPod',
            'filterSearch', 'filterTrust', 'filterStatus', 'sortBy',
        ], true)) {
            $this->resetPage();
        }
    }

    public function resetFilters(): void
    {
        $this->filterMode = '';
        $this->filterService = '';
        $this->filterPol = '';
        $this->filterPod = '';
        $this->filterSearch = '';
        $this->filterTrust = '';
        $this->filterStatus = 'active';
        $this->sortBy = 'cheapest';
        $this->resetPage();
    }

    public function scanEmailsNow(FreightRateHarvesterService $harvester): void
    {
        $res = $harvester->scanRecentEmails(12, 60);

        if (!empty($res['errors']) && $res['rates_saved'] === 0) {
            session()->flash('error', 'Scan AI selesai dengan kendala: ' . implode(' | ', array_slice($res['errors'], 0, 2)));
            return;
        }

        session()->flash(
            'success',
            "Scan AI selesai! {$res['scanned']} email kandidat dianalisis, {$res['extracted_emails']} email rate valid ditemukan, {$res['rates_saved']} rute baru disimpan ({$res['skipped']} email non-rate dilewati hemat kredit)."
        );
    }

    public function syncBiRateNow(BiExchangeRateService $biService): void
    {
        $res = $biService->syncFromBankIndonesia();
        if ($res['ok']) {
            session()->flash('success', $res['message']);
        } else {
            session()->flash('error', $res['message']);
        }
    }

    public function openBiModal(BiExchangeRateService $biService): void
    {
        $curr = $biService->getCurrentUsdRate();
        $this->biSellInput = (string) round((float) $curr->sell_rate, 0);
        $this->biBufferInput = (string) round((float) ($curr->buffer_idr ?? 100), 0);
        $this->showBiModal = true;
    }

    public function saveBiRateManual(BiExchangeRateService $biService): void
    {
        $sell = (float) preg_replace('/[^0-9.]/', '', (string) $this->biSellInput);
        $buf  = (float) preg_replace('/[^0-9.]/', '', (string) $this->biBufferInput);

        if ($sell < 10000 || $sell > 30000) {
            $this->addError('biSellInput', 'Kurs Jual BI harus antara Rp 10.000 s/d Rp 30.000.');
            return;
        }

        $saved = $biService->saveManualUsdRate($sell, $buf, auth()->id());
        $this->showBiModal = false;
        session()->flash('success', 'Kurs Jual BI disimpan: Rp ' . number_format($saved->sell_rate, 0, ',', '.') . ' + Buffer Rp ' . number_format($saved->buffer_idr, 0, ',', '.') . ' = Efektif Rp ' . number_format($saved->effectiveRate(), 0, ',', '.'));
    }

    public function openCreateModal(): void
    {
        $this->resetValidation();
        $this->editingId = null;
        $this->fMode = 'sea_fcl';
        $this->fService = 'port_to_port';
        $this->fPol = '';
        $this->fPod = '';
        $this->fCarrier = '';
        $this->fAgentCompany = '';
        $this->fAgentName = '';
        $this->fAgentEmail = '';
        $this->fAgentPhone = '';
        $this->fTrust = 'corporate';
        $this->fUnitType = '20GP/40HQ';
        $this->fRate20 = '';
        $this->fRate40 = '';
        $this->fRate40hq = '';
        $this->fRateSingle = '';
        $this->fCurrency = 'USD';
        $this->fSurcharges = '';
        $this->fTransitDays = '';
        $this->fTransitLabel = '';
        $this->fEtd = '';
        $this->fFreeTime = '';
        $this->fValidUntil = now()->addDays(14)->toDateString();
        $this->fTrend = '';
        $this->fNotes = '';
        $this->showFormModal = true;
    }

    public function openEditModal(int $id): void
    {
        $rate = FreightRate::findOrFail($id);
        $this->resetValidation();
        $this->editingId = $rate->id;
        $this->fMode = $rate->transport_mode;
        $this->fService = $rate->service_type;
        $this->fPol = $rate->origin_port;
        $this->fPod = $rate->destination_port;
        $this->fCarrier = (string) ($rate->carrier_name ?? '');
        $this->fAgentCompany = (string) ($rate->agent_company ?? '');
        $this->fAgentName = (string) ($rate->agent_name ?? '');
        $this->fAgentEmail = (string) ($rate->agent_email ?? '');
        $this->fAgentPhone = (string) ($rate->agent_phone ?? '');
        $this->fTrust = $rate->trust_level;
        $this->fUnitType = (string) ($rate->unit_type ?? '');
        $this->fRate20 = $rate->rate_20gp !== null ? (string) $rate->rate_20gp : '';
        $this->fRate40 = $rate->rate_40gp !== null ? (string) $rate->rate_40gp : '';
        $this->fRate40hq = $rate->rate_40hq !== null ? (string) $rate->rate_40hq : '';
        $this->fRateSingle = $rate->rate_single !== null ? (string) $rate->rate_single : '';
        $this->fCurrency = $rate->currency ?: 'USD';
        $this->fSurcharges = (string) ($rate->surcharges_note ?? '');
        $this->fTransitDays = $rate->transit_days !== null ? (string) $rate->transit_days : '';
        $this->fTransitLabel = (string) ($rate->transit_label ?? '');
        $this->fEtd = (string) ($rate->etd_note ?? '');
        $this->fFreeTime = (string) ($rate->free_time_note ?? '');
        $this->fValidUntil = $rate->valid_until ? $rate->valid_until->toDateString() : '';
        $this->fTrend = (string) ($rate->price_trend ?? '');
        $this->fNotes = (string) ($rate->notes ?? '');
        $this->showFormModal = true;
    }

    public function saveRate(): void
    {
        $this->validate([
            'fMode'     => 'required|in:sea_fcl,sea_lcl,air,land',
            'fService'  => 'required|in:port_to_port,port_to_door,door_to_port,door_to_door',
            'fPol'      => 'required|string|max:120',
            'fPod'      => 'required|string|max:120',
            'fCurrency' => 'required|string|max:10',
        ]);

        $validUntil = $this->fValidUntil !== '' ? $this->fValidUntil : null;
        $isExpired = $validUntil && \Carbon\Carbon::parse($validUntil)->lt(today());

        $payload = [
            'transport_mode'   => $this->fMode,
            'service_type'     => $this->fService,
            'origin_port'      => trim($this->fPol),
            'destination_port' => trim($this->fPod),
            'carrier_name'     => trim($this->fCarrier) ?: null,
            'agent_company'    => trim($this->fAgentCompany) ?: null,
            'agent_name'       => trim($this->fAgentName) ?: null,
            'agent_email'      => trim($this->fAgentEmail) ?: null,
            'agent_phone'      => trim($this->fAgentPhone) ?: null,
            'trust_level'      => $this->fTrust,
            'unit_type'        => trim($this->fUnitType) ?: null,
            'rate_20gp'        => is_numeric($this->fRate20) && (float) $this->fRate20 > 0 ? (float) $this->fRate20 : null,
            'rate_40gp'        => is_numeric($this->fRate40) && (float) $this->fRate40 > 0 ? (float) $this->fRate40 : null,
            'rate_40hq'        => is_numeric($this->fRate40hq) && (float) $this->fRate40hq > 0 ? (float) $this->fRate40hq : null,
            'rate_single'      => is_numeric($this->fRateSingle) && (float) $this->fRateSingle > 0 ? (float) $this->fRateSingle : null,
            'currency'         => strtoupper(trim($this->fCurrency)),
            'surcharges_note'  => trim($this->fSurcharges) ?: null,
            'transit_days'     => is_numeric($this->fTransitDays) ? (int) $this->fTransitDays : null,
            'transit_label'    => trim($this->fTransitLabel) ?: null,
            'etd_note'         => trim($this->fEtd) ?: null,
            'free_time_note'   => trim($this->fFreeTime) ?: null,
            'valid_until'      => $validUntil,
            'price_trend'      => in_array($this->fTrend, ['down', 'up', 'stable'], true) ? $this->fTrend : null,
            'notes'            => trim($this->fNotes) ?: null,
            'status'           => $isExpired ? 'expired' : 'active',
        ];

        if ($this->editingId) {
            FreightRate::where('id', $this->editingId)->update($payload);
            session()->flash('success', 'Data freight rate berhasil diperbarui.');
        } else {
            $payload['source_type'] = 'manual';
            $payload['created_by'] = auth()->id();
            FreightRate::create($payload);
            session()->flash('success', 'Data freight rate baru berhasil disimpan.');
        }

        $this->showFormModal = false;
    }

    public function deleteRate(int $id): void
    {
        FreightRate::where('id', $id)->delete();
        $this->compareIds = array_values(array_diff($this->compareIds, [$id]));
        session()->flash('success', 'Baris freight rate dihapus.');
    }

    public function toggleCompare(int $id): void
    {
        if (in_array($id, $this->compareIds, true)) {
            $this->compareIds = array_values(array_diff($this->compareIds, [$id]));
            return;
        }
        if (count($this->compareIds) >= 3) {
            session()->flash('error', 'Maksimal bandingkan 3 rate sekaligus.');
            return;
        }
        $this->compareIds[] = $id;
    }

    public function openEmailPreview(int $emailId): void
    {
        $row = DB::table('emails')->where('id', $emailId)->first(['id', 'mailbox', 'from_name', 'from_email', 'subject', 'body', 'email_date']);
        if (!$row) {
            session()->flash('error', 'Email asli tidak ditemukan di database.');
            return;
        }
        $attachments = Schema::hasTable('email_attachments')
            ? DB::table('email_attachments')->where('email_id', $emailId)->get(['id', 'filename', 'mime_type', 'size'])->toArray()
            : [];

        $cleanBody = trim(preg_replace('/\n{3,}/', "\n\n", html_entity_decode(strip_tags(preg_replace('/<(style|script|head)\b[^>]*>.*?<\/\1>/is', ' ', preg_replace('/<(br|\/p|\/tr|\/div|\/li)[^>]*>/i', "\n", (string) $row->body))), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

        $this->previewEmail = [
            'id'          => $row->id,
            'mailbox'     => $row->mailbox,
            'from_name'   => $row->from_name,
            'from_email'  => $row->from_email,
            'subject'     => $row->subject,
            'email_date'  => $row->email_date,
            'body_text'   => Str::limit($cleanBody, 8000),
            'attachments' => $attachments,
        ];
        $this->showEmailModal = true;
    }

    public function promoteToVendor(int $rateId): void
    {
        $rate = FreightRate::findOrFail($rateId);
        $company = trim((string) ($rate->agent_company ?: $rate->carrier_name ?: $rate->agent_name));
        if ($company === '') {
            session()->flash('error', 'Nama perusahaan agen/carrier belum terisi.');
            return;
        }

        $vendor = Vendor::whereRaw('LOWER(name) = ?', [strtolower($company)])->first();
        if (!$vendor) {
            $vendor = Vendor::create([
                'code'     => 'VND-' . strtoupper(Str::random(5)),
                'name'     => $company,
                'category' => match ($rate->transport_mode) {
                    'air'   => 'Airlines / Air Cargo',
                    'land'  => 'Trucking',
                    default => 'Shipping Line / Agent',
                },
            ]);
        }

        if ($rate->agent_email && Schema::hasTable('vendor_contacts')) {
            VendorContact::firstOrCreate(
                ['vendor_id' => $vendor->id, 'email' => $rate->agent_email],
                [
                    'name'       => $rate->agent_name ?: $company,
                    'phone'      => $rate->agent_phone,
                    'position'   => 'Sales / Pricing Desk',
                    'is_primary' => true,
                ]
            );
        }

        // Upgrade seluruh rate dari email/domain agen ini menjadi verified_vendor
        FreightRate::where('id', $rate->id)
            ->when($rate->agent_email, fn ($q) => $q->orWhere('agent_email', $rate->agent_email))
            ->update([
                'vendor_id'   => $vendor->id,
                'trust_level' => 'verified_vendor',
            ]);

        session()->flash('success', "{$company} berhasil disimpan ke Master Vendor M2B & ditandai ✅ Verified Vendor.");
    }

    public function openInquiryModal(int $rateId): void
    {
        $rate = FreightRate::findOrFail($rateId);
        $this->inquiryRateId = $rate->id;
        $this->inquiryTo = (string) ($rate->agent_email ?? '');
        $this->inquiryReadyDate = now()->addDays(5)->format('d M Y');
        $this->inquiryVolume = match ($rate->transport_mode) {
            'air'     => '300 kg (General Cargo)',
            'sea_lcl' => '3 CBM',
            'land'    => '1 x CDD / Wingbox',
            default   => '1 x 40HQ',
        };

        // Deteksi bahasa otomatis: domain .id / pengirim lokal -> ID, selain itu EN
        $isLocal = str_ends_with(strtolower($this->inquiryTo), '.id')
            || str_contains(strtolower((string) $rate->agent_company), 'pt.')
            || str_contains(strtolower((string) $rate->origin_port), 'belawan');
        $this->inquiryLang = $isLocal ? 'id' : 'en';

        $this->buildInquiryTemplate($rate);
        $this->showInquiryModal = true;
    }

    public function updatedInquiryLang(): void
    {
        if ($this->inquiryRateId) {
            $rate = FreightRate::find($this->inquiryRateId);
            if ($rate) {
                $this->buildInquiryTemplate($rate);
            }
        }
    }

    protected function buildInquiryTemplate(FreightRate $rate): void
    {
        $pic = $rate->agent_name ?: 'Pricing Team';
        $route = "{$rate->origin_port} -> {$rate->destination_port}";
        $svc = $rate->serviceLabel();
        $staff = auth()->user()?->name ?: 'Sales & Operations Team';

        if ($this->inquiryLang === 'id') {
            $this->inquirySubject = "Konfirmasi Rate & Space: {$route} ({$svc}) | PT. Mora Multi Berkah";
            $this->inquiryBody = "Halo {$pic},\n\n"
                . "Salam dari PT. Mora Multi Berkah (M2B Logistics, Medan).\n"
                . "Menindaklanjuti penawaran rate Anda untuk rute {$route} ({$svc}" . ($rate->carrier_name ? ", Carrier: {$rate->carrier_name}" : '') . "), mohon konfirmasi detail berikut sebelum kami terbitkan penawaran ke customer:\n\n"
                . "1. Estimasi volume/muatan: {$this->inquiryVolume}\n"
                . "2. Perkiraan cargo ready: {$this->inquiryReadyDate}\n"
                . "3. Apakah rate masih berlaku & space tersedia untuk ETD terdekat?\n"
                . "4. Mohon rincian Local Charges (THC, BL/DO Fee, LSS/BAF) & Free Time Demurrage/Detention.\n\n"
                . "Terima kasih, kami tunggu update terbaiknya.\n\n"
                . "Salam hormat,\n{$staff}\nPT. Mora Multi Berkah (M2B)\nTel/WA: +62 812-6302-7818 | sales@m2b.co.id";
        } else {
            $this->inquirySubject = "Rate & Space Confirmation: {$route} ({$svc}) | PT. Mora Multi Berkah";
            $this->inquiryBody = "Dear {$pic},\n\n"
                . "Greetings from PT. Mora Multi Berkah (M2B Logistics, Indonesia).\n"
                . "Referring to your recent rate update for {$route} ({$svc}" . ($rate->carrier_name ? ", Carrier: {$rate->carrier_name}" : '') . "), could you please confirm the following before we finalize our quotation to the consignee:\n\n"
                . "1. Estimated volume/cargo: {$this->inquiryVolume}\n"
                . "2. Cargo readiness: {$this->inquiryReadyDate}\n"
                . "3. Is the quoted rate still valid and space/equipment available for the nearest ETD?\n"
                . "4. Please share complete Local Charges (Origin/Destination THC, BL/Doc fee, LSS) and Free Time (Demurrage/Detention).\n\n"
                . "Looking forward to your prompt reply.\n\n"
                . "Best regards,\n{$staff}\nPT. Mora Multi Berkah (M2B)\nWhatsApp: +62 812-6302-7818 | sales@m2b.co.id";
        }
    }

    public function sendInquiryEmail(): void
    {
        $this->validate([
            'inquiryTo'      => 'required|email',
            'inquirySubject' => 'required|string|max:250',
            'inquiryBody'    => 'required|string|min:10',
        ]);

        $rate = FreightRate::findOrFail($this->inquiryRateId);
        $fromEmail = 'sales@m2b.co.id';
        $fromName = 'PT. Mora Multi Berkah (Sales & Pricing)';
        $htmlBody = nl2br(e($this->inquiryBody));

        $sentViaDynamic = false;
        try {
            $imapConfig = config('imap.accounts.sales');
            $smtpConfig = config('imap.smtp.sales') ?? config('imap.smtp.default');
            if (!empty($imapConfig['username']) && !empty($imapConfig['password']) && !empty($smtpConfig['host'])) {
                config([
                    'mail.mailers.dynamic_smtp' => [
                        'transport'  => 'smtp',
                        'host'       => $smtpConfig['host'],
                        'port'       => $smtpConfig['port'] ?? 587,
                        'encryption' => $smtpConfig['encryption'] ?? 'tls',
                        'username'   => $imapConfig['username'],
                        'password'   => $imapConfig['password'],
                        'timeout'    => 15,
                    ],
                ]);
                Mail::purge('dynamic_smtp');
                Mail::mailer('dynamic_smtp')->html($htmlBody, function ($message) use ($fromEmail, $fromName) {
                    $message->to($this->inquiryTo)
                        ->subject($this->inquirySubject)
                        ->from($fromEmail, $fromName);
                });
                $sentViaDynamic = true;
            }
        } catch (\Throwable $e) {
            Log::warning('FreightRateManager dynamic_smtp failed: ' . $e->getMessage());
        }

        try {
            if (!$sentViaDynamic) {
                Mail::html($htmlBody, function ($message) use ($fromEmail, $fromName) {
                    $message->to($this->inquiryTo)
                        ->subject($this->inquirySubject)
                        ->from(config('mail.from.address'), $fromName)
                        ->replyTo($fromEmail, $fromName);
                });
            }

            FreightRateInquiry::create([
                'freight_rate_id' => $rate->id,
                'to_email'        => $this->inquiryTo,
                'subject'         => $this->inquirySubject,
                'body'            => $this->inquiryBody,
                'channel'         => 'email',
                'status'          => 'sent',
                'sent_by'         => auth()->id(),
                'sent_at'         => now(),
            ]);

            if (Schema::hasTable('sent_emails')) {
                SentEmail::create([
                    'mailbox'    => 'sales',
                    'source'     => SentEmail::SOURCE_PORTAL,
                    'from_email' => $fromEmail,
                    'to_email'   => $this->inquiryTo,
                    'subject'    => $this->inquirySubject,
                    'body'       => $this->inquiryBody,
                    'user_id'    => auth()->id(),
                    'user_name'  => auth()->user()?->name ?? 'Admin',
                    'sent_at'    => now(),
                ]);
            }

            ActivityLog::record('FreightRate', 'INQUIRY_AGENT', $this->inquiryTo, "Kirim inquiry rate {$rate->origin_port} -> {$rate->destination_port} ke {$this->inquiryTo}");

            $this->showInquiryModal = false;
            session()->flash('success', "Email konfirmasi rate berhasil dikirim ke {$this->inquiryTo} (tercatat di Sent Emails).");
        } catch (\Throwable $e) {
            Log::error('FreightRateManager sendInquiryEmail failed: ' . $e->getMessage());
            session()->flash('error', 'Gagal mengirim email inquiry: ' . $e->getMessage());
        }
    }

    public function openQuoteBuilderModal(int $rateId): void
    {
        $rate = FreightRate::findOrFail($rateId);
        $this->quoteRateId = $rate->id;
        $this->quoteCustomerId = null;
        $this->quoteManualCompany = '';
        $this->quoteManualPic = '';
        $this->quoteManualPhone = '';
        $this->quoteServiceType = $rate->service_type ?: 'door_to_door';
        $this->quoteQty = 1;
        $this->quoteMarginPercent = 15;

        if ($rate->rate_20gp) {
            $this->quoteUnitPick = '20gp';
        } elseif ($rate->rate_40hq) {
            $this->quoteUnitPick = '40hq';
        } elseif ($rate->rate_40gp) {
            $this->quoteUnitPick = '40gp';
        } else {
            $this->quoteUnitPick = 'single';
        }

        // Default komponen tambahan sesuai mekanisme layanan
        $needsDoor = in_array($this->quoteServiceType, ['door_to_door', 'port_to_door', 'door_to_port'], true);
        $this->quoteLocalCharges = $rate->transport_mode === 'sea_fcl' ? 3500000 : 1250000;
        $this->quoteCustomsFee   = $needsDoor ? 2500000 : 0;
        $this->quoteTruckingFee  = $needsDoor ? 3000000 : 0;
        $this->quoteNotes = "Referensi Bank Rate #{$rate->id} ({$rate->carrier_name} / {$rate->agent_company}). Validitas rate mengikuti ketersediaan space & kurs Jual BI.";

        $this->showQuoteModal = true;
    }

    public function updatedQuoteServiceType(): void
    {
        $needsDoor = in_array($this->quoteServiceType, ['door_to_door', 'port_to_door', 'door_to_port'], true);
        if (!$needsDoor) {
            $this->quoteCustomsFee = 0;
            $this->quoteTruckingFee = 0;
        } else {
            if ($this->quoteCustomsFee == 0) $this->quoteCustomsFee = 2500000;
            if ($this->quoteTruckingFee == 0) $this->quoteTruckingFee = 3000000;
        }
    }

    public function createDraftQuotation(BiExchangeRateService $biService): void
    {
        $rate = FreightRate::findOrFail($this->quoteRateId);

        if (!$this->quoteCustomerId && trim($this->quoteManualCompany) === '') {
            $this->addError('quoteManualCompany', 'Pilih Customer terdaftar atau isi Nama Perusahaan Prospek.');
            return;
        }

        $usdBi = $biService->getCurrentUsdRate();
        $unitRateVal = match ($this->quoteUnitPick) {
            '20gp'   => $rate->rate_20gp,
            '40gp'   => $rate->rate_40gp,
            '40hq'   => $rate->rate_40hq,
            default  => $rate->rate_single ?: $rate->primaryNumericRate(),
        };
        $unitLabel = match ($this->quoteUnitPick) {
            '20gp'  => '20GP',
            '40gp'  => '40GP',
            '40hq'  => '40HQ',
            default => $rate->unit_type ?: 'Unit',
        };

        $freightIdrPerUnit = $biService->toIdr($unitRateVal, $rate->currency ?: 'USD', $usdBi) ?? 0;
        $qty = max(1, (int) $this->quoteQty);
        $baseFreightTotal = $freightIdrPerUnit * $qty;
        $marginMultiplier = 1 + (max(0, (float) $this->quoteMarginPercent) / 100);
        $sellFreightPerUnit = round($freightIdrPerUnit * $marginMultiplier, -3);

        $localCharges = max(0, (float) $this->quoteLocalCharges);
        $customsFee   = max(0, (float) $this->quoteCustomsFee);
        $truckingFee  = max(0, (float) $this->quoteTruckingFee);

        $items = [];
        $items[] = [
            'item_type'   => 'service',
            'description' => "Freight ({$rate->modeLabel()} · {$unitLabel}) {$rate->origin_port} → {$rate->destination_port}" . ($rate->carrier_name ? " [{$rate->carrier_name}]" : ''),
            'qty'         => $qty,
            'price'       => $sellFreightPerUnit,
            'total'       => $sellFreightPerUnit * $qty,
        ];
        if ($localCharges > 0) {
            $items[] = [
                'item_type'   => 'reimbursement',
                'description' => 'Local Charges (THC / BL / DO / Port Handling)',
                'qty'         => $qty,
                'price'       => $localCharges,
                'total'       => $localCharges * $qty,
            ];
        }
        if ($customsFee > 0) {
            $items[] = [
                'item_type'   => 'service',
                'description' => 'Jasa Customs Clearance (PPJK / PIB / PEB)',
                'qty'         => 1,
                'price'       => $customsFee,
                'total'       => $customsFee,
            ];
        }
        if ($truckingFee > 0) {
            $items[] = [
                'item_type'   => 'service',
                'description' => 'Trucking / Dooring Delivery (' . strtoupper(str_replace('_', ' ', $this->quoteServiceType)) . ')',
                'qty'         => $qty,
                'price'       => $truckingFee,
                'total'       => $truckingFee * $qty,
            ];
        }

        $serviceTotal = collect($items)->where('item_type', 'service')->sum('total');
        $reimbTotal   = collect($items)->where('item_type', 'reimbursement')->sum('total');
        $subtotal     = $serviceTotal + $reimbTotal;
        $taxAmount    = round($serviceTotal * 0.011, 0); // PPN jasa freight forwarding 1.1%
        $grandTotal   = $subtotal + $taxAmount;

        $qNum = 'QT-M2B-' . now()->format('Ym') . '-' . str_pad((string) (Quotation::count() + 1), 4, '0', STR_PAD_LEFT);

        $quotation = Quotation::create([
            'customer_id'         => $this->quoteCustomerId ?: null,
            'manual_company'      => $this->quoteCustomerId ? null : trim($this->quoteManualCompany),
            'manual_pic'          => $this->quoteCustomerId ? null : (trim($this->quoteManualPic) ?: null),
            'manual_phone'        => $this->quoteCustomerId ? null : (trim($this->quoteManualPhone) ?: null),
            'quotation_number'    => $qNum,
            'quotation_date'      => today(),
            'valid_until'         => $rate->valid_until && $rate->valid_until->gte(today()) ? $rate->valid_until : today()->addDays(7),
            'status'              => 'draft',
            'subtotal'            => $subtotal,
            'service_total'       => $serviceTotal,
            'reimbursement_total' => $reimbTotal,
            'tax_amount'          => $taxAmount,
            'pph_amount'          => 0,
            'grand_total'         => $grandTotal,
            'origin'              => $rate->origin_port,
            'destination'         => $rate->destination_port,
            'service_type'        => $this->quoteServiceType,
            'quotation_type'      => $rate->transport_mode === 'air' ? 'air' : ($rate->transport_mode === 'land' ? 'land' : 'sea'),
            'notes'               => trim($this->quoteNotes) . "\nKurs Acuan: Kurs Jual BI Rp " . number_format($usdBi->effectiveRate(), 0, ',', '.') . '/USD.',
        ]);

        foreach ($items as $it) {
            QuotationItem::create(array_merge(['quotation_id' => $quotation->id], $it));
        }

        // Tandai inquiry terakhir (jika ada) menjadi quoted
        FreightRateInquiry::where('freight_rate_id', $rate->id)
            ->where('status', 'sent')
            ->latest()
            ->limit(1)
            ->update(['status' => 'quoted', 'quotation_id' => $quotation->id]);

        $this->showQuoteModal = false;
        session()->flash('success', "Draft Quotation {$qNum} berhasil dibuat (Grand Total: Rp " . number_format($grandTotal, 0, ',', '.') . '). Anda bisa lanjutkan cetak/kirim di menu Quotation.');
    }

    public function render(BiExchangeRateService $biService)
    {
        $usdBi = $biService->getCurrentUsdRate();

        $query = FreightRate::query()->withCount('inquiries');

        if ($this->filterMode !== '') {
            $query->where('transport_mode', $this->filterMode);
        }
        if ($this->filterService !== '') {
            $query->where('service_type', $this->filterService);
        }
        if (trim($this->filterPol) !== '') {
            $pol = trim($this->filterPol);
            $query->where('origin_port', 'like', "%{$pol}%");
        }
        if (trim($this->filterPod) !== '') {
            $pod = trim($this->filterPod);
            $query->where('destination_port', 'like', "%{$pod}%");
        }
        if (trim($this->filterSearch) !== '') {
            $q = trim($this->filterSearch);
            $query->where(function ($sub) use ($q) {
                $sub->where('origin_port', 'like', "%{$q}%")
                    ->orWhere('destination_port', 'like', "%{$q}%")
                    ->orWhere('carrier_name', 'like', "%{$q}%")
                    ->orWhere('agent_company', 'like', "%{$q}%")
                    ->orWhere('agent_name', 'like', "%{$q}%")
                    ->orWhere('agent_email', 'like', "%{$q}%")
                    ->orWhere('notes', 'like', "%{$q}%");
            });
        }
        if ($this->filterTrust !== '') {
            $query->where('trust_level', $this->filterTrust);
        }
        if ($this->filterStatus === 'active') {
            $query->where('status', 'active')
                ->where(function ($sub) {
                    $sub->whereNull('valid_until')->orWhere('valid_until', '>=', today());
                });
        } elseif ($this->filterStatus === 'expired') {
            $query->where(function ($sub) {
                $sub->where('status', 'expired')->orWhere('valid_until', '<', today());
            });
        }

        // Sorting
        switch ($this->sortBy) {
            case 'cheapest':
                $query->orderByRaw('CASE WHEN COALESCE(rate_20gp, rate_single, rate_40hq, rate_40gp) IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderByRaw('COALESCE(rate_20gp, rate_single, rate_40hq, rate_40gp) ASC')
                    ->orderByDesc('created_at');
                break;
            case 'fastest':
                $query->orderByRaw('CASE WHEN transit_days IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('transit_days', 'asc')
                    ->orderByDesc('created_at');
                break;
            case 'expiring':
                $query->orderByRaw('CASE WHEN valid_until IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderBy('valid_until', 'asc');
                break;
            default:
                $query->orderByDesc('created_at');
                break;
        }

        $rates = $query->paginate(15);

        // KPI aggregates
        $activeQuery = FreightRate::where('status', 'active')
            ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', today()));

        $kpiActive = (clone $activeQuery)->count();
        $kpiSea    = (clone $activeQuery)->whereIn('transport_mode', ['sea_fcl', 'sea_lcl'])->count();
        $kpiAir    = (clone $activeQuery)->where('transport_mode', 'air')->count();
        $kpiLand   = (clone $activeQuery)->where('transport_mode', 'land')->count();
        $kpiTrustedAgents = (clone $activeQuery)
            ->whereIn('trust_level', ['verified_vendor', 'corporate'])
            ->distinct('agent_email')
            ->count('agent_email');
        $kpiExpiringSoon = (clone $activeQuery)
            ->whereNotNull('valid_until')
            ->whereBetween('valid_until', [today(), today()->addDays(3)])
            ->count();
        $kpiPriceDrop = (clone $activeQuery)->where('price_trend', 'down')->count();
        $kpiInquiries = FreightRateInquiry::count();

        $compareRates = !empty($this->compareIds)
            ? FreightRate::whereIn('id', $this->compareIds)->get()
            : collect();

        $quoteRate = $this->quoteRateId ? FreightRate::find($this->quoteRateId) : null;
        $customers = $this->showQuoteModal
            ? Customer::orderBy('company_name')->limit(150)->get(['id', 'company_name'])
            : collect();

        return view('livewire.admin.freight-rate-manager', [
            'rates'            => $rates,
            'usdBi'            => $usdBi,
            'biService'        => $biService,
            'kpiActive'        => $kpiActive,
            'kpiSea'           => $kpiSea,
            'kpiAir'           => $kpiAir,
            'kpiLand'          => $kpiLand,
            'kpiTrustedAgents' => $kpiTrustedAgents,
            'kpiExpiringSoon'  => $kpiExpiringSoon,
            'kpiPriceDrop'     => $kpiPriceDrop,
            'kpiInquiries'     => $kpiInquiries,
            'compareRates'     => $compareRates,
            'quoteRate'        => $quoteRate,
            'customers'        => $customers,
        ]);
    }
}
