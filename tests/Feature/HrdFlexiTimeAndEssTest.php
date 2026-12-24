<?php

namespace Tests\Feature;

use App\Livewire\Admin\HRD\HrdMonthlyReport;
use App\Livewire\Staff\AttendanceCheckin;
use App\Models\Attendance;
use App\Models\ClientVisit;
use App\Models\ExpenseClaim;
use App\Models\HrdWorkSetting;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\HrdAttendanceCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HrdFlexiTimeAndEssTest extends TestCase
{
    use RefreshDatabase;

    public function test_flexi_time_daily_evaluation_rules(): void
    {
        $calc = app(HrdAttendanceCalculator::class);
        $setting = HrdWorkSetting::current();
        $tz = config('app.timezone', 'Asia/Jakarta');

        // 1. Datang lebih pagi 08:00 -> pulang 16:30 (8j 30m terpenuhi) = tepat_waktu
        $r1 = $calc->evaluateDay(
            Carbon::parse('2026-12-21', $tz),
            Carbon::parse('2026-12-21 08:00', $tz),
            Carbon::parse('2026-12-21 16:30', $tz),
            $setting
        );
        $this->assertSame('tepat_waktu', $r1['status']);
        $this->assertSame('16:30', $r1['target_checkout_time']);
        $this->assertSame(0, $r1['deficit_minutes']);
        $this->assertSame(0, $r1['late_minutes']);

        // 2. Flexi +30 mnt: masuk 09:00 -> pulang 17:30 = flexi_lunas (0 telat, 0 kurang jam)
        $r2 = $calc->evaluateDay(
            Carbon::parse('2026-12-22', $tz),
            Carbon::parse('2026-12-22 09:00', $tz),
            Carbon::parse('2026-12-22 17:30', $tz),
            $setting
        );
        $this->assertSame('flexi_lunas', $r2['status']);
        $this->assertSame('17:30', $r2['target_checkout_time']);
        $this->assertSame(0, $r2['deficit_minutes']);
        $this->assertSame(0, $r2['late_minutes']);

        // 3. Flexi 09:00 tapi pulang 17:00 = kurang_jam 30 menit
        $r3 = $calc->evaluateDay(
            Carbon::parse('2026-12-23', $tz),
            Carbon::parse('2026-12-23 09:00', $tz),
            Carbon::parse('2026-12-23 17:00', $tz),
            $setting
        );
        $this->assertSame('kurang_jam', $r3['status']);
        $this->assertSame(30, $r3['deficit_minutes']);
        $this->assertSame(0, $r3['late_minutes']);

        // 4. Lewat batas flexi 09:15 -> pulang 17:45 = terlambat 15 menit, 0 defisit
        $r4 = $calc->evaluateDay(
            Carbon::parse('2026-12-24', $tz),
            Carbon::parse('2026-12-24 09:15', $tz),
            Carbon::parse('2026-12-24 17:45', $tz),
            $setting
        );
        $this->assertSame('terlambat', $r4['status']);
        $this->assertSame(15, $r4['late_minutes']);
        $this->assertSame(0, $r4['deficit_minutes']);
        $this->assertSame('17:45', $r4['target_checkout_time']);

        // 5. Sabtu opsional 08:30 -> 13:00 (4j 30m) = tepat_waktu (Hadir Sabtu)
        $r5 = $calc->evaluateDay(
            Carbon::parse('2026-12-19', $tz), // Saturday
            Carbon::parse('2026-12-19 08:30', $tz),
            Carbon::parse('2026-12-19 13:00', $tz),
            $setting
        );
        $this->assertTrue($r5['is_saturday']);
        $this->assertSame('tepat_waktu', $r5['status']);
        $this->assertSame('13:00', $r5['target_checkout_time']);
    }

    public function test_monthly_summary_aggregates_flexi_leaves_visits_and_expenses_without_future_alpha(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-04 18:00:00', 'Asia/Jakarta')); // Friday Dec 4 (4 workdays: Tue 1, Wed 2, Thu 3, Fri 4)

        $staff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Nurul']);

        // Tue Dec 1: 08:50 -> 17:20 (flexi_lunas)
        $a1 = Attendance::create(['user_id' => $staff->id, 'type' => 'checkin', 'latitude' => 3.5, 'longitude' => 98.6]);
        $a1->forceFill(['created_at' => Carbon::parse('2026-12-01 08:50:00', 'Asia/Jakarta')])->save();
        $a2 = Attendance::create(['user_id' => $staff->id, 'type' => 'checkout', 'latitude' => 3.5, 'longitude' => 98.6]);
        $a2->forceFill(['created_at' => Carbon::parse('2026-12-01 17:20:00', 'Asia/Jakarta')])->save();

        // Wed Dec 2: Approved Leave
        LeaveRequest::create([
            'user_id'    => $staff->id,
            'type'       => 'cuti',
            'start_date' => '2026-12-02',
            'end_date'   => '2026-12-02',
            'reason'     => 'Keperluan keluarga',
            'status'     => 'approved',
        ]);

        // Thu Dec 3: Alpha (no check-in, no leave)
        // Fri Dec 4: today (not counted as alpha)

        // Approved expense & visit
        ExpenseClaim::create([
            'user_id'     => $staff->id,
            'category'    => 'travel',
            'amount'      => 125000,
            'description' => 'Tol Belawan',
            'status'      => 'approved',
        ]);
        ClientVisit::create([
            'user_id'     => $staff->id,
            'client_name' => 'PT Dira Baraka',
            'latitude'    => 3.5952,
            'longitude'   => 98.6722,
            'visited_at'  => Carbon::parse('2026-12-01 11:00:00', 'Asia/Jakarta'),
        ]);

        $summary = app(HrdAttendanceCalculator::class)->summarizeUserMonth($staff, Carbon::parse('2026-12-01', 'Asia/Jakarta'));

        $this->assertSame(4, $summary['work_days_elapsed']);
        $this->assertSame(1, $summary['present_days']);
        $this->assertSame(1, $summary['flexi_lunas']);
        $this->assertSame(0, $summary['terlambat']);
        $this->assertSame(1, $summary['leave_days']);
        $this->assertSame(1, $summary['alpha_days']); // Only Thu Dec 3!
        $this->assertSame(1, $summary['visits_count']);
        $this->assertSame(125000.0, $summary['approved_expenses_total']);

        Carbon::setTestNow();
    }

    public function test_staff_can_submit_ess_leave_expense_and_visit_and_director_can_view_hrd_report(): void
    {
        $staff = User::factory()->create(['role' => 'staff_sales', 'name' => 'Tasya']);
        $director = User::factory()->create(['role' => 'director', 'name' => 'Mayang']);

        $this->actingAs($staff);
        Livewire::test(AttendanceCheckin::class)
            ->set('leaveType', 'izin')
            ->set('leaveStartDate', '2026-12-28')
            ->set('leaveEndDate', '2026-12-28')
            ->set('leaveReason', 'Urus dokumen pribadi')
            ->call('submitLeaveRequest')
            ->assertHasNoErrors();

        Livewire::test(AttendanceCheckin::class)
            ->set('expenseCategory', 'travel')
            ->set('expenseAmount', 75000)
            ->set('expenseDescription', 'BBM ke Pelabuhan')
            ->call('submitExpenseClaim')
            ->assertHasNoErrors();

        Livewire::test(AttendanceCheckin::class)
            ->set('visitClientName', 'Bea Cukai Belawan')
            ->set('visitNotes', 'Cek dokumen PIB')
            ->call('submitClientVisit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('leave_requests', ['user_id' => $staff->id, 'type' => 'izin']);
        $this->assertDatabaseHas('expense_claims', ['user_id' => $staff->id, 'amount' => 75000]);
        $this->assertDatabaseHas('client_visits', ['user_id' => $staff->id, 'client_name' => 'Bea Cukai Belawan']);

        // Direktur bisa membuka Laporan HRD Bulanan
        $this->actingAs($director);
        Livewire::test(HrdMonthlyReport::class)
            ->assertSee('Tasya')
            ->assertStatus(200);
    }
}
