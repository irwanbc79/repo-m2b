<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            if (!Schema::hasColumn('shipments', 'tracking_container_no')) {
                $table->string('tracking_container_no', 32)->nullable()->index();
            }
            if (!Schema::hasColumn('shipments', 'tracking_carrier_scac')) {
                $table->string('tracking_carrier_scac', 16)->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_carrier_name')) {
                $table->string('tracking_carrier_name', 120)->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_status')) {
                $table->string('tracking_status', 60)->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_equipment')) {
                $table->string('tracking_equipment', 32)->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_vessel_name')) {
                $table->string('tracking_vessel_name', 120)->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_voyage_no')) {
                $table->string('tracking_voyage_no', 40)->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_eta_at')) {
                $table->timestamp('tracking_eta_at')->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_discharged_at')) {
                $table->timestamp('tracking_discharged_at')->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_last_synced_at')) {
                $table->timestamp('tracking_last_synced_at')->nullable();
            }
            if (!Schema::hasColumn('shipments', 'tracking_payload')) {
                $table->json('tracking_payload')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $cols = array_filter([
                'tracking_container_no',
                'tracking_carrier_scac',
                'tracking_carrier_name',
                'tracking_status',
                'tracking_equipment',
                'tracking_vessel_name',
                'tracking_voyage_no',
                'tracking_eta_at',
                'tracking_discharged_at',
                'tracking_last_synced_at',
                'tracking_payload',
            ], fn ($c) => Schema::hasColumn('shipments', $c));

            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};
