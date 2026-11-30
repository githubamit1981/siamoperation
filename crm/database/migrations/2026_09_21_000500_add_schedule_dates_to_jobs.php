<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            // When the cargo is due to leave and to arrive, and the last moment it can be accepted (a cut-off).
            $table->date('etd')->nullable();
            $table->date('eta')->nullable();
            $table->date('cut_off_on')->nullable();
            // The arrival date a "running late" notice was last sent for, so a customer is told once per date, not every morning.
            $table->date('delay_notified_for')->nullable();
            $table->index('eta');
        });
    }

    public function down(): void
    {
        Schema::table('jobs', function (Blueprint $table) {
            $table->dropIndex(['eta']);
            $table->dropColumn(['etd', 'eta', 'cut_off_on', 'delay_notified_for']);
        });
    }
};
