<?php

namespace App\Services;

use App\Models\MoraAiConversation;
use App\Models\MoraAiMessage;
use App\Models\MoraAiSetting;
use App\Models\Shipment;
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
     * Kirim pesan staf ke Api.co.id AI Gateway dengan M2B AI Expert System + konteks shipment otomatis.
     *
     * @return array{ok: bool, message?: MoraAiMessage, error?: string}
     */
    public function sendMessage(
        User $user,
        MoraAiConversation $conversation,
        string $userContent,
        ?string $overrideModel = null,
        ?string $overrideMode = null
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
        $model = $overrideModel ?: ($conversation->model ?: $setting->default_model);
        $mode = $overrideMode ?: ($conversation->mode ?: 'expert');

        // Simpan pesan user terlebih dahulu
        $conversation->messages()->create([
            'role'    => 'user',
            'content' => $userContent,
        ]);

        // Perbarui judul otomatis bila masih "Diskusi Baru"
        if ($conversation->title === 'Diskusi Baru' || blank($conversation->title)) {
            $conversation->title = Str::limit(preg_replace('/\s+/', ' ', trim($userContent)), 70);
        }
        $conversation->mode = $mode;
        $conversation->model = $model;
        $conversation->last_message_at = now();
        $conversation->save();

        // Bangun System Prompt + Mode + Konteks Staf + Konteks Shipment (jika disebutkan)
        $systemPrompt = $this->buildSystemPrompt($setting, $user, $mode, $userContent);

        // Ambil 16 pesan terakhir untuk menjaga konteks tetap tajam & hemat token
        $history = $conversation->messages()
            ->latest('id')
            ->take(16)
            ->get()
            ->reverse()
            ->map(fn (MoraAiMessage $m) => [
                'role'    => $m->role,
                'content' => $m->content,
            ])
            ->values()
            ->all();

        $messages = array_merge(
            [['role' => 'system', 'content' => $systemPrompt]],
            $history
        );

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
            '## Konteks Sesi Portal M2B (Otomatis)',
            '- Pengguna sudah terautentikasi sebagai staf internal PT Mora Multi Berkah: **' . $user->name . '** (Role: ' . ($user->getRoleDisplayAttribute() ?? $user->role) . '). Tidak perlu menanyakan ulang apakah pengguna adalah staf M2B.',
            '- Tanggal & waktu server saat ini: ' . now(config('app.timezone', 'Asia/Jakarta'))->translatedFormat('l, d F Y H:i') . ' WIB.',
            '- Mode kerja aktif saat ini: **' . $modeMeta['label'] . '** (' . $modeMeta['hint'] . ').',
        ];

        $shipmentContext = $this->extractReferencedShipmentContext($userContent);
        if ($shipmentContext !== null) {
            $contextLines[] = '- Data Shipment Portal M2B yang terdeteksi dari pertanyaan staf:';
            $contextLines[] = $shipmentContext;
        }

        return $basePrompt . "\n" . implode("\n", $contextLines);
    }

    /**
     * Jika staf menyebut nomor AWB / B/L / Shipment M2B di pesan, tarik ringkasan faktualnya dari DB.
     */
    protected function extractReferencedShipmentContext(string $text): ?string
    {
        if (!Schema::hasTable('shipments')) {
            return null;
        }

        if (!preg_match('/\b(M2B[-A-Z0-9]{4,}|[A-Z]{3,5}[0-9]{5,})\b/i', $text, $m)) {
            return null;
        }

        $ref = trim($m[1]);
        try {
            $shipment = Shipment::with('customer')
                ->where('awb_number', 'like', '%' . $ref . '%')
                ->orWhere('bl_number', 'like', '%' . $ref . '%')
                ->latest('id')
                ->first();

            if (!$shipment) {
                return null;
            }

            return sprintf(
                "  • Ref: %s | Customer: %s | Tipe: %s | Status: %s | Jalur: %s | POL→POD: %s → %s | ETA: %s | Komoditas: %s",
                $shipment->awb_number ?: ($shipment->bl_number ?: ('#' . $shipment->id)),
                $shipment->customer?->company_name ?? '-',
                strtoupper((string) ($shipment->shipment_type ?? '-')),
                (string) ($shipment->status ?? '-'),
                (string) ($shipment->customs_lane ?? '-'),
                (string) ($shipment->origin ?? '-'),
                (string) ($shipment->destination ?? '-'),
                $shipment->estimated_arrival ? $shipment->estimated_arrival->format('d M Y') : '-',
                Str::limit((string) ($shipment->commodity ?? $shipment->notes ?? '-'), 120)
            );
        } catch (\Throwable $e) {
            return null;
        }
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
Default Bahasa Indonesia yang lugas, ramah, dan profesional (atau Bahasa Inggris bisnis bila diminta). Untuk WhatsApp: 1–3 paragraf pendek langsung pada inti. Untuk email: subject spesifik, salam sopan, permintaan jelas, dan penutup PT Mora Multi Berkah / M2B Logistics.

## 13. Marketing, pertumbuhan dan inovasi
Bantu konten edukasi ekspor-impor, copywriting, strategi penjualan, dan digitalisasi SOP tanpa membuat klaim statistik/sertifikasi yang belum terverifikasi.

## 14. Kerahasiaan, integritas dan kontrol tindakan
Lindungi data pelanggan, tarif internal, margin, dan kredensial. Eskalasikan indikasi pelanggaran regulasi, dokumen palsu, atau risiko biaya besar.

## 15. Format keluaran
Sesuaikan kedalaman dengan kebutuhan. Untuk masalah kompleks gunakan struktur: Kesimpulan → Analisis → Rekomendasi → Risiko/Hal yang Perlu Dikonfirmasi → Sumber. Untuk jawaban ringan, langsung ringkas dan siap pakai.
PROMPT;
    }
}
