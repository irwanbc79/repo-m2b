<?php

namespace App\Services;

use App\Models\BiExchangeRate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class BiExchangeRateService
{
    /**
     * Ambil kurs Bank Indonesia terbaru (USD/IDR) dari DB; jika belum ada hari ini, kembalikan record terakhir.
     */
    public function getCurrentUsdRate(): BiExchangeRate
    {
        if (Schema::hasTable('bi_exchange_rates')) {
            $latest = BiExchangeRate::where('currency_code', 'USD')
                ->orderByDesc('rate_date')
                ->orderByDesc('id')
                ->first();

            if ($latest) {
                return $latest;
            }
        }

        // Fallback sementara sebelum sync pertama kali dijalankan
        return new BiExchangeRate([
            'currency_code' => 'USD',
            'sell_rate'     => 16850,
            'buy_rate'      => 16680,
            'mid_rate'      => 16765,
            'buffer_idr'    => 100,
            'rate_date'     => today(),
            'source'        => 'fallback',
        ]);
    }

    /**
     * Tarik Kurs Transaksi Bank Indonesia (USD) terbaru secara otomatis.
     * Prioritas 1: Webservice resmi Bank Indonesia (bi.go.id).
     * Prioritas 2: Fallback live market USD/IDR (open.er-api.com) + spread jual 0.5%.
     */
    public function syncFromBankIndonesia(?float $preserveBuffer = null): array
    {
        $existing = Schema::hasTable('bi_exchange_rates')
            ? BiExchangeRate::where('currency_code', 'USD')->orderByDesc('rate_date')->orderByDesc('id')->first()
            : null;
        $buffer = $preserveBuffer !== null ? $preserveBuffer : (float) ($existing?->buffer_idr ?? 100);

        // 1) Coba Webservice Resmi Bank Indonesia (Kurs Transaksi BI)
        try {
            $endDate = now('Asia/Jakarta')->format('Y-m-d');
            $startDate = now('Asia/Jakarta')->subDays(7)->format('Y-m-d');
            $url = "https://www.bi.go.id/biwebservice/wskursbi.asmx/getSubKursLokal3?mts=USD&startdate={$startDate}&enddate={$endDate}";

            $resp = Http::timeout(10)
                ->withHeaders(['User-Agent' => 'M2B-Portal/1.0'])
                ->get($url);

            if ($resp->successful() && str_contains($resp->body(), '<Table>')) {
                $xml = @simplexml_load_string($resp->body());
                if ($xml !== false) {
                    $tables = $xml->xpath('//Table');
                    if (is_array($tables) && !empty($tables)) {
                        $last = end($tables);
                        $sell = (float) ($last->jual_subkurslokal ?? 0);
                        $buy  = (float) ($last->beli_subkurslokal ?? 0);
                        $val  = (float) ($last->nil_subkurslokal ?? 1);
                        if ($val > 1) {
                            $sell = $sell / $val;
                            $buy  = $buy / $val;
                        }
                        if ($sell > 10000 && $sell < 30000) {
                            $mid = $buy > 0 ? round(($sell + $buy) / 2, 2) : $sell;
                            $rateDate = !empty($last->tgl_subkurslokal)
                                ? substr((string) $last->tgl_subkurslokal, 0, 10)
                                : $endDate;

                            $saved = BiExchangeRate::updateOrCreate(
                                ['currency_code' => 'USD', 'rate_date' => $rateDate],
                                [
                                    'sell_rate'  => round($sell, 2),
                                    'buy_rate'   => $buy > 0 ? round($buy, 2) : null,
                                    'mid_rate'   => $mid,
                                    'buffer_idr' => $buffer,
                                    'source'     => 'bi_api',
                                ]
                            );

                            return [
                                'ok'      => true,
                                'source'  => 'Bank Indonesia (Resmi)',
                                'rate'    => $saved,
                                'message' => 'Kurs Jual BI diperbarui: Rp ' . number_format($saved->sell_rate, 0, ',', '.') . ' (+buffer Rp ' . number_format($saved->buffer_idr, 0, ',', '.') . ')',
                            ];
                        }
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::info('BiExchangeRateService BI XML fallback: ' . $e->getMessage());
        }

        // 2) Fallback: Live USD/IDR market rate + 0.5% commercial sell spread (mendekati Kurs Jual BI)
        try {
            $resp = Http::timeout(10)->acceptJson()->get('https://open.er-api.com/v6/latest/USD');
            if ($resp->successful()) {
                $mid = (float) data_get($resp->json(), 'rates.IDR', 0);
                if ($mid > 10000 && $mid < 30000) {
                    $sell = round($mid * 1.005, 2);
                    $buy  = round($mid * 0.995, 2);
                    $saved = BiExchangeRate::updateOrCreate(
                        ['currency_code' => 'USD', 'rate_date' => now('Asia/Jakarta')->format('Y-m-d')],
                        [
                            'sell_rate'  => $sell,
                            'buy_rate'   => $buy,
                            'mid_rate'   => round($mid, 2),
                            'buffer_idr' => $buffer,
                            'source'     => 'market_ref',
                        ]
                    );

                    return [
                        'ok'      => true,
                        'source'  => 'Referensi Pasar USD/IDR (+0.5% Jual)',
                        'rate'    => $saved,
                        'message' => 'Kurs Jual USD/IDR diperbarui: Rp ' . number_format($saved->sell_rate, 0, ',', '.') . ' (BI XML sedang tidak merespons, menggunakan referensi pasar; dapat diedit manual kapan saja).',
                    ];
                }
            }
        } catch (\Throwable $e) {
            Log::warning('BiExchangeRateService market fallback failed: ' . $e->getMessage());
        }

        return [
            'ok'      => false,
            'source'  => 'none',
            'rate'    => $this->getCurrentUsdRate(),
            'message' => 'Gagal menghubungi server kurs BI/pasar. Anda dapat mengisi Kurs Jual BI secara manual.',
        ];
    }

    /**
     * Simpan override manual Kurs Jual BI + Buffer dari staf/admin.
     */
    public function saveManualUsdRate(float $sellRate, float $bufferIdr = 100, ?int $userId = null): BiExchangeRate
    {
        return BiExchangeRate::updateOrCreate(
            ['currency_code' => 'USD', 'rate_date' => now('Asia/Jakarta')->format('Y-m-d')],
            [
                'sell_rate'  => round($sellRate, 2),
                'buy_rate'   => round($sellRate * 0.99, 2),
                'mid_rate'   => round($sellRate * 0.995, 2),
                'buffer_idr' => max(0, round($bufferIdr, 2)),
                'source'     => 'manual',
                'updated_by' => $userId,
            ]
        );
    }

    /**
     * Konversi nominal mata uang asing ke IDR memakai Kurs Jual BI + Buffer.
     */
    public function toIdr(?float $amount, string $currency = 'USD', ?BiExchangeRate $usdRate = null): ?float
    {
        if ($amount === null || $amount <= 0) {
            return null;
        }
        $cur = strtoupper(trim($currency));
        if ($cur === 'IDR' || $cur === 'RP') {
            return $amount;
        }
        $rate = $usdRate ?? $this->getCurrentUsdRate();
        $usdEffective = $rate->effectiveRate();

        // Pendekatan wajar lintas mata uang non-USD bila ada EUR/SGD/CNY
        $multiplier = match ($cur) {
            'USD'   => $usdEffective,
            'SGD'   => $usdEffective * 0.74,
            'EUR'   => $usdEffective * 1.08,
            'CNY', 'RMB' => $usdEffective * 0.14,
            'MYR'   => $usdEffective * 0.23,
            default => $usdEffective,
        };

        return round($amount * $multiplier, 0);
    }
}
