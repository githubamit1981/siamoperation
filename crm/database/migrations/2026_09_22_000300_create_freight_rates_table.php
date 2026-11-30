<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // What a shipping line, airline or rail operator charges the company (buy) and what the company charges the customer (sell) for a
        // lane, for a period. Road has its own transport rate cards; these are for the other modes.
        Schema::create('freight_rates', function (Blueprint $table) {
            $table->id();
            $table->string('operation_type', 20);                                              // sea, air, rail
            $table->foreignId('vendor_id')->constrained('vendors')->cascadeOnDelete();         // the carrier
            $table->foreignId('trade_lane_id')->nullable()->constrained('trade_lanes')->nullOnDelete();
            $table->foreignId('origin_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->foreignId('destination_port_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->enum('basis', ['per_20ft', 'per_40ft', 'per_container', 'per_kg', 'per_cbm', 'per_wagon', 'per_shipment'])->default('per_container');
            $table->foreignId('currency_id')->constrained('currencies');
            $table->decimal('buy_rate', 18, 4)->default(0);
            $table->decimal('sell_rate', 18, 4)->default(0);
            $table->decimal('surcharge_buy', 18, 4)->default(0);                                // BAF, THC, fuel ...: per unit, added to the rate
            $table->decimal('surcharge_sell', 18, 4)->default(0);
            $table->string('surcharge_note')->nullable();
            $table->decimal('min_charge', 18, 4)->default(0);                                   // least the customer is charged for the freight
            $table->unsignedSmallInteger('transit_days')->nullable();
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->boolean('is_active')->default(true);
            $table->text('remarks')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['operation_type', 'is_active', 'valid_from']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('freight_rates');
    }
};
