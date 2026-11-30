<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A forwarder books space on the carrier under a master bill (MBL / MAWB) and issues its own house bill to each shipper.
        // A job is one shipper's house shipment; a master groups the house jobs that travel together.
        Schema::create('master_shipments', function (Blueprint $table) {
            $table->id();
            $table->string('master_no', 60);
            $table->string('mode', 10);
            $table->foreignId('carrier_id')->nullable()->constrained('vendors')->nullOnDelete();
            $table->string('carrier_name', 191)->nullable();
            $table->string('vessel_name', 191)->nullable();
            $table->string('voyage_no', 60)->nullable();
            $table->foreignId('port_of_loading_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->foreignId('port_of_discharge_id')->nullable()->constrained('ports')->nullOnDelete();
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->date('cut_off_on')->nullable();
            $table->string('status', 20)->default('open');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['master_no', 'mode']);
        });

        Schema::table('jobs', function (Blueprint $table) {
            $table->foreignId('master_shipment_id')->nullable()->after('shipping_line_id')->constrained('master_shipments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('master_shipment_id');
        });

        Schema::dropIfExists('master_shipments');
    }
};
