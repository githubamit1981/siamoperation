<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The customer portal: self sign-up (approved by Admin before any login exists), queries and claims on a
 * shipment, documents a customer sends for review, and invoice disputes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // A request for a customer login. No user exists until Admin approves it.
        Schema::create('customer_signups', function (Blueprint $table) {
            $table->id();
            $table->string('company_name', 191);
            $table->string('gstin', 20)->nullable();
            $table->string('pan', 20)->nullable();
            $table->string('iec', 20)->nullable();
            $table->string('address', 500)->nullable();
            $table->string('city', 120)->nullable();
            $table->foreignId('country_state_id')->nullable()->constrained('country_states')->nullOnDelete();
            $table->string('pincode', 20)->nullable();
            $table->string('contact_name', 191);
            $table->string('email', 191)->index();
            $table->string('mobile', 30)->nullable();
            $table->string('password');                                   // hashed; becomes the login's password on approval
            // unverified -> pending (email confirmed, waiting for Admin) -> approved / rejected
            $table->string('status', 20)->default('unverified')->index();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('linked_existing')->default(false);           // approved onto a customer that already existed
            // Consent (DPDP Act 2023): when, from where, and which version of the terms.
            $table->timestamp('terms_accepted_at')->nullable();
            $table->string('terms_ip', 45)->nullable();
            $table->string('terms_version', 20)->nullable();
            // KYC files, kept on the private disk.
            $table->string('gst_certificate_path')->nullable();
            $table->string('gst_certificate_name')->nullable();
            $table->string('pan_card_path')->nullable();
            $table->string('pan_card_name')->nullable();
            $table->timestamps();
        });

        // A customer's question or claim about a shipment, with its message thread.
        Schema::create('portal_queries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('job_vehicle_id')->nullable()->constrained('job_vehicles')->nullOnDelete();
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);                                   // query, shortage, damage, delay, invoice, other
            $table->string('subject', 191);
            $table->string('status', 20)->default('open')->index();       // open, answered, closed
            $table->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('portal_query_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('portal_query_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('from_staff')->default(false);
            $table->text('body');
            $table->string('attachment_path')->nullable();
            $table->string('attachment_name')->nullable();
            $table->timestamps();
        });

        // A document a customer sends on a shipment. Staff accept it (it becomes a job document) or reject it.
        Schema::create('customer_uploads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('job_id')->constrained()->cascadeOnDelete();
            $table->foreignId('document_type_id')->nullable()->constrained()->nullOnDelete();
            $table->string('title', 191);
            $table->string('note', 500)->nullable();
            $table->string('file_path');
            $table->string('original_name');
            $table->string('mime_type', 120)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->string('status', 20)->default('submitted')->index(); // submitted, accepted, rejected
            $table->string('rejection_reason', 500)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->foreignId('document_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // A customer can dispute an invoice; reminders pause until Finance resolves it.
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('dispute_status', 20)->nullable()->index();   // open, accepted, rejected
            $table->string('dispute_reason', 1000)->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->foreignId('disputed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('dispute_resolution', 1000)->nullable();
            $table->timestamp('dispute_resolved_at')->nullable();
            $table->foreignId('dispute_resolved_by')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('disputed_by');
            $table->dropConstrainedForeignId('dispute_resolved_by');
            $table->dropColumn(['dispute_status', 'dispute_reason', 'disputed_at', 'dispute_resolution', 'dispute_resolved_at']);
        });
        Schema::dropIfExists('customer_uploads');
        Schema::dropIfExists('portal_query_messages');
        Schema::dropIfExists('portal_queries');
        Schema::dropIfExists('customer_signups');
    }
};
