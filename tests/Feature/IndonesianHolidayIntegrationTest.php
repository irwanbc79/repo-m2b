<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\HrdAttendanceCalculator;
use App\Services\IndonesianHolidayService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IndonesianHolidayIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_holiday_service_fetches_and_normalizes_apicoid_response(): void
    {
        Cache::flush();
        config([
            'services.apicoid.api_key'  => 'test_provider_key_123',
            'services.apicoid.base_url' => 'https://use.api.co.id',
        ]);

        Http::fake([
            'https://use.api.co.id/holidays/indonesia/*' => Http::response([
                'is_success' => true,
                'data'       => [
                    ['date' => '2026-12-25', 'name' => 'Hari Raya Natal', 'type' => 'National Holiday'],
                    ['date' => '2026-12-22', 'name' => 'Hari Ibu', 'type' => 'Observance'],
                ],
            ], 200),
        ]);

        $service = app(IndonesianHolidayService::class);
        $list = $service->getHolidaysForYear(2026);

        $this->assertCount(2, $list);
        // Observance tidak dihitung non-working; National Holiday dihitung non-working
        $map = $service->getNonWorkingMapForMonth(Carbon::parse('2026-12-01', 'Asia/Jakarta'));
        $this->assertArrayHasKey('2026-12-25', $map);
        $this->assertArrayNotHasKey('2026-12-22', $map);

        Http::assertSent(fn ($req) => $req->hasHeader('x-api-co-id', 'test_provider_key_123'));
    }

    public function test_holiday_service_excludes_national_holidays_from_hrd_alpha(): void
    {
        Cache::flush();
        config(['services.apicoid.api_key' => '']); // Uses built-in SKB 3 Menteri fallback

        // Freeze on Saturday Dec 26, 2026:
        // Dec 24 (Cuti Bersama Natal) & Dec 25 (Hari Raya Natal) are non-working holidays!
        Carbon::setTestNow(Carbon::parse('2026-12-26 10:00:00', 'Asia/Jakarta'));

        $staff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Kinan']);
        $summary = app(HrdAttendanceCalculator::class)->summarizeUserMonth(
            $staff,
            Carbon::parse('2026-12-01', 'Asia/Jakarta')
        );

        // Dec 2026 has 19 weekdays from Dec 1..25, minus 2 holidays (Dec 24 & Dec 25) = 17 working days
        $this->assertSame(17, $summary['work_days_elapsed']);

        $widget = app(IndonesianHolidayService::class)->getHeaderWidgetData(
            Carbon::parse('2026-12-25 09:00:00', 'Asia/Jakarta')
        );
        $this->assertNotNull($widget['today_holiday']);
        $this->assertSame('Hari Raya Natal', $widget['today_holiday']['name']);
        $this->assertNotEmpty($widget['upcoming']);

        Carbon::setTestNow();
    }

    public function test_prayer_time_and_hijri_calendar_service_for_medan(): void
    {
        $service = app(\App\Services\IndonesianPrayerTimeService::class);
        $data = $service->getWidgetData('medan', Carbon::parse('2026-12-25 14:00:00', 'Asia/Jakarta'));

        $this->assertSame('medan', $data['default_city']);
        $this->assertArrayHasKey('Subuh', $data['primary']['times']);
        $this->assertArrayHasKey('Dzuhur', $data['primary']['times']);
        $this->assertArrayHasKey('Ashar', $data['primary']['times']);
        $this->assertArrayHasKey('Maghrib', $data['primary']['times']);
        $this->assertArrayHasKey('Isya', $data['primary']['times']);
        $this->assertSame('Ashar', $data['primary']['next']['name']);
        $this->assertStringContainsString('1448 H', $data['hijri']['full']);
    }
}
