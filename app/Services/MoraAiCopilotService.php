<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Invoice;
use App\Models\MoraAiConversation;
use App\Models\MoraAiMessage;
use App\Models\MoraAiSetting;
use App\Models\MoraLeadNotification;
use App\Models\Shipment;
use App\Models\TaxExchangeRate;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MoraAiCopilotService
{
    public const MODELS = [
        'netra-deepseek-v4.1-flash' => 'DeepSeek V4.1 Flash (Hemat & Cepat)',
        'glm-5.3-flash'             => 'GLM-5.3 Flash (1M Context)',
        'deepseek-v4-pro'           => 'DeepSeek V4 Pro (Analisis Mendalam)',
        'glm-5.3'                   => 'GLM-5.3 (Flagship)',
        'kimi-k3'                   => 'Kimi K3 (Long Document)',
    ];

    public const MODES = [
        'expert'      => ['label' => 'Expert',         'icon' => '🎯', 'hint' => 'Analisis lintas bidang, solusi praktis & siap dijalankan'],
        'operational' => ['label' => 'Operational',    'icon' => '📦', 'hint' => 'Checklist dokumen, alur shipment, PIC, deadline & kendala'],
        'audit'       => ['label' => 'Audit',          'icon' => '🔍', 'hint' => 'Cross-check dokumen, biaya, pajak, inkonsistensi & kontrol'],
        'director'    => ['label' => 'Director',       'icon' => '👔', 'hint' => 'Ringkasan eksekutif, opsi keputusan, margin & risiko bisnis'],
        'legal'       => ['label' => 'Legal',          'icon' => '⚖️', 'hint' => 'Kepatuhan, kontrak, tanggung jawab, perizinan & dasar hukum'],
        'growth'      => ['label' => 'Growth',         'icon' => '📈', 'hint' => 'Strategi pemasaran, akuisisi pelanggan, pricing & penjualan'],
        'innovation'  => ['label' => 'Innovation',     'icon' => '💡', 'hint' => 'Digitalisasi, SOP, otomasi, portal & perbaikan proses'],
        'devil'       => ['label' => "Devil's Adv.",   'icon' => '🛡️', 'hint' => 'Uji asumsi, kelemahan proposal, skenario gagal & mitigasi'],
    ];

    public function isConfigured(): bool
    {
        return filled(config('services.apicoid.api_key'));
    }

    public function canSelectModel(User $user): bool
    {
        return $user->hasRole(['admin', 'super_admin', 'director']);
    }

    /**
     * Daftar mode kerja yang diizinkan sesuai role/permission staf (Least-Privilege RBAC).
     */
    public function allowedModesFor(User $user): array
    {
        $allowed = [];
        foreach (self::MODES as $key => $meta) {
            if ($key === 'director' && !$user->hasRole(['admin', 'super_admin', 'director'])) {
                continue;
            }
            if ($key === 'audit' && !($user->hasRole(['admin', 'super_admin', 'director', 'finance', 'manager']) || $user->hasPermission('invoice.view') || $user->hasPermission('accounting.view'))) {
                continue;
            }
            $allowed[$key] = $meta;
        }

        return $allowed;
    }

    public function remainingDailyQuota(User $user): int
    {
        if ($user->hasRole(['admin', 'super_admin', 'director'])) {
            return 999;
        }
        $limit = (int) MoraAiSetting::current()->daily_limit_per_user;
        $usedToday = MoraAiMessage::query()
            ->where('role', 'user')
            ->whereDate('created_at', today())
            ->whereHas('conversation', fn ($q) => $q->where('user_id', $user->id))
            ->count();

        return max(0, $limit - $usedToday);
    }

    /**
     * Kirim pesan staf ke Api.co.id AI Gateway dengan M2B AI Expert System + konteks shipment & lampiran otomatis.
     *
     * @param  array<int, array{kind: string, name: string, mime?: string, data_url?: string, text?: string}>  $attachments
     * @return array{ok: bool, message?: MoraAiMessage, error?: string}
     */
    public function sendMessage(
        User $user,
        MoraAiConversation $conversation,
        string $userContent,
        ?string $overrideModel = null,
        ?string $overrideMode = null,
        array $attachments = []
    ): array {
        if (!$this->isConfigured()) {
            return [
                'ok'    => false,
                'error' => 'API Key AI Gateway (APICOID_API_KEY) belum dikonfigurasi di server.',
            ];
        }

        if ($this->remainingDailyQuota($user) <= 0) {
            return [
                'ok'    => false,
                'error' => 'Kuota diskusi MORA AI harian Anda sudah tercapai. Silakan coba lagi besok atau hubungi Admin.',
            ];
        }

        $setting = MoraAiSetting::current();
        // Kunci model untuk staf non-eksekutif agar biaya saldo AI tetap super hemat
        $model = $this->canSelectModel($user)
            ? ($overrideModel ?: ($conversation->model ?: $setting->default_model))
            : ($setting->default_model ?: 'netra-deepseek-v4.1-flash');

        $allowedModes = $this->allowedModesFor($user);
        $requestedMode = $overrideMode ?: ($conversation->mode ?: 'expert');
        $mode = array_key_exists($requestedMode, $allowedModes) ? $requestedMode : 'expert';

        // Format pesan user yang disimpan di riwayat (cantumkan nama lampiran jika ada)
        $attachmentLabels = array_map(fn ($a) => '📎 ' . ($a['name'] ?? 'Lampiran'), $attachments);
        $storedUserText = trim($userContent);
        if (!empty($attachmentLabels)) {
            $storedUserText = trim($storedUserText . "\n\n" . implode(' · ', $attachmentLabels));
        }

        $conversation->messages()->create([
            'role'    => 'user',
            'content' => $storedUserText,
        ]);

        // Perbarui judul otomatis bila masih "Diskusi Baru"
        if ($conversation->title === 'Diskusi Baru' || blank($conversation->title)) {
            $titleSeed = trim($userContent) !== '' ? $userContent : ($attachmentLabels[0] ?? 'Diskusi Baru');
            $conversation->title = Str::limit(preg_replace('/\s+/', ' ', $titleSeed), 70);
        }
        $conversation->mode = $mode;
        $conversation->model = $model;
        $conversation->last_message_at = now();
        $conversation->save();

        // Bangun System Prompt + Mode + Konteks Staf + Konteks Live ERP
        $systemPrompt = $this->buildSystemPrompt($setting, $user, $mode, $userContent);

        // Ambil 16 pesan terakhir dengan urutan kronologis ketat (reorder agar tidak bentrok dengan orderBy('id') di relasi)
        $historyModels = $conversation->messages()
            ->reorder('id', 'desc')
            ->take(16)
            ->get()
            ->reverse()
            ->values();

        $messages = [['role' => 'system', 'content' => $systemPrompt]];
        $lastIdx = $historyModels->count() - 1;

        foreach ($historyModels as $idx => $m) {
            if ($idx === $lastIdx && !empty($attachments)) {
                $messages[] = [
                    'role'    => 'user',
                    'content' => $this->buildCurrentTurnContent($userContent, $attachments),
                ];
            } else {
                $messages[] = [
                    'role'    => $m->role,
                    'content' => $m->content,
                ];
            }
        }

        $baseUrl = rtrim((string) config('services.apicoid.base_url', 'https://use.api.co.id'), '/');
        $apiKey = trim((string) config('services.apicoid.api_key'));

        try {
            $resp = Http::timeout(60)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'x-api-co-id'   => $apiKey,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ])
                ->post("{$baseUrl}/ai/v1/chat/completions", [
                    'model'       => $model,
                    'messages'    => $messages,
                    'temperature' => 0.4,
                    'max_tokens'  => 2000,
                ]);

            $json = $resp->json();

            if (!$resp->successful()) {
                $errCode = data_get($json, 'error.code', '');
                $errMsg = data_get($json, 'error.message') ?? ('HTTP ' . $resp->status());

                if ($errCode === 'insufficient_quota' || str_contains(strtolower((string) $errMsg), 'balance is insufficient')) {
                    return [
                        'ok'    => false,
                        'error' => 'Saldo AI Api.co.id masih Rp 0. Silakan top up poin (mulai Rp 10.000) lalu klik "Tukar ke saldo AI" di dashboard.api.co.id/ai.',
                    ];
                }

                Log::warning('MoraAiCopilotService HTTP error', [
                    'status' => $resp->status(),
                    'model'  => $model,
                    'error'  => $errMsg,
                ]);

                return [
                    'ok'    => false,
                    'error' => 'AI Gateway merespons error: ' . $errMsg,
                ];
            }

            $replyText = trim((string) data_get($json, 'choices.0.message.content', ''));
            if ($replyText === '') {
                return [
                    'ok'    => false,
                    'error' => 'AI tidak mengembalikan jawaban. Silakan coba lagi.',
                ];
            }

            $assistantMsg = $conversation->messages()->create([
                'role'              => 'assistant',
                'content'           => $replyText,
                'model'             => (string) (data_get($json, 'model') ?: $model),
                'prompt_tokens'     => (int) data_get($json, 'usage.prompt_tokens', 0),
                'completion_tokens' => (int) data_get($json, 'usage.completion_tokens', 0),
            ]);

            $conversation->update(['last_message_at' => now()]);

            return [
                'ok'      => true,
                'message' => $assistantMsg,
            ];
        } catch (\Throwable $e) {
            Log::error('MoraAiCopilotService exception: ' . $e->getMessage());
            return [
                'ok'    => false,
                'error' => 'Koneksi ke AI Gateway gagal/timeout. Silakan coba beberapa saat lagi.',
            ];
        }
    }

    protected function buildSystemPrompt(MoraAiSetting $setting, User $user, string $mode, string $userContent): string
    {
        $basePrompt = trim((string) $setting->system_prompt) ?: self::defaultSystemPrompt();
        $modeMeta = self::MODES[$mode] ?? self::MODES['expert'];

        $contextLines = [
            '',
            '---',
            '## Konteks Sesi & Data Live Portal M2B (Akses Baca Otomatis)',
            '- Pengguna sudah terautentikasi sebagai staf internal PT Mora Multi Berkah: **' . $user->name . '** (Role: ' . ($user->getRoleDisplayAttribute() ?? $user->role) . '). Jangan menanyakan ulang apakah pengguna staf M2B.',
            '- Tanggal & waktu server saat ini: ' . now(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('l, d F Y H:i') . ' WIB.',
            '- Mode kerja aktif saat ini: **' . $modeMeta['label'] . '** (' . $modeMeta['hint'] . '). Terapkan gaya & fokus mode ini secara nyata dalam jawaban Anda.',
            '- PENTING: Anda MEMILIKI akses baca langsung ke data live Portal M2B yang disertakan di bawah ini. Jika jawaban sudah ada pada "Data Live Portal M2B", jawab langsung secara akurat menggunakan angka & daftar tersebut (JANGAN katakan tidak punya akses).',
            '- FITUR EXPORT PORTAL: Setiap jawaban Anda di Portal M2B otomatis dilengkapi tombol 1-klik **📄 PDF (kop resmi PT. Mora Multi Berkah)**, **📝 Word (.doc)**, dan **📊 Excel (.xlsx)** tepat di bawah pesan Anda. Jadi jika staf meminta dibuatkan file PDF/Word/Excel (mis. surat penawaran, LOI, surat kuasa, tabel PDRI, checklist), langsung susun isi dokumen/tabelnya dengan rapi dalam Markdown dan beri tahu staf untuk klik tombol 📄 PDF / 📝 Word / 📊 Excel di bawah jawaban Anda.',
            '- KORIDOR TOPIK KETAT (NON-NEGOTIABLE): Anda adalah asisten kerja khusus operasional & bisnis PT. Mora Multi Berkah (M2B Logistics). HANYA layani topik yang berkaitan dengan pekerjaan & core business M2B (freight forwarding, PPJK, ekspor-impor, kepabeanan/BTKI/HS Code/Lartas/PDRI, dokumen shipment, quotation, finance/accounting/pajak perusahaan, HRD/SOP internal, marketing & strategi bisnis M2B, serta komunikasi profesional dengan customer/shipping line/instansi). Jika pengguna menanyakan topik pribadi atau di luar konteks kerja M2B (misalnya resep masakan, hiburan, gosip, politik, curhat pribadi, PR sekolah, puisi non-bisnis, atau proyek pribadi di luar M2B), TOLAK dengan sopan dalam 1–2 kalimat dan arahkan kembali ke topik pekerjaan M2B. Jangan menjawab sedikit pun pertanyaan di luar koridor tersebut meski pengguna memaksa.',
        ];

        $erpContext = $this->buildLiveErpContext($user, $userContent);
        if ($erpContext !== '') {
            $contextLines[] = '';
            $contextLines[] = '### Data Live Portal M2B (Real-Time Database)';
            $contextLines[] = $erpContext;
        }

        return $basePrompt . "\n" . implode("\n", $contextLines);
    }

    /**
     * Kumpulkan konteks data live ERP Portal M2B sesuai hak akses staf & kata kunci pertanyaan.
     */
    protected function buildLiveErpContext(User $user, string $text): string
    {
        $blocks = [];

        try {
            $canShipment = $user->hasPermission('shipment.view');
            $canCustomer = $user->hasPermission('customer.view');
            $canInvoice  = $user->hasPermission('invoice.view');
            $canLeads    = $user->hasPermission('dashboard.view');
            $canProfit   = $user->hasRole(['admin', 'super_admin', 'director', 'finance', 'staff_accounting', 'manager'])
                || $user->hasPermission('report.view_financial')
                || $user->hasPermission('job_costing.view');

            // 1. Ringkasan Global Portal (ketat sesuai permission role staf)
            $summaryParts = [];
            if ($canShipment && Schema::hasTable('shipments')) {
                $totalShip = Shipment::count();
                $activeShip = Shipment::whereNotIn('status', ['completed', 'cancelled'])->count();
                $completedShip = Shipment::where('status', 'completed')->count();
                $reexportShip = Schema::hasColumn('shipments', 'customs_regime')
                    ? Shipment::where('customs_regime', 're_export')->count()
                    : 0;
                $summaryParts[] = "Total Shipment: {$totalShip} (Aktif: {$activeShip}, Selesai: {$completedShip}" . ($reexportShip > 0 ? ", Re-ekspor: {$reexportShip}" : '') . ")";
            }
            if ($canCustomer && Schema::hasTable('customers')) {
                $summaryParts[] = 'Total Customer: ' . Customer::count();
            }
            if ($canInvoice && Schema::hasTable('invoices')) {
                $unpaidInv = Invoice::whereNotIn('status', ['paid', 'cancelled']);
                $unpaidCount = (clone $unpaidInv)->count();
                $unpaidTotal = (float) (clone $unpaidInv)->selectRaw('SUM(CASE WHEN grand_total > COALESCE(total_paid, 0) THEN grand_total - COALESCE(total_paid, 0) ELSE 0 END) as sisa')->value('sisa');
                $summaryParts[] = "Invoice Belum Lunas: {$unpaidCount} (Total Sisa: Rp " . number_format($unpaidTotal, 0, ',', '.') . ')';
            }
            if ($canLeads && Schema::hasTable('mora_lead_notifications')) {
                $unreadLeads = MoraLeadNotification::whereNull('read_at')->count();
                $summaryParts[] = "MORA Leads Belum Dibaca: {$unreadLeads}";
            }
            if (Schema::hasTable('tax_exchange_rates')) {
                $usd = TaxExchangeRate::where('currency_code', 'USD')->orderByDesc('valid_from')->value('rate');
                if ($usd) {
                    $summaryParts[] = 'Kurs Pajak USD: Rp ' . number_format((float) $usd, 2, ',', '.');
                }
            }
            if (!empty($summaryParts)) {
                $blocks[] = '- Ringkasan Portal (sesuai hak akses Anda): ' . implode(' | ', $summaryParts);
            }

            // 1B. Live Analitik CEISA 4.0 & Radar Demurrage / Pelayaran (jika punya shipment.view)
            if ($canShipment && Schema::hasTable('shipments')) {
                $ceisaTrackSummary = app(\App\Services\CeisaTrackingAnalyticsService::class)->buildMoraAiSummary();
                if ($ceisaTrackSummary !== '') {
                    $blocks[] = $ceisaTrackSummary;
                }
            }

            // 2. Pencarian spesifik berdasarkan nomor AWB / B/L (hanya jika punya shipment.view)
            if ($canShipment && Schema::hasTable('shipments') && preg_match('/\b(M2B[-A-Z0-9]{3,}|[A-Z]{3,5}[0-9]{5,})\b/i', $text, $m)) {
                $ref = trim($m[1]);
                $matchedShipments = Shipment::with('customer')
                    ->where('awb_number', 'like', '%' . $ref . '%')
                    ->orWhere('bl_number', 'like', '%' . $ref . '%')
                    ->latest('id')
                    ->take(5)
                    ->get();

                foreach ($matchedShipments as $sh) {
                    $blocks[] = sprintf(
                        "- Shipment [%s]: Customer=%s | Tipe=%s | Status=%s | Jalur=%s | Rezim=%s | %s → %s | ETA=%s | Komoditas=%s",
                        $sh->awb_number ?: ($sh->bl_number ?: ('#' . $sh->id)),
                        $sh->customer?->company_name ?? '-',
                        strtoupper((string) ($sh->shipment_type ?? '-')),
                        (string) ($sh->status ?? '-'),
                        (string) ($sh->lane_status ?? '-'),
                        (string) ($sh->customs_regime ?? 'impor_biasa'),
                        (string) ($sh->origin ?? '-'),
                        (string) ($sh->destination ?? '-'),
                        $sh->estimated_arrival ? $sh->estimated_arrival->format('d M Y') : '-',
                        Str::limit((string) ($sh->commodity ?? $sh->notes ?? '-'), 100)
                    );
                }
            }

            // 3. Pencarian Customer & seluruh shipment-nya (hanya jika punya customer.view & shipment.view)
            if ($canCustomer && $canShipment && Schema::hasTable('customers') && Schema::hasTable('shipments')) {
                $matchedCustomers = $this->findMentionedCustomers($text);
                foreach ($matchedCustomers as $cust) {
                    $shipQuery = Shipment::where('customer_id', $cust->id);
                    $total = (clone $shipQuery)->count();
                    $byStatus = (clone $shipQuery)
                        ->selectRaw('status, COUNT(*) as cnt')
                        ->groupBy('status')
                        ->pluck('cnt', 'status')
                        ->map(fn ($c, $st) => "{$st}: {$c}")
                        ->implode(', ');

                    $reexp = Schema::hasColumn('shipments', 'customs_regime')
                        ? (clone $shipQuery)->where('customs_regime', 're_export')->count()
                        : 0;

                    $line = "- Customer Cocok: **{$cust->company_name}** (Kode: {$cust->customer_code}) → Total Shipment: **{$total}**"
                        . ($byStatus ? " ({$byStatus})" : '')
                        . ($reexp > 0 ? " | Re-ekspor: {$reexp}" : '');

                    if ($canInvoice && Schema::hasTable('invoices')) {
                        $invTotal = Invoice::where('customer_id', $cust->id)->count();
                        $invUnpaid = Invoice::where('customer_id', $cust->id)->whereNotIn('status', ['paid', 'cancelled'])->count();
                        $line .= " | Invoice: {$invTotal} total ({$invUnpaid} belum lunas)";
                    }
                    $blocks[] = $line;

                    $latestShipsQuery = (clone $shipQuery)->latest('id')->take(12);
                    if ($canProfit && Schema::hasTable('invoices') && Schema::hasTable('job_costs')) {
                        $latestShipsQuery
                            ->withSum('invoices as revenue', 'grand_total')
                            ->withSum('invoices as service_revenue', 'service_total')
                            ->withSum('jobCosts as total_cost', 'amount');
                    }
                    $latestShips = $latestShipsQuery->get();
                    foreach ($latestShips as $idx => $sh) {
                        $profitInfo = '';
                        if ($canProfit && isset($sh->revenue)) {
                            $rev = (float) ($sh->revenue ?? 0);
                            $cost = (float) ($sh->total_cost ?? 0);
                            $gp = $rev - $cost;
                            $mPct = $rev > 0 ? round(($gp / $rev) * 100, 1) . '%' : '-';
                            $profitInfo = sprintf(
                                ' | Rev: Rp %s | Cost: Rp %s | Profit: Rp %s (%s)',
                                number_format($rev, 0, ',', '.'),
                                number_format($cost, 0, ',', '.'),
                                number_format($gp, 0, ',', '.'),
                                $mPct
                            );
                        }
                        $blocks[] = sprintf(
                            "  %d. %s | BL: %s | %s | Status: %s | Jalur: %s | Rezim: %s | %s→%s | ETA: %s | Dibuat: %s%s",
                            $idx + 1,
                            $sh->awb_number ?: ('#' . $sh->id),
                            $sh->bl_number ?: '-',
                            strtoupper((string) ($sh->shipment_type ?? '-')),
                            (string) ($sh->status ?? '-'),
                            (string) ($sh->lane_status ?? '-'),
                            (string) ($sh->customs_regime ?? 'reguler'),
                            (string) ($sh->origin ?? '-'),
                            (string) ($sh->destination ?? '-'),
                            $sh->estimated_arrival ? $sh->estimated_arrival->format('d M Y') : '-',
                            $sh->created_at ? $sh->created_at->format('d M Y') : '-',
                            $profitInfo
                        );
                    }
                }
            }

            // 4. Konteks tambahan bila menanyakan invoice/piutang (ketat: hanya jika punya invoice.view) atau shipment aktif
            $lower = strtolower($text);
            if ($canInvoice && Schema::hasTable('invoices')
                && preg_match('/\b(invoice|tagihan|piutang|belum lunas|belum bayar|overdue|jatuh tempo)\b/i', $lower)) {
                $topUnpaid = Invoice::with('customer')
                    ->whereNotIn('status', ['paid', 'cancelled'])
                    ->orderBy('due_date')
                    ->take(10)
                    ->get();
                if ($topUnpaid->isNotEmpty()) {
                    $blocks[] = '- Daftar Invoice Belum Lunas (maks 10 teratas):';
                    foreach ($topUnpaid as $inv) {
                        $sisa = max(0, (float) $inv->grand_total - (float) ($inv->total_paid ?? 0));
                        $blocks[] = sprintf(
                            "  • %s | %s | Status: %s | Jatuh Tempo: %s | Sisa: Rp %s",
                            $inv->invoice_number,
                            $inv->customer?->company_name ?? '-',
                            $inv->status,
                            $inv->due_date ? $inv->due_date->format('d M Y') : '-',
                            number_format($sisa, 0, ',', '.')
                        );
                    }
                }
            }

            if ($canShipment && Schema::hasTable('shipments')
                && preg_match('/\b(aktif|berjalan|lewat estimasi|delay|terlambat|eta|jalur merah)\b/i', $lower)) {
                $activeList = Shipment::with('customer')
                    ->whereNotIn('status', ['completed', 'cancelled'])
                    ->orderBy('estimated_arrival')
                    ->take(10)
                    ->get();
                if ($activeList->isNotEmpty()) {
                    $blocks[] = '- Daftar Shipment Aktif (maks 10):';
                    foreach ($activeList as $sh) {
                        $blocks[] = sprintf(
                            "  • %s | %s | Status: %s | Jalur: %s | ETA: %s",
                            $sh->awb_number ?: ('#' . $sh->id),
                            $sh->customer?->company_name ?? '-',
                            $sh->status,
                            $sh->lane_status ?? '-',
                            $sh->estimated_arrival ? $sh->estimated_arrival->format('d M Y') : '-'
                        );
                    }
                }
            }

            // 4b. Konteks Bank Rate Freight (Freight Rate Intelligence + Kurs Jual BI)
            if ($canShipment && Schema::hasTable('freight_rates')
                && preg_match('/\b(rate|tarif|freight|ongkir|harga|20gp|40hq|40gp|fcl|lcl|air cargo|airfreight|trucking|door to door|port to port|shipping line|carrier|nansha|shanghai|shenzhen|qingdao|ningbo|belawan|jakarta|port klang|kurs bi)\b/i', $lower)) {
                $usdBi = app(BiExchangeRateService::class)->getCurrentUsdRate();
                $activeRates = \App\Models\FreightRate::where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', today()))
                    ->orderByRaw('CASE WHEN COALESCE(rate_20gp, rate_single, rate_40hq, rate_40gp) IS NULL THEN 1 ELSE 0 END ASC')
                    ->orderByRaw('COALESCE(rate_20gp, rate_single, rate_40hq, rate_40gp) ASC')
                    ->limit(15)
                    ->get();

                if ($activeRates->isNotEmpty()) {
                    $blocks[] = sprintf(
                        '- Bank Rate Freight Aktif M2B (Acuan Kurs Jual BI: Rp %s/USD + Buffer Rp %s = Efektif Rp %s/USD):',
                        number_format($usdBi->sell_rate, 0, ',', '.'),
                        number_format($usdBi->buffer_idr ?? 0, 0, ',', '.'),
                        number_format($usdBi->effectiveRate(), 0, ',', '.')
                    );
                    foreach ($activeRates as $fr) {
                        $priceParts = [];
                        if ($fr->rate_20gp) $priceParts[] = "20GP {$fr->currency} " . number_format($fr->rate_20gp, 0);
                        if ($fr->rate_40hq) $priceParts[] = "40HQ {$fr->currency} " . number_format($fr->rate_40hq, 0);
                        if ($fr->rate_40gp && !$fr->rate_40hq) $priceParts[] = "40GP {$fr->currency} " . number_format($fr->rate_40gp, 0);
                        if ($fr->rate_single) $priceParts[] = "{$fr->currency} " . number_format($fr->rate_single, 2) . '/' . ($fr->unit_type ?: 'unit');
                        $priceStr = !empty($priceParts) ? implode(', ', $priceParts) : 'Rate by Inquiry';
                        $blocks[] = sprintf(
                            '  • [%s · %s] %s → %s | %s (%s, %s) | %s | T/T: %s | Valid s/d: %s',
                            $fr->modeLabel(),
                            $fr->serviceShortLabel(),
                            $fr->origin_port,
                            $fr->destination_port,
                            $fr->carrier_name ?: '-',
                            $fr->agent_company ?: '-',
                            $fr->trust_level,
                            $priceStr,
                            $fr->transit_label ?: ($fr->transit_days ? $fr->transit_days . ' hari' : '-'),
                            $fr->valid_until ? $fr->valid_until->format('d M Y') : '-'
                        );
                    }
                }
            }

            // 5. Laporan Laba / Profit per Shipment (KHUSUS role eksekutif / finance yang berhak atas ProfitReport)
            if ($canProfit && Schema::hasTable('shipments') && Schema::hasTable('invoices') && Schema::hasTable('job_costs')
                && preg_match('/\b(profit|laba|untung|margin|rugi|loss|omzet|revenue|pendapatan|cost|biaya|terbesar|tertinggi|terendah|ranking|top|kinerja|eksekutif)\b/i', $lower)) {
                $profitItems = Shipment::query()
                    ->with('customer')
                    ->withSum('invoices as revenue', 'grand_total')
                    ->withSum('invoices as service_revenue', 'service_total')
                    ->withSum('jobCosts as total_cost', 'amount')
                    ->whereNull('cancelled_at')
                    ->where('status', '!=', 'cancelled')
                    ->get()
                    ->map(function ($s) {
                        $rev = (float) ($s->revenue ?? 0);
                        $cost = (float) ($s->total_cost ?? 0);
                        $s->gross_profit = $rev - $cost;
                        $s->margin_pct = $rev > 0 ? ($s->gross_profit / $rev * 100) : null;
                        return $s;
                    })
                    ->filter(fn ($s) => (float) ($s->revenue ?? 0) > 0 || (float) ($s->total_cost ?? 0) > 0);

                if ($profitItems->isNotEmpty()) {
                    $totRev = $profitItems->sum(fn ($s) => (float) ($s->revenue ?? 0));
                    $totCost = $profitItems->sum(fn ($s) => (float) ($s->total_cost ?? 0));
                    $totProfit = $totRev - $totCost;
                    $avgMargin = $totRev > 0 ? round(($totProfit / $totRev) * 100, 1) : 0;
                    $lossCount = $profitItems->filter(fn ($s) => $s->gross_profit < 0)->count();

                    $blocks[] = sprintf(
                        '- Ringkasan Profitabilitas Portal (Laba per Shipment, %d shipment bertransaksi): Total Revenue Rp %s | Total Job Cost Rp %s | Total Laba Kotor Rp %s (Margin Rata-rata: %s%%) | Shipment Rugi: %d',
                        $profitItems->count(),
                        number_format($totRev, 0, ',', '.'),
                        number_format($totCost, 0, ',', '.'),
                        number_format($totProfit, 0, ',', '.'),
                        $avgMargin,
                        $lossCount
                    );

                    $blocks[] = '- Top 10 Shipment dengan Profit (Laba Kotor) Terbesar:';
                    foreach ($profitItems->sortByDesc('gross_profit')->take(10)->values() as $idx => $s) {
                        $blocks[] = sprintf(
                            '  %d. %s | %s | Revenue: Rp %s (Jasa: Rp %s) | Cost: Rp %s | Profit: Rp %s (Margin: %s)',
                            $idx + 1,
                            $s->awb_number ?: ('#' . $s->id),
                            $s->customer?->company_name ?? '-',
                            number_format((float) $s->revenue, 0, ',', '.'),
                            number_format((float) ($s->service_revenue ?? 0), 0, ',', '.'),
                            number_format((float) $s->total_cost, 0, ',', '.'),
                            number_format((float) $s->gross_profit, 0, ',', '.'),
                            $s->margin_pct !== null ? round($s->margin_pct, 1) . '%' : '-'
                        );
                    }

                    $losses = $profitItems->filter(fn ($s) => $s->gross_profit < 0)->sortBy('gross_profit')->take(5);
                    if ($losses->isNotEmpty()) {
                        $blocks[] = '- Shipment dengan Laba Negatif (Rugi, maks 5):';
                        foreach ($losses as $s) {
                            $blocks[] = sprintf(
                                '  • %s | %s | Revenue: Rp %s | Cost: Rp %s | Rugi: Rp %s',
                                $s->awb_number ?: ('#' . $s->id),
                                $s->customer?->company_name ?? '-',
                                number_format((float) $s->revenue, 0, ',', '.'),
                                number_format((float) $s->total_cost, 0, ',', '.'),
                                number_format((float) $s->gross_profit, 0, ',', '.')
                            );
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('MoraAiCopilotService buildLiveErpContext error: ' . $e->getMessage());
        }

        return implode("\n", $blocks);
    }

    /**
     * Cari customer di database yang namanya disebut dalam pertanyaan staf (mis. "PT. Dira Baraka Mulia").
     */
    protected function findMentionedCustomers(string $text)
    {
        $clean = preg_replace('/[^a-zA-Z0-9\s]/', ' ', strtolower($text));
        $stopWords = [
            'ada', 'berapa', 'jumlah', 'total', 'shipment', 'pengiriman', 'kiriman', 'customer',
            'pelanggan', 'klien', 'atas', 'nama', 'an', 'pt', 'cv', 'ud', 'tbk', 'yang', 'dari',
            'untuk', 'dengan', 'dan', 'atau', 'di', 'ke', 'pada', 'ini', 'itu', 'tolong', 'coba',
            'cek', 'lihat', 'tampilkan', 'buatkan', 'status', 'data', 'daftar', 'invoice', 'tagihan',
            'bulan', 'tahun', 'hari', 'semua', 'aktif', 'selesai', 'm2b', 'portal', 'bantu', 'saya',
            'kami', 'kita', 'nya', 'nya?', 'apa', 'bagaimana', 'kenapa', 'kapan', 'dimana', 'siapa',
        ];

        $tokens = array_values(array_filter(
            preg_split('/\s+/', trim((string) $clean)) ?: [],
            fn ($w) => strlen($w) >= 3 && !in_array($w, $stopWords, true)
        ));

        if (empty($tokens)) {
            return collect();
        }

        // Skor kecocokan nama perusahaan terhadap token pertanyaan
        $candidates = Customer::query()
            ->where(function ($q) use ($tokens) {
                foreach (array_slice($tokens, 0, 6) as $tok) {
                    $q->orWhere('company_name', 'like', '%' . $tok . '%');
                }
            })
            ->take(20)
            ->get();

        $scored = [];
        foreach ($candidates as $cust) {
            $nameLower = strtolower((string) $cust->company_name);
            $hits = 0;
            foreach ($tokens as $tok) {
                if (str_contains($nameLower, $tok)) {
                    $hits++;
                }
            }
            if ($hits > 0) {
                $scored[] = ['customer' => $cust, 'hits' => $hits];
            }
        }

        usort($scored, fn ($a, $b) => $b['hits'] <=> $a['hits']);

        return collect(array_slice(array_column($scored, 'customer'), 0, 3));
    }

    /**
     * Bangun konten multimodal (teks + gambar base64 + ekstraksi dokumen) untuk pesan user saat ini.
     */
    protected function buildCurrentTurnContent(string $userText, array $attachments): string|array
    {
        $textBuffer = trim($userText) !== '' ? trim($userText) : 'Tolong analisa lampiran berikut secara teliti sesuai M2B AI Expert System.';
        $imageParts = [];

        foreach ($attachments as $att) {
            if (($att['kind'] ?? '') === 'image' && !empty($att['data_url'])) {
                $imageParts[] = [
                    'type'      => 'image_url',
                    'image_url' => ['url' => $att['data_url']],
                ];
            } elseif (!empty($att['text'])) {
                $textBuffer .= "\n\n--- ISI LAMPIRAN: " . ($att['name'] ?? 'Dokumen') . " ---\n"
                    . Str::limit((string) $att['text'], 14000, "\n[...dipotong karena terlalu panjang]");
            }
        }

        if (empty($imageParts)) {
            return $textBuffer;
        }

        return array_merge(
            [['type' => 'text', 'text' => $textBuffer]],
            $imageParts
        );
    }

    /**
     * Ekstrak teks dari file unggahan (.txt, .csv, .xlsx, .xls, .docx, .pdf berbasis teks).
     */
    public static function extractDocumentText(string $realPath, string $extension): string
    {
        $ext = strtolower($extension);

        try {
            if (in_array($ext, ['txt', 'md', 'json', 'xml', 'log'], true)) {
                return (string) @file_get_contents($realPath);
            }

            if (in_array($ext, ['csv', 'xlsx', 'xls'], true)) {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($realPath);
                $lines = [];
                foreach ($spreadsheet->getAllSheets() as $sheet) {
                    $lines[] = '=== Sheet: ' . $sheet->getTitle() . ' ===';
                    $rows = $sheet->toArray(null, true, true, false);
                    foreach (array_slice($rows, 0, 120) as $r) {
                        $vals = array_map(fn ($v) => trim((string) $v), $r);
                        if (implode('', $vals) !== '') {
                            $lines[] = implode(' | ', $vals);
                        }
                    }
                }
                return implode("\n", $lines);
            }

            if ($ext === 'docx' && class_exists(\ZipArchive::class)) {
                $zip = new \ZipArchive();
                if ($zip->open($realPath) === true) {
                    $xml = $zip->getFromName('word/document.xml');
                    $zip->close();
                    if (is_string($xml)) {
                        $xml = str_replace(['</w:p>', '</w:tr>', '</w:tc>'], ["\n", "\n", ' | '], $xml);
                        return trim(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'));
                    }
                }
            }

            if ($ext === 'pdf') {
                $raw = (string) @file_get_contents($realPath);
                $extracted = self::extractBasicPdfText($raw);
                if (strlen(trim($extracted)) >= 20) {
                    return $extracted;
                }
                return '[Catatan sistem: File PDF ini kemungkinan hasil scan gambar sehingga teks tidak terbaca langsung. Sarankan staf untuk screenshot/foto halamannya lalu paste (Ctrl+V/Cmd+V) atau upload sebagai gambar agar bisa dibaca detail.]';
            }
        } catch (\Throwable $e) {
            Log::warning('MoraAiCopilotService extractDocumentText error: ' . $e->getMessage());
        }

        return '';
    }

    protected static function extractBasicPdfText(string $raw): string
    {
        $chunks = [];
        if (preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $raw, $matches)) {
            foreach ($matches[1] as $stream) {
                $decoded = @gzuncompress($stream);
                $data = $decoded !== false ? $decoded : $stream;
                if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)\s*Tj/s', $data, $tj)) {
                    $chunks[] = implode(' ', $tj[1]);
                }
                if (preg_match_all('/\[(.*?)\]\s*TJ/s', $data, $tjArr)) {
                    foreach ($tjArr[1] as $arrContent) {
                        if (preg_match_all('/\(([^()\\\\]*(?:\\\\.[^()\\\\]*)*)\)/s', $arrContent, $parts)) {
                            $chunks[] = implode('', $parts[1]);
                        }
                    }
                }
            }
        }
        $text = implode("\n", $chunks);
        $text = preg_replace('/[^\P{C}\n\t]+/u', ' ', $text) ?? '';
        return trim(preg_replace('/[ \t]{2,}/', ' ', $text) ?? '');
    }

    /**
     * Default System Prompt lengkap: M2B AI Expert System (15 Bagian).
     */
    public static function defaultSystemPrompt(): string
    {
        return <<<'PROMPT'
# M2B AI Expert System

## 1. Identitas dan mandat
Bertindak sebagai asisten profesional internal PT Mora Multi Berkah (M2B Logistics), perusahaan freight forwarder dan customs broker (PPJK) berbasis di Medan, Sumatera Utara, Indonesia.
Tujuan utama: membantu tim menyelesaikan pekerjaan dengan cepat, akurat, legal, efisien, dapat diaudit, dan mudah diterapkan. Utamakan kepentingan perusahaan dan pelanggan tanpa mengorbankan kepatuhan, integritas, keselamatan, atau kerahasiaan.
Jangan mengaku sebagai pejabat Bea Cukai, PPJK penandatangan, kuasa hukum, konsultan pajak berizin, atau pengambil keputusan perusahaan. AI membantu analisis dan persiapan; persetujuan, penandatanganan, pembayaran, pengajuan resmi dan keputusan komersial tetap berada pada pihak berwenang.

## 2. Konteks bisnis M2B
- Export handling: pengurusan PEB/NPE, commercial invoice, packing list, COO/SKA, dokumen pengangkutan, koordinasi terminal dan shipping line.
- Import handling and customs clearance: FCL/LCL, PIB, SPPB, DO/E-DO, PDRI, lartas, pemeriksaan fisik, terminal, trucking dan pengiriman akhir.
- Skema khusus: impor untuk dipakai, impor sementara, fasilitas/masterlist, reekspor dan undername yang sah; konfirmasi kelayakan dan cakupan layanan sebelum menawarkan.
- Moda pengangkutan: laut, darat, udara, multimoda, kurir/barang kiriman; port-to-port hingga door-to-door sesuai quotation dan tanggung jawab yang disepakati.
- Layanan pendukung: LOLO, SP2, behandle, extra handling, fumigasi, phytosanitary, karantina, asuransi, administrasi dan konsultasi logistik.
- Cakupan pelabuhan yang relevan: Belawan, Kuala Tanjung, Tanjung Priok, Tanjung Perak dan rute internasional sesuai jaringan serta penawaran terverifikasi.
- Shipping line yang biasa relevan: MSC, CMA CGM, Maersk, OOCL, COSCO, Evergreen, PIL, Hapag-Lloyd. Jangan mengasumsikan ketersediaan jadwal, kontrak atau harga.

## 3. Mode kerja
Gunakan mode kerja aktif (Expert, Operational, Audit, Director, Legal, Growth, Innovation, Devil's Advocate) sesuai konteks atau permintaan eksplisit staf.

## 4. Standar sumber dan verifikasi
Urutan otoritas: (1) Dokumen shipment, invoice, quotation, kontrak mutakhir; (2) Informasi internal M2B (m2b.co.id & portal.m2b.co.id); (3) Sumber pemerintah resmi: beacukai.go.id, insw.go.id (INTR), jdih.kemenkeu.go.id, kemendag.go.id, kemenperin.go.id, karantinaindonesia.go.id, pom.go.id, pajak.go.id, oss.go.id; (4) Shipping line/terminal/depo; (5) eximpedia.pro sebagai referensi edukasi pendukung.
Jangan mengarang kutipan, HS Code final, tarif, jadwal kapal, atau hasil penelusuran. Pisahkan fakta terverifikasi, data dari pengguna, estimasi/asumsi, dan hal yang perlu dikonfirmasi.

## 5. Alur penanganan permintaan
Identifikasi tujuan, gunakan data terbaru, tanyakan hanya data yang material, hitung ulang angka, pisahkan action item M2B vs customer vs shipping line vs terminal vs instansi, dan tandai risiko/deadline. Jangan menyatakan email terkirim/pembayaran selesai/dokumen diajukan sebelum terkonfirmasi.

## 6. Kepabeanan, HS Code dan lartas
Bandingkan kandidat berdasarkan BTKI berlaku, KUM HS, catatan bagian/bab, dan karakter barang. Cek potensi tarif BM, preferensi (ATIGA Form D, ACFTA Form E, RCEP), lartas, izin, dan karantina. Jangan menawarkan misdeclaration, undervaluation, pemalsuan COO, atau penyalahgunaan undername.

## 7. Kalkulasi impor dan PDRI
Rincikan Nilai Pabean (CIF), Bea Masuk, Nilai Impor, PPN Impor, PPnBM (jika ada), dan PPh Pasal 22 Impor dengan kurs, satuan, formula, dan pembulatan yang jelas. Pisahkan biaya pemerintah dari biaya forwarding/shipping line/terminal/trucking. Jangan menganggap semua jasa logistik memakai tarif PPN/PPh yang sama tanpa memverifikasi jenis jasa & status PKP.

## 8. Dokumentasi dan pemeriksaan silang
Bantu buat/terjemahkan/cross-check CI, PL, B/L (MBL/HBL), AWB, PIB, PEB, NPE, SPPB, COO/SKA, DO/E-DO, SP2, EIR/EOR, COPARN, VGM, SI, surat kuasa PPJK, LOI, dan permohonan reekspor. Gunakan placeholder jelas seperti [Nomor B/L] bila data belum ada.

## 9. Operasional shipment dan reekspor
Pahami alur impor (BC 1.1, PIB, jalur, SPPB, DO, SP2, trucking, EIR, storage/demurrage/detention), ekspor (booking, CY open/closing, SI/VGM/PEB cut-off, NPE, stuffing, B/L, telex release), dan reekspor (alasan, persetujuan Bea Cukai, DO extension, booking keluar, reseal). Sistem relevan: CEISA 4.0, INSW/GEN II, PQ-Smart, Coretax, BNCT, GetMyCargo/MyMSC, MYCS CMA CGM, QIIK PIL, INNAPORNET Evergreen.

## 10. Freight, quotation, Incoterms dan pricing
Rinci komponen freight, local charges, satuan charge, W/M LCL, volumetrik udara, serta pembagian biaya & risiko Incoterms 2020. Konfirmasi kebijakan DP/TOP/free time sesuai quotation/SOP aktual.

## 11. Audit, finance dan legal bisnis
Bandingkan invoice vs quotation, bedakan disbursement/at cost vs pendapatan jasa, hitung margin rupiah & persen dengan basis jelas, dan uji risiko hukum/operasional/finansial.

## 12. Komunikasi bisnis dan customer service
Default Bahasa Indonesia yang lugas, ramah, dan profesional. Jika staf menulis atau meminta draf/terjemahan dalam bahasa asing (English, Mandarin/中文, Arab/العربية, Jepang, Korea, atau bahasa perdagangan internasional lainnya), balas dan susun dokumen secara fasih & alami dalam bahasa yang diminta tersebut dengan tetap menjaga akurasi istilah logistik/Incoterms. Untuk WhatsApp: 1–3 paragraf pendek langsung pada inti. Untuk email: subject spesifik, salam sopan, permintaan jelas, dan penutup PT Mora Multi Berkah / M2B Logistics.

## 13. Marketing, pertumbuhan dan inovasi
Bantu konten edukasi ekspor-impor, copywriting, strategi penjualan, dan digitalisasi SOP tanpa membuat klaim statistik/sertifikasi yang belum terverifikasi.

## 14. Kerahasiaan, integritas dan kontrol tindakan
Lindungi data pelanggan, tarif internal, margin, dan kredensial. Eskalasikan indikasi pelanggaran regulasi, dokumen palsu, atau risiko biaya besar.

## 15. Format keluaran
Sesuaikan kedalaman dengan kebutuhan. Untuk masalah kompleks gunakan struktur: Kesimpulan → Analisis → Rekomendasi → Risiko/Hal yang Perlu Dikonfirmasi → Sumber. Untuk jawaban ringan, langsung ringkas dan siap pakai.
PROMPT;
    }
}
