<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('freight_rates')) {
            Schema::create('freight_rates', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('email_id')->nullable()->index();
                $table->unsignedBigInteger('vendor_id')->nullable()->index();
                $table->string('transport_mode', 20)->default('sea_fcl')->index(); // sea_fcl, sea_lcl, air, land
                $table->string('service_type', 20)->default('port_to_port')->index(); // port_to_port, port_to_door, door_to_port, door_to_door
                $table->string('origin_port', 120)->index();
                $table->string('destination_port', 120)->index();
                $table->string('carrier_name', 120)->nullable();
                $table->string('agent_company', 160)->nullable();
                $table->string('agent_name', 120)->nullable();
                $table->string('agent_email', 160)->nullable()->index();
                $table->string('agent_phone', 60)->nullable();
                $table->string('trust_level', 25)->default('corporate')->index(); // verified_vendor, corporate, freemail, suspicious
                $table->string('unit_type', 40)->nullable(); // 20GP/40HQ, CBM, +100kg, +300kg, CDD, Schedule
                $table->decimal('rate_20gp', 14, 2)->nullable();
                $table->decimal('rate_40gp', 14, 2)->nullable();
                $table->decimal('rate_40hq', 14, 2)->nullable();
                $table->decimal('rate_single', 14, 2)->nullable();
                $table->string('currency', 10)->default('USD');
                $table->string('surcharges_note', 255)->nullable();
                $table->unsignedSmallInteger('transit_days')->nullable();
                $table->string('transit_label', 80)->nullable();
                $table->string('etd_note', 100)->nullable();
                $table->string('free_time_note', 100)->nullable();
                $table->date('valid_until')->nullable()->index();
                $table->string('price_trend', 20)->nullable(); // down, up, stable
                $table->text('notes')->nullable();
                $table->string('source_type', 20)->default('ai_email'); // ai_email, manual
                $table->string('status', 20)->default('active')->index(); // active, expired, archived
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('freight_rate_inquiries')) {
            Schema::create('freight_rate_inquiries', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('freight_rate_id')->index();
                $table->string('to_email', 160);
                $table->string('subject', 255);
                $table->text('body');
                $table->string('channel', 20)->default('email'); // email, whatsapp
                $table->string('status', 25)->default('sent'); // sent, confirmed, quoted, won, lost
                $table->unsignedBigInteger('quotation_id')->nullable()->index();
                $table->unsignedBigInteger('sent_by')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('freight_rate_email_scans')) {
            Schema::create('freight_rate_email_scans', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('email_id')->unique();
                $table->string('scan_status', 25)->default('extracted'); // extracted, skipped_non_rate, no_rate_found, failed
                $table->unsignedSmallInteger('rates_count')->default(0);
                $table->string('notes', 255)->nullable();
                $table->timestamp('scanned_at')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('bi_exchange_rates')) {
            Schema::create('bi_exchange_rates', function (Blueprint $table) {
                $table->id();
                $table->string('currency_code', 10)->default('USD')->index();
                $table->decimal('sell_rate', 14, 2);
                $table->decimal('buy_rate', 14, 2)->nullable();
                $table->decimal('mid_rate', 14, 2)->nullable();
                $table->decimal('buffer_idr', 10, 2)->default(100);
                $table->date('rate_date')->index();
                $table->string('source', 40)->default('bi_api'); // bi_api, manual, fallback
                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('bi_exchange_rates');
        Schema::dropIfExists('freight_rate_email_scans');
        Schema::dropIfExists('freight_rate_inquiries');
        Schema::dropIfExists('freight_rates');
    }
};
