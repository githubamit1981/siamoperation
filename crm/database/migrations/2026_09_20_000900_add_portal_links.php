<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A portal user is an ordinary account tied to exactly one customer or one transporter. That tie is what
        // every portal query is scoped by, so it is a real foreign key and not a role name.
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('vendor_id')->nullable()->constrained('vendors')->nullOnDelete();
        });

        // Stored files are internal by default; staff tick the ones a customer may see.
        Schema::table('documents', function (Blueprint $table) {
            $table->boolean('is_customer_visible')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('is_customer_visible');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('customer_id');
            $table->dropConstrainedForeignId('vendor_id');
        });
    }
};
