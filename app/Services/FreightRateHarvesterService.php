<?php

namespace App\Services;

use App\Models\FreightRate;
use App\Models\FreightRateEmailScan;
use App\Models\VendorContact;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class FreightRateHarvesterService
{
    protected const FREEMAIL_DOMAINS = [
        'gmail.com', 'yahoo.com', 'yahoo.co.id', 'hotmail.com', 'outlook.com',
        'live.com', '163.com', '126.com', 'qq.com', 'sina.com', 'foxmail.com',
        'aol.com', 'icloud.com', 'mail.com', 'protonmail.com',
    ];

    protected const BLOCKED_DOMAINS = [
        'm2b.co.id', 'api.co.id', 'email.formspro.microsoft.com',
        'tm.openai.com', 'openai.com', 'google.com', 'accounts.google.com',
        'facebookmail.com', 'linkedin.com', 'mailer-daemon',
    ];

    protected const NON_RATE_SUBJECT_PATTERNS = [
        'invoice number', 'bill of lading', 'your opinion is important',
        'api key', 'password', 'verification code', 'otp',
        'request for re-export do', 'delivery order', 'receipt',
        'small commercial export', 'business opportunities for freight forwarders',
        'newsletter', 'webinar',
    ];

    protected const RATE_POSITIVE_KEYWORDS = [
        'rate', 'freight', 'fcl', 'lcl', '20gp', '40hq', '40gp', 'ocean',
        'sea freight', 'air freight', 'airfreight', 'air cargo', 'trucking',
        'vessel schedule', 'tariff', 'tarif', 'ex-work', 'door to door',
        'port to port', 'promotion', 'decreasing rate', 'best rate',
        'spot rate', 'shipping schedule', 'quotation',
    ];

    /**
     * Tandai rate yang melewati valid_until sebagai expired secara otomatis.
     */
    public function autoMarkExpiredRates(): int
    {
        if (!Schema::hasTable('freight_rates')) {
            return 0;
        }

        return FreightRate::where('status', 'active')
            ->whereNotNull('valid_until')
            ->where('valid_until', '<', today())
            ->update(['status' => 'expired']);
    }

    /**
     * Pindai email masuk yang belum pernah di-scan & ekstrak penawaran freight rate via MORA AI.
     *
     * @return array{scanned: int, extracted_emails: int, rates_saved: int, skipped: int, errors: array<int, string>}
     */
    public function scanRecentEmails(int $limit = 12, int $daysBack = 60, array $mailboxes = ['sales', 'import', 'export', 'shipping']): array
    {
        $this->autoMarkExpiredRates();

        $summary = [
            'scanned'          => 0,
            'extracted_emails' => 0,
            'rates_saved'      => 0,
            'skipped'          => 0,
            'errors'           => [],
        ];

        if (!Schema::hasTable('emails') || !Schema::hasTable('freight_rate_email_scans')) {
            $summary['errors'][] = 'Tabel emails atau freight_rate_email_scans belum tersedia.';
            return $summary;
        }

        $apiKey = trim((string) config('services.apicoid.api_key'));
        if ($apiKey === '') {
            $summary['errors'][] = 'APICOID_API_KEY belum dikonfigurasi di .env.';
            return $summary;
        }

        $scannedIds = FreightRateEmailScan::pluck('email_id')->all();

        $candidates = DB::table('emails')
            ->whereIn('mailbox', $mailboxes)
            ->where('email_date', '>=', now()->subDays($daysBack))
            ->when(!empty($scannedIds), fn ($q) => $q->whereNotIn('id', $scannedIds))
            ->whereNotNull('from_email')
            ->where('from_email', 'not like', '%@m2b.co.id')
            ->where('from_email', 'not like', '%noreply%')
            ->where('from_email', 'not like', '%no-reply%')
            ->where('from_email', 'not like', '%mailer-daemon%')
            ->orderByDesc('email_date')
            ->limit(max($limit * 4, 40))
            ->get(['id', 'mailbox', 'from_name', 'from_email', 'subject', 'body', 'email_date']);

        $aiCalls = 0;

        foreach ($candidates as $email) {
            if ($aiCalls >= $limit) {
                break;
            }

            // 1) Filter cepat di PHP (0 kredit AI)
            $skipReason = $this->preFilterSkipReason($email);
            if ($skipReason !== null) {
                FreightRateEmailScan::updateOrCreate(
                    ['email_id' => $email->id],
                    [
                        'scan_status' => 'skipped_non_rate',
                        'rates_count' => 0,
                        'notes'       => Str::limit($skipReason, 240),
                        'scanned_at'  => now(),
                    ]
                );
                $summary['skipped']++;
                continue;
            }

            // 2) Ekstrak via Api.co.id AI Gateway (model default: netra-deepseek-v4.1-flash)
            $aiCalls++;
            $summary['scanned']++;

            $attachments = Schema::hasTable('email_attachments')
                ? DB::table('email_attachments')->where('email_id', $email->id)->pluck('filename')->all()
                : [];

            $result = $this->extractRatesViaAi($email, $attachments);
            if (!$result['ok']) {
                FreightRateEmailScan::updateOrCreate(
                    ['email_id' => $email->id],
                    [
                        'scan_status' => 'failed',
                        'rates_count' => 0,
                        'notes'       => Str::limit($result['error'] ?? 'AI extraction failed', 240),
                        'scanned_at'  => now(),
                    ]
                );
                $summary['errors'][] = "Email #{$email->id}: " . ($result['error'] ?? 'gagal');
                continue;
            }

            $parsed = $result['data'];
            if (empty($parsed['is_freight_rate_offer']) || empty($parsed['rates'])) {
                FreightRateEmailScan::updateOrCreate(
                    ['email_id' => $email->id],
                    [
                        'scan_status' => 'no_rate_found',
                        'rates_count' => 0,
                        'notes'       => 'Bukan penawaran freight rate dari carrier/agent.',
                        'scanned_at'  => now(),
                    ]
                );
                continue;
            }

            [$trustLevel, $vendorId] = $this->classifySenderTrust((string) $email->from_email);
            $savedForEmail = 0;

            foreach ($parsed['rates'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $origin = trim((string) ($item['origin_port'] ?? ''));
                $dest   = trim((string) ($item['destination_port'] ?? ''));
                if ($origin === '' && $dest === '') {
                    continue;
                }

                $mode = $this->normalizeMode((string) ($item['transport_mode'] ?? 'sea_fcl'));
                $serviceType = $this->normalizeServiceType((string) ($item['service_type'] ?? 'port_to_port'));
                $validUntil = $this->parseDateSafe($item['valid_until'] ?? null);

                // Jika tidak ada valid_until di email, default aktif 14 hari sejak tanggal email
                if (!$validUntil && !empty($email->email_date)) {
                    $validUntil = Carbon::parse($email->email_date)->addDays(14)->toDateString();
                }

                $isExpired = $validUntil && Carbon::parse($validUntil)->lt(today());

                FreightRate::create([
                    'email_id'         => $email->id,
                    'vendor_id'        => $vendorId,
                    'transport_mode'   => $mode,
                    'service_type'     => $serviceType,
                    'origin_port'      => Str::limit($origin ?: '-', 115, ''),
                    'destination_port' => Str::limit($dest ?: '-', 115, ''),
                    'carrier_name'     => Str::limit(trim((string) ($item['carrier_name'] ?? '')) ?: null, 115, ''),
                    'agent_company'    => Str::limit(trim((string) ($parsed['agent_company'] ?? $email->from_name ?? '')) ?: null, 155, ''),
                    'agent_name'       => Str::limit(trim((string) ($parsed['agent_name'] ?? $email->from_name ?? '')) ?: null, 115, ''),
                    'agent_email'      => Str::limit(trim((string) $email->from_email), 155, ''),
                    'agent_phone'      => Str::limit(trim((string) ($parsed['agent_phone'] ?? '')) ?: null, 55, ''),
                    'trust_level'      => $trustLevel,
                    'unit_type'        => Str::limit(trim((string) ($item['unit_type'] ?? '')) ?: null, 38, ''),
                    'rate_20gp'        => $this->toPositiveFloat($item['rate_20gp'] ?? null),
                    'rate_40gp'        => $this->toPositiveFloat($item['rate_40gp'] ?? null),
                    'rate_40hq'        => $this->toPositiveFloat($item['rate_40hq'] ?? null),
                    'rate_single'      => $this->toPositiveFloat($item['rate_single'] ?? null),
                    'currency'         => strtoupper(Str::limit(trim((string) ($item['currency'] ?? 'USD')), 8, '') ?: 'USD'),
                    'surcharges_note'  => Str::limit(trim((string) ($item['surcharges_note'] ?? '')) ?: null, 245, ''),
                    'transit_days'     => is_numeric($item['transit_days'] ?? null) ? max(0, min(180, (int) $item['transit_days'])) : null,
                    'transit_label'    => Str::limit(trim((string) ($item['transit_label'] ?? '')) ?: null, 75, ''),
                    'etd_note'         => Str::limit(trim((string) ($item['etd_note'] ?? '')) ?: null, 95, ''),
                    'free_time_note'   => Str::limit(trim((string) ($item['free_time_note'] ?? '')) ?: null, 95, ''),
                    'valid_until'      => $validUntil,
                    'price_trend'      => in_array(strtolower((string) ($item['price_trend'] ?? '')), ['down', 'up', 'stable'], true)
                        ? strtolower((string) $item['price_trend'])
                        : null,
                    'notes'            => trim((string) ($item['notes'] ?? '')) ?: (!empty($attachments) ? 'Lampiran: ' . implode(', ', array_slice($attachments, 0, 3)) : null),
                    'source_type'      => 'ai_email',
                    'status'           => $isExpired ? 'expired' : 'active',
                ]);

                $savedForEmail++;
                $summary['rates_saved']++;
            }

            FreightRateEmailScan::updateOrCreate(
                ['email_id' => $email->id],
                [
                    'scan_status' => $savedForEmail > 0 ? 'extracted' : 'no_rate_found',
                    'rates_count' => $savedForEmail,
                    'notes'       => $savedForEmail > 0 ? "Berhasil ekstrak {$savedForEmail} rute." : 'Tidak ada rute valid.',
                    'scanned_at'  => now(),
                ]
            );

            if ($savedForEmail > 0) {
                $summary['extracted_emails']++;
            }
        }

        return $summary;
    }

    /**
     * Filter awal super cepat (tanpa kredit AI) untuk membuang invoice, survey, internal, atau non-rate.
     */
    protected function preFilterSkipReason(object $email): ?string
    {
        $from = strtolower(trim((string) $email->from_email));
        $domain = str_contains($from, '@') ? substr($from, strrpos($from, '@') + 1) : '';
        $subj = strtolower(trim((string) $email->subject));

        foreach (self::BLOCKED_DOMAINS as $blocked) {
            if ($domain === $blocked || str_ends_with($domain, '.' . $blocked)) {
                return "Domain diblokir ({$domain})";
            }
        }

        foreach (self::NON_RATE_SUBJECT_PATTERNS as $pat) {
            if (str_contains($subj, $pat)) {
                return "Bukan penawaran rate (cocok pola: {$pat})";
            }
        }

        // Abaikan email balasan panjang operasional biasa ("Re: ") jika subject tidak menyebut rate/freight/schedule
        $plainHead = strtolower(mb_substr($this->cleanEmailBody((string) $email->body), 0, 1200));
        $haystack = $subj . ' ' . $plainHead;

        foreach (self::RATE_POSITIVE_KEYWORDS as $kw) {
            if (str_contains($haystack, $kw)) {
                return null; // Lolos ke AI!
            }
        }

        return 'Tidak mengandung kata kunci freight rate';
    }

    /**
     * Klasifikasi tingkat kepercayaan pengirim email (Anti-Spam / Anti-Broker Gelap).
     *
     * @return array{0: string, 1: ?int}
     */
    public function classifySenderTrust(string $fromEmail): array
    {
        $from = strtolower(trim($fromEmail));
        $domain = str_contains($from, '@') ? substr($from, strrpos($from, '@') + 1) : '';

        if ($from === '' || $domain === '') {
            return ['suspicious', null];
        }

        // 1) Cocokkan dengan database Vendor / VendorContact M2B
        if (Schema::hasTable('vendor_contacts')) {
            $contact = VendorContact::whereRaw('LOWER(email) = ?', [$from])->first();
            if ($contact && $contact->vendor_id) {
                return ['verified_vendor', (int) $contact->vendor_id];
            }
            if (!in_array($domain, self::FREEMAIL_DOMAINS, true)) {
                $sameDomain = VendorContact::whereRaw('LOWER(email) LIKE ?', ['%@' . $domain])->first();
                if ($sameDomain && $sameDomain->vendor_id) {
                    return ['verified_vendor', (int) $sameDomain->vendor_id];
                }
            }
        }

        // 2) Freemail (gmail, 163.com, yahoo, qq) -> tetap diterima tapi diberi warning verifikasi
        if (in_array($domain, self::FREEMAIL_DOMAINS, true)) {
            return ['freemail', null];
        }

        return ['corporate', null];
    }

    protected function extractRatesViaAi(object $email, array $attachments): array
    {
        $baseUrl = rtrim((string) config('services.apicoid.base_url', 'https://use.api.co.id'), '/');
        $apiKey  = trim((string) config('services.apicoid.api_key'));
        $model   = 'netra-deepseek-v4.1-flash';

        $cleanBody = Str::limit($this->cleanEmailBody((string) $email->body), 4500);
        $attInfo   = empty($attachments) ? 'Tidak ada' : implode(', ', array_slice($attachments, 0, 5));

        $systemPrompt = <<<'PROMPT'
Kamu adalah AI Freight Rate Parser profesional untuk PT. Mora Multi Berkah (Freight Forwarder & PPJK di Indonesia).
Tugasmu: analisis email masuk dan tentukan apakah email tersebut adalah PENAWARAN RATE FREIGHT / JADWAL KAPAL dari shipping line, NVOCC, maskapai kargo, trucking, atau co-loader/agent logistik.

ATURAN PENTING:
1. Jika email adalah INQUIRY DARI CUSTOMER yang minta harga ke M2B, atau email tagihan/invoice/DO/BL/iklan non-freight/penawaran membership jaringan logistik tanpa harga & tanpa jadwal kapal -> kembalikan {"is_freight_rate_offer": false, "rates": []}.
2. Jika email adalah penawaran rate/jadwal kapal/airfreight/trucking dari carrier/agent -> set "is_freight_rate_offer": true dan ekstrak setiap rute/opsi carrier menjadi 1 objek di array "rates" (maksimal 8 baris paling relevan/termurah per email agar JSON selalu ringkas dan utuh).
3. Kenali mekanisme layanan ("service_type"): "port_to_port" (default jika O/F atau airport-to-airport), "port_to_door", "door_to_port", atau "door_to_door".
4. Kenali moda ("transport_mode"): "sea_fcl", "sea_lcl", "air", atau "land".
5. Ekstrak nomor telepon/WhatsApp pengirim dari tanda tangan email jika ada ke "agent_phone".
6. Jika email adalah pengenalan agen + jadwal kapal (misal MTT Shipping Belawan) tanpa angka harga eksplisit, tetap ekstrak 1 baris dengan rate null dan unit_type "Schedule / Inquiry".
7. Balas HANYA JSON valid tanpa markdown fence (tanpa ```json).

FORMAT JSON WAJIB:
{
  "is_freight_rate_offer": true,
  "agent_company": "Nama perusahaan pengirim",
  "agent_name": "Nama PIC pengirim",
  "agent_phone": "+62... atau null",
  "rates": [
    {
      "transport_mode": "sea_fcl|sea_lcl|air|land",
      "service_type": "port_to_port|port_to_door|door_to_port|door_to_door",
      "origin_port": "Nansha (CN)",
      "destination_port": "Jakarta (ID)",
      "carrier_name": "CUL / MSK / CMA / HO / MTT Shipping",
      "unit_type": "20GP/40HQ atau +300kg atau CBM atau CDD atau Schedule",
      "rate_20gp": 905,
      "rate_40gp": null,
      "rate_40hq": 1810,
      "rate_single": null,
      "currency": "USD",
      "surcharges_note": "All-in Fuel & Sec / Telex OK / Excl. THC",
      "transit_days": 5,
      "transit_label": "5 hari direct",
      "etd_note": "6 Jan",
      "free_time_note": null,
      "valid_until": "YYYY-MM-DD atau null",
      "price_trend": "down|up|stable|null",
      "notes": "catatan singkat relevan"
    }
  ]
}
PROMPT;

        $userPrompt = "Tanggal Email: {$email->email_date}\n"
            . "Pengirim: {$email->from_name} <{$email->from_email}>\n"
            . "Subjek: {$email->subject}\n"
            . "Lampiran: {$attInfo}\n\n"
            . "Isi Email:\n{$cleanBody}";

        try {
            $resp = Http::timeout(45)
                ->withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'x-api-co-id'   => $apiKey,
                    'Content-Type'  => 'application/json',
                    'Accept'        => 'application/json',
                ])
                ->post("{$baseUrl}/ai/v1/chat/completions", [
                    'model'       => $model,
                    'messages'    => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'temperature' => 0.1,
                    'max_tokens'  => 3000,
                ]);

            if (!$resp->successful()) {
                $errMsg = data_get($resp->json(), 'error.message') ?? ('HTTP ' . $resp->status());
                return ['ok' => false, 'error' => $errMsg];
            }

            $content = trim((string) data_get($resp->json(), 'choices.0.message.content', ''));
            $content = preg_replace('/^```(?:json)?\s*/i', '', $content);
            $content = preg_replace('/\s*```$/', '', (string) $content);
            $decoded = json_decode(trim((string) $content), true);

            if (!is_array($decoded)) {
                // Coba ambil blok JSON pertama jika ada teks pengantar
                if (preg_match('/\{.*\}/s', (string) $content, $m)) {
                    $decoded = json_decode($m[0], true);
                }
            }

            if (!is_array($decoded)) {
                return ['ok' => false, 'error' => 'Respons AI bukan JSON valid'];
            }

            return ['ok' => true, 'data' => $decoded];
        } catch (\Throwable $e) {
            Log::warning('FreightRateHarvesterService AI exception: ' . $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }

    protected function cleanEmailBody(string $html): string
    {
        $noStyle = preg_replace('/<(style|script|head)\b[^>]*>.*?<\/\1>/is', ' ', $html);
        $withBreaks = preg_replace('/<(br|\/p|\/tr|\/div|\/li)[^>]*>/i', "\n", (string) $noStyle);
        $withTabs = preg_replace('/<\/(td|th)>/i', ' | ', (string) $withBreaks);
        $text = html_entity_decode(strip_tags((string) $withTabs), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", (string) $text);
        return trim((string) $text);
    }

    protected function normalizeMode(string $mode): string
    {
        $m = strtolower(trim($mode));
        if (in_array($m, ['sea_fcl', 'sea_lcl', 'air', 'land'], true)) {
            return $m;
        }
        if (str_contains($m, 'air')) return 'air';
        if (str_contains($m, 'lcl')) return 'sea_lcl';
        if (str_contains($m, 'land') || str_contains($m, 'truck')) return 'land';
        return 'sea_fcl';
    }

    protected function normalizeServiceType(string $svc): string
    {
        $s = strtolower(trim($svc));
        if (in_array($s, ['port_to_port', 'port_to_door', 'door_to_port', 'door_to_door'], true)) {
            return $s;
        }
        if (str_contains($s, 'door_to_door') || str_contains($s, 'd2d')) return 'door_to_door';
        if (str_contains($s, 'port_to_door') || str_contains($s, 'p2d')) return 'port_to_door';
        if (str_contains($s, 'door_to_port') || str_contains($s, 'd2p')) return 'door_to_port';
        return 'port_to_port';
    }

    protected function toPositiveFloat(mixed $val): ?float
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_string($val)) {
            $clean = preg_replace('/[^0-9.]/', '', $val);
            if ($clean === '' || !is_numeric($clean)) {
                return null;
            }
            $val = (float) $clean;
        }
        return is_numeric($val) && (float) $val > 0 ? round((float) $val, 2) : null;
    }

    protected function parseDateSafe(mixed $val): ?string
    {
        if (empty($val) || !is_string($val)) {
            return null;
        }
        try {
            return Carbon::parse($val)->toDateString();
        } catch (\Throwable $e) {
            return null;
        }
    }
}
