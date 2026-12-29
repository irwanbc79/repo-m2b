<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('shipments', 'bc11_bl_no')) {
                $table->string('bc11_bl_no', 80)->nullable()->after('ceisa_payload');
                $table->date('bc11_bl_date')->nullable()->after('bc11_bl_no');
                $table->string('bc11_office_code', 10)->nullable()->default('020100')->after('bc11_bl_date');
                $table->string('bc11_number', 40)->nullable()->index()->after('bc11_office_code');
                $table->date('bc11_date')->nullable()->after('bc11_number');
                $table->string('bc11_pos', 30)->nullable()->after('bc11_date');
                $table->string('bc11_tps_code', 30)->nullable()->after('bc11_pos');
                $table->string('bc11_vessel_name', 120)->nullable()->after('bc11_tps_code');
                $table->string('bc11_voyage_no', 50)->nullable()->after('bc11_vessel_name');
                $table->date('bc11_arrival_date')->nullable()->after('bc11_voyage_no');
                $table->string('bc11_status', 25)->nullable()->index()->after('bc11_arrival_date');
                $table->timestamp('bc11_last_checked_at')->nullable()->after('bc11_status');
                $table->timestamp('bc11_notified_at')->nullable()->after('bc11_last_checked_at');
                $table->json('bc11_payload')->nullable()->after('bc11_notified_at');
            }
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $cols = [
                'bc11_bl_no', 'bc11_bl_date', 'bc11_office_code', 'bc11_number',
                'bc11_date', 'bc11_pos', 'bc11_tps_code', 'bc11_vessel_name',
                'bc11_voyage_no', 'bc11_arrival_date', 'bc11_status',
                'bc11_last_checked_at', 'bc11_notified_at', 'bc11_payload',
            ];
            foreach ($cols as $col) {
                if (Schema::hasColumn('shipments', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
