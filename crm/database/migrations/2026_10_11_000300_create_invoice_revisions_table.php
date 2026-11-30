<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Every version of an issued invoice that Admin edited: the invoice and its lines as they were before the edit, with
 * the reason and who changed it. Editing is allowed only while the invoice has no IRN, no payment, no credit or debit
 * note, and its month's GST return is not filed (InvoiceAmendment).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision');
            $table->longText('snapshot');
            $table->string('reason', 500);
            $table->foreignId('changed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['invoice_id', 'revision']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_revisions');
    }
};
